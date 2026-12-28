<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\CalendarEventService;
use App\Services\CalendarEventSmsService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Morilog\Jalali\Jalalian;

class CalendarController extends Controller
{
    protected CalendarEventService $eventService;
    protected CalendarEventSmsService $eventSmsService;

    public function __construct(CalendarEventService $eventService, CalendarEventSmsService $eventSmsService)
    {
        $this->middleware('auth');
        $this->eventService = $eventService;
        $this->eventSmsService = $eventSmsService;
    }

    /**
     * صفحه تقویم کامل
     */
    public function index()
    {
        $user = auth()->user();
        $sources = $this->eventService->getAvailableSources();
        $todayJalali = Jalalian::now();
        $allowEventCreation = $this->eventService->isEventCreationAllowed();
        $canConfigureEventSms = $allowEventCreation && $this->eventService->isSmsWorkflowAvailable();

        return view('widgets.calendar.full-calendar', compact('sources', 'todayJalali', 'allowEventCreation', 'canConfigureEventSms'));
    }

    /**
     * دریافت گزینه‌های مخاطبان، الگوها و توکن‌های پیامک یا جستجوی زنده کاربران/مشتریان
     */
    public function smsOptions(Request $request): JsonResponse
    {
        $user = auth()->user();

        if ($request->filled('search_type')) {
            $type = (string)$request->query('search_type');
            $q    = (string)$request->query('q', '');

            return response()->json([
                'success' => true,
                'items'   => $this->eventSmsService->searchRecipients($user, $type, $q),
            ]);
        }

        $selectedUserIds   = array_filter(array_map('intval', explode(',', (string)$request->query('selected_user_ids', ''))));
        $selectedClientIds = array_filter(array_map('intval', explode(',', (string)$request->query('selected_client_ids', ''))));

        return response()->json([
            'success' => true,
            'data'    => $this->eventSmsService->getFormOptions($user, $selectedUserIds, $selectedClientIds),
        ]);
    }

    /**
     * استخراج لیست منابع فیلترشده از پارامتر درخواست
     */
    protected function parseSourcesParam(Request $request): ?array
    {
        if (!$request->has('sources')) {
            return null;
        }

        $raw = $request->query('sources');
        if (is_array($raw)) {
            return array_values(array_filter($raw, fn($s) => $s !== '__none__'));
        }

        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '' || $trimmed === '__none__') {
                return [];
            }

