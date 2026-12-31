<?php

namespace Modules\FieldService\App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceOrderOffer extends Model
{
    use HasFactory;

    public const STATUS_PENDING   = 'pending';
    public const STATUS_ACCEPTED  = 'accepted';
    public const STATUS_REJECTED  = 'rejected';
    public const STATUS_WITHDRAWN = 'withdrawn';

    protected $table = 'field_service_order_offers';

    protected $fillable = [
        'order_id',
        'technician_id',
        'proposed_price',
        'distance_km',
        'status',
        'accepted_at',
        'rejected_at',
    ];

    protected $casts = [
        'order_id'       => 'integer',
        'technician_id'  => 'integer',
        'proposed_price' => 'integer',
        'distance_km'    => 'float',
        'accepted_at'    => 'datetime',
        'rejected_at'    => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'order_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class, 'technician_id');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    /**
     * Get the proposed price converted to the active system display currency (toman/rial).
     */
    public function getDisplayPriceAttribute(): int
    {
        return FieldServiceSetting::fromRial((int) $this->proposed_price);
    }
}
