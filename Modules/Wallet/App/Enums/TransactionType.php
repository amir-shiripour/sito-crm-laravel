<?php

namespace Modules\Wallet\App\Enums;

enum TransactionType: string
{
    case DEPOSIT = 'deposit';       // واریز / شارژ
    case WITHDRAW = 'withdraw';     // برداشت / تسویه
    case PAYMENT = 'payment';       // پرداخت فاکتور / خدمات
    case REFUND = 'refund';         // بازگشت وجه
    case TRANSFER = 'transfer';     // جابجایی بین کیف‌پول‌ها
    case COMMISSION = 'commission';   // کارمزد / پورسانت سیستمی
    case HOST_PAYOUT = 'host_payout'; // سهم میزبان از رزرو
    case BONUS = 'bonus';             // پاداش / هدیه

    public function label(): string
    {
        return match ($this) {
            self::DEPOSIT => 'واریز / شارژ',
            self::WITHDRAW => 'برداشت / تسویه',
            self::PAYMENT => 'پرداخت سفارش / خدمات',
            self::REFUND => 'بازگشت وجه',
            self::TRANSFER => 'انتقال موجودی',
            self::COMMISSION => 'کارمزد / پورسانت',
            self::HOST_PAYOUT => 'سهم میزبان از رزرو',
            self::BONUS => 'پاداش / هدیه اعتباری',
        };
    }
}
