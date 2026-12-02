<?php

namespace Modules\Properties\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Properties\Entities\PropertyRentalBooking;
use Modules\Properties\Entities\PropertySetting;
use Modules\Wallet\App\Enums\TransactionType;
use Modules\Wallet\App\Models\Wallet;
use Modules\Wallet\App\Models\WalletTransaction;
use Modules\Wallet\App\Services\WalletService;

class RentalWalletSettlementService
{
    /**
     * بررسی آماده بودن ماژول کیف پول و جداول مرتبط
     */
    public function isWalletAvailable(): bool
    {
        return class_exists(WalletService::class)
            && class_exists(Wallet::class)
            && Schema::hasTable('wallets')
            && Schema::hasTable('wallet_transactions')
            && Schema::hasTable('wallet_platform_accounts');
    }

    /**
     * تسویه اتمی و ضدتکرار پرداخت رزرو در کیف پول پلتفرم و کیف پول سیستمی کاربر میزبان
     * در پرداخت‌های جزئی، پلتفرم فقط یک‌بار سهم کارمزد خود را برمی‌دارد.
     */
    public function settleBookingPayment(PropertyRentalBooking $booking, float $paidAmount, array $context = []): array
    {
        if (! $this->isWalletAvailable() || $paidAmount <= 0) {
            return ['settled' => false, 'reason' => 'wallet_unavailable_or_zero_amount'];
        }

        return DB::transaction(function () use ($booking, $paidAmount, $context) {
            /** @var PropertyRentalBooking $lockedBooking */
            $lockedBooking = PropertyRentalBooking::where('id', $booking->id)->lockForUpdate()->first() ?? $booking;
            $meta = is_array($lockedBooking->meta) ? $lockedBooking->meta : [];
            $settlement = is_array($meta['wallet_settlement'] ?? null) ? $meta['wallet_settlement'] : [];

            $alreadySettledPaid = (float) ($settlement['total_settled_paid'] ?? 0);
            $alreadyPlatformSettled = (float) ($settlement['platform_settled_amount'] ?? 0);
            $alreadyHostSettled = (float) ($settlement['host_settled_amount'] ?? 0);

            $deltaPaid = round(max(0, $paidAmount - $alreadySettledPaid));
            if ($deltaPaid <= 0) {
                return ['settled' => false, 'reason' => 'already_settled', 'settlement' => $settlement];
            }

            // تعیین نرخ کارمزد (اولویت با مقدار ثبت‌شده روی رزرو، سپس نرخ مؤثر میزبان، سپس درصد پیش‌فرض پلتفرم)
            $commissionPercent = (float) ($lockedBooking->commission_percent ?? 0);
            if ($commissionPercent <= 0 && (float) ($lockedBooking->commission_amount ?? 0) <= 0) {
                $commissionPercent = $lockedBooking->host
                    ? (float) $lockedBooking->host->effective_commission_rate
                    : (float) PropertySetting::get('rental_default_commission', 10);
            }

            $totalExpectedCommission = (float) ($lockedBooking->commission_amount ?? 0);
            if ($totalExpectedCommission <= 0 && $commissionPercent > 0) {
                $totalExpectedCommission = round(((float) $lockedBooking->grand_total * $commissionPercent) / 100);
            }

            // در پرداخت‌های جزئی پلتفرم فقط یک‌بار سهم کارمزد خود را دریافت می‌کند
            $remainingPlatformCommission = max(0, $totalExpectedCommission - $alreadyPlatformSettled);
            $platformDelta = round(min($deltaPaid, $remainingPlatformCommission));
            $hostDelta = round(max(0, $deltaPaid - $platformDelta));

            /** @var WalletService $walletService */
            $walletService = app(WalletService::class);
            $platformTx = null;
            $hostTx = null;
            $hostUser = $this->resolveHostUser($lockedBooking);

            if ($platformDelta > 0) {
                $platformTx = $walletService->depositToPlatform(
                    amount: $platformDelta,
                    type: TransactionType::COMMISSION,
                    payable: $lockedBooking,
                    description: "کارمزد پلتفرم ({$commissionPercent}٪) بابت رزرو {$lockedBooking->booking_code}",
                    meta: [
                        'booking_id'         => $lockedBooking->id,
                        'booking_code'       => $lockedBooking->booking_code,
                        'commission_percent' => $commissionPercent,
                        'payment_method'     => $context['payment_method'] ?? $lockedBooking->payment_method,
                    ]
                );
            }

            $hostWalletPending = false;
            if ($hostDelta > 0) {
                if ($hostUser) {
                    $hostTx = $walletService->deposit(
                        holder: $hostUser,
                        amount: $hostDelta,
                        type: TransactionType::HOST_PAYOUT,
                        payable: $lockedBooking,
                        description: "سهم میزبان بابت رزرو {$lockedBooking->booking_code}",
                        meta: [
                            'booking_id'         => $lockedBooking->id,
                            'booking_code'       => $lockedBooking->booking_code,
                            'host_id'            => $lockedBooking->host_id,
                            'commission_percent' => $commissionPercent,
                            'payment_method'     => $context['payment_method'] ?? $lockedBooking->payment_method,
                        ],
                        slug: Wallet::SLUG_DEFAULT
                    );
                } else {
                    $hostWalletPending = true;
                    Log::warning('[RentalWalletSettlementService] Host user not found for booking settlement.', [
                        'booking_id' => $lockedBooking->id,
                        'host_id'    => $lockedBooking->host_id,
                        'host_delta' => $hostDelta,
                    ]);
                }
            }

            $events = is_array($settlement['events'] ?? null) ? $settlement['events'] : [];
            $events[] = [
                'paid_delta'      => $deltaPaid,
                'platform_delta'  => $platformDelta,
                'host_delta'      => $hostDelta,
                'platform_tx_id'  => $platformTx?->id,
                'host_tx_id'      => $hostTx?->id,
                'host_user_id'    => $hostUser?->id,
                'host_pending'    => $hostWalletPending,
                'settled_at'      => now()->toDateTimeString(),
            ];

            $newSettlement = array_merge($settlement, [
                'settled'                 => true,
                'total_settled_paid'      => $alreadySettledPaid + $deltaPaid,
                'platform_settled_amount' => $alreadyPlatformSettled + $platformDelta,
                'host_settled_amount'     => $alreadyHostSettled + ($hostTx ? $hostDelta : 0),
                'host_pending_amount'     => (float) ($settlement['host_pending_amount'] ?? 0) + ($hostWalletPending ? $hostDelta : 0),
                'commission_percent'      => $commissionPercent,
                'last_settled_at'         => now()->toDateTimeString(),
                'events'                  => $events,
            ]);

            $meta['wallet_settlement'] = $newSettlement;
            $lockedBooking->update(['meta' => $meta]);

            return [
                'settled'         => true,
                'platform_delta'  => $platformDelta,
                'host_delta'      => $hostDelta,
                'platform_tx'     => $platformTx,
                'host_tx'         => $hostTx,
                'settlement'      => $newSettlement,
            ];
        });
    }

