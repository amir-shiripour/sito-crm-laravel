<?php
namespace Modules\Market\Entities;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Market\Entities\MarketSetting;
use Modules\Market\Entities\WarehouseStock;

class VendorProduct extends Model {
    use SoftDeletes; // بر اساس ساختار دیتابیستون این جدول deleted_at داره

    protected $table = 'market_vendor_products';

    protected $fillable = [
        'vendor_id',
        'product_variant_id',
        'sku_extension',
        'price',
        'discount_price',
        'discount_start_date', // 💡 NEW
        'discount_end_date', // 💡 NEW
        'discount_stock', // 💡 NEW
        'max_discount_purchase_qty', // 💡 NEW
        'stock',
        'reorder_point',
        'min_purchase_qty',
        'max_purchase_qty',
        'cart_amount_step',
        'purchase_step',
        'carton_factor',
        'allow_unit_sale',
        'is_taxable',
        'tax_percent',
        'duty_percent',
        'consumer_price',
        'consumer_price_manual',
        'status',
        'rejection_reason'
    ];

    protected $casts = [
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

    public function masterProduct() {
        // چون این مدل مستقیما master_product_id نداره، از طریق variant بهش وصل میشیم
        // اگر فیلد master_product_id توی جدول نیست، این رابطه اشتباهه. بر اساس ساختار دیتابیس شما اصلاحش کردم:
        return $this->hasOneThrough(
            MasterProduct::class,
            ProductVariant::class,
            'id', // کلید خارجی در جدول واسط (ProductVariant)
            'id', // کلید خارجی در جدول هدف (MasterProduct)
            'product_variant_id', // کلید محلی در جدول مبدا (VendorProduct)
            'master_product_id' // کلید محلی در جدول واسط (ProductVariant)
        );
    }

    public function variant() {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function productVariant() {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    // 💡 رفع ارور: ارتباط با جدول Vendors
    public function vendor() {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function visionProfile() {
        return $this->hasOne(VisionProductProfile::class, 'product_variant_id', 'product_variant_id');
    }

    /**
     * Raw available stock (WMS online_stock or DB stock column) without carton-only truncation.
     */
    public function getRawAvailableStock(): int
    {
        $isWmsActive = (bool) MarketSetting::getValue('wms.enabled', false);
        if ($isWmsActive) {
            return (int) app(\Modules\Market\App\Services\WarehouseStockService::class)
                ->getAvailableStock($this->product_variant_id, $this->vendor_id);
        }

        return (int) $this->getRawOriginal('stock');
    }

    /**
     * Get stock value. If WMS is active, dynamically sum available stock from WMS active warehouses.
     * When Vision ERP is active and unit sale is disallowed, only complete cartons are sellable.
     */
    public function getStockAttribute($value)
    {
        $isWmsActive = (bool) MarketSetting::getValue('wms.enabled', false);
        $rawStock = $isWmsActive
            ? (int) app(\Modules\Market\App\Services\WarehouseStockService::class)
                ->getAvailableStock($this->product_variant_id, $this->vendor_id)
            : (int) $value;

        if (\Modules\Market\App\Support\VisionFeatureGate::isActive()) {
            $meta = \Modules\Market\App\Support\CartonStockHelper::metaForVendorProduct($this);
            return \Modules\Market\App\Support\CartonStockHelper::sellableStock(
                $rawStock,
                $meta['factor'],
                $meta['allow_unit_sale']
            );
        }

        return $rawStock;
    }

    /**
     * Unified pricing breakdown (legacy when Vision is off, consumer_price + tax when Vision is on).
     */
    public function getPricingAttribute(): array
    {
        return \Modules\Market\App\Services\MarketPricingService::resolveVendorProductPricing($this);
    }

    /**
     * 💡 Accessor for unified effective selling price calculation (discount price if valid and > 0, else base price)
     */
    public function getSellingPriceAttribute(): float
    {
        return (float) \Modules\Market\App\Services\MarketPricingService::resolveVendorProductPricing($this)['effective_price'];
    }

    public function getEffectivePrice(): float
    {
        return $this->selling_price;
    }
}
