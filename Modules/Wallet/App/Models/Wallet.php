<?php

namespace Modules\Wallet\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Wallet extends Model
{
    public const SLUG_DEFAULT = 'default';
    public const SLUG_PLATFORM = 'platform_commission';

    protected $table = 'wallets';

    protected $fillable = [
        'holder_type',
        'holder_id',
        'slug',
        'name',
        'balance',
        'currency',
        'is_active',
        'meta',
    ];

    protected $casts = [
        'balance' => 'decimal:4',
        'is_active' => 'boolean',
        'meta' => 'array',
    ];

    public function holder(): MorphTo
    {
        return $this->morphTo();
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class, 'wallet_id');
    }

    public function isPlatformWallet(): bool
    {
        return $this->slug === self::SLUG_PLATFORM
            || $this->holder_type === PlatformAccount::class
            || $this->holder_type === (new PlatformAccount())->getMorphClass();
    }

    public function scopePlatform($query)
    {
        return $query->where(function ($q) {
            $q->where('slug', self::SLUG_PLATFORM)
              ->orWhere('holder_type', (new PlatformAccount())->getMorphClass());
        });
    }

    public function scopeNonPlatform($query)
    {
        return $query->where('slug', '!=', self::SLUG_PLATFORM)
            ->where('holder_type', '!=', (new PlatformAccount())->getMorphClass());
    }

    /**
     * Get total balance across all active wallets.
     */
    public static function getTotalBalance(): float
    {
        return (float) static::query()
            ->where('is_active', true)
            ->sum('balance');
    }
}
