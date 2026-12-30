<?php
namespace Modules\Market\Entities;
use Illuminate\Database\Eloquent\Model;

class ProductVariant extends Model {
    protected $table = 'market_product_variants';
    // 💡 اضافه کردن فیلدهای جدید
    protected $fillable = [
        'master_product_id', 'variant_code', 'variant_attributes', 'price', 'stock', 'is_active',
        'discount_price', 'discount_start_date', 'discount_end_date', 'discount_stock', 'max_discount_purchase_qty',
        'reorder_point', 'min_purchase_qty', 'max_purchase_qty', 'cart_amount_step', 'purchase_step',
        'carton_factor', 'allow_unit_sale', 'is_taxable', 'tax_percent', 'duty_percent', 'consumer_price', 'consumer_price_manual',
    ];
    protected $casts = [
        'variant_attributes' => 'array',
        'discount_start_date' => 'datetime',
        'discount_end_date' => 'datetime',
        'carton_factor' => 'integer',
        'allow_unit_sale' => 'boolean',
        'is_taxable' => 'boolean',
        'tax_percent' => 'decimal:2',
        'duty_percent' => 'decimal:2',
        'consumer_price' => 'decimal:2',
        'consumer_price_manual' => 'boolean',
    ];

    public function masterProduct() { return $this->belongsTo(MasterProduct::class, 'master_product_id'); }
    public function vendorProducts() { return $this->hasMany(VendorProduct::class, 'product_variant_id'); }
    public function warehouseStocks() { return $this->hasMany(WarehouseStock::class, 'product_variant_id'); } // 💡 اضافه شد
    public function visionProfile() { return $this->hasOne(VisionProductProfile::class, 'product_variant_id'); }

    /**
     * Detect default/placeholder variant attributes (simple non-variable products).
     */
    public static function isDefaultAttribute(string $key, mixed $value): bool
    {
        $k = trim($key);
        $v = is_string($value) ? trim($value) : '';

        return (in_array($k, ['name', 'نام'], true) && $v === 'استاندارد')
            || ($k === 'title' && $v === 'اصلی');
    }

    /**
     * 💡 FINAL: Accessor برای تولید نام واریانت از روی ساختار صحیح variant_attributes
     * مثال: رنگ: مشکی, حافظه داخلی: 256
     */
    public function getNameAttribute(): string
    {
        if (empty($this->variant_attributes) || !is_array($this->variant_attributes)) {
            return '';
        }

        $attributes = [];
        foreach ($this->variant_attributes as $key => $value) {
            if (self::isDefaultAttribute((string) $key, $value)) continue;
            $attributes[] = "{$key}: {$value}";
        }

        return implode(', ', $attributes);
    }

    /**
     * 💡 Accessor for unified effective selling price calculation (discount price if valid and > 0, else base price)
     */
    public function getSellingPriceAttribute(): float
    {
        $now = now();

        $hasVariantDiscount = $this->discount_price > 0
            && (empty($this->discount_start_date) || $now->gte($this->discount_start_date))
            && (empty($this->discount_end_date) || $now->lte($this->discount_end_date));

        if ($hasVariantDiscount) {
            if (\Modules\Market\App\Support\VisionFeatureGate::isActive()) {
                $calc = \Modules\Market\App\Services\MarketPricingService::calculateConsumerPrice(
                    (float) ($this->price ?: 0),
                    (float) $this->discount_price,
                    (bool) $this->is_taxable,
                    (float) $this->tax_percent,
                    (float) $this->duty_percent,
                    $this->consumer_price !== null ? (float) $this->consumer_price : null,
                    (bool) $this->consumer_price_manual
                );
                return (float) $calc['effective_price'];
            }
            return (float) $this->discount_price;
        }

        if ($this->relationLoaded('vendorProducts') || $this->vendorProducts()->exists()) {
            $firstVp = $this->vendorProducts
                ->where('status', 'published')
                ->first() ?? $this->vendorProducts->first();

            if ($firstVp) {
                return $firstVp->selling_price;
            }
        }

        if (\Modules\Market\App\Support\VisionFeatureGate::isActive()) {
            $calc = \Modules\Market\App\Services\MarketPricingService::calculateConsumerPrice(
                (float) ($this->price ?: 0),
                null,
                (bool) $this->is_taxable,
                (float) $this->tax_percent,
                (float) $this->duty_percent,
                $this->consumer_price !== null ? (float) $this->consumer_price : null,
                (bool) $this->consumer_price_manual
            );
            return (float) $calc['effective_price'];
        }

        return (float) ($this->price ?: 0);
    }

    public function getEffectivePrice(): float
    {
        return $this->selling_price;
    }
}
