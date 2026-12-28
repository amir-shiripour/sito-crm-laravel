<?php

namespace App\Services;

use App\Models\User;
use App\Models\HolidayEvent;
use App\Models\GoogleCalendarToken;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Morilog\Jalali\Jalalian;
use Nwidart\Modules\Facades\Module;

class CalendarEventService
{
    /**
     * بررسی دسترسی و فعال بودن یک ماژول در سیستم
     */
    public function isModuleAvailable(string $moduleName, string $entityClass, string $tableName): bool
    {
        if (!class_exists($entityClass)) {
            return false;
        }

        if (!Schema::hasTable($tableName)) {
            return false;
        }

        if (class_exists(Module::class) && Module::has($moduleName) && !Module::isEnabled($moduleName)) {
            return false;
        }

        return true;
    }

    /**
     * بررسی فعال بودن هم‌زمان ماژول پیامک و ماژول گردش کار برای ارسال پیامک رویدادها
     */
    public function isSmsWorkflowAvailable(): bool
    {
        return $this->isModuleAvailable('Sms', \Modules\Sms\Entities\SmsMessage::class, 'sms_messages')
            && $this->isModuleAvailable('Workflows', \Modules\Workflows\Entities\Workflow::class, 'workflows');
    }

    /**
     * بررسی فعال بودن یک منبع رویداد در تنظیمات عمومی سیستم
     */
    public function isSourceEnabled(string $sourceKey): bool
    {
        if (class_exists(\Modules\Settings\Entities\Setting::class) && Schema::hasTable('settings')) {
            $raw = \Modules\Settings\Entities\Setting::where('key', 'widget_calendar_enabled_sources')->value('value');
            if ($raw !== null) {
                $enabled = is_string($raw) ? json_decode($raw, true) : $raw;
                if (is_array($enabled)) {
                    return in_array($sourceKey, $enabled, true);
                }
            }
        }
        return true; // به صورت پیش‌فرض فعال است
    }

    /**
     * دریافت سطح دسترسی/نمایش Google Calendar (همه کاربران یا فقط مدیران)
     */
    public function canUserViewGoogleCalendar(User $user): bool
    {
        $visibility = 'all';
        if (class_exists(\Modules\Settings\Entities\Setting::class) && Schema::hasTable('settings')) {
            $val = \Modules\Settings\Entities\Setting::where('key', 'google_calendar_visibility')->value('value');
            if (!empty($val)) {
                $visibility = $val;
            }
        }

        if ($visibility === 'all') {
            return true;
        }

        // حالت admin_only
        if (method_exists($user, 'hasRole') && $user->hasRole('super-admin')) {
            return true;
        }
        if (method_exists($user, 'can') && ($user->can('settings.manage') || $user->can('admin.view'))) {
            return true;
        }

        return false;
    }

    /**
     * دریافت کلیه رویدادهای یک روز خاص برای کاربر
     */
    public function getEventsForDate(Carbon $date, User $user, ?array $sourceFilter = null): Collection
    {
        $startOfDay = $date->copy()->startOfDay();
        $endOfDay   = $date->copy()->endOfDay();

        return $this->getEventsForRange($startOfDay, $endOfDay, $user, $sourceFilter);
    }

    /**
     * دریافت رویدادهای یک بازه زمانی مشخص برای کاربر
     */
    public function getEventsForRange(Carbon $from, Carbon $to, User $user, ?array $sourceFilter = null): Collection
    {
        $events = collect();

        $shouldInclude = function (string $key) use ($sourceFilter): bool {
            if (!$this->isSourceEnabled($key)) {
                return false;
            }
            if ($sourceFilter === null) {
                return true;
            }
            return in_array($key, $sourceFilter, true);
        };

        // 1. ماژول نوبت‌دهی (Booking)
        if ($shouldInclude('booking')) {
            $events = $events->concat($this->getBookingEvents($from, $to, $user));
        }

        // 2. ماژول وظایف (Tasks)
        if ($shouldInclude('tasks')) {
            $events = $events->concat($this->getTaskEvents($from, $to, $user));
        }

        // 3. ماژول یادآوری‌ها (Reminders)
        if ($shouldInclude('reminders')) {
            $events = $events->concat($this->getReminderEvents($from, $to, $user));
        }

        // 4. مناسبت‌ها و تعطیلات شمسی (Jalali Holidays)
        if ($shouldInclude('jalali_holidays')) {
            $events = $events->concat($this->getJalaliHolidayEvents($from, $to, $user));
        }

        // 5. گوگل کلندر (Google Calendar)
        if ($shouldInclude('google_calendar')) {
            if ($this->canUserViewGoogleCalendar($user)) {
                $events = $events->concat($this->getGoogleCalendarEvents($from, $to, $user));
            }
        }

        // 6. رویدادهای مستقل تقویم (Calendar Events)
        if ($shouldInclude('custom_events')) {
            $events = $events->concat($this->getCustomCalendarEvents($from, $to, $user));
        }

        // مرتب‌سازی رویدادها بر اساس زمان شروع
        return $events->sortBy('datetime')->values();
    }

