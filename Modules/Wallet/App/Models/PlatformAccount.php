<?php

namespace Modules\Wallet\App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Wallet\App\Traits\HasWallet;

class PlatformAccount extends Model
{
    use HasWallet;

    protected $table = 'wallet_platform_accounts';

    protected $fillable = [
        'code',
        'name',
        'is_active',
        'meta',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'meta'      => 'array',
    ];

    /**
     * بازیابی یا ایجاد حساب مستقل پلتفرم/سامانه (بدون وابستگی به کاربر یا نقش خاص)
     */
    public static function getSystemAccount(): self
    {
        return static::firstOrCreate(
            ['code' => 'platform'],
            [
                'name'      => 'کیف پول پلتفرم',
                'is_active' => true,
            ]
        );
    }
}
