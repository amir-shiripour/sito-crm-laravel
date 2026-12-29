<?php

namespace Modules\Market\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class VendorVisionSetting extends Model
{
    use HasFactory;

    protected $table = 'market_vendor_vision_settings';

    protected $fillable = [
        'vendor_id',
        'is_active',
        'server_url',
        'ws_username',
        'ws_password',
        'admin_pass',
        'default_visitor_code',
        'default_warehouse_code',
        'crm_warehouse_id',
        'default_customer_code',
        'selected_groups',
        'selected_subgroups',
        'price_field',
        'compare_price_field',
        'stock_field',
        'selected_warehouses',
        'initial_product_status',
        'cached_metadata',
        'auto_sync_stock',
        'auto_dispatch_order',
        'auto_sync_customers',
        'auto_push_new_client',
        'auto_update_client_in_vision',
        'sync_all_visitors',
        'selected_visitors',
        'visitor_scan_max_code',
        'visitor_extra_codes',
        'last_sync_at',
        'last_sync_status',
        'last_error_message',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'auto_sync_stock' => 'boolean',
        'auto_dispatch_order' => 'boolean',
        'auto_sync_customers' => 'boolean',
        'auto_push_new_client' => 'boolean',
        'auto_update_client_in_vision' => 'boolean',
        'sync_all_visitors' => 'boolean',
        'selected_visitors' => 'array',
        'visitor_scan_max_code' => 'integer',
        'ws_password' => 'encrypted',
        'admin_pass' => 'encrypted',
        'selected_groups' => 'array',
        'selected_subgroups' => 'array',
        'selected_warehouses' => 'array',
        'cached_metadata' => 'array',
        'last_sync_at' => 'datetime',
    ];

    public function visionVisitors()
    {
        return $this->hasMany(VisionVisitor::class, 'vendor_id', 'vendor_id');
    }

    public function visionRoutes()
    {
        return $this->hasMany(VisionRoute::class, 'vendor_id', 'vendor_id');
    }

    public function visionSyncRuns()
    {
        return $this->hasMany(VisionSyncRun::class, 'vendor_id', 'vendor_id');
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function crmWarehouse()
    {
        return $this->belongsTo(Warehouse::class, 'crm_warehouse_id');
    }
}
