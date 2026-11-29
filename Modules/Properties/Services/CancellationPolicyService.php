<?php

namespace Modules\Properties\Services;

use Modules\Properties\Entities\PropertyRentalBooking;
use Modules\Properties\Entities\PropertyRentalConfig;
use Modules\Properties\Entities\PropertySetting;

class CancellationPolicyService
{
    public const DEFAULT_KEY = 'moderate';

    public const SETTING_POLICIES = 'rental_cancellation_policies';
    public const SETTING_COMMON_RULES = 'rental_cancellation_common_rules';
    public const SETTING_DEFAULT_KEY = 'rental_default_cancellation_policy_key';

    /**
     * سیاست‌های پیش‌فرض لغو رزرو مطابق با استاندارد سامانه
     */
    public static function getDefaultPolicies(): array
    {
        return [
            'easy' => [
                'key'     => 'easy',
                'label'   => 'سهل‌گیرانه',
                'badge_color' => 'emerald',
                'summary' => 'لغو تا ۱ روز قبل از ورود با کسر کارمزد و استرداد مابقی مبلغ.',
                'description' => '',
                'note'    => '',
                'tiers'   => [
                    [
                        'color' => 'emerald',
                        'title' => 'بیش از ۱ روز از زمان ورود',
                        'time'  => '۱۲ ظهر',
                        'text'  => 'پس از کسر حداکثر ۱۸ درصد کارمزد، مابقی مبلغ صورتحساب به میهمان عودت می‌شود.',
                    ],
                    [
                        'color' => 'amber',
                        'title' => 'کمتر از ۱ روز به زمان ورود',
                        'time'  => '۱۲ ظهر',
                        'text'  => 'اجاره شب اول بعلاوه حداکثر ۱۸ درصد شب‌های باقیمانده کسر می‌گردد.',
                    ],
                    [
                        'color' => 'rose',
                        'title' => 'بعد از زمان ورود',
                        'time'  => '۱۲ ظهر',
                        'text'  => 'اجاره شب‌های سپری شده بعلاوه اجاره شب اول از شب‌های باقیمانده بعلاوه حداکثر ۳۳ درصد مابقی شب‌های رزرو، کسر می‌گردد.',
                    ],
                ],
            ],
            'moderate' => [
                'key'     => 'moderate',
                'label'   => 'متعادل',
                'badge_color' => 'blue',
                'summary' => 'لغو تا ۳ روز قبل از ورود با کسر کارمزد و استرداد مابقی مبلغ.',
                'description' => '',
                'note'    => '',
                'tiers'   => [
                    [
                        'color' => 'emerald',
                        'title' => 'بیش از ۳ روز از زمان ورود',
                        'time'  => '۱۲ ظهر',
                        'text'  => 'پس از کسر حداکثر ۱۸ درصد کارمزد، مابقی مبلغ صورتحساب به میهمان عودت می‌شود.',
                    ],
                    [
                        'color' => 'amber',
                        'title' => 'کمتر از ۳ روز به زمان ورود',
                        'time'  => '۱۲ ظهر',
                        'text'  => 'اجاره شب اول بعلاوه حداکثر ۱۸ درصد شب‌های باقیمانده کسر می‌گردد.',
                    ],
                    [
                        'color' => 'rose',
                        'title' => 'بعد از زمان ورود',
                        'time'  => '۱۲ ظهر',
                        'text'  => 'اجاره شب‌های سپری شده بعلاوه اجاره شب اول از شب‌های باقیمانده بعلاوه حداکثر ۴۸ درصد مابقی شب‌های رزرو، کسر می‌گردد.',
                    ],
                ],
            ],
            'strict' => [
                'key'     => 'strict',
                'label'   => 'سخت‌گیرانه',
                'badge_color' => 'amber',
                'summary' => 'لغو بیش از ۵ روز قبل از ورود با کسر ۲۸٪ صورتحساب و پرداخت ۱۰٪ به میزبان.',
                'description' => '',
                'note'    => '',
                'tiers'   => [
                    [
                        'color' => 'emerald',
                        'title' => 'بیش از ۵ روز از زمان ورود',
                        'time'  => '۱۲ ظهر',
                        'text'  => 'حداکثر ۲۸٪ از مبلغ صورتحساب کسر و مابقی عودت می‌شود. در این حالت ۱۰٪ از صورتحساب به میزبان پرداخت می‌شود.',
                    ],
                    [
                        'color' => 'amber',
                        'title' => 'کمتر از ۵ روز به زمان ورود',
                        'time'  => '۱۲ ظهر',
                        'text'  => 'اجاره شب اول بعلاوه حداکثر ۵۳ درصد از مبلغ شب‌های باقی مانده کسر و مابقی صورتحساب عودت می‌گردد.',
                    ],
                    [
                        'color' => 'rose',
                        'title' => 'بعد از زمان ورود',
                        'time'  => '۱۲ ظهر',
                        'text'  => 'اجاره شب‌های سپری شده بعلاوه اجاره شب اول از شب‌های باقیمانده بعلاوه حداکثر ۷۳ درصد مابقی شب‌های رزرو، کسر می‌گردد.',
                    ],
                ],
            ],
            'peak' => [
                'key'     => 'peak',
                'label'   => 'ایام پیک',
                'badge_color' => 'orange',
                'summary' => 'بیش از ۱۰ روز قبل از شروع پیک با کسر ۲۸٪؛ کمتر از ۱۰ روز غیرقابل عودت.',
                'description' => '',
                'note'    => 'در صورتی که رزرو، ترکیبی از ایام پیک و غیر پیک باشد، مقررات لغو رزرو ایام پیک طبق توضیحات بالا و ایام غیر پیک طبق مقررات مربوطه محاسبه می‌شود.',
                'tiers'   => [
                    [
                        'color' => 'emerald',
                        'title' => 'بیش از ۱۰ روز به زمان شروع پیک',
                        'time'  => '۱۲ ظهر',
                        'text'  => 'حداکثر ۲۸ درصد از مبلغ ایام پیک کسر و مابقی عودت می‌گردد. در این حالت ۱۰ درصد از مبلغ ایام پیک به میزبان پرداخت می‌شود.',
                    ],
                    [
                        'color' => 'rose',
                        'title' => 'کمتر از ۱۰ روز به زمان شروع پیک',
                        'time'  => '۱۲ ظهر',
                        'text'  => 'هیچ مبلغی قابل عودت نخواهد بود.',
                    ],
                ],
            ],
            'non_refundable' => [
                'key'     => 'non_refundable',
                'label'   => 'بدون عودت وجه',
                'badge_color' => 'rose',
                'summary' => 'اجاره‌بها به میزبان پرداخت می‌شود و هیچ مبلغی قابل عودت نخواهد بود.',
                'description' => 'اجاره‌بها به میزبان پرداخت می‌شود و هیچ مبلغی قابل عودت نخواهد بود.',
                'note'    => '',
                'tiers'   => [],
            ],
        ];
    }