    /**
     * هماهنگی و تسویه/برگشت مبالغ کیف پول هنگام لغو رزرو بر اساس قوانین لغو ماژول املاک
     */
    public function settleBookingCancellation(
        PropertyRentalBooking $booking,
        string $actorType = 'guest',
        bool $forceFullRefund = false
    ): array {
        if (! $this->isWalletAvailable()) {
            return ['settled' => false, 'reason' => 'wallet_unavailable'];
        }

        return DB::transaction(function () use ($booking, $actorType, $forceFullRefund) {
            /** @var PropertyRentalBooking $lockedBooking */
            $lockedBooking = PropertyRentalBooking::where('id', $booking->id)->lockForUpdate()->first() ?? $booking;
            $meta = is_array($lockedBooking->meta) ? $lockedBooking->meta : [];
            $settlement = is_array($meta['wallet_settlement'] ?? null) ? $meta['wallet_settlement'] : [];

            if (! empty($settlement['cancellation_settled_at'])) {
                return ['settled' => false, 'reason' => 'cancellation_already_settled'];
            }

            $totalSettledPaid = (float) ($settlement['total_settled_paid'] ?? 0);
            $platformSettled = (float) ($settlement['platform_settled_amount'] ?? 0);
            $hostSettled = (float) ($settlement['host_settled_amount'] ?? 0);

            if ($totalSettledPaid <= 0 && $platformSettled <= 0 && $hostSettled <= 0) {
                return ['settled' => false, 'reason' => 'no_prior_wallet_settlement'];
            }

            // تعیین سهم نهایی هر طرف پس از لغو بر اساس سیاست لغو رزرو
            $breakdown = $this->calculateCancellationShares($lockedBooking, $totalSettledPaid, $actorType, $forceFullRefund);
            $guestRefund = $breakdown['guest_refund'];
            $platformKeep = $breakdown['platform_keep'];
            $hostKeep = $breakdown['host_keep'];

            $platformReversal = round(max(0, $platformSettled - $platformKeep));
            $hostReversal = round(max(0, $hostSettled - $hostKeep));

            /** @var WalletService $walletService */
            $walletService = app(WalletService::class);
            $platformReversalTx = null;
            $hostReversalTx = null;
            $clientRefundTx = null;
            $warnings = [];

            if ($platformReversal > 0) {
                try {
                    $platformWallet = $walletService->getOrCreatePlatformWallet();
                    if ((float) $platformWallet->balance >= $platformReversal) {
                        $platformReversalTx = $walletService->withdrawFromPlatform(
                            amount: $platformReversal,
                            type: TransactionType::REFUND,
                            payable: $lockedBooking,
                            description: "برگشت کارمزد بابت لغو رزرو {$lockedBooking->booking_code}",
                            meta: ['booking_id' => $lockedBooking->id, 'cancelled_by' => $actorType]
                        );
                    } else {
                        $warnings[] = 'platform_insufficient_balance_for_reversal';
                    }
                } catch (\Throwable $e) {
                    $warnings[] = 'platform_reversal_error: ' . $e->getMessage();
                }
            }

            $hostUser = $this->resolveHostUser($lockedBooking);
            if ($hostReversal > 0 && $hostUser) {
                try {
                    $hostWallet = $walletService->getOrCreateWallet($hostUser, Wallet::SLUG_DEFAULT);
                    if ((float) $hostWallet->balance >= $hostReversal) {
                        $hostReversalTx = $walletService->withdraw(
                            holder: $hostUser,
                            amount: $hostReversal,
                            type: TransactionType::REFUND,
                            payable: $lockedBooking,
                            description: "برگشت سهم میزبان بابت لغو رزرو {$lockedBooking->booking_code}",
                            meta: ['booking_id' => $lockedBooking->id, 'cancelled_by' => $actorType],
                            slug: Wallet::SLUG_DEFAULT
                        );
                    } else {
                        $warnings[] = 'host_insufficient_balance_for_reversal';
                    }
                } catch (\Throwable $e) {
                    $warnings[] = 'host_reversal_error: ' . $e->getMessage();
                }
            }

            // واریز مبلغ استرداد مهمان به کیف پول کلاینت (در صورت فعال بودن در تنظیمات)
            $refundToClientWallet = (bool) PropertySetting::get('rental_wallet_refund_to_client_on_cancel', 1);
            if ($refundToClientWallet && $guestRefund > 0 && $lockedBooking->client) {
                $clientRefundTx = $walletService->deposit(
                    holder: $lockedBooking->client,
                    amount: $guestRefund,
                    type: TransactionType::REFUND,
                    payable: $lockedBooking,
                    description: "استرداد وجه لغو رزرو {$lockedBooking->booking_code} ({$breakdown['policy_label']})",
                    meta: [
                        'booking_id'    => $lockedBooking->id,
                        'booking_code'  => $lockedBooking->booking_code,
                        'cancelled_by'  => $actorType,
                        'policy_key'    => $breakdown['policy_key'],
                    ],
                    slug: Wallet::SLUG_DEFAULT
                );
            }

            $settlement['cancellation_settled_at'] = now()->toDateTimeString();
            $settlement['cancellation_breakdown'] = $breakdown;
            $settlement['platform_reversal_tx_id'] = $platformReversalTx?->id;
            $settlement['host_reversal_tx_id'] = $hostReversalTx?->id;
            $settlement['client_refund_tx_id'] = $clientRefundTx?->id;
            $settlement['cancellation_warnings'] = $warnings;

            $meta['wallet_settlement'] = $settlement;
            $lockedBooking->update(['meta' => $meta]);

            return [
                'settled'              => true,
                'breakdown'            => $breakdown,
                'platform_reversal_tx' => $platformReversalTx,
                'host_reversal_tx'     => $hostReversalTx,
                'client_refund_tx'     => $clientRefundTx,
                'warnings'             => $warnings,
            ];
        });
    }