    /**
     * لیست منابع فعال رویداد برای فیلتر در UI
     */
    public function getAvailableSources(): array
    {
        $sources = [];

        if ($this->isSourceEnabled('booking') && $this->isModuleAvailable('Booking', \Modules\Booking\Entities\Appointment::class, 'appointments')) {
            $sources[] = [
                'key'   => 'booking',
                'label' => 'نوبت‌ها',
                'color' => 'blue',
            ];
        }

        if ($this->isSourceEnabled('tasks') && $this->isModuleAvailable('Tasks', \Modules\Tasks\Entities\Task::class, 'tasks')) {
            $sources[] = [
                'key'   => 'tasks',
                'label' => 'وظایف',
                'color' => 'amber',
            ];
        }

        if ($this->isSourceEnabled('reminders') && $this->isModuleAvailable('Reminders', \Modules\Reminders\Entities\Reminder::class, 'reminders')) {
            $sources[] = [
                'key'   => 'reminders',
                'label' => 'یادآوری‌ها',
                'color' => 'purple',
            ];
        }

        if ($this->isSourceEnabled('jalali_holidays') && Schema::hasTable('holiday_events')) {
            $sources[] = [
                'key'   => 'jalali_holidays',
                'label' => 'مناسبت‌ها & تعطیلات',
                'color' => 'rose',
            ];
        }

        if ($this->isSourceEnabled('google_calendar')) {
            $hasActiveToken = Schema::hasTable('google_calendar_tokens') && GoogleCalendarToken::where('is_active', true)->exists();
            $hasImported    = Schema::hasTable('google_calendar_imported_events') && \App\Models\GoogleCalendarImportedEvent::exists();

            if ($hasActiveToken || $hasImported) {
                $sources[] = [
                    'key'   => 'google_calendar',
                    'label' => 'گوگل کلندر',
                    'color' => 'teal',
                ];
            }
        }

        // منبع رویدادهای مستقل تقویم
        if ($this->isSourceEnabled('custom_events') && Schema::hasTable('calendar_events')) {
            $sources[] = [
                'key'   => 'custom_events',
                'label' => 'رویدادهای تقویم',
                'color' => 'indigo',
            ];
        }

        return $sources;
    }