    /**
     * بندهای مشترک اعمال‌شونده در تمام سیاست‌ها
     */
    public static function getDefaultCommonRules(): array
    {
        return [
            'در هر شرایط پس از لغو رزرو، مجموعاً حداکثر ۱۸ درصد از مجموع صورتحساب بعنوان کارمزد سایت، از مهمان و میزبان دریافت خواهد شد.',
            'در صورتحساب لغو رزرو، مبلغ مالیات ارزش افزوده متعلقه محاسبه و کسر خواهد شد.',
            'اعمال مقررات لغو رزرو منوط به لغو یا ثبت شکایت در سامانه «شکایات» وبسایت تا ساعت ۱۰ صبح روز بعد از تاریخ شروع رزرو می‌باشد؛ در رزروهای ۳ و ۴ شبه این مهلت تا صبح روز قبل از خروج مهمان و در رزروهای ۵ شبه و بیشتر مهلت ثبت شکایت تا صبح روز پنجم رزرو می‌باشد. مبالغ اجاره در ساعت فوق‌الذکر با میزبان تسویه می‌شود و در صورت لغو رزرو پس از این ساعت، هرگونه توافق و تبادل مالی می‌بایست مستقیماً مابین مهمان و میزبان اقامتگاه صورت گیرد.',
            'در صورتی که مهمان رزرو خود را در کمتر از یک ساعت پس قطعی شدن رزرو لغو کند، به شرط عدم ورود مهمان به اقامتگاه، مبلغ صورتحساب پس از کسر کارمزد قابل عودت می‌باشد.',
            'مبلغ صورتحساب لغو بصورت خودکار محاسبه می‌شود و در هنگام لغو رزرو برای کاربر به نمایش درمی‌آید لذا لغو رزرو از جانب کاربر با آگاهی کامل انجام می‌شود و هرگونه ادعایی در این ارتباط مردود می‌باشد.',
        ];
    }