            return array_values(array_filter(explode(',', $trimmed), fn($s) => $s !== '__none__'));
        }

        return null;
    }

    /**
     * نرمال‌سازی متن فارسی/عربی جهت جستجوی دقیق‌تر عنوان
     */
    protected function normalizeSearchText(string $text): string
    {
        $normalized = str_replace(
            ['ي', 'ى', 'ئ', 'ك', 'ة', "\u{200C}"],
            ['ی', 'ی', 'ی', 'ک', 'ه', ' '],
            $text
        );
        $normalized = preg_replace('/\s+/u', ' ', trim($normalized)) ?? '';

        return mb_strtolower($normalized, 'UTF-8');
    }

    /**
     * جستجوی زنده AJAX بر اساس عنوان رویدادها با هماهنگی کامل با فیلتر منابع فعال
     */
    public function search(Request $request): JsonResponse
    {
        $user = auth()->user();
        $query = trim((string) $request->query('q', ''));
        $normalizedQuery = $this->normalizeSearchText($query);

        if (mb_strlen($normalizedQuery, 'UTF-8') < 2) {
            return response()->json([
                'success' => true,
                'query'   => $query,
                'total'   => 0,
                'results' => [],
            ]);
        }

        $sources = $this->parseSourcesParam($request);
        if (is_array($sources) && empty($sources)) {
            return response()->json([
                'success' => true,
                'query'   => $query,
                'total'   => 0,
                'results' => [],
            ]);
        }

        // تعیین بازه جستجو: ۶ ماه قبل تا ۶ ماه بعد از تاریخ مرجع کاربر
        $refCarbon = Carbon::now();
        $rawRefDate = $request->query('date');
        if (!empty($rawRefDate)) {
            try {
                $refCarbon = Carbon::parse($rawRefDate);
            } catch (\Throwable $e) {
                $refCarbon = Carbon::now();
            }
        } elseif ($request->filled('jyear') && $request->filled('jmonth')) {
            try {
                $jYear = (int) $request->query('jyear');
                $jMonth = (int) $request->query('jmonth');
                if ($jYear >= 1300 && $jYear <= 1500 && $jMonth >= 1 && $jMonth <= 12) {
                    $refCarbon = (new Jalalian($jYear, $jMonth, 15))->toCarbon();
                }
            } catch (\Throwable $e) {
                $refCarbon = Carbon::now();
            }
        }

        $from = $refCarbon->copy()->subMonths(6)->startOfDay();
        $to   = $refCarbon->copy()->addMonths(6)->endOfDay();

        $allEvents = $this->eventService->getEventsForRange($from, $to, $user, $sources);

        $matched = $allEvents->filter(function ($ev) use ($normalizedQuery) {
            $title = $this->normalizeSearchText((string) ($ev['title'] ?? ''));

            return $title !== '' && mb_stripos($title, $normalizedQuery, 0, 'UTF-8') !== false;
        });

        // مرتب‌سازی هوشمند: ابتدا رویدادهای امروز و آینده (به ترتیب نزدیک‌ترین)، سپس گذشته (جدیدترین)
        $todayStr = Carbon::now()->format('Y-m-d');
        $sorted = $matched->sortBy(function ($ev) use ($todayStr) {
            $dateEn = (string) ($ev['date_en'] ?? '0000-00-00');
            if ($dateEn >= $todayStr) {
                return '0_' . $dateEn . '_' . ($ev['start_time'] ?? '00:00');
            }
            $ts = strtotime($dateEn) ?: 0;

            return '1_' . str_pad((string) (9999999999 - $ts), 10, '0', STR_PAD_LEFT) . '_' . ($ev['start_time'] ?? '00:00');
        })->values();

        $total = $sorted->count();
        $results = $sorted->take(30)->values()->toArray();

        return response()->json([
            'success' => true,
            'query'   => $query,
            'total'   => $total,
            'results' => $results,
        ]);
    }

    /**
     * API رویدادهای بازه زمانی مشخص (برای AJAX تقویم کامل)
     */
    public function events(Request $request): JsonResponse
    {
        $user = auth()->user();
        $sources = $this->parseSourcesParam($request);

        $viewType = $request->query('view', 'month');

        // محاسبات و رویدادهای نمای هفتگی
        if ($viewType === 'week') {
            $rawDate = $request->query('date');
            $refCarbon = Carbon::now();
            if (!empty($rawDate)) {
                try {
                    $refCarbon = Carbon::parse($rawDate);
                } catch (\Throwable $e) {
                    $refCarbon = Carbon::now();
                }
            } elseif ($request->has('jyear') && $request->has('jmonth')) {
                $jYear = (int)$request->query('jyear');
                $jMonth = (int)$request->query('jmonth');
                $jDay = (int)$request->query('jday', 1);
                try {
                    $refCarbon = (new Jalalian($jYear, $jMonth, max(1, min(31, $jDay))))->toCarbon();
                } catch (\Throwable $e) {
                    $refCarbon = Carbon::now();
                }
            }

            // شروع هفته جلالی (شنبه)
            $diffFromSaturday = ($refCarbon->dayOfWeek + 1) % 7;
            $startOfWeekCarbon = $refCarbon->copy()->subDays($diffFromSaturday)->startOfDay();
            $endOfWeekCarbon   = $startOfWeekCarbon->copy()->addDays(6)->endOfDay();

            $startJalali = Jalalian::fromCarbon($startOfWeekCarbon);
            $endJalali   = Jalalian::fromCarbon($endOfWeekCarbon);

            $weekTitle = ($startJalali->getYear() === $endJalali->getYear())
                ? ($startJalali->getMonth() === $endJalali->getMonth() 
                    ? "{$startJalali->getDay()} تا {$endJalali->getDay()} {$startJalali->format('%B')} {$startJalali->getYear()}"
                    : "{$startJalali->getDay()} {$startJalali->format('%B')} تا {$endJalali->getDay()} {$endJalali->format('%B')} {$startJalali->getYear()}")
                : "{$startJalali->format('%d %B %Y')} تا {$endJalali->format('%d %B %Y')}";

            $gFirstMonth = $startOfWeekCarbon->format('M');
            $gLastMonth  = $endOfWeekCarbon->format('M');
            $gYear       = $endOfWeekCarbon->format('Y');
            $gregorianTitle = ($gFirstMonth === $gLastMonth) 
                ? "{$startOfWeekCarbon->format('d')} - {$endOfWeekCarbon->format('d')} {$gFirstMonth} {$gYear}" 
                : "{$startOfWeekCarbon->format('d M')} - {$endOfWeekCarbon->format('d M')} {$gYear}";

            $events = $this->eventService->getEventsForRange($startOfWeekCarbon, $endOfWeekCarbon, $user, $sources);
            $eventsByDate = $events->groupBy('date_en');

            $dayNames = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنج‌شنبه', 'جمعه'];
            $weekDays = [];

            for ($i = 0; $i < 7; $i++) {
                $dayCarbon = $startOfWeekCarbon->copy()->addDays($i);
                $dayJalali = Jalalian::fromCarbon($dayCarbon);
                $dateEnStr = $dayCarbon->format('Y-m-d');
                $dayEvents = $eventsByDate->get($dateEnStr, collect())->values();
                $hasHoliday = $dayEvents->contains(fn($e) => !empty($e['is_holiday']));

                $weekDays[] = [
                    'key'          => 'wday_' . $dateEnStr . '_' . substr(md5(is_array($sources) ? implode(',', $sources) : 'all'), 0, 6),
                    'day_name'     => $dayNames[$i],
                    'day'          => $dayJalali->getDay(),
                    'month'        => $dayJalali->getMonth(),
                    'month_name'   => $dayJalali->format('%B'),
                    'year'         => $dayJalali->getYear(),
                    'date_fa'      => $dayJalali->format('Y/m/d'),
                    'date_en'      => $dateEnStr,
                    'short_en'     => $dayCarbon->format('d M'),
                    'formatted_en' => $dayCarbon->format('d M Y'),
                    'is_today'     => $dayCarbon->isToday(),
                    'is_holiday'   => $hasHoliday,
                    'events'       => $dayEvents->toArray(),
                ];
            }

            return response()->json([
                'success'           => true,
                'view'              => 'week',
                'title'             => $weekTitle,
                'gregorian_range'   => $gregorianTitle,
                'reference_date'    => $refCarbon->format('Y-m-d'),
                'start_date_en'     => $startOfWeekCarbon->format('Y-m-d'),
                'end_date_en'       => $endOfWeekCarbon->format('Y-m-d'),
                'prev_week_date'    => $startOfWeekCarbon->copy()->subWeek()->format('Y-m-d'),
                'next_week_date'    => $startOfWeekCarbon->copy()->addWeek()->format('Y-m-d'),
                'current_week_date' => Carbon::now()->format('Y-m-d'),
                'days'              => $weekDays,
                'events'            => $events->values()->toArray(),
            ]);
        }

        $jYear  = (int) $request->query('jyear', Jalalian::now()->getYear());
        $jMonth = (int) $request->query('jmonth', Jalalian::now()->getMonth());

        // اعتبارسنجی سال و ماه جلالی
        if ($jMonth < 1 || $jMonth > 12 || $jYear < 1300 || $jYear > 1500) {
            $todayJ  = Jalalian::now();
            $jYear  = $todayJ->getYear();
            $jMonth = $todayJ->getMonth();
        }

        // محاسبات روزهای ماه و شروع روز هفته جلالی (0=شنبه ... 6=جمعه)
        $firstDayJalali = new Jalalian($jYear, $jMonth, 1);
        $daysInMonth    = $firstDayJalali->getMonthDays();
        $firstDayCarbon = $firstDayJalali->toCarbon();
        $lastDayCarbon  = (new Jalalian($jYear, $jMonth, $daysInMonth))->toCarbon();
        $startDow       = ($firstDayCarbon->dayOfWeek + 1) % 7;

        $monthTitle = $firstDayJalali->format('%B %Y');

        // عنوان بازه میلادی (مثلاً Jul - Aug 2026)
        $gFirstMonth = $firstDayCarbon->format('M');
        $gLastMonth  = $lastDayCarbon->format('M');
        $gYear       = $lastDayCarbon->format('Y');
        $gregorianTitle = ($gFirstMonth === $gLastMonth) 
            ? "{$gFirstMonth} {$gYear}" 
            : "{$gFirstMonth} - {$gLastMonth} {$gYear}";

        $from = $firstDayCarbon->copy()->startOfDay();
        $to   = $lastDayCarbon->copy()->endOfDay();

        // نقشه معادل کامل تاریخ‌های میلادی برای تمام روزهای ماه
        $daysMap = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $cDate = (new Jalalian($jYear, $jMonth, $d))->toCarbon();
            $daysMap[$d] = [
                'day_fa'       => $d,
                'day_en'       => (int) $cDate->format('d'),
                'month_en'     => $cDate->format('M'),
                'year_en'      => $cDate->format('Y'),
                'date_en'      => $cDate->format('Y-m-d'),
                'short_en'     => $cDate->format('d M'),
                'formatted_en' => $cDate->format('d M Y'),
            ];
        }

        $events = $this->eventService->getEventsForRange($from, $to, $user, $sources);
        $eventsByDay = $events->groupBy('day');

        $todayJalali     = Jalalian::now();
        $isCurrentJYear  = ($todayJalali->getYear() === $jYear);
        $isCurrentJMonth = ($todayJalali->getMonth() === $jMonth);
        $currentJDay     = $todayJalali->getDay();

        $cells = [];
        $srcTag = substr(md5(is_array($sources) ? implode(',', $sources) : 'all'), 0, 6);

        // 1. خانه‌های خالی قبل از روز اول ماه
        for ($i = 0; $i < $startDow; $i++) {
            $cells[] = [
                'key'   => 'empty_' . $jYear . '_' . $jMonth . '_' . $i . '_' . $srcTag,
                'day'   => null,
                'events'=> [],
            ];
        }

        // 2. خانه‌های روزهای ماه
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dayEvents = $eventsByDay->get($d, collect())->values();
            $isToday   = ($isCurrentJYear && $isCurrentJMonth && $d === $currentJDay);
            $hasOfficialHoliday = $dayEvents->contains(fn($e) => !empty($e['is_holiday']));
            $dayInfo   = $daysMap[$d] ?? [];

            $cells[] = [
                'key'          => 'day_' . $jYear . '_' . $jMonth . '_' . $d . '_' . $srcTag,
                'day'          => $d,
                'shortEn'      => $dayInfo['short_en'] ?? '',
                'formattedEn'  => $dayInfo['formatted_en'] ?? '',
                'isToday'      => $isToday,
                'isHoliday'    => $hasOfficialHoliday,
                'events'       => $dayEvents->toArray(),
            ];
        }

        return response()->json([
            'success'         => true,
            'jyear'           => $jYear,
            'jmonth'          => $jMonth,
            'month_title'     => $monthTitle,
            'gregorian_range' => $gregorianTitle,
            'days_in_month'   => $daysInMonth,
            'start_dow'       => $startDow,
            'cells'           => $cells,
            'events'          => $events->values()->toArray(),
        ]);
    }

    /**
     * API داده‌های روز جاری برای ویجت داشبورد
     */
    public function widgetData(Request $request): JsonResponse
    {
        $user = auth()->user();
        $today = Carbon::now();

        $events = $this->eventService->getEventsForDate($today, $user);

        return response()->json([
            'success' => true,
            'events'  => $events,
        ]);
    }

    /**
     * ثبت رویداد جدید در تقویم
     */
    public function storeEvent(Request $request): JsonResponse
    {
        if (!$this->eventService->isEventCreationAllowed()) {
            return response()->json([
                'success' => false,
                'message' => 'امکان ثبت رویداد جدید در تنظیمات سیستم غیرفعال شده است.',
            ], 403);
        }

        $validated = $request->validate([
            'title'               => 'required|string|max:255',
            'date_fa'             => 'nullable|string',
            'date_en'             => 'nullable|date',
            'start_time'          => 'nullable|string',
            'end_time'            => 'nullable|string',
            'is_all_day'          => 'nullable|boolean',
            'is_public'           => 'nullable|boolean',
            'color'               => 'nullable|string|max:30',
            'description'         => 'nullable|string|max:2000',
            'location'            => 'nullable|string|max:255',
            'recurrence_type'     => 'nullable|in:daily,weekly,monthly,yearly',
            'recurrence_interval' => 'nullable|integer|min:1|max:365',
            'recurrence_days'     => 'nullable|array',
            'recurrence_days.*'   => 'integer|min:0|max:6',
            'repeat_until'        => 'nullable|date',
            'repeat_count'        => 'nullable|integer|min:1|max:999',
            'sms_config'          => 'nullable|array',
        ], [
            'title.required' => 'عنوان رویداد الزامی است.',
            'title.max'      => 'عنوان رویداد حداکثر ۲۵۵ کاراکتر است.',
        ]);

        $user = auth()->user();
        [$startDateTime, $endDateTime, $isAllDay] = $this->parseEventDateTimes($request);
        $isPublic = $request->has('is_public') ? $request->boolean('is_public') : true;

        $color = $request->input('color', '#4f46e5');
        if (!preg_match('/^#[a-fA-F0-9]{3,8}$/', $color)) {
            $color = '#4f46e5';
        }

        $recurrenceType = $request->filled('recurrence_type') ? $request->input('recurrence_type') : null;
        $recurrenceInterval = $recurrenceType ? max(1, (int)$request->input('recurrence_interval', 1)) : 1;
        $recurrenceDays = ($recurrenceType === 'weekly' && $request->has('recurrence_days')) ? $request->input('recurrence_days') : null;

        if ($recurrenceType === 'weekly') {
            if (empty($recurrenceDays) || !is_array($recurrenceDays)) {
                $startDow = ($startDateTime->dayOfWeek + 1) % 7;
                $recurrenceDays = [$startDow];
            } else {
                $recurrenceDays = array_values(array_unique(array_map('intval', $recurrenceDays)));
            }
        }

        $repeatUntil = null;
        if ($recurrenceType && $request->filled('repeat_until')) {
            $repeatUntil = $this->parseDateInput($request->input('repeat_until'))?->toDateString();
        }
        $repeatCount = ($recurrenceType && $request->filled('repeat_count')) ? (int)$request->input('repeat_count') : null;
        $smsConfig = $this->extractSmsConfigFromRequest($request);

        $event = \App\Models\CalendarEvent::create([
            'user_id'             => $user->id,
            'created_by'          => $user->id,
            'title'               => $validated['title'],
            'description'         => $validated['description'] ?? null,
            'location'            => $validated['location'] ?? null,
            'color'               => $color,
            'start_time'          => $startDateTime,
            'end_time'            => $endDateTime,
            'is_all_day'          => $isAllDay,
            'is_public'           => $isPublic,
            'recurrence_type'     => $recurrenceType,
            'recurrence_interval' => $recurrenceInterval,
            'recurrence_days'     => $recurrenceDays,
            'repeat_until'        => $repeatUntil,
            'repeat_count'        => $repeatCount,
            'sms_config'          => $smsConfig,
            'status'              => 'active',
        ]);

        if ($smsConfig) {
            $this->eventSmsService->dispatchOnCreate($event);
        }

        return response()->json([
            'success' => true,
            'message' => 'رویداد با موفقیت در تقویم ثبت شد.',
            'event'   => [
                'id'           => 'custom_ev_' . $event->id,
                'raw_id'       => $event->id,
                'title'        => $event->title,
                'color'        => $event->color,
                'is_public'    => (bool)$event->is_public,
                'is_recurring' => $event->isRecurring(),
                'sms_config'   => $event->sms_config,
                'date_fa'      => $event->jalali_date,
                'time'         => $event->formatted_time,
            ],
        ]);
    }

    /**
     * ویرایش رویداد تقویم (با پشتیبانی از scopeهای: this_only, this_and_following, all)
     */
    public function updateEvent(Request $request, $id): JsonResponse
    {
        $user = auth()->user();
        $event = \App\Models\CalendarEvent::findOrFail($id);

        $canEdit = ($event->created_by === $user->id || $event->user_id === $user->id || (method_exists($user, 'hasRole') && $user->hasRole('super-admin')));
        if (!$canEdit) {
            return response()->json([
                'success' => false,
                'message' => 'شما دسترسی لازم برای ویرایش این رویداد را ندارید.',
            ], 403);
        }

        $validated = $request->validate([
            'title'               => 'required|string|max:255',
            'date_fa'             => 'nullable|string',
            'date_en'             => 'nullable|date',
            'start_time'          => 'nullable|string',
            'end_time'            => 'nullable|string',
            'is_all_day'          => 'nullable|boolean',
            'is_public'           => 'nullable|boolean',
            'color'               => 'nullable|string|max:30',
            'description'         => 'nullable|string|max:2000',
            'location'            => 'nullable|string|max:255',
            'edit_scope'          => 'nullable|in:this_only,this_and_following,all',
            'occurrence_date'     => 'nullable|date',
            'recurrence_type'     => 'nullable|in:daily,weekly,monthly,yearly',
            'recurrence_interval' => 'nullable|integer|min:1|max:365',
            'recurrence_days'     => 'nullable|array',
            'recurrence_days.*'   => 'integer|min:0|max:6',
            'repeat_until'        => 'nullable|date',
            'repeat_count'        => 'nullable|integer|min:1|max:999',
            'sms_config'          => 'nullable|array',
        ]);

        [$startDateTime, $endDateTime, $isAllDay] = $this->parseEventDateTimes($request);
        $isPublic = $request->has('is_public') ? $request->boolean('is_public') : $event->is_public;

        $color = $request->input('color', $event->color ?: '#4f46e5');
        if (!preg_match('/^#[a-fA-F0-9]{3,8}$/', $color)) {
            $color = $event->color ?: '#4f46e5';
        }

        $editScope = $request->input('edit_scope', 'all');
        $occurrenceDate = $request->input('occurrence_date');
        $smsConfigProvided = $request->has('sms_config');
        $smsConfig = $smsConfigProvided ? $this->extractSmsConfigFromRequest($request) : $event->sms_config;

        // اگر رویداد تکرارشونده است و فقط همین نمونه ویرایش می‌شود
        if ($event->isRecurring() && $editScope === 'this_only' && !empty($occurrenceDate)) {
            \App\Models\CalendarEventException::updateOrCreate(
                [
                    'calendar_event_id' => $event->id,
                    'exception_date'    => $occurrenceDate,
                ],
                [
                    'action'      => 'modified',
                    'title'       => $validated['title'],
                    'description' => $validated['description'] ?? null,
                    'location'    => $validated['location'] ?? null,
                    'color'       => $color,
                    'start_time'  => $startDateTime,
                    'end_time'    => $endDateTime,
                    'is_all_day'  => $isAllDay,
                    'sms_config'  => $smsConfig,
                ]
            );

            return response()->json([
                'success' => true,
                'message' => 'تغییرات فقط برای همین رویداد با موفقیت ذخیره شد.',
            ]);
        }

        // اگر رویداد تکرارشونده است و ویرایش از این رویداد به بعد است (this_and_following)
        if ($event->isRecurring() && $editScope === 'this_and_following' && !empty($occurrenceDate)) {
            $occCarbon = Carbon::parse($occurrenceDate);

            // والد قبلی تا روز قبل از این نمونه پایان می‌یابد
            $event->update([
                'repeat_until' => $occCarbon->copy()->subDay()->toDateString(),
            ]);

            // حذف هرگونه exception بعد از این تاریخ از والد قبلی
            \App\Models\CalendarEventException::where('calendar_event_id', $event->id)
                ->where('exception_date', '>=', $occurrenceDate)
                ->delete();

            // ساخت زنجیره رویداد جدید از تاریخ انتخاب‌شده به بعد
            $recurrenceType = $request->filled('recurrence_type') ? $request->input('recurrence_type') : $event->recurrence_type;
            $recurrenceInterval = $request->filled('recurrence_interval') ? (int)$request->input('recurrence_interval') : $event->recurrence_interval;
            $recurrenceDays = $request->has('recurrence_days') ? $request->input('recurrence_days') : $event->recurrence_days;
            $repeatUntil = $request->filled('repeat_until') ? $this->parseDateInput($request->input('repeat_until'))?->toDateString() : $event->repeat_until;

            if ($recurrenceType === 'weekly') {
                if (empty($recurrenceDays) || !is_array($recurrenceDays)) {
                    $startDow = ($startDateTime->dayOfWeek + 1) % 7;
                    $recurrenceDays = [$startDow];
                } else {
                    $recurrenceDays = array_values(array_unique(array_map('intval', $recurrenceDays)));
                }
            }

            \App\Models\CalendarEvent::create([
                'user_id'             => $user->id,
                'created_by'          => $user->id,
                'title'               => $validated['title'],
                'description'         => $validated['description'] ?? null,
                'location'            => $validated['location'] ?? null,
                'color'               => $color,
                'start_time'          => $startDateTime,
                'end_time'            => $endDateTime,
                'is_all_day'          => $isAllDay,
                'is_public'           => $isPublic,
                'recurrence_type'     => $recurrenceType,
                'recurrence_interval' => $recurrenceInterval,
                'recurrence_days'     => $recurrenceDays,
                'repeat_until'        => $repeatUntil,
                'repeat_count'        => $request->filled('repeat_count') ? (int)$request->input('repeat_count') : $event->repeat_count,
                'sms_config'          => $smsConfig,
                'status'              => 'active',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'تغییرات برای این رویداد و رویدادهای بعدی با موفقیت اعمال شد.',
            ]);
        }

        // حالت پیش‌فرض: ویرایش همه (یا رویداد غیرتکراری)
        $recurrenceType = $request->filled('recurrence_type') ? $request->input('recurrence_type') : null;
        $recurrenceInterval = $recurrenceType ? max(1, (int)$request->input('recurrence_interval', 1)) : 1;
        $recurrenceDays = ($recurrenceType === 'weekly' && $request->has('recurrence_days')) ? $request->input('recurrence_days') : null;

        if ($recurrenceType === 'weekly') {
            if (empty($recurrenceDays) || !is_array($recurrenceDays)) {
                $startDow = ($startDateTime->dayOfWeek + 1) % 7;
                $recurrenceDays = [$startDow];
            } else {
                $recurrenceDays = array_values(array_unique(array_map('intval', $recurrenceDays)));
            }
        }

        $repeatUntil = null;
        if ($recurrenceType && $request->filled('repeat_until')) {
            $repeatUntil = $this->parseDateInput($request->input('repeat_until'))?->toDateString();
        }
        $repeatCount = ($recurrenceType && $request->filled('repeat_count')) ? (int)$request->input('repeat_count') : null;

        // اگر رویداد تکرارشونده است و کاربر دامنه all را انتخاب کرده است:
        if ($event->isRecurring() && $editScope === 'all') {
            // حفظ تاریخ شروع اصلی سری والد با اعمال ساعت و دقیقه جدید
            $parentStartDate = $event->start_time ? $event->start_time->toDateString() : $startDateTime->toDateString();
            $newTime = $startDateTime->format('H:i:s');
            $updatedStartTime = Carbon::parse($parentStartDate . ' ' . $newTime);

            $durationMinutes = max(15, $endDateTime->diffInMinutes($startDateTime));
            $updatedEndTime = $updatedStartTime->copy()->addMinutes($durationMinutes);

            $startDateTime = $updatedStartTime;
            $endDateTime   = $updatedEndTime;
        }

        $event->update([
            'title'               => $validated['title'],
            'description'         => $validated['description'] ?? null,
            'location'            => $validated['location'] ?? null,
            'color'               => $color,
            'start_time'          => $startDateTime,
            'end_time'            => $endDateTime,
            'is_all_day'          => $isAllDay,
            'is_public'           => $isPublic,
            'recurrence_type'     => $recurrenceType,
            'recurrence_interval' => $recurrenceInterval,
            'recurrence_days'     => $recurrenceDays,
            'repeat_until'        => $repeatUntil,
            'repeat_count'        => $repeatCount,
            'sms_config'          => $smsConfig,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'رویداد با موفقیت ویرایش شد.',
            'event'   => [
                'id'           => 'custom_ev_' . $event->id,
                'raw_id'       => $event->id,
                'title'        => $event->title,
                'color'        => $event->color,
                'is_public'    => (bool)$event->is_public,
                'is_recurring' => $event->isRecurring(),
                'sms_config'   => $event->sms_config,
                'date_fa'      => $event->jalali_date,
                'time'         => $event->formatted_time,
            ],
        ]);
    }

    /**
     * حذف رویداد تقویم (با پشتیبانی از scopeهای: this_only, this_and_following, all)
     */
    public function deleteEvent(Request $request, $id): JsonResponse
    {
        $user = auth()->user();
        $event = \App\Models\CalendarEvent::findOrFail($id);

        $canDelete = ($event->created_by === $user->id || $event->user_id === $user->id || (method_exists($user, 'hasRole') && $user->hasRole('super-admin')));
        if (!$canDelete) {
            return response()->json([
                'success' => false,
                'message' => 'شما دسترسی لازم برای حذف این رویداد را ندارید.',
            ], 403);
        }

        $deleteScope = $request->input('delete_scope', 'all');
        $occurrenceDate = $request->input('occurrence_date');

        if ($event->isRecurring()) {
            if ($deleteScope === 'this_only' && !empty($occurrenceDate)) {
                // ثبت استثنا skip برای فقط همین تاریخ
                \App\Models\CalendarEventException::updateOrCreate(
                    [
                        'calendar_event_id' => $event->id,
                        'exception_date'    => $occurrenceDate,
                    ],
                    [
                        'action' => 'skip',
                    ]
                );

                return response()->json([
                    'success' => true,
                    'message' => 'این رویداد با موفقیت از تقویم حذف شد.',
                ]);
            }

            if ($deleteScope === 'this_and_following' && !empty($occurrenceDate)) {
                $occCarbon = Carbon::parse($occurrenceDate);
                // محدود کردن والد به قبل از این تاریخ
                $event->update([
                    'repeat_until' => $occCarbon->copy()->subDay()->toDateString(),
                ]);

                // حذف استثناهای بعد از این تاریخ
                \App\Models\CalendarEventException::where('calendar_event_id', $event->id)
                    ->where('exception_date', '>=', $occurrenceDate)
                    ->delete();

                return response()->json([
                    'success' => true,
                    'message' => 'این رویداد و کلیه رویدادهای بعدی آن با موفقیت حذف شدند.',
                ]);
            }
        }

        // حذف کامل کل رویداد والد و استثناهای آن
        $event->delete();

        return response()->json([
            'success' => true,
            'message' => 'رویداد با موفقیت از تقویم حذف شد.',
        ]);
    }

    /**
     * تبدیل هوشمند رشته‌های تاریخ (جلالی یا میلادی) به شیء Carbon
     */
    protected function parseDateInput(?string $dateStr): ?Carbon
    {
        if (empty($dateStr)) {
            return null;
        }

        $raw = $this->normalizeDigits(trim($dateStr));

        // بررسی تاریخ جلالی (مثلاً 1405/08/20 یا 1405-08-20)
        $parts = preg_split('/[-\/]/', $raw);
        if (count($parts) === 3) {
            $p1 = (int)$parts[0];
            $p2 = (int)$parts[1];
            $p3 = (int)$parts[2];

            if ($p1 >= 1300 && $p1 <= 1500) {
                try {
                    return (new Jalalian($p1, $p2, $p3))->toCarbon();
                } catch (\Throwable $e) {}
            }
        }

        try {
            return Carbon::parse($raw);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * تبدیل ورودی‌های فرم به Carbon DateTimes
     */
    protected function parseEventDateTimes(Request $request): array
    {
        $isAllDay = $request->boolean('is_all_day');
        $dateCarbon = null;

        if ($request->filled('date_en')) {
            $dateCarbon = $this->parseDateInput($request->input('date_en'));
        }

        if (!$dateCarbon && $request->filled('date_fa')) {
            $dateCarbon = $this->parseDateInput($request->input('date_fa'));
        }

        if (!$dateCarbon) {
            $dateCarbon = Carbon::today();
        }

        if ($isAllDay) {
            $startDateTime = $dateCarbon->copy()->startOfDay();
            $endDateTime   = $dateCarbon->copy()->endOfDay();
        } else {
            $startTime = $this->normalizeDigits($request->input('start_time', '09:00'));
            $endTime   = $this->normalizeDigits($request->input('end_time', '10:00'));

            $startParts = explode(':', $startTime);
            $startH = (int)($startParts[0] ?? 9);
            $startM = (int)($startParts[1] ?? 0);
            $startDateTime = $dateCarbon->copy()->setTime($startH, $startM, 0);

            if (!empty($endTime)) {
                $endParts = explode(':', $endTime);
                $endH = (int)($endParts[0] ?? ($startH + 1));
                $endM = (int)($endParts[1] ?? 0);
                $endDateTime = $dateCarbon->copy()->setTime($endH, $endM, 0);
                if ($endDateTime->lessThanOrEqualTo($startDateTime)) {
                    $endDateTime = $startDateTime->copy()->addHour();
                }
            } else {
                $endDateTime = $startDateTime->copy()->addHour();
            }
        }

        return [$startDateTime, $endDateTime, $isAllDay];
    }

    /**
     * استخراج و نرمال‌سازی تنظیمات پیامک رویداد در صورت فعال بودن ماژول‌های پیامک و گردش کار
     */
    protected function extractSmsConfigFromRequest(Request $request): ?array
    {
        if (!$this->eventService->isSmsWorkflowAvailable()) {
            return null;
        }

        $raw = $request->input('sms_config');
        return is_array($raw) ? $this->eventSmsService->normalizeSmsConfig($raw, auth()->user()) : null;
    }

    /**
     * تبدیل ارقام فارسی و عربی به انگلیسی
     */
    private function normalizeDigits(string $string): string
    {
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $arabic  = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        $string = str_replace($persian, $english, $string);
        return str_replace($arabic, $english, $string);
    }
}
