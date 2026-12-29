<?php

namespace Modules\Market\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class VisionVisitor extends Model
{
    use HasFactory;

    protected $table = 'market_vision_visitors';

    protected $fillable = [
        'vendor_id',
        'visitor_code',
        'name',
        'auto_label',
        'buyer_count',
        'crm_user_id',
        'is_active',
        'last_discovered_at',
        'last_synced_at',
    ];

    protected $casts = [
        'buyer_count' => 'integer',
        'is_active' => 'boolean',
        'last_discovered_at' => 'datetime',
        'last_synced_at' => 'datetime',
    ];

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function crmUser()
    {
        return $this->belongsTo(User::class, 'crm_user_id');
    }

    public function routes()
    {
        return $this->hasMany(VisionRoute::class, 'visitor_code', 'visitor_code')
            ->where('vendor_id', $this->vendor_id);
    }

    public function getDisplayNameAttribute(): string
    {
        $label = trim((string) ($this->name ?: $this->auto_label ?: ''));
        if ($label !== '') {
            return "{$label} (کد {$this->visitor_code})";
        }

        if ($this->relationLoaded('crmUser') && $this->crmUser?->name) {
            return "{$this->crmUser->name} (کد {$this->visitor_code})";
        }

        return "ویزیتور کد {$this->visitor_code}";
    }

    public function getShortLabelAttribute(): string
    {
        $label = trim((string) ($this->name ?: $this->auto_label ?: ''));
        return $label !== '' ? $label : "ویزیتور {$this->visitor_code}";
    }
}