    /**
     * محاسبه سهم هر طرف هنگام لغو رزرو مطابق قوانین سیاست لغو
     */
    protected function calculateCancellationShares(
        PropertyRentalBooking $booking,
        float $paidTotal,
        string $actorType,
        bool $forceFullRefund
    ): array {
        $policy = app(CancellationPolicyService::class)->resolveForBooking($booking);
        $policyKey = $policy['key'] ?? 'moderate';
        $policyLabel = $policy['label'] ?? 'متعادل';

        // لغو توسط میزبان یا لغو با عودت کامل ادمین: ۱۰۰٪ برگشت به مهمان
        if ($actorType === 'host' || $forceFullRefund) {
            return [
                'policy_key'    => $policyKey,
                'policy_label'  => $policyLabel,
                'guest_refund'  => $paidTotal,
                'platform_keep' => 0.0,
                'host_keep'     => 0.0,
            ];
        }

        // اگر سیاست «بدون عودت وجه» باشد
        if ($policyKey === 'non_refundable') {
            $commissionPercent = (float) ($booking->commission_percent ?: PropertySetting::get('rental_default_commission', 10));
            $platformKeep = round(min($paidTotal, ($paidTotal * $commissionPercent) / 100));
            $hostKeep = max(0.0, $paidTotal - $platformKeep);

            return [
                'policy_key'    => $policyKey,
                'policy_label'  => $policyLabel,
                'guest_refund'  => 0.0,
                'platform_keep' => $platformKeep,
                'host_keep'     => $hostKeep,
            ];
        }

        // لغو زیر ۱ ساعت از قطعی شدن رزرو (قبل از ورود) -> کسر کارمزد پلتفرم و عودت مابقی
        $now = now();
        $checkInAt = $booking->check_in_date ? $booking->check_in_date->copy()->setTime(12, 0, 0) : null;
        if ($booking->confirmed_at && $booking->confirmed_at->diffInMinutes($now) <= 60 && (! $checkInAt || $now->lt($checkInAt))) {
            $commissionPercent = (float) ($booking->commission_percent ?: PropertySetting::get('rental_default_commission', 10));
            $platformKeep = round(min($paidTotal, ($paidTotal * min(18, $commissionPercent)) / 100));
            return [
                'policy_key'    => $policyKey,
                'policy_label'  => $policyLabel,
                'guest_refund'  => max(0.0, $paidTotal - $platformKeep),
                'platform_keep' => $platformKeep,
                'host_keep'     => 0.0,
            ];
        }

        // محاسبه بر اساس فاصله تا ساعت ۱۲ ظهر روز ورود
        $hoursUntilCheckIn = $checkInAt ? $now->diffInHours($checkInAt, false) : 999;
        $daysUntilCheckIn = $hoursUntilCheckIn / 24;

        $thresholdDays = match ($policyKey) {
            'easy'   => 1,
            'strict' => 5,
            'peak'   => 10,
            default  => 3,
        };

        $commissionPercent = (float) ($booking->commission_percent ?: PropertySetting::get('rental_default_commission', 10));
        $maxPlatformFeePercent = min(18.0, max($commissionPercent, 18.0));

        if ($daysUntilCheckIn > $thresholdDays) {
            // پیش از بازه آستانه
            if (in_array($policyKey, ['strict', 'peak'], true)) {
                $platformKeep = round(($paidTotal * 18) / 100);
                $hostKeep = round(($paidTotal * 10) / 100);
                $guestRefund = max(0.0, $paidTotal - $platformKeep - $hostKeep);
            } else {
                $platformKeep = round(($paidTotal * min($maxPlatformFeePercent, 18)) / 100);
                $hostKeep = 0.0;
                $guestRefund = max(0.0, $paidTotal - $platformKeep);
            }
        } elseif ($hoursUntilCheckIn >= 0) {
            // کمتر از آستانه تا ورود
            if ($policyKey === 'peak') {
                $platformKeep = round(($paidTotal * $commissionPercent) / 100);
                $hostKeep = max(0.0, $paidTotal - $platformKeep);
                $guestRefund = 0.0;
            } else {
                $nightsCount = max(1, (int) $booking->nights_count);
                $firstNight = round($paidTotal / $nightsCount);
                $remaining = max(0.0, $paidTotal - $firstNight);
                $remPercent = $policyKey === 'strict' ? 53 : 18;
                $totalDeduction = min($paidTotal, $firstNight + round(($remaining * $remPercent) / 100));
                $platformKeep = round(min($totalDeduction, ($paidTotal * 18) / 100));
                $hostKeep = max(0.0, $totalDeduction - $platformKeep);
                $guestRefund = max(0.0, $paidTotal - $totalDeduction);
            }
        } else {
            // بعد از زمان ورود
            $platformKeep = round(min($paidTotal, ($paidTotal * 18) / 100));
            $hostKeep = max(0.0, $paidTotal - $platformKeep);
            $guestRefund = 0.0;
        }

        return [
            'policy_key'    => $policyKey,
            'policy_label'  => $policyLabel,
            'guest_refund'  => $guestRefund,
            'platform_keep' => $platformKeep,
            'host_keep'     => $hostKeep,
        ];
    }

    protected function resolveHostUser(PropertyRentalBooking $booking): ?User
    {
        if ($booking->host && $booking->host->user) {
            return $booking->host->user;
        }

        if ($booking->property && $booking->property->agent instanceof User) {
            return $booking->property->agent;
        }

        if ($booking->property && $booking->property->creator instanceof User) {
            return $booking->property->creator;
        }

        return null;
    }
}