    /**
     * کلید سیاست پیش‌فرض سیستم
     */
    public function getDefaultPolicyKey(): string
    {
        $key = PropertySetting::get(self::SETTING_DEFAULT_KEY, self::DEFAULT_KEY);
        $defaults = self::getDefaultPolicies();

        return array_key_exists($key, $defaults) ? $key : self::DEFAULT_KEY;
    }

    /**
     * دریافت لیست کامل سیاست‌ها (ادغام تنظیمات ذخیره‌شده با پیش‌فرض‌ها)
     */
    public function getPolicies(): array
    {
        $defaults = self::getDefaultPolicies();
        $raw = PropertySetting::get(self::SETTING_POLICIES);
        $saved = $raw ? json_decode($raw, true) : null;

        if (!is_array($saved) || empty($saved)) {
            return $defaults;
        }

        $result = [];
        foreach ($defaults as $key => $defaultPolicy) {
            $custom = $saved[$key] ?? [];
            if (!is_array($custom)) {
                $result[$key] = $defaultPolicy;
                continue;
            }

            $tiers = isset($custom['tiers']) && is_array($custom['tiers'])
                ? array_values(array_filter(array_map(function ($t) {
                    return [
                        'color' => in_array($t['color'] ?? '', ['emerald', 'amber', 'rose'], true) ? $t['color'] : 'emerald',
                        'title' => trim((string) ($t['title'] ?? '')),
                        'time'  => trim((string) ($t['time'] ?? '۱۲ ظهر')),
                        'text'  => trim((string) ($t['text'] ?? '')),
                    ];
                }, $custom['tiers']), fn($t) => $t['title'] !== '' || $t['text'] !== ''))
                : $defaultPolicy['tiers'];

            $result[$key] = [
                'key'         => $key,
                'label'       => trim((string) ($custom['label'] ?? '')) ?: $defaultPolicy['label'],
                'badge_color' => $defaultPolicy['badge_color'],
                'summary'     => trim((string) ($custom['summary'] ?? '')) ?: $defaultPolicy['summary'],
                'description' => trim((string) ($custom['description'] ?? ($defaultPolicy['description'] ?? ''))),
                'note'        => trim((string) ($custom['note'] ?? ($defaultPolicy['note'] ?? ''))),
                'tiers'       => $tiers,
            ];
        }

        return $result;
    }

    /**
     * دریافت بندهای مشترک اعمال‌شونده در تمام شرایط
     */
    public function getCommonRules(): array
    {
        $raw = PropertySetting::get(self::SETTING_COMMON_RULES);
        $saved = $raw ? json_decode($raw, true) : null;

        if (!is_array($saved) || empty($saved)) {
            return self::getDefaultCommonRules();
        }

        $clean = array_values(array_filter(array_map(fn($r) => trim((string) $r), $saved)));

        return !empty($clean) ? $clean : self::getDefaultCommonRules();
    }

    /**
     * استخراج سیاست فعال برای یک اقامتگاه
     */
    public function resolveForProperty(?PropertyRentalConfig $config): array
    {
        $policies = $this->getPolicies();
        $defaultKey = $this->getDefaultPolicyKey();
        $key = $config?->cancellation_policy_key ?: $defaultKey;

        if (!array_key_exists($key, $policies)) {
            $key = $defaultKey;
        }

        $policy = $policies[$key];
        $policy['common_rules'] = $this->getCommonRules();

        return $policy;
    }

    /**
     * استخراج سیاست ثبت‌شده روی رزرو (اسنپ‌شات رزرو یا فال‌بک به سیاست اقامتگاه)
     */
    public function resolveForBooking(PropertyRentalBooking $booking): array
    {
        $meta = is_array($booking->meta) ? $booking->meta : [];
        if (!empty($meta['cancellation_policy_snapshot']) && is_array($meta['cancellation_policy_snapshot'])) {
            $snapshot = $meta['cancellation_policy_snapshot'];
            if (empty($snapshot['common_rules'])) {
                $snapshot['common_rules'] = $this->getCommonRules();
            }
            return $snapshot;
        }

        $policies = $this->getPolicies();
        $key = $booking->cancellation_policy_key
            ?: ($booking->property?->rentalConfig?->cancellation_policy_key ?: $this->getDefaultPolicyKey());

        if (!array_key_exists($key, $policies)) {
            $key = $this->getDefaultPolicyKey();
        }

        $policy = $policies[$key];
        $policy['common_rules'] = $this->getCommonRules();

        return $policy;
    }

    /**
     * ساخت اسنپ‌شات کامل برای ذخیره در رزرو
     */
    public function buildBookingSnapshot(?PropertyRentalConfig $config): array
    {
        return $this->resolveForProperty($config);
    }
}