    /**
     * دریافت رویدادها از حساب Google Calendar (همزمان آنلاین API + ایمپورت دستی فایل iCal/ICS)
     */
    protected function getGoogleCalendarEvents(Carbon $from, Carbon $to, User $user): Collection
    {
        $events = collect();

        // 1. رویدادهای آنلاین همگام‌شده با API گوگل
        if (Schema::hasTable('google_calendar_tokens')) {
            try {
                $token = GoogleCalendarToken::where('is_active', true)->latest()->first();
                if ($token) {
                    $googleService = app(GoogleCalendarService::class);
                    $rawEvents = $googleService->getEvents($token, $from, $to);

                    $apiEvents = $rawEvents->map(function ($ev) {
                        $startDt    = $ev['start'] ?? null;
                        $endDt      = $ev['end'] ?? null;
                        $jalaliDate = $startDt ? Jalalian::fromCarbon($startDt) : null;

                        $isAllDay = !empty($ev['is_all_day']);
                        if ($startDt && $endDt && $startDt->format('H:i:s') === '00:00:00' && ($endDt->format('H:i:s') === '00:00:00' || $endDt->diffInHours($startDt) >= 24)) {
                            $isAllDay = true;
                        }

                        $startMinute = ($startDt && !$isAllDay) ? ($startDt->hour * 60 + $startDt->minute) : 0;
                        $endMinute   = ($endDt && !$isAllDay) ? ($endDt->hour * 60 + $endDt->minute) : ($startMinute + 60);
                        if ($endMinute <= $startMinute) {
                            $endMinute = $startMinute + 60;
                        }
                        $duration = $isAllDay ? 1440 : max(15, $endMinute - $startMinute);

                        $startTimeStr = ($startDt && !$isAllDay) ? $startDt->format('H:i') : '';
                        $endTimeStr   = ($endDt && !$isAllDay) ? $endDt->format('H:i') : '';
                        $timeStr      = $isAllDay ? 'تمام روز' : ($startTimeStr . ($endTimeStr ? ' - ' . $endTimeStr : ''));

                        return [
                            'id'               => 'gcal_api_' . ($ev['id'] ?? uniqid()),
                            'raw_id'           => $ev['id'] ?? '',
                            'title'            => '📅 ' . ($ev['summary'] ?? 'رویداد گوگل'),
                            'description'      => trim(($ev['description'] ?? '') . "\n" . ($ev['location'] ?? '')),
                            'datetime'         => $startDt ? $startDt->toIso8601String() : null,
                            'time'             => $timeStr,
                            'start_time'       => $startTimeStr,
                            'end_time'         => $endTimeStr,
                            'start_minute'     => $startMinute,
                            'end_minute'       => $endMinute,
                            'duration_minutes' => $duration,
                            'is_all_day'       => $isAllDay,
                            'date_fa'          => $jalaliDate ? $jalaliDate->format('Y/m/d') : '',
                            'date_en'          => $startDt ? $startDt->format('Y-m-d') : '',
                            'day'              => $jalaliDate ? $jalaliDate->getDay() : null,
                            'month'            => $jalaliDate ? $jalaliDate->getMonth() : null,
                            'year'             => $jalaliDate ? $jalaliDate->getYear() : null,
                            'source'           => 'google_calendar',
                            'source_label'     => 'گوگل کلندر (API)',
                            'color'            => 'teal',
                            'is_holiday'       => false,
                            'url'              => $ev['html_link'] ?? '#',
                        ];
                    });
                    $events = $events->concat($apiEvents);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('CalendarEventService Google Calendar API fetch error: ' . $e->getMessage());
            }
        }

        // 2. رویدادهای ایمپورت شده از فایل iCal / ICS
        if (Schema::hasTable('google_calendar_imported_events')) {
            try {
                $importedRecords = \App\Models\GoogleCalendarImportedEvent::whereBetween('start_at', [$from, $to])->get();

                $importedEvents = $importedRecords->map(function ($rec) {
                    $startDt    = $rec->start_at;
                    $endDt      = $rec->end_at;
                    $jalaliDate = $startDt ? Jalalian::fromCarbon($startDt) : null;
                    $isAllDay   = (bool)$rec->is_all_day;

                    $startMinute = ($startDt && !$isAllDay) ? ($startDt->hour * 60 + $startDt->minute) : 0;
                    $endMinute   = ($endDt && !$isAllDay) ? ($endDt->hour * 60 + $endDt->minute) : ($startMinute + 60);
                    if ($endMinute <= $startMinute) {
                        $endMinute = $startMinute + 60;
                    }
                    $duration = $isAllDay ? 1440 : max(15, $endMinute - $startMinute);

                    $startTimeStr = ($startDt && !$isAllDay) ? $startDt->format('H:i') : '';
                    $endTimeStr   = ($endDt && !$isAllDay) ? $endDt->format('H:i') : '';
                    $timeStr      = $isAllDay ? 'تمام روز' : ($startTimeStr . ($endTimeStr ? ' - ' . $endTimeStr : ''));

                    return [
                        'id'               => 'gcal_imp_' . $rec->id,
                        'raw_id'           => $rec->id,
                        'title'            => '📅 ' . ($rec->summary ?? 'رویداد گوگل'),
                        'description'      => trim(($rec->description ?? '') . ($rec->location ? "\nمکان: " . $rec->location : '')),
                        'datetime'         => $startDt ? $startDt->toIso8601String() : null,
                        'time'             => $timeStr,
                        'start_time'       => $startTimeStr,
                        'end_time'         => $endTimeStr,
                        'start_minute'     => $startMinute,
                        'end_minute'       => $endMinute,
                        'duration_minutes' => $duration,
                        'is_all_day'       => $isAllDay,
                        'date_fa'          => $jalaliDate ? $jalaliDate->format('Y/m/d') : '',
                        'date_en'          => $startDt ? $startDt->format('Y-m-d') : '',
                        'day'              => $jalaliDate ? $jalaliDate->getDay() : null,
                        'month'            => $jalaliDate ? $jalaliDate->getMonth() : null,
                        'year'             => $jalaliDate ? $jalaliDate->getYear() : null,
                        'source'           => 'google_calendar',
                        'source_label'     => 'گوگل کلندر (ایمپورت)',
                        'color'            => 'teal',
                        'is_holiday'       => false,
                        'url'              => '#',
                    ];
                });

                $events = $events->concat($importedEvents);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('CalendarEventService Google Calendar imported events fetch error: ' . $e->getMessage());
            }
        }

        return $events;
    }

    /**
     * دریافت مناسبت‌ها و تعطیلات ملی شمسی از دیتابیس محلی
     */
    protected function getJalaliHolidayEvents(Carbon $from, Carbon $to, User $user): Collection
    {
        if (!Schema::hasTable('holiday_events')) {
            return collect();
        }

        try {
            $holidayService = app(JalaliHolidayService::class);

            // اگر دیتابیس خالی است، یک‌بار به‌صورت خودکار همگام‌سازی سال جاری و بعد انجام شود
            if (HolidayEvent::count() === 0) {
                $holidayService->syncCurrentAndNextYears();
            }

            $holidays = $holidayService->getHolidaysForRange($from, $to);

            return $holidays->map(function ($h) {
                $timeStr = $h->is_holiday ? 'تعطیل رسمی' : 'مناسبت';

                return [
                    'id'               => 'holiday_' . $h->id,
                    'raw_id'           => $h->id,
                    'title'            => ($h->is_holiday ? '🔴 ' : '📌 ') . $h->title,
                    'description'      => $h->is_holiday ? "تعطیل رسمی: {$h->title}" : "مناسبت: {$h->title}",
                    'datetime'         => $h->gregorian_date ? $h->gregorian_date->startOfDay()->toIso8601String() : null,
                    'time'             => $timeStr,
                    'start_time'       => '',
                    'end_time'         => '',
                    'start_minute'     => 0,
                    'end_minute'       => 1440,
                    'duration_minutes' => 1440,
                    'is_all_day'       => true,
                    'date_fa'          => str_replace('-', '/', $h->jalali_date),
                    'date_en'          => $h->gregorian_date ? $h->gregorian_date->format('Y-m-d') : '',
                    'day'              => $h->jalali_day,
                    'month'            => $h->jalali_month,
                    'year'             => $h->jalali_year,
                    'source'           => 'jalali_holidays',
                    'source_label'     => $h->is_holiday ? 'تعطیل رسمی' : 'مناسبت',
                    'color'            => $h->is_holiday ? 'rose' : 'emerald',
                    'is_holiday'       => (bool)$h->is_holiday,
                    'url'              => '#',
                ];
            });
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('CalendarEventService holiday fetch error: ' . $e->getMessage());
            return collect();
        }
    }

    /**
     * دریافت نوبت‌های رزرو شده
     */
    protected function getBookingEvents(Carbon $from, Carbon $to, User $user): Collection
    {
        if (!$this->isModuleAvailable('Booking', \Modules\Booking\Entities\Appointment::class, 'appointments')) {
            return collect();
        }

        try {
            $query = \Modules\Booking\Entities\Appointment::query()
                ->with(['service', 'client', 'provider']);

            // بررسی دسترسی کاربر به مشاهده همه نوبت‌ها
            $canViewAll = false;
            if (method_exists($user, 'hasRole') && $user->hasRole('super-admin')) {
                $canViewAll = true;
            } elseif (method_exists($user, 'can')) {
                if ($user->can('booking.appointments.view.all') || $user->can('booking.appointments.manage') || $user->can('booking.manage')) {
                    $canViewAll = true;
                }
            }

            if (!$canViewAll) {
                $query->where(function ($q) use ($user) {
                    $q->where('provider_user_id', $user->id)
                      ->orWhere('created_by_user_id', $user->id);
                });
            }

            // فیلتر بر اساس بازه زمانی UTC
            $fromUtc = $from->copy()->setTimezone('UTC');
            $toUtc   = $to->copy()->setTimezone('UTC');

            $appointments = $query->whereBetween('start_at_utc', [$fromUtc, $toUtc])
                ->whereNotIn('status', [\Modules\Booking\Entities\Appointment::STATUS_CANCELED_BY_CLIENT, \Modules\Booking\Entities\Appointment::STATUS_CANCELED_BY_ADMIN])
                ->get();

            return $appointments->map(function ($app) {
                $appTimezone = config('app.timezone', 'Asia/Tehran');
                $startLocal  = $app->start_at_utc ? $app->start_at_utc->copy()->setTimezone($appTimezone) : null;
                $endLocal    = $app->end_at_utc ? $app->end_at_utc->copy()->setTimezone($appTimezone) : null;
                if ($startLocal && !$endLocal) {
                    $endLocal = $startLocal->copy()->addHour();
                }

                $jalaliDate  = $startLocal ? Jalalian::fromCarbon($startLocal) : null;

                $clientLabel = config('clients.labels.singular', 'مشتری');

                $client = $app->client;
                $clientName = '';
                if ($client) {
                    $clientName = trim($client->full_name ?? '');
                    if (empty($clientName)) {
                        $clientName = trim($client->name ?? '');
                    }
                    if (empty($clientName)) {
                        $clientName = trim(($client->first_name ?? '') . ' ' . ($client->last_name ?? ''));
                    }
                    if (empty($clientName)) {
                        $clientName = trim($client->username ?? '');
                    }
                    if (empty($clientName)) {
                        $clientName = trim($client->phone ?? '');
                    }
                }

                if (empty($clientName)) {
                    $clientName = $clientLabel . ' نامشخص';
                }

                $serviceName  = $app->service->name ?? 'نوبت';
                $serviceColor = $app->service->color ?? null;
                $providerName = $app->provider->name ?? '-';

                $clientPhone = '';
                if ($client) {
                    $clientPhone = trim($client->phone ?? $client->mobile ?? '');
                }

                $startMinute = $startLocal ? ($startLocal->hour * 60 + $startLocal->minute) : 0;
                $endMinute   = $endLocal ? ($endLocal->hour * 60 + $endLocal->minute) : ($startMinute + 60);
                if ($endMinute <= $startMinute) {
                    $endMinute = $startMinute + 60;
                }
                $duration = max(15, $endMinute - $startMinute);

                $startTimeStr = $startLocal ? $startLocal->format('H:i') : '';
                $endTimeStr   = $endLocal ? $endLocal->format('H:i') : '';
                $timeStr      = $startTimeStr . ($endTimeStr ? ' - ' . $endTimeStr : '');

                return [
                    'id'               => 'booking_' . $app->id,
                    'raw_id'           => $app->id,
                    'title'            => "{$clientName} - {$serviceName}",
                    'service_name'     => $serviceName,
                    'service_color'    => $serviceColor,
                    'client_name'      => $clientName,
                    'client_phone'     => $clientPhone,
                    'provider_name'    => $providerName,
                    'notes'            => filled($app->notes) ? trim((string) $app->notes) : null,
                    'description'      => "{$clientLabel}: {$clientName}" . ($clientPhone ? " ({$clientPhone})" : '') . " | ارائه دهنده: {$providerName}",
                    'datetime'         => $startLocal ? $startLocal->toIso8601String() : null,
                    'time'             => $timeStr,
                    'start_time'       => $startTimeStr,
                    'end_time'         => $endTimeStr,
                    'start_minute'     => $startMinute,
                    'end_minute'       => $endMinute,
                    'duration_minutes' => $duration,
                    'is_all_day'       => false,
                    'date_fa'          => $jalaliDate ? $jalaliDate->format('Y/m/d') : '',
                    'date_en'          => $startLocal ? $startLocal->format('Y-m-d') : '',
                    'day'              => $jalaliDate ? $jalaliDate->getDay() : null,
                    'month'            => $jalaliDate ? $jalaliDate->getMonth() : null,
                    'year'             => $jalaliDate ? $jalaliDate->getYear() : null,
                    'source'           => 'booking',
                    'source_label'     => 'نوبت‌دهی',
                    'color'            => $serviceColor ?: 'blue',
                    'status'           => $app->status,
                    'url'              => route('home'),
                ];
            });
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('CalendarEventService booking fetch error: ' . $e->getMessage());
            return collect();
        }
    }

    /**
     * دریافت وظایف کاربری
     */
    protected function getTaskEvents(Carbon $from, Carbon $to, User $user): Collection
    {
        if (!$this->isModuleAvailable('Tasks', \Modules\Tasks\Entities\Task::class, 'tasks')) {
            return collect();
        }

        try {
            $query = \Modules\Tasks\Entities\Task::query()
                ->whereNotNull('due_at');

            $canViewAll = false;
            if (method_exists($user, 'hasRole') && $user->hasRole('super-admin')) {
                $canViewAll = true;
            } elseif (method_exists($user, 'can')) {
                if ($user->can('tasks.view.all') || $user->can('tasks.manage')) {
                    $canViewAll = true;
                }
            }

            if (!$canViewAll) {
                $query->where(function ($q) use ($user) {
                    $q->where('assignee_id', $user->id)
                      ->orWhere('creator_id', $user->id);
                });
            }

            $tasks = $query->whereBetween('due_at', [$from, $to])
                ->where('status', '!=', \Modules\Tasks\Entities\Task::STATUS_CANCELED)
                ->get();

            return $tasks->map(function ($task) {
                $due        = $task->due_at;
                $jalaliDate = $due ? Jalalian::fromCarbon($due) : null;

                $isAllDay = false;
                $startMinute = $due ? ($due->hour * 60 + $due->minute) : 0;
                if ($due && $due->format('H:i:s') === '00:00:00') {
                    $isAllDay = true;
                    $duration = 1440;
                    $timeStr = 'تمام روز';
                    $startTimeStr = '';
                    $endTimeStr = '';
                    $endMinute = 1440;
                } else {
                    $duration = 60;
                    $endMinute = min(1440, $startMinute + 60);
                    $startTimeStr = $due ? $due->format('H:i') : '';
                    $endTimeStr = $due ? $due->copy()->addHour()->format('H:i') : '';
                    $timeStr = $startTimeStr;
                }

                return [
                    'id'               => 'task_' . $task->id,
                    'raw_id'           => $task->id,
                    'title'            => "وظیفه: {$task->title}",
                    'description'      => $task->description ?? '',
                    'datetime'         => $due ? $due->toIso8601String() : null,
                    'time'             => $timeStr,
                    'start_time'       => $startTimeStr,
                    'end_time'         => $endTimeStr,
                    'start_minute'     => $startMinute,
                    'end_minute'       => $endMinute,
                    'duration_minutes' => $duration,
                    'is_all_day'       => $isAllDay,
                    'date_fa'          => $jalaliDate ? $jalaliDate->format('Y/m/d') : '',
                    'date_en'          => $due ? $due->format('Y-m-d') : '',
                    'day'              => $jalaliDate ? $jalaliDate->getDay() : null,
                    'month'            => $jalaliDate ? $jalaliDate->getMonth() : null,
                    'year'             => $jalaliDate ? $jalaliDate->getYear() : null,
                    'source'           => 'tasks',
                    'source_label'     => 'وظایف',
                    'color'            => 'amber',
                    'status'           => $task->status,
                    'url'              => route('home'),
                ];
            });
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('CalendarEventService tasks fetch error: ' . $e->getMessage());
            return collect();
        }
    }

    /**
     * دریافت یادآوری‌ها
     */
    protected function getReminderEvents(Carbon $from, Carbon $to, User $user): Collection
    {
        if (!$this->isModuleAvailable('Reminders', \Modules\Reminders\Entities\Reminder::class, 'reminders')) {
            return collect();
        }

        try {
            $query = \Modules\Reminders\Entities\Reminder::query()
                ->whereNotNull('remind_at')
                ->where('channel', '!=', \Modules\Reminders\Entities\Reminder::CHANNEL_WORKFLOW)
                ->forTasks();

            $canViewAll = false;
            if (method_exists($user, 'hasRole') && $user->hasRole('super-admin')) {
                $canViewAll = true;
            } elseif (method_exists($user, 'can')) {
                if ($user->can('reminders.view.all') || $user->can('reminders.manage')) {
                    $canViewAll = true;
                }
            }

            if (!$canViewAll) {
                $query->where('user_id', $user->id);
            }

            $reminders = $query->whereBetween('remind_at', [$from, $to])
                ->where('status', '!=', \Modules\Reminders\Entities\Reminder::STATUS_CANCELED)
                ->with(['task', 'user'])
                ->get();

            return $reminders->map(function ($rem) {
                $remindAt   = $rem->remind_at;
                $jalaliDate = $remindAt ? Jalalian::fromCarbon($remindAt) : null;
                $title      = $rem->relatedTitle();

                $startMinute = $remindAt ? ($remindAt->hour * 60 + $remindAt->minute) : 0;
                $duration = 45;
                $endMinute = min(1440, $startMinute + 45);
                $startTimeStr = $remindAt ? $remindAt->format('H:i') : '';
                $endTimeStr = $remindAt ? $remindAt->copy()->addMinutes(45)->format('H:i') : '';

                return [
                    'id'               => 'reminder_' . $rem->id,
                    'raw_id'           => $rem->id,
                    'title'            => "یادآوری: " . \Illuminate\Support\Str::limit($title, 40),
                    'description'      => $rem->message ?: $title,
                    'datetime'         => $remindAt ? $remindAt->toIso8601String() : null,
                    'time'             => $startTimeStr,
                    'start_time'       => $startTimeStr,
                    'end_time'         => $endTimeStr,
                    'start_minute'     => $startMinute,
                    'end_minute'       => $endMinute,
                    'duration_minutes' => $duration,
                    'is_all_day'       => false,
                    'date_fa'          => $jalaliDate ? $jalaliDate->format('Y/m/d') : '',
                    'date_en'          => $remindAt ? $remindAt->format('Y-m-d') : '',
                    'day'              => $jalaliDate ? $jalaliDate->getDay() : null,
                    'month'            => $jalaliDate ? $jalaliDate->getMonth() : null,
                    'year'             => $jalaliDate ? $jalaliDate->getYear() : null,
                    'source'           => 'reminders',
                    'source_label'     => 'یادآوری‌ها',
                    'color'            => 'purple',
                    'status'           => $rem->status,
                    'url'              => $rem->relatedUrl() ?: (\Illuminate\Support\Facades\Route::has('user.reminders.index') ? route('user.reminders.index') : route('home')),
                ];
            });
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('CalendarEventService reminders fetch error: ' . $e->getMessage());
            return collect();
        }
    }

    /**
     * بررسی فعال بودن قابلیت ثبت مستقیم رویداد از تقویم در تنظیمات سیستم
     */
    public function isEventCreationAllowed(): bool
    {
        if (class_exists(\Modules\Settings\Entities\Setting::class) && Schema::hasTable('settings')) {
            $val = \Modules\Settings\Entities\Setting::where('key', 'widget_calendar_allow_event_creation')->value('value');
            if ($val !== null) {
                return (bool)(int)$val;
            }
        }
        return true; // به صورت پیش‌فرض فعال است
    }

    /**
     * دریافت رویدادهای مستقل ثبت‌شده از طریق تقویم (شامل رویدادهای عادی و تکرارشونده)
     */
    public function getCustomCalendarEvents(Carbon $from, Carbon $to, User $user): Collection
    {
        if (!Schema::hasTable('calendar_events')) {
            return collect();
        }

        try {
            $events = collect();

            // ۱. دریافت رویدادهای عادی (بدون تکرار)
            $regularEvents = \App\Models\CalendarEvent::query()
                ->with('creator')
                ->where(function ($q) use ($user) {
                    $q->where('is_public', true)
                      ->orWhere('user_id', $user->id)
                      ->orWhere('created_by', $user->id);
                })
                ->where('status', 'active')
                ->whereNull('recurrence_type')
                ->where('start_time', '<=', $to)
                ->where(function ($q) use ($from) {
                    $q->where('end_time', '>=', $from)
                      ->orWhereNull('end_time')
                      ->orWhere('start_time', '>=', $from);
                })
                ->orderBy('start_time')
                ->get();

            foreach ($regularEvents as $ev) {
                $events->push($this->formatCustomEvent($ev, $user));
            }

            // ۲. دریافت رویدادهای تکرارشونده و بازکردن الگو (Expansion)
            $recurringParents = \App\Models\CalendarEvent::query()
                ->with(['creator', 'exceptions'])
                ->where(function ($q) use ($user) {
                    $q->where('is_public', true)
                      ->orWhere('user_id', $user->id)
                      ->orWhere('created_by', $user->id);
                })
                ->where('status', 'active')
                ->whereNotNull('recurrence_type')
                ->where('start_time', '<=', $to)
                ->where(function ($q) use ($from) {
                    $q->whereNull('repeat_until')
                      ->orWhere('repeat_until', '>=', $from->toDateString());
                })
                ->get();

            foreach ($recurringParents as $parent) {
                $expanded = $this->expandRecurringEvent($parent, $from, $to, $user);
                $events = $events->concat($expanded);
            }

            return $events->sortBy('datetime')->values();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('CalendarEventService custom_events fetch error: ' . $e->getMessage());
            return collect();
        }
    }

    /**
     * قالب‌بندی رویداد عادی تقویم
     */
    protected function formatCustomEvent(\App\Models\CalendarEvent $ev, User $user): array
    {
        $startDt    = $ev->start_time;
        $endDt      = $ev->end_time;
        $jalaliDate = $startDt ? Jalalian::fromCarbon($startDt) : null;
        $isAllDay   = (bool)$ev->is_all_day;
        $isPublic   = $ev->is_public !== null ? (bool)$ev->is_public : true;

        $startMinute = ($startDt && !$isAllDay) ? ($startDt->hour * 60 + $startDt->minute) : 0;
        $endMinute   = ($endDt && !$isAllDay) ? ($endDt->hour * 60 + $endDt->minute) : ($startMinute + 60);
        if ($endMinute <= $startMinute) {
            $endMinute = $startMinute + 60;
        }
        $duration = $isAllDay ? 1440 : max(15, $endMinute - $startMinute);

        $startTimeStr = ($startDt && !$isAllDay) ? $startDt->format('H:i') : '';
        $endTimeStr   = ($endDt && !$isAllDay) ? $endDt->format('H:i') : '';
        $timeStr      = $isAllDay ? 'تمام روز' : ($startTimeStr . ($endTimeStr ? ' - ' . $endTimeStr : ''));

        $canEdit = ($ev->created_by === $user->id || $ev->user_id === $user->id || (method_exists($user, 'hasRole') && $user->hasRole('super-admin')));

        return [
            'id'               => 'custom_ev_' . $ev->id,
            'raw_id'           => $ev->id,
            'title'            => $ev->title,
            'description'      => $ev->description ?? '',
            'location'         => $ev->location ?? '',
            'color'            => $ev->color ?: '#4f46e5',
            'service_color'    => $ev->color ?: '#4f46e5',
            'datetime'         => $startDt ? $startDt->toIso8601String() : null,
            'time'             => $timeStr,
            'start_time'       => $startTimeStr,
            'end_time'         => $endTimeStr,
            'start_minute'     => $startMinute,
            'end_minute'       => $endMinute,
            'duration_minutes' => $duration,
            'is_all_day'       => $isAllDay,
            'is_public'        => $isPublic,
            'is_recurring'     => false,
            'recurrence_type'  => null,
            'sms_config'       => $ev->sms_config ?? null,
            'creator_name'     => $ev->creator?->name ?? '',
            'date_fa'          => $jalaliDate ? $jalaliDate->format('Y/m/d') : '',
            'date_en'          => $startDt ? $startDt->format('Y-m-d') : '',
            'day'              => $jalaliDate ? $jalaliDate->getDay() : null,
            'month'            => $jalaliDate ? $jalaliDate->getMonth() : null,
            'year'             => $jalaliDate ? $jalaliDate->getYear() : null,
            'source'           => 'custom_events',
            'source_label'     => 'رویداد تقویم',
            'can_edit'         => $canEdit,
            'can_delete'       => $canEdit,
        ];
    }

    /**
     * بازکردن و گسترش نمونه‌های یک رویداد تکرارشونده در بازه زمانی درخواستی (قابل استفاده در سرویس‌های پس‌زمینه)
     */
    public function expandOccurrencesInRange(\App\Models\CalendarEvent $parent, Carbon $from, Carbon $to, ?User $user = null): Collection
    {
        return $this->expandRecurringEvent($parent, $from, $to, $user);
    }

    /**
     * بازکردن و گسترش نمونه‌های یک رویداد تکرارشونده در بازه زمانی درخواستی
     */
    protected function expandRecurringEvent(\App\Models\CalendarEvent $parent, Carbon $from, Carbon $to, ?User $user): Collection
    {
        $occurrences = collect();
        $exceptions = $parent->exceptions ? $parent->exceptions->keyBy(fn($item) => Carbon::parse($item->exception_date)->toDateString()) : collect();

        $type     = $parent->recurrence_type;
        $interval = max(1, (int)($parent->recurrence_interval ?: 1));
        $days     = is_array($parent->recurrence_days) ? array_map('intval', $parent->recurrence_days) : [];
        $until    = $parent->repeat_until ? Carbon::parse($parent->repeat_until)->endOfDay() : null;
        $maxCount = $parent->repeat_count ? (int)$parent->repeat_count : null;

        // سقف یک ساله برای رویدادهای بی‌نهایت طبق درخواست کاربر
        $maxCapDate = Carbon::today()->addYear()->endOfDay();
        $effectiveUntil = ($until === null || $until->gt($maxCapDate)) ? $maxCapDate : $until;

        // استخراج و فریز کردن ساعت، دقیقه، ثانیه و طول مدت رویداد (جلوگیری از هرگونه تغییر ناخواسته Carbon)
        $baseStart = $parent->start_time ? $parent->start_time->copy() : Carbon::today();
        $baseEnd   = $parent->end_time ? $parent->end_time->copy() : null;
        $durationMinutes = ($baseEnd && $baseStart) ? max(15, $baseEnd->diffInMinutes($baseStart)) : 60;

        $startHour   = (int)$baseStart->hour;
        $startMinute = (int)$baseStart->minute;
        $startSecond = (int)$baseStart->second;
        $baseStartDay = $baseStart->copy()->startOfDay(); // کپی مستقل روز شروع بدون دستکاری شیء اصلی

        $canEdit = $user ? ($parent->created_by === $user->id || $parent->user_id === $user->id || (method_exists($user, 'hasRole') && $user->hasRole('super-admin'))) : false;

        // اگر نوع هفتگی است و روزی انتخاب نشده، روزِ شروع والد به عنوان روز تکرار انتخاب می‌شود
        if ($type === 'weekly' && empty($days)) {
            // شنبه=0 ... جمعه=6
            $jalaliDow = ($baseStart->dayOfWeek + 1) % 7;
            $days = [$jalaliDow];
        }

        $cursor = $baseStartDay->copy();
        $generatedCount = 0;
        $maxIterations = 1500; // جلوگیری از هرگونه حلقه بی‌نهایت

        while ($cursor->lte($to) && $cursor->lte($effectiveUntil) && $maxIterations-- > 0) {
            if ($type === 'daily') {
                $currentDate = $cursor->copy()->setTime($startHour, $startMinute, $startSecond);
                if ($currentDate->gt($effectiveUntil)) {
                    break;
                }

                $generatedCount++;
                if ($maxCount !== null && $generatedCount > $maxCount) {
                    break;
                }

                $cDateStr = $currentDate->toDateString();
                if ($currentDate->gte($from) && $currentDate->lte($to)) {
                    $item = $this->buildOccurrenceItem($parent, $currentDate, $durationMinutes, $exceptions->get($cDateStr), $canEdit);
                    if ($item !== null) {
                        $occurrences->push($item);
                    }
                }
                $cursor->addDays($interval);
            } elseif ($type === 'weekly') {
                // بررسی روزهای هفته در بازه هفتگی جاری (شروع هفته تقویم جلالی از شنبه)
                $diffFromSat = ($cursor->dayOfWeek + 1) % 7;
                $startOfWeek = $cursor->copy()->subDays($diffFromSat)->startOfDay();

                for ($d = 0; $d < 7; $d++) {
                    $dayCandidate = $startOfWeek->copy()->addDays($d)->setTime($startHour, $startMinute, $startSecond);

                    // قبل از تاریخ اصلی رویداد نباشد
                    if ($dayCandidate->lt($baseStartDay)) {
                        continue;
                    }

                    $currentDow = ($dayCandidate->dayOfWeek + 1) % 7;
                    if (in_array($currentDow, $days, true)) {
                        if ($dayCandidate->gt($effectiveUntil)) {
                            break 2;
                        }

                        $generatedCount++;
                        if ($maxCount !== null && $generatedCount > $maxCount) {
                            break 2;
                        }

                        $cDateStr = $dayCandidate->toDateString();
                        if ($dayCandidate->gte($from) && $dayCandidate->lte($to)) {
                            $item = $this->buildOccurrenceItem($parent, $dayCandidate, $durationMinutes, $exceptions->get($cDateStr), $canEdit);
                            if ($item !== null) {
                                $occurrences->push($item);
                            }
                        }
                    }
                }

                $cursor = $startOfWeek->copy()->addWeeks($interval)->setTime($startHour, $startMinute, $startSecond);
            } elseif ($type === 'monthly') {
                // تکرار ماهانه منطبق بر تقویم جلالی (مثلاً ۱۵ام هر ماه شمسی)
                $jBase = Jalalian::fromCarbon($baseStart);
                $baseJDay = $jBase->getDay();
                $baseJMonth = $jBase->getMonth();
                $baseJYear = $jBase->getYear();

                $totalMonths = ($baseJYear * 12 + $baseJMonth - 1) + ($generatedCount * $interval);
                $targetYear = intdiv($totalMonths, 12);
                $targetMonth = ($totalMonths % 12) + 1;
                $isLeap = (new Jalalian($targetYear, 1, 1))->isLeapYear();
                $daysInMonth = ($targetMonth <= 6) ? 31 : (($targetMonth <= 11) ? 30 : ($isLeap ? 30 : 29));
                $targetDay = min($baseJDay, $daysInMonth);

                $jCandidate = new Jalalian($targetYear, $targetMonth, $targetDay, $startHour, $startMinute, $startSecond);
                $candidate = $jCandidate->toCarbon();

                if ($candidate->gt($effectiveUntil)) {
                    break;
                }

                $generatedCount++;
                if ($maxCount !== null && $generatedCount > $maxCount) {
                    break;
                }

                $cDateStr = $candidate->toDateString();
                if ($candidate->gte($from) && $candidate->lte($to)) {
                    $item = $this->buildOccurrenceItem($parent, $candidate, $durationMinutes, $exceptions->get($cDateStr), $canEdit);
                    if ($item !== null) {
                        $occurrences->push($item);
                    }
                }

                $cursor = $candidate->copy()->addDay();
            } elseif ($type === 'yearly') {
                // تکرار سالانه منطبق بر تقویم جلالی (همان روز و ماه شمسی در سال‌های بعد)
                $jBase = Jalalian::fromCarbon($baseStart);
                $baseJDay = $jBase->getDay();
                $baseJMonth = $jBase->getMonth();
                $baseJYear = $jBase->getYear();

                $targetYear = $baseJYear + ($generatedCount * $interval);
                $isLeap = (new Jalalian($targetYear, 1, 1))->isLeapYear();
                $daysInMonth = ($baseJMonth <= 6) ? 31 : (($baseJMonth <= 11) ? 30 : ($isLeap ? 30 : 29));
                $targetDay = min($baseJDay, $daysInMonth);

                $jCandidate = new Jalalian($targetYear, $baseJMonth, $targetDay, $startHour, $startMinute, $startSecond);
                $candidate = $jCandidate->toCarbon();

                if ($candidate->gt($effectiveUntil)) {
                    break;
                }

                $generatedCount++;
                if ($maxCount !== null && $generatedCount > $maxCount) {
                    break;
                }

                $cDateStr = $candidate->toDateString();
                if ($candidate->gte($from) && $candidate->lte($to)) {
                    $item = $this->buildOccurrenceItem($parent, $candidate, $durationMinutes, $exceptions->get($cDateStr), $canEdit);
                    if ($item !== null) {
                        $occurrences->push($item);
                    }
                }

                $cursor = $candidate->copy()->addDay();
            } else {
                break;
            }
        }

        return $occurrences;
    }

    /**
     * ساخت ساختار استاندارد کارت برای یک نمونه تکرارشونده (با اعمال استثناها)
     */
    protected function buildOccurrenceItem(\App\Models\CalendarEvent $parent, Carbon $occurrenceStart, int $durationMinutes, ?\App\Models\CalendarEventException $exception, bool $canEdit): ?array
    {
        // اگر استثنا از نوع skip (حذف این نمونه) باشد
        if ($exception && $exception->action === 'skip') {
            return null;
        }

        $isModified = ($exception && $exception->action === 'modified');

        $title       = $isModified && $exception->title !== null ? $exception->title : $parent->title;
        $description = $isModified && $exception->description !== null ? $exception->description : ($parent->description ?? '');
        $location    = $isModified && $exception->location !== null ? $exception->location : ($parent->location ?? '');
        $color       = $isModified && $exception->color !== null ? $exception->color : ($parent->color ?: '#4f46e5');
        $isAllDay    = $isModified && $exception->is_all_day !== null ? (bool)$exception->is_all_day : (bool)$parent->is_all_day;
        $smsConfig   = ($isModified && $exception->sms_config !== null) ? $exception->sms_config : ($parent->sms_config ?? null);

        $startDt = $occurrenceStart->copy();
        if ($isModified && $exception->start_time) {
            $startDt->setTime($exception->start_time->hour, $exception->start_time->minute, $exception->start_time->second);
        }

        $endDt = $startDt->copy()->addMinutes($durationMinutes);
        if ($isModified && $exception->end_time) {
            $endDt = $startDt->copy()->setTime($exception->end_time->hour, $exception->end_time->minute, $exception->end_time->second);
            if ($endDt->lte($startDt)) {
                $endDt = $startDt->copy()->addMinutes(60);
            }
        }

        $jalaliDate = Jalalian::fromCarbon($startDt);

        $startMinute = (!$isAllDay) ? ($startDt->hour * 60 + $startDt->minute) : 0;
        $endMinute   = (!$isAllDay) ? ($endDt->hour * 60 + $endDt->minute) : ($startMinute + 60);
        if ($endMinute <= $startMinute) {
            $endMinute = $startMinute + 60;
        }
        $duration = $isAllDay ? 1440 : max(15, $endMinute - $startMinute);

        $startTimeStr = (!$isAllDay) ? $startDt->format('H:i') : '';
        $endTimeStr   = (!$isAllDay) ? $endDt->format('H:i') : '';
        $timeStr      = $isAllDay ? 'تمام روز' : ($startTimeStr . ($endTimeStr ? ' - ' . $endTimeStr : ''));

        $dateKey = $occurrenceStart->toDateString();

        return [
            'id'                   => 'custom_ev_' . $parent->id . '_' . $dateKey,
            'raw_id'               => $parent->id,
            'occurrence_date'      => $dateKey,
            'is_recurring'         => true,
            'recurrence_type'      => $parent->recurrence_type,
            'recurrence_interval'  => $parent->recurrence_interval,
            'recurrence_days'      => $parent->recurrence_days,
            'repeat_until'         => $parent->repeat_until ? $parent->repeat_until->format('Y-m-d') : null,
            'repeat_until_fa'      => $parent->repeat_until ? Jalalian::fromCarbon($parent->repeat_until)->format('Y/m/d') : '',
            'repeat_count'         => $parent->repeat_count,
            'series_start_date_en' => $parent->start_time ? $parent->start_time->format('Y-m-d') : '',
            'series_start_date_fa' => $parent->start_time ? Jalalian::fromCarbon($parent->start_time)->format('Y/m/d') : '',
            'series_start_time'    => (!$parent->is_all_day && $parent->start_time) ? $parent->start_time->format('H:i') : '',
            'series_end_time'      => (!$parent->is_all_day && $parent->end_time) ? $parent->end_time->format('H:i') : '',
            'is_exception'         => $isModified,
            'title'                => $title,
            'description'          => $description,
            'location'             => $location,
            'color'                => $color,
            'service_color'        => $color,
            'datetime'             => $startDt->toIso8601String(),
            'time'                 => $timeStr,
            'start_time'           => $startTimeStr,
            'end_time'             => $endTimeStr,
            'start_minute'         => $startMinute,
            'end_minute'           => $endMinute,
            'duration_minutes'     => $duration,
            'is_all_day'           => $isAllDay,
            'is_public'            => (bool)$parent->is_public,
            'sms_config'           => $smsConfig,
            'creator_name'         => $parent->creator?->name ?? '',
            'date_fa'              => $jalaliDate ? $jalaliDate->format('Y/m/d') : '',
            'date_en'              => $startDt->format('Y-m-d'),
            'day'                  => $jalaliDate ? $jalaliDate->getDay() : null,
            'month'                => $jalaliDate ? $jalaliDate->getMonth() : null,
            'year'                 => $jalaliDate ? $jalaliDate->getYear() : null,
            'source'               => 'custom_events',
            'source_label'         => 'رویداد تکرارشونده',
            'can_edit'             => $canEdit,
            'can_delete'           => $canEdit,
        ];
    }
}
