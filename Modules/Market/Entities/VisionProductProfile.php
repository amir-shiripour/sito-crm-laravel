<?php

namespace Modules\Market\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VisionProductProfile extends Model
{
    use HasFactory;

    protected $table = 'market_vision_product_profiles';

    protected $fillable = [
        'vendor_id',
        'master_product_id',
        'product_variant_id',
        'good_code',
        'gorohk',
        'code_moen',
        'barcode',
        'mbna',
        'mbna2',
        'vision_master_t',
        'vision_slave_t',
        'vision_all_t',
        'vision_sahmieh',
        'is_taxable',
        'tax_percent',
        'duty_percent',
        'price_f_consumer',
        'price_tiers',
        'modat_khorde',
        'modat_omde',
        'cash_dis',
        'dispatch_return',
        'is_sale',
        'run_date',
        'batch_no',
        'expire_date',
        'image_code',
        'must_enter_detail',
        'is_missing_in_vision',
        'last_synced_at',
    ];

    protected $casts = [
        'mbna' => 'integer',
        'mbna2' => 'integer',
        'vision_master_t' => 'decimal:2',
        'vision_slave_t' => 'decimal:2',
        'vision_all_t' => 'decimal:2',
        'vision_sahmieh' => 'decimal:2',
        'is_taxable' => 'boolean',
        'tax_percent' => 'decimal:2',
        'duty_percent' => 'decimal:2',
        'price_f_consumer' => 'decimal:2',
        'price_tiers' => 'array',
        'modat_khorde' => 'integer',
        'modat_omde' => 'integer',
        'cash_dis' => 'decimal:2',
        'dispatch_return' => 'boolean',
        'is_sale' => 'boolean',
        'must_enter_detail' => 'integer',
        'is_missing_in_vision' => 'boolean',
        'last_synced_at' => 'datetime',
    ];

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function masterProduct()
    {
        return $this->belongsTo(MasterProduct::class, 'master_product_id');
    }

    public function productVariant()
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function totalTaxPercent(): float
    {
        if (!$this->is_taxable) {
            return 0.0;
        }
        return max(0.0, (float) $this->tax_percent + (float) $this->duty_percent);
    }
}
