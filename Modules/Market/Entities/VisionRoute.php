<?php

namespace Modules\Market\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class VisionRoute extends Model
{
    use HasFactory;

    protected $table = 'market_vision_routes';

    protected $fillable = [
        'vendor_id',
        'visitor_code',
        'masir_code',
        'name',
        'order_radius',
        'is_tour',
        'description',
        'last_synced_at',
    ];

    protected $casts = [
        'order_radius' => 'integer',
        'is_tour' => 'boolean',
        'last_synced_at' => 'datetime',
    ];

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }
}
