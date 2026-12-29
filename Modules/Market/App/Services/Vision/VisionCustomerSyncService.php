<?php

namespace Modules\Market\App\Services\Vision;

use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Clients\App\Http\Controllers\Portal\ClientAuthController;
use Modules\Clients\Entities\Client;
use Modules\Clients\Entities\ClientAddress;
use Modules\Market\Entities\VendorVisionSetting;
use Modules\Market\Entities\VisionClientProfile;
use Modules\Market\Entities\VisionRoute;
use Modules\Market\Entities\VisionSyncRun;
use Modules\Market\Entities\VisionVisitor;

class VisionCustomerSyncService
{
    protected VendorVisionSetting $setting;
    protected VisionSoapClient $client;

    /** Page size kept safe because Vision SOAP server returns empty for huge page sizes (e.g. 2500). */
    public const DEFAULT_PAGE_SIZE = 100;

    /** Guard flag to prevent inbound Vision sync from re-triggering outbound auto-update jobs. */
    public static bool $isSyncingInbound = false;

    public function __construct(VendorVisionSetting $setting, ?VisionSoapClient $client = null)
    {
        $this->setting = $setting;
        $this->client = $client ?? new VisionSoapClient($setting);
    }

    /**
     * Normalize Persian/Arabic characters consistently across CRM and Vision.
     */
    public function normalizePersian(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        $text = str_replace(['ي', 'ك', 'ۀ', 'ة', 'ؤ'], ['ی', 'ک', 'ه', 'ه', 'و'], $text);
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        return trim($text);
    }

    /**
     * Normalize phone numbers using the exact same canonical logic as the client portal.
     */
    public function normalizePhone(?string $phone): string
    {
        if ($phone === null || trim($phone) === '') {
            return '';
        }

        if (class_exists(ClientAuthController::class)) {
            $normalized = ClientAuthController::normalizePhoneNumber($phone);
        } else {
            $english = strtr($phone, [
                '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
                '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
                '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
                '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            ]);
            $normalized = preg_replace('/[^0-9]/', '', $english) ?? '';
            if (str_starts_with($normalized, '0098') && strlen($normalized) === 14) {
                $normalized = '0' . substr($normalized, 4);
            } elseif (str_starts_with($normalized, '98') && strlen($normalized) === 12) {
                $normalized = '0' . substr($normalized, 2);
            } elseif (str_starts_with($normalized, '9') && strlen($normalized) === 10) {
                $normalized = '0' . $normalized;
            }
        }

        return $normalized;
    }

    /**
     * Check whether a normalized phone string is a valid Iranian mobile number (09xxxxxxxxx).
     */
    public function isValidIranMobile(string $normalizedPhone): bool
    {
        return (bool) preg_match('/^09\d{9}$/', $normalizedPhone);
    }

    /**
     * Parse extra comma/space-separated visitor codes from settings.
     */
    public function parseExtraVisitorCodes(?string $extra): array
    {
        if (!$extra) {
            return [];
        }

        $parts = preg_split('/[\s,;،]+/u', $extra) ?: [];
        $codes = [];
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p !== '' && ctype_digit($p)) {
                $codes[] = (int) $p;
            }
        }
        return array_values(array_unique($codes));
    }

    /**
     * Discover all active visitors (those with BuyerListCount > 0) across 1..$maxCode + extra codes.
     */
    public function discoverVisitors(?int $maxCode = null, array $extraCodes = []): array
    {
        $max = max(1, min(500, $maxCode ?? (int) ($this->setting->visitor_scan_max_code ?: 100)));
        if (empty($extraCodes)) {
            $extraCodes = $this->parseExtraVisitorCodes($this->setting->visitor_extra_codes);
        }

        $codesToScan = range(1, $max);
        foreach ($extraCodes as $ec) {
            $ecInt = (int) $ec;
            if ($ecInt > 0 && !in_array($ecInt, $codesToScan, true)) {
                $codesToScan[] = $ecInt;
            }
        }
        sort($codesToScan);

        $discovered = [];
        $now = now();

        foreach ($codesToScan as $codeInt) {
            $visCode = (string) $codeInt;
            $res = $this->client->callAction('BuyerListCount', ['viscode' => $visCode]);
            if (!$res['success']) {
                continue;
            }

            $count = (int) (is_numeric($res['data']) ? $res['data'] : 0);
            if ($count <= 0) {
                continue;
            }

            $visitor = VisionVisitor::firstOrNew([
                'vendor_id' => $this->setting->vendor_id,
                'visitor_code' => $visCode,
            ]);

            $visitor->buyer_count = $count;
            $visitor->is_active = true;
            $visitor->last_discovered_at = $now;

            // Try to auto-enrich label from GetVizitorReportMain if empty
            if (empty($visitor->name) && empty($visitor->auto_label)) {
                $autoLabel = $this->fetchVisitorAutoLabel($visCode);
                if ($autoLabel !== '') {
                    $visitor->auto_label = $autoLabel;
                }
            }

            $visitor->save();

            $discovered[] = [
                'visitor_code' => $visCode,
                'name' => $visitor->name,
                'auto_label' => $visitor->auto_label,
                'display_name' => $visitor->display_name,
                'buyer_count' => $count,
            ];
        }

        $totalAssignments = array_sum(array_column($discovered, 'buyer_count'));

        // Cache visitor snapshot in setting metadata without overwriting catalog metadata
        $meta = (array) ($this->setting->cached_metadata ?: []);
        $meta['visitors'] = $discovered;
        $meta['visitors_discovered_at'] = $now->toDateTimeString();
        $meta['total_visitor_buyers'] = $totalAssignments;
        $this->setting->update(['cached_metadata' => $meta]);

        return [
            'success' => true,
            'visitors' => $discovered,
            'count' => count($discovered),
            'total_buyers' => $totalAssignments,
            'message' => count($discovered) > 0
                ? "تعداد " . count($discovered) . " ویزیتور فعال با مجموع {$totalAssignments} انتساب مشتری شناسایی شد."
                : 'هیچ ویزیتور فعالی در محدوده اسکن انتخابی یافت نشد.',
        ];
    }

    /**
     * Best-effort fetch of a route/label hint for a visitor from Vision reports.
     */
    protected function fetchVisitorAutoLabel(string $visCode): string
    {
        try {
            $todayJalali = class_exists(\Morilog\Jalali\Jalalian::class)
                ? \Morilog\Jalali\Jalalian::now()->format('Y/m/d')
                : '1405/01/01';

            $rep = $this->client->callAction('GetVizitorReportMain', [
                'NOF' => $visCode,
                'CurrentDate' => $todayJalali,
            ]);

            if ($rep['success'] && is_array($rep['data']) && !empty($rep['data'][0]['Masir'])) {
                return $this->normalizePersian((string) $rep['data'][0]['Masir']);
            }
        } catch (\Throwable $e) {
            // Optional metadata enrichment — ignore silently
        }

        return '';
    }

    /**
     * Sync sales routes (GetOnLineMasirList) for a specific visitor.
     */
    public function syncRoutesForVisitor(string $visitorCode): int
    {
        $res = $this->client->callAction('GetOnLineMasirList', ['viscode' => $visitorCode]);
        if (!$res['success'] || !is_array($res['data'])) {
            return 0;
        }

        $now = now();
        $count = 0;
        foreach ($res['data'] as $row) {
            if (!is_array($row)) {
                continue;
            }

            $masirCode = trim((string) ($row['CodeM'] ?? ''));
            if ($masirCode === '') {
                continue;
            }

            VisionRoute::updateOrCreate(
                [
                    'vendor_id' => $this->setting->vendor_id,
                    'visitor_code' => $visitorCode,
                    'masir_code' => $masirCode,
                ],
                [
                    'name' => $this->normalizePersian($row['NameM'] ?? null),
                    'order_radius' => isset($row['OrderRadius']) ? (int) $row['OrderRadius'] : null,
                    'is_tour' => (string) ($row['IsTour'] ?? '') === '1',
                    'description' => isset($row['Tozeh']) ? $this->normalizePersian((string) $row['Tozeh']) : null,
                    'last_synced_at' => $now,
                ]
            );
            $count++;
        }

        return $count;
    }

    /**
     * Prepare a VisionSyncRun with chunked cursor state so it can run safely step-by-step
     * without hitting HTTP Gateway Timeout (504) on shared/sync-queue hosting.
     */
    public function initChunkedRun(?VisionSyncRun $existingRun = null): VisionSyncRun
    {
        $visitorsQuery = VisionVisitor::where('vendor_id', $this->setting->vendor_id)
            ->where('is_active', true)
            ->orderByRaw('CAST(visitor_code AS UNSIGNED) ASC');

        if (!$this->setting->sync_all_visitors && !empty($this->setting->selected_visitors)) {
            $selected = array_map('strval', (array) $this->setting->selected_visitors);
            $visitorsQuery->whereIn('visitor_code', $selected);
        }

        $visitors = $visitorsQuery->get();
        if ($visitors->isEmpty()) {
            $this->discoverVisitors();
            $visitorsQuery = VisionVisitor::where('vendor_id', $this->setting->vendor_id)
                ->where('is_active', true)
                ->orderByRaw('CAST(visitor_code AS UNSIGNED) ASC');
            if (!$this->setting->sync_all_visitors && !empty($this->setting->selected_visitors)) {
                $selected = array_map('strval', (array) $this->setting->selected_visitors);
                $visitorsQuery->whereIn('visitor_code', $selected);
            }
            $visitors = $visitorsQuery->get();
        }

        $visitorCodes = $visitors->pluck('visitor_code')->map(fn($c) => (string) $c)->values()->all();
        $expectedTotal = max(1, (int) $visitors->sum('buyer_count'));

        $cursor = [
            'visitor_codes' => $visitorCodes,
            'visitor_index' => 0,
            'page_number' => 1,
            'routes_synced' => false,
            'visitor_processed' => 0,
            'routes_total' => 0,
            'expected_total' => $expectedTotal,
        ];

        $data = [
            'vendor_id' => $this->setting->vendor_id,
            'type' => 'customers',
            'status' => empty($visitorCodes) ? 'failed' : 'running',
            'total_visitors' => count($visitorCodes),
            'processed_visitors' => 0,
            'current_visitor_code' => $visitorCodes[0] ?? null,
            'total_records' => 0,
            'created_count' => 0,
            'updated_count' => 0,
            'matched_count' => 0,
            'shared_phone_count' => 0,
            'failed_count' => 0,
            'progress_percent' => 0,
            'error_message' => empty($visitorCodes) ? 'هیچ ویزیتور فعالی برای همگام‌سازی یافت نشد.' : null,
            'summary' => $cursor,
            'started_at' => now(),
            'finished_at' => empty($visitorCodes) ? now() : null,
        ];

        if ($existingRun) {
            $existingRun->update($data);
            return $existingRun->fresh();
        }

        return VisionSyncRun::create($data);
    }

    /**
     * Process exactly ONE page (default 100 buyers) of a VisionSyncRun safely under a short HTTP timeout.
     * Uses a cache lock so concurrent Livewire polls never duplicate work.
     */
    public function processSyncChunk(VisionSyncRun $run, int $pageSize = self::DEFAULT_PAGE_SIZE): array
    {
        if (!in_array($run->status, ['queued', 'running'], true)) {
            return [
                'done' => true,
                'status' => $run->status,
                'visitor_finished' => false,
                'message' => $run->summary['message'] ?? null,
            ];
        }

        $lock = Cache::lock('vision_customer_sync_chunk_' . $run->id, 55);
        if (!$lock->get()) {
            return [
                'done' => false,
                'busy' => true,
                'status' => $run->status,
                'visitor_finished' => false,
            ];
        }

        try {
            $run->refresh();
            if (!in_array($run->status, ['queued', 'running'], true)) {
                return ['done' => true, 'status' => $run->status, 'visitor_finished' => false];
            }

            $state = (array) ($run->summary ?: []);
            $visitorCodes = array_values(array_map('strval', (array) ($state['visitor_codes'] ?? [])));

            // Upgrade legacy runs (started before chunked mode) smoothly to resume from current_visitor_code
            if (empty($visitorCodes)) {
                $visitorsQuery = VisionVisitor::where('vendor_id', $this->setting->vendor_id)
                    ->where('is_active', true)
                    ->orderByRaw('CAST(visitor_code AS UNSIGNED) ASC');
                if (!$this->setting->sync_all_visitors && !empty($this->setting->selected_visitors)) {
                    $visitorsQuery->whereIn('visitor_code', array_map('strval', (array) $this->setting->selected_visitors));
                }
                $allVisitors = $visitorsQuery->get();
                $visitorCodes = $allVisitors->pluck('visitor_code')->map(fn($c) => (string) $c)->values()->all();
                $resumeIdx = 0;
                if ($run->current_visitor_code) {
                    $foundIdx = array_search((string) $run->current_visitor_code, $visitorCodes, true);
                    if ($foundIdx !== false) {
                        $resumeIdx = (int) $foundIdx;
                    }
                }
                $state = [
                    'visitor_codes' => $visitorCodes,
                    'visitor_index' => $resumeIdx,
                    'page_number' => 1,
                    'routes_synced' => false,
                    'visitor_processed' => 0,
                    'routes_total' => (int) ($state['routes_total'] ?? 0),
                    'expected_total' => max(1, (int) $allVisitors->sum('buyer_count')),
                ];
            }

            $visitorIndex = (int) ($state['visitor_index'] ?? 0);
            $pageNumber = max(1, (int) ($state['page_number'] ?? 1));
            $routesSynced = (bool) ($state['routes_synced'] ?? false);
            $visitorProcessed = (int) ($state['visitor_processed'] ?? 0);
            $routesTotal = (int) ($state['routes_total'] ?? 0);
            $expectedTotal = max(1, (int) ($state['expected_total'] ?? 1));
            $totalVisitors = count($visitorCodes);

            if ($visitorIndex >= $totalVisitors) {
                return $this->finalizeSyncRun($run, $state, $totalVisitors, $routesTotal);
            }

            $visCode = $visitorCodes[$visitorIndex];

            // Sync sales routes once per visitor on page 1
            if (!$routesSynced) {
                $routesTotal += $this->syncRoutesForVisitor($visCode);
                $state['routes_synced'] = true;
                $state['routes_total'] = $routesTotal;
            }

            $res = $this->client->callAction('GetOnlineBuyerList', [
                'viscode' => $visCode,
                'pageSize' => $pageSize,
                'pageNumber' => $pageNumber,
            ]);

            if (!$res['success']) {
                // Retry once on transient network error before failing the visitor page
                Log::warning('Vision chunk fetch failed: ' . ($res['message'] ?? ''), [
                    'vendor_id' => $this->setting->vendor_id,
                    'visitor_code' => $visCode,
                    'page_number' => $pageNumber,
                ]);
                $rows = [];
                $advanceVisitor = true;
                $chunkFailed = 1;
            } else {
                $rows = is_array($res['data']) ? $res['data'] : [];
                $advanceVisitor = count($rows) < $pageSize;
                $chunkFailed = 0;
            }

            $chunkTotal = 0;
            $chunkCreated = 0;
            $chunkUpdated = 0;
            $chunkMatched = 0;
            $chunkSharedPhone = 0;

            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $chunkTotal++;
                try {
                    $outcome = $this->upsertBuyerRow($row, $visCode);
                    if ($outcome === 'created') {
                        $chunkCreated++;
                    } elseif ($outcome === 'updated') {
                        $chunkUpdated++;
                    } elseif ($outcome === 'matched') {
                        $chunkMatched++;
                    } elseif ($outcome === 'shared_phone') {
                        $chunkMatched++;
                        $chunkSharedPhone++;
                    }
                } catch (\Throwable $e) {
                    $chunkFailed++;
                    Log::warning('Vision buyer sync row failed: ' . $e->getMessage(), [
                        'vendor_id' => $this->setting->vendor_id,
                        'visitor_code' => $visCode,
                        'buyer_code' => $row['BuyerCode'] ?? null,
                    ]);
                }
            }

            $visitorProcessed += $chunkTotal;
            $newTotalRecords = $run->total_records + $chunkTotal;
            $newProcessedVisitors = $run->processed_visitors;
            $visitorFinished = false;

            if ($advanceVisitor || $pageNumber >= 200) {
                VisionVisitor::where('vendor_id', $this->setting->vendor_id)
                    ->where('visitor_code', $visCode)
                    ->update(['last_synced_at' => now()]);

                $visitorIndex++;
                $newProcessedVisitors = min($totalVisitors, $visitorIndex);
                $pageNumber = 1;
                $routesSynced = false;
                $visitorProcessed = 0;
                $visitorFinished = true;
            } else {
                $pageNumber++;
            }

            $state['visitor_codes'] = $visitorCodes;
            $state['visitor_index'] = $visitorIndex;
            $state['page_number'] = $pageNumber;
            $state['routes_synced'] = $routesSynced;
            $state['visitor_processed'] = $visitorProcessed;
            $state['routes_total'] = $routesTotal;
            $state['expected_total'] = $expectedTotal;

            $progressByRecords = (int) round(($newTotalRecords / $expectedTotal) * 100);
            $progressByVisitors = (int) round(($newProcessedVisitors / max(1, $totalVisitors)) * 100);
            $progressPercent = (int) min(99, max($progressByRecords, $progressByVisitors));

            $run->update([
                'status' => 'running',
                'total_visitors' => $totalVisitors,
                'processed_visitors' => $newProcessedVisitors,
                'current_visitor_code' => $visitorCodes[$visitorIndex] ?? null,
                'total_records' => $newTotalRecords,
                'created_count' => $run->created_count + $chunkCreated,
                'updated_count' => $run->updated_count + $chunkUpdated,
                'matched_count' => $run->matched_count + $chunkMatched,
                'shared_phone_count' => $run->shared_phone_count + $chunkSharedPhone,
                'failed_count' => $run->failed_count + $chunkFailed,
                'progress_percent' => $progressPercent,
                'summary' => $state,
                'error_message' => null,
            ]);

            if ($visitorIndex >= $totalVisitors) {
                return $this->finalizeSyncRun($run->fresh(), $state, $totalVisitors, $routesTotal);
            }

            return [
                'done' => false,
                'status' => 'running',
                'visitor_finished' => $visitorFinished,
                'current_visitor_code' => $visitorCodes[$visitorIndex] ?? null,
                'page_number' => $pageNumber,
            ];
        } catch (\Throwable $e) {
            Log::error('VisionCustomerSyncService::processSyncChunk failed: ' . $e->getMessage(), [
                'vendor_id' => $this->setting->vendor_id,
                'run_id' => $run->id,
            ]);
            $run->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'finished_at' => now(),
            ]);

            return [
                'done' => true,
                'status' => 'failed',
                'visitor_finished' => false,
                'message' => 'خطا در همگام‌سازی: ' . $e->getMessage(),
            ];
        } finally {
            optional($lock)->release();
        }
    }

    protected function finalizeSyncRun(VisionSyncRun $run, array $state, int $totalVisitors, int $routesTotal): array
    {
        $summaryMessage = sprintf(
            'همگام‌سازی %d ویزیتور انجام شد: %d رکورد بررسی، %d مشتری جدید، %d بروزرسانی، %d تطبیق با مشتریان فعلی (%d حساب چندشعبه‌ای/شماره مشترک)، %d مسیر.',
            $totalVisitors,
            $run->total_records,
            $run->created_count,
            $run->updated_count,
            $run->matched_count,
            $run->shared_phone_count,
            $routesTotal
        );

        $state['message'] = $summaryMessage;
        $run->update([
            'status' => 'completed',
            'processed_visitors' => $totalVisitors,
            'current_visitor_code' => null,
            'progress_percent' => 100,
            'summary' => $state,
            'finished_at' => now(),
        ]);

        return [
            'done' => true,
            'status' => 'completed',
            'visitor_finished' => true,
            'message' => $summaryMessage,
        ];
    }

    /**
     * Sync all discovered (or selected) visitors and their routes & customers.
     */
    public function syncAllVisitors(?VisionSyncRun $run = null): array
    {
        $visitorsQuery = VisionVisitor::where('vendor_id', $this->setting->vendor_id)
            ->where('is_active', true)
            ->orderByRaw('CAST(visitor_code AS UNSIGNED) ASC');

        if (!$this->setting->sync_all_visitors && !empty($this->setting->selected_visitors)) {
            $selected = array_map('strval', (array) $this->setting->selected_visitors);
            $visitorsQuery->whereIn('visitor_code', $selected);
        }

        $visitors = $visitorsQuery->get();

        if ($visitors->isEmpty()) {
            $discovery = $this->discoverVisitors();
            $visitorsQuery = VisionVisitor::where('vendor_id', $this->setting->vendor_id)
                ->where('is_active', true)
                ->orderByRaw('CAST(visitor_code AS UNSIGNED) ASC');
            if (!$this->setting->sync_all_visitors && !empty($this->setting->selected_visitors)) {
                $selected = array_map('strval', (array) $this->setting->selected_visitors);
                $visitorsQuery->whereIn('visitor_code', $selected);
            }
            $visitors = $visitorsQuery->get();
        }

        if ($visitors->isEmpty()) {
            $msg = 'هیچ ویزیتور فعالی برای همگام‌سازی یافت نشد.';
            if ($run) {
                $run->update([
                    'status' => 'failed',
                    'error_message' => $msg,
                    'finished_at' => now(),
                ]);
            }
            return ['success' => false, 'message' => $msg];
        }

        $totals = [
            'routes_synced' => 0,
            'total_records' => 0,
            'created_count' => 0,
            'updated_count' => 0,
            'matched_count' => 0,
            'shared_phone_count' => 0,
            'failed_count' => 0,
        ];

        $totalVisitors = $visitors->count();
        $expectedTotalRecords = max(1, (int) $visitors->sum('buyer_count'));

        if ($run) {
            $run->update([
                'status' => 'running',
                'total_visitors' => $totalVisitors,
                'processed_visitors' => 0,
                'started_at' => $run->started_at ?? now(),
                'error_message' => null,
            ]);
        }

        try {
            $processedVisitors = 0;
            foreach ($visitors as $visitor) {
                $visCode = (string) $visitor->visitor_code;
                if ($run) {
                    $run->update(['current_visitor_code' => $visCode]);
                }

                $totals['routes_synced'] += $this->syncRoutesForVisitor($visCode);
                $res = $this->syncCustomersForVisitor($visCode, $run, $expectedTotalRecords);

                $totals['total_records'] += $res['total_records'];
                $totals['created_count'] += $res['created_count'];
                $totals['updated_count'] += $res['updated_count'];
                $totals['matched_count'] += $res['matched_count'];
                $totals['shared_phone_count'] += $res['shared_phone_count'];
                $totals['failed_count'] += $res['failed_count'];

                $visitor->update(['last_synced_at' => now()]);
                $processedVisitors++;

                if ($run) {
                    $percent = (int) min(99, round(($processedVisitors / max(1, $totalVisitors)) * 100));
                    $run->update([
                        'processed_visitors' => $processedVisitors,
                        'total_records' => $totals['total_records'],
                        'created_count' => $totals['created_count'],
                        'updated_count' => $totals['updated_count'],
                        'matched_count' => $totals['matched_count'],
                        'shared_phone_count' => $totals['shared_phone_count'],
                        'failed_count' => $totals['failed_count'],
                        'progress_percent' => $percent,
                    ]);
                }
            }

            $summaryMessage = sprintf(
                'همگام‌سازی %d ویزیتور انجام شد: %d رکورد بررسی، %d مشتری جدید، %d بروزرسانی، %d تطبیق با مشتریان فعلی (%d حساب چندشعبه‌ای/شماره مشترک)، %d مسیر.',
                $totalVisitors,
                $totals['total_records'],
                $totals['created_count'],
                $totals['updated_count'],
                $totals['matched_count'],
                $totals['shared_phone_count'],
                $totals['routes_synced']
            );

            if ($run) {
                $run->update([
                    'status' => 'completed',
                    'processed_visitors' => $totalVisitors,
                    'current_visitor_code' => null,
                    'progress_percent' => 100,
                    'summary' => array_merge($totals, ['message' => $summaryMessage]),
                    'finished_at' => now(),
                ]);
            }

            return array_merge(['success' => true, 'message' => $summaryMessage], $totals);
        } catch (\Throwable $e) {
            Log::error('VisionCustomerSyncService::syncAllVisitors failed: ' . $e->getMessage(), [
                'vendor_id' => $this->setting->vendor_id,
            ]);

            if ($run) {
                $run->update([
                    'status' => 'failed',
                    'error_message' => $e->getMessage(),
                    'finished_at' => now(),
                ]);
            }

            return [
                'success' => false,
                'message' => 'خطا در همگام‌سازی مشتریان ویژن: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Sync all customers assigned to a single visitor code using safe pagination.
     */
    public function syncCustomersForVisitor(string $visitorCode, ?VisionSyncRun $run = null, int $expectedTotalRecords = 0): array
    {
        $stats = [
            'total_records' => 0,
            'created_count' => 0,
            'updated_count' => 0,
            'matched_count' => 0,
            'shared_phone_count' => 0,
            'failed_count' => 0,
        ];

        $pageNumber = 1;
        $pageSize = self::DEFAULT_PAGE_SIZE;
        $maxPages = 200; // safety guard: up to 20,000 buyers per visitor

        // Know visitor count if available so we can avoid an unnecessary trailing request
        $countRes = $this->client->callAction('BuyerListCount', ['viscode' => $visitorCode]);
        $expectedVisitorCount = ($countRes['success'] && is_numeric($countRes['data'])) ? (int) $countRes['data'] : null;

        while ($pageNumber <= $maxPages) {
            $res = $this->client->callAction('GetOnlineBuyerList', [
                'viscode' => $visitorCode,
                'pageSize' => $pageSize,
                'pageNumber' => $pageNumber,
            ]);

            if (!$res['success'] || !is_array($res['data']) || empty($res['data'])) {
                break;
            }

            $rows = $res['data'];
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $stats['total_records']++;
                try {
                    $outcome = $this->upsertBuyerRow($row, $visitorCode);
                    if ($outcome === 'created') {
                        $stats['created_count']++;
                    } elseif ($outcome === 'updated') {
                        $stats['updated_count']++;
                    } elseif ($outcome === 'matched') {
                        $stats['matched_count']++;
                    } elseif ($outcome === 'shared_phone') {
                        $stats['matched_count']++;
                        $stats['shared_phone_count']++;
                    }
                } catch (\Throwable $e) {
                    $stats['failed_count']++;
                    Log::warning('Vision buyer sync row failed: ' . $e->getMessage(), [
                        'vendor_id' => $this->setting->vendor_id,
                        'visitor_code' => $visitorCode,
                        'buyer_code' => $row['BuyerCode'] ?? null,
                    ]);
                }
            }

            if (count($rows) < $pageSize) {
                break;
            }

            if ($expectedVisitorCount !== null && $stats['total_records'] >= $expectedVisitorCount) {
                break;
            }

            $pageNumber++;
        }

        // Update visitor record buyer_count accurately
        VisionVisitor::updateOrCreate(
            [
                'vendor_id' => $this->setting->vendor_id,
                'visitor_code' => $visitorCode,
            ],
            [
                'buyer_count' => $expectedVisitorCount ?? $stats['total_records'],
                'is_active' => true,
                'last_discovered_at' => now(),
            ]
        );

        return $stats;
    }

    /**
     * Phone-First Deduplication & Upsert for a single Vision Buyer row.
     *
     * Rules:
     * 1. Match by VisionClientProfile (vendor_id, buyer_code) or Client.vision_code.
     * 2. Else match by normalized Iranian mobile (09xxxxxxxxx) against existing CRM clients
     *    (NEVER creates duplicate portal clients sharing the same phone; attaches multi-branch
     *     BuyerCodes as secondary VisionClientProfile rows under the same Client).
     * 3. Else match by valid national_code (10 or 11 digits).
     * 4. Else create a new Client using normalized phone as username (if free) or v_{BuyerCode}.
     * 5. NEVER overwrites existing portal client's username, password, email, or valid phone.
     */
    public function upsertBuyerRow(array $row, string $visitorCode): string
    {
        $buyerCode = trim((string) ($row['BuyerCode'] ?? ''));
        if ($buyerCode === '') {
            return 'skipped';
        }

        $rowVisitorCode = trim((string) ($row['Codev'] ?? $visitorCode));
        if ($rowVisitorCode === '') {
            $rowVisitorCode = $visitorCode;
        }
        $masirCode = trim((string) ($row['Masir'] ?? ''));

        $rawMobile = trim((string) ($row['Mobile'] ?? ''));
        $normalizedMobile = $this->normalizePhone($rawMobile);
        $hasValidMobile = $this->isValidIranMobile($normalizedMobile);

        $visionName = $this->normalizePersian((string) ($row['Name'] ?? ''));
        $firstName = $this->normalizePersian((string) ($row['FirstName'] ?? ''));
        $lastName = $this->normalizePersian((string) ($row['SurName'] ?? ''));
        $shopName = $this->normalizePersian((string) ($row['TBLO'] ?? ''));
        $displayFullName = $visionName !== ''
            ? $visionName
            : trim($firstName . ' ' . $lastName);
        if ($displayFullName === '') {
            $displayFullName = $shopName !== '' ? $shopName : "مشتری ویژن {$buyerCode}";
        }

        $rawNational = trim((string) ($row['NationalCode'] ?? ''));
        $nationalDigits = preg_replace('/[^0-9]/', '', strtr($rawNational, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ])) ?? '';
        $hasValidNational = strlen($nationalDigits) === 10 || strlen($nationalDigits) === 11;

        $address = $this->normalizePersian((string) ($row['AddB'] ?? ''));
        $postalCode = trim((string) ($row['PostalCode'] ?? ''));
        $cityName = $this->normalizePersian((string) ($row['CityName'] ?? ''));
        $cityCode = trim((string) ($row['CityCode'] ?? ''));
        $lat = $this->parseCoordinate($row['Lat'] ?? $row['Y'] ?? null);
        $lng = $this->parseCoordinate($row['Long'] ?? $row['X'] ?? null);

        $prevInbound = self::$isSyncingInbound;
        self::$isSyncingInbound = true;

        try {
            return DB::transaction(function () use (
            $row,
            $buyerCode,
            $rowVisitorCode,
            $masirCode,
            $rawMobile,
            $normalizedMobile,
            $hasValidMobile,
            $visionName,
            $firstName,
            $lastName,
            $shopName,
            $displayFullName,
            $rawNational,
            $nationalDigits,
            $hasValidNational,
            $address,
            $postalCode,
            $cityName,
            $cityCode,
            $lat,
            $lng
        ) {
            $outcome = 'updated';
            $existingProfile = VisionClientProfile::where('vendor_id', $this->setting->vendor_id)
                ->where('buyer_code', $buyerCode)
                ->first();

            $client = null;
            $isPrimary = true;

            if ($existingProfile) {
                $client = Client::withTrashed()->find($existingProfile->client_id);
                $isPrimary = (bool) $existingProfile->is_primary;
            }

            // Priority 1b: Existing client matched by vision_code directly
            if (!$client) {
                $client = Client::withTrashed()->where('vision_code', $buyerCode)->first();
                if ($client) {
                    $outcome = 'matched';
                    $isPrimary = true;
                }
            }

            // Priority 2: Phone-first alignment with existing portal clients
            if (!$client && $hasValidMobile) {
                $client = Client::withTrashed()
                    ->where(function ($q) use ($normalizedMobile) {
                        $q->where('phone', $normalizedMobile)
                            ->orWhere('username', $normalizedMobile);
                    })
                    ->orderBy('id', 'asc')
                    ->first();

                if (!$client) {
                    // Also check previously synced Vision profiles with same normalized mobile
                    $samePhoneProfile = VisionClientProfile::where('vendor_id', $this->setting->vendor_id)
                        ->where('normalized_mobile', $normalizedMobile)
                        ->orderByDesc('is_primary')
                        ->orderBy('id', 'asc')
                        ->first();
                    if ($samePhoneProfile) {
                        $client = Client::withTrashed()->find($samePhoneProfile->client_id);
                    }
                }

                if ($client) {
                    $hasOtherPrimary = VisionClientProfile::where('vendor_id', $this->setting->vendor_id)
                        ->where('client_id', $client->id)
                        ->where('buyer_code', '!=', $buyerCode)
                        ->where('is_primary', true)
                        ->exists();

                    if ($hasOtherPrimary || (!empty($client->vision_code) && $client->vision_code !== $buyerCode)) {
                        $isPrimary = false;
                        $outcome = 'shared_phone';
                    } else {
                        $isPrimary = true;
                        $outcome = 'matched';
                    }
                }
            }

            // Priority 3: Match by valid national_code (when mobile did not match)
            if (!$client && $hasValidNational) {
                $client = Client::withTrashed()->where('national_code', $nationalDigits)->first();
                if ($client) {
                    $hasOtherPrimary = VisionClientProfile::where('vendor_id', $this->setting->vendor_id)
                        ->where('client_id', $client->id)
                        ->where('buyer_code', '!=', $buyerCode)
                        ->where('is_primary', true)
                        ->exists();
                    $isPrimary = !$hasOtherPrimary && (empty($client->vision_code) || $client->vision_code === $buyerCode);
                    $outcome = $isPrimary ? 'matched' : 'shared_phone';
                }
            }

            // Priority 4: Create a brand new CRM client
            if (!$client) {
                $username = $this->generateUniqueClientUsername($hasValidMobile ? $normalizedMobile : null, $buyerCode);

                $client = Client::create([
                    'username' => $username,
                    'full_name' => $displayFullName,
                    'phone' => $hasValidMobile ? $normalizedMobile : ($rawMobile !== '' ? $rawMobile : null),
                    'national_code' => $hasValidNational ? $nationalDigits : null,
                    'vision_code' => $buyerCode,
                    // Nullable password avoids ~250ms bcrypt cost per synced row; portal clients use OTP or password reset.
                    'password' => null,
                    'notes' => $this->normalizePersian((string) ($row['Tozeh'] ?? '')) ?: null,
                ]);

                $isPrimary = true;
                $outcome = 'created';
            } else {
                // Preserve existing portal credentials & username; only enrich missing fields safely
                $updates = [];
                if (empty($client->vision_code) && $isPrimary) {
                    $updates['vision_code'] = $buyerCode;
                }
                if (empty($client->phone) && $hasValidMobile) {
                    $updates['phone'] = $normalizedMobile;
                }
                if (empty($client->national_code) && $hasValidNational) {
                    $updates['national_code'] = $nationalDigits;
                }
                if (empty($client->full_name) && $displayFullName !== '') {
                    $updates['full_name'] = $displayFullName;
                }
                if (!empty($updates)) {
                    $client->update($updates);
                }
            }

            // Merge visitor_codes & masir_codes arrays so multi-visitor assignments are preserved
            $visitorCodes = $existingProfile ? (array) ($existingProfile->visitor_codes ?: []) : [];
            if ($rowVisitorCode !== '' && !in_array($rowVisitorCode, $visitorCodes, true)) {
                $visitorCodes[] = $rowVisitorCode;
            }
            $masirCodes = $existingProfile ? (array) ($existingProfile->masir_codes ?: []) : [];
            if ($masirCode !== '' && !in_array($masirCode, $masirCodes, true)) {
                $masirCodes[] = $masirCode;
            }

            VisionClientProfile::updateOrCreate(
                [
                    'vendor_id' => $this->setting->vendor_id,
                    'buyer_code' => $buyerCode,
                ],
                [
                    'client_id' => $client->id,
                    'is_primary' => $isPrimary,
                    'primary_visitor_code' => $rowVisitorCode !== '' ? $rowVisitorCode : ($existingProfile?->primary_visitor_code),
                    'primary_masir_code' => $masirCode !== '' ? $masirCode : ($existingProfile?->primary_masir_code),
                    'visitor_codes' => array_values(array_unique($visitorCodes)),
                    'masir_codes' => array_values(array_unique($masirCodes)),
                    'shop_name' => $shopName !== '' ? $shopName : null,
                    'vision_name' => $visionName !== '' ? $visionName : null,
                    'first_name' => $firstName !== '' ? $firstName : null,
                    'last_name' => $lastName !== '' ? $lastName : null,
                    'raw_mobile' => $rawMobile !== '' ? $rawMobile : null,
                    'normalized_mobile' => $hasValidMobile ? $normalizedMobile : null,
                    'tel' => trim((string) ($row['Tel'] ?? '')) ?: null,
                    'fax' => trim((string) ($row['Fax'] ?? '')) ?: null,
                    'national_code' => $hasValidNational ? $nationalDigits : ($rawNational !== '' ? $rawNational : null),
                    'com_no' => trim((string) ($row['ComNo'] ?? '')) ?: null,
                    'postal_code' => $postalCode !== '' ? $postalCode : null,
                    'city_code' => $cityCode !== '' ? $cityCode : null,
                    'city_name' => $cityName !== '' ? $cityName : null,
                    'address' => $address !== '' ? $address : null,
                    'class_name' => $this->normalizePersian((string) ($row['ClassName'] ?? '')) ?: null,
                    'ghk_name' => $this->normalizePersian((string) ($row['GhkName'] ?? '')) ?: null,
                    'payment_type' => $this->normalizePersian((string) ($row['NP'] ?? '')) ?: null,
                    'guild_code' => trim((string) ($row['CodeSF'] ?? '')) ?: null,
                    'credit_limit' => (float) ($row['Atbar'] ?? 0),
                    'cheque_credit' => (float) ($row['ChequeCredit'] ?? 0),
                    'balance' => (float) ($row['Mandeh'] ?? 0),
                    'open_cheque_amount' => (float) ($row['ChkPrice'] ?? 0),
                    'open_cheque_count' => (int) ($row['ChkNum'] ?? 0),
                    'returned_cheque_amount' => (float) ($row['ReturnChkPrice'] ?? 0),
                    'returned_cheque_count' => (int) ($row['ReturnChkNum'] ?? 0),
                    'last_invoice_date' => trim((string) ($row['DateF'] ?? '')) ?: null,
                    'is_vision_active' => (bool) ($row['Vazk'] ?? true),
                    'is_taxable' => (bool) ($row['Maliat'] ?? true),
                    'lat' => $lat,
                    'lng' => $lng,
                    'source_data' => trim((string) ($row['SourceData'] ?? '')) ?: null,
                    'notes' => $this->normalizePersian((string) ($row['Tozeh'] ?? '')) ?: null,
                    'raw_payload' => $row,
                    'last_synced_at' => now(),
                ]
            );

            // Sync primary Vision address into client_addresses without touching manual user addresses
            if ($address !== '') {
                $addrTitle = $isPrimary
                    ? ($shopName !== '' ? "فروشگاه {$shopName} (ویژن)" : 'آدرس ثبت‌شده در ویژن')
                    : ($shopName !== '' ? "شعبه {$shopName} (کد {$buyerCode})" : "شعبه ویژن (کد {$buyerCode})");

                $existingAddr = ClientAddress::where('client_id', $client->id)
                    ->where('title', $addrTitle)
                    ->first();

                if ($existingAddr) {
                    $existingAddr->update([
                        'city' => $cityName !== '' ? $cityName : $existingAddr->city,
                        'address' => $address,
                        'postal_code' => $postalCode !== '' ? $postalCode : $existingAddr->postal_code,
                        'lat' => $lat ?? $existingAddr->lat,
                        'lng' => $lng ?? $existingAddr->lng,
                    ]);
                } else {
                    $hasAnyDefault = ClientAddress::where('client_id', $client->id)->where('is_default', true)->exists();
                    ClientAddress::create([
                        'client_id' => $client->id,
                        'title' => $addrTitle,
                        'city' => $cityName !== '' ? $cityName : null,
                        'address' => $address,
                        'postal_code' => $postalCode !== '' ? $postalCode : null,
                        'lat' => $lat,
                        'lng' => $lng,
                        'is_default' => !$hasAnyDefault && $isPrimary,
                    ]);
                }
            }

            return $outcome;
        });
        } finally {
            self::$isSyncingInbound = $prevInbound;
        }
    }

    /**
     * Generate a guaranteed-unique username directly against the clients table.
     */
    protected function generateUniqueClientUsername(?string $normalizedMobile, string $buyerCode): string
    {
        if ($normalizedMobile && !Client::withTrashed()->where('username', $normalizedMobile)->exists()) {
            return $normalizedMobile;
        }

        $base = 'v_' . preg_replace('/[^a-zA-Z0-9_]/', '', $buyerCode);
        $candidate = $base;
        $i = 1;
        while (Client::withTrashed()->where('username', $candidate)->exists()) {
            $i++;
            $candidate = "{$base}_{$i}";
        }

        return $candidate;
    }

    /**
     * Safely parse GPS coordinates from Vision strings.
     */
    protected function parseCoordinate($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        $num = (float) str_replace(',', '.', trim((string) $value));
        if ($num == 0.0 || abs($num) > 180) {
            return null;
        }
        return $num;
    }

    /**
     * Normalize a Jalali date string (converting Persian/Arabic digits and hyphens to YYYY/MM/DD).
     */
    public function normalizeJalaliDate(?string $date, string $fallback): string
    {
        $raw = trim((string) ($date ?? ''));
        if ($raw === '') {
            return $fallback;
        }
        $en = strtr($raw, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '-' => '/',
        ]);
        // Strip any accidental time part
        $en = explode(' ', $en)[0] ?? $en;
        return preg_match('/^\d{4}\/\d{1,2}\/\d{1,2}$/', $en) ? $en : $fallback;
    }

    /**
     * Fetch live ledger account (GetBuyerAccount with automatic fallback to GetBuyerAccountPDABuyer)
     * and auto-enrich visitor name when returned!
     */
    public function getBuyerAccount(string $buyerCode, string $fromDate, string $toDate, ?string $nof = null): array
    {
        $fromDate = $this->normalizeJalaliDate($fromDate, '1403/01/01');
        $toDate = $this->normalizeJalaliDate($toDate, '1406/12/29');
        $nof = trim((string) ($nof ?: ($this->setting->default_visitor_code ?: '1')));

        $res = $this->client->callAction('GetBuyerAccount', [
            'nof' => $nof,
            'buyerCode' => $buyerCode,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
        ]);

        $rows = ($res['success'] && is_array($res['data'])) ? $res['data'] : [];

        // Fallback to GetBuyerAccountPDABuyer (does not restrict by visitor/nof) if empty or failed
        if (empty($rows)) {
            $fallback = $this->client->callAction('GetBuyerAccountPDABuyer', [
                'buyerCode' => $buyerCode,
                'fromDate' => $fromDate,
                'toDate' => $toDate,
            ]);
            if ($fallback['success'] && is_array($fallback['data']) && !empty($fallback['data'])) {
                $rows = $fallback['data'];
                $res = $fallback;
            } elseif (!$res['success'] && $fallback['success']) {
                $res = $fallback;
            }
        }

        if (!$res['success']) {
            return [
                'success' => false,
                'rows' => [],
                'message' => $res['message'],
            ];
        }

        // Normalize associative single row vs list of rows
        if (!empty($rows) && !isset($rows[0]) && is_array($rows)) {
            $rows = [$rows];
        }

        // Auto-enrich visitor name if Vision returns VisitorName in ledger rows
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $visName = $this->normalizePersian((string) ($row['VisitorName'] ?? ''));
            if ($visName !== '') {
                $profile = VisionClientProfile::where('vendor_id', $this->setting->vendor_id)
                    ->where('buyer_code', $buyerCode)
                    ->first();
                $visCode = $profile?->primary_visitor_code ?: $nof;
                $visitor = VisionVisitor::where('vendor_id', $this->setting->vendor_id)
                    ->where('visitor_code', $visCode)
                    ->first();
                if ($visitor && empty($visitor->auto_label)) {
                    $visitor->update(['auto_label' => $visName]);
                }
                break;
            }
        }

        return [
            'success' => true,
            'rows' => array_values(array_filter($rows, 'is_array')),
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'message' => 'گردش حساب با موفقیت دریافت شد.',
        ];
    }

    /**
     * Fetch live invoices (GetInvoiceListBuyer) for a buyer code.
     */
    public function getBuyerInvoices(string $buyerCode, string $fromDate, string $toDate): array
    {
        $fromDate = $this->normalizeJalaliDate($fromDate, '1403/01/01');
        $toDate = $this->normalizeJalaliDate($toDate, '1406/12/29');

        $res = $this->client->callAction('GetInvoiceListBuyer', [
            'buyercode' => $buyerCode,
            'FromDate' => $fromDate,
            'ToDate' => $toDate,
        ]);

        if (!$res['success']) {
            return [
                'success' => false,
                'rows' => [],
                'message' => $res['message'],
            ];
        }

        $rows = is_array($res['data']) ? $res['data'] : [];
        if (!empty($rows) && !isset($rows[0]) && is_array($rows)) {
            $rows = [$rows];
        }

        return [
            'success' => true,
            'rows' => array_values(array_filter($rows, 'is_array')),
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'message' => 'لیست فاکتورها با موفقیت دریافت شد.',
        ];
    }

    /**
     * Refresh a single buyer by scanning their assigned visitor list.
     */
    public function refreshSingleBuyer(VisionClientProfile $profile): array
    {
        $visCode = (string) ($profile->primary_visitor_code ?: $this->setting->default_visitor_code ?: '1');
        $pageNumber = 1;
        $pageSize = self::DEFAULT_PAGE_SIZE;

        while ($pageNumber <= 50) {
            $res = $this->client->callAction('GetOnlineBuyerList', [
                'viscode' => $visCode,
                'pageSize' => $pageSize,
                'pageNumber' => $pageNumber,
            ]);

            if (!$res['success'] || !is_array($res['data']) || empty($res['data'])) {
                break;
            }

            foreach ($res['data'] as $row) {
                if (trim((string) ($row['BuyerCode'] ?? '')) === (string) $profile->buyer_code) {
                    $this->upsertBuyerRow($row, $visCode);
                    return [
                        'success' => true,
                        'message' => 'اطلاعات این مشتری از ویژن با موفقیت بروزرسانی شد.',
                    ];
                }
            }

            if (count($res['data']) < $pageSize) {
                break;
            }
            $pageNumber++;
        }

        return [
            'success' => false,
            'message' => "کد مشتری {$profile->buyer_code} در لیست ویزیتور {$visCode} یافت نشد.",
        ];
    }

    /**
     * Register a new CRM client in Vision ERP via Insert_Buyer_Mobile_Service.
     */
    public function pushClientToVision(Client $client): array
    {
        // Guard against duplicate creation
        if (!empty($client->vision_code)) {
            $existing = VisionClientProfile::where('vendor_id', $this->setting->vendor_id)
                ->where('buyer_code', $client->vision_code)
                ->first();
            if ($existing) {
                return [
                    'success' => true,
                    'buyer_code' => $client->vision_code,
                    'message' => "این مشتری قبلاً با کد {$client->vision_code} در ویژن ثبت شده است.",
                ];
            }
        }

        $normalizedPhone = $this->normalizePhone($client->phone);
        $nameParts = preg_split('/\s+/u', trim((string) $client->full_name), 2) ?: [];
        $firstName = $nameParts[0] ?? '';
        $surName = $nameParts[1] ?? ($nameParts[0] ?? 'مشتری');

        $defaultAddress = $client->addresses()->orderByDesc('is_default')->first();
        $visitorCode = (int) ($this->setting->default_visitor_code ?: 1);

        $params = [
            'FirstName' => $firstName,
            'SurName' => $surName,
            'SKH' => '1',
            'AddB' => (string) ($defaultAddress?->address ?? ''),
            'KindM' => '4',
            'CodeSF' => 1,
            'TBLO' => (string) ($client->full_name ?? ''),
            'Tel' => '',
            'Fax' => '',
            'Mobile' => $normalizedPhone !== '' ? $normalizedPhone : (string) ($client->phone ?? ''),
            'CodeAG' => '',
            'ComNo' => '',
            'PostalCode' => (string) ($defaultAddress?->postal_code ?? ''),
            'NP' => '',
            'Tozeh' => 'ثبت‌شده از CRM - شناسه: ' . $client->id,
            'X' => $defaultAddress?->lng !== null ? (string) $defaultAddress->lng : '',
            'Y' => $defaultAddress?->lat !== null ? (string) $defaultAddress->lat : '',
            'SourceData' => 'CRM',
            'CodeF' => 0,
            'NameF' => '',
            'ServerId' => 0,
            'Vaz' => 1,
            'CityCode' => 0,
            'MasirCode' => '',
            'GHK' => 0,
            'AccountNumbers' => '',
        ];

        $res = $this->client->callAction('Insert_Buyer_Mobile_Service', $params);
        if (!$res['success']) {
            return [
                'success' => false,
                'buyer_code' => null,
                'message' => 'خطا در ثبت مشتری در ویژن: ' . $res['message'],
            ];
        }

        $buyerCode = $this->extractReturnedBuyerCode($res['data']);
        if (!$buyerCode) {
            return [
                'success' => false,
                'buyer_code' => null,
                'message' => 'پاسخ معتبری از ویژن برای کد مشتری جدید دریافت نشد: ' . (is_string($res['data']) ? $res['data'] : json_encode($res['data'], JSON_UNESCAPED_UNICODE)),
            ];
        }

        $client->update(['vision_code' => $buyerCode]);

        VisionClientProfile::updateOrCreate(
            [
                'vendor_id' => $this->setting->vendor_id,
                'buyer_code' => $buyerCode,
            ],
            [
                'client_id' => $client->id,
                'is_primary' => true,
                'primary_visitor_code' => (string) $visitorCode,
                'visitor_codes' => [(string) $visitorCode],
                'vision_name' => $client->full_name,
                'first_name' => $firstName,
                'last_name' => $surName,
                'raw_mobile' => $client->phone,
                'normalized_mobile' => $this->isValidIranMobile($normalizedPhone) ? $normalizedPhone : null,
                'address' => $defaultAddress?->address,
                'postal_code' => $defaultAddress?->postal_code,
                'lat' => $defaultAddress?->lat,
                'lng' => $defaultAddress?->lng,
                'source_data' => 'CRM',
                'is_vision_active' => true,
                'last_pushed_at' => now(),
                'last_synced_at' => now(),
            ]
        );

        return [
            'success' => true,
            'buyer_code' => $buyerCode,
            'message' => "مشتری با موفقیت با کد طرف‌حساب {$buyerCode} در ویژن ثبت شد.",
        ];
    }

    /**
     * Update an existing client's non-empty info and location in Vision ERP.
     */
    public function updateClientInVision(Client $client, ?VisionClientProfile $profile = null): array
    {
        $buyerCode = (string) ($profile?->buyer_code ?: $client->vision_code ?: '');
        if ($buyerCode === '') {
            return [
                'success' => false,
                'message' => 'این مشتری هنوز کد طرف‌حساب ویژن ندارد. ابتدا آن را در ویژن ثبت کنید.',
            ];
        }

        $defaultAddress = $client->addresses()->orderByDesc('is_default')->first();
        $normalizedPhone = $this->normalizePhone($client->phone);
        $nameParts = preg_split('/\s+/u', trim((string) $client->full_name), 2) ?: [];

        $payload = array_filter([
            'BuyerCode' => $buyerCode,
            'FirstName' => $nameParts[0] ?? ($profile?->first_name ?? ''),
            'SurName' => $nameParts[1] ?? ($profile?->last_name ?? ''),
            'AddB' => $defaultAddress?->address ?: ($profile?->address ?? ''),
            'TBLO' => $profile?->shop_name ?: '',
            'Tel' => $profile?->tel ?: '',
            'Mobile' => $normalizedPhone !== '' ? $normalizedPhone : ($profile?->normalized_mobile ?? $profile?->raw_mobile ?? ''),
            'PostalCode' => $defaultAddress?->postal_code ?: ($profile?->postal_code ?? ''),
            'Tozeh' => $client->notes ?: '',
            'Lat' => $defaultAddress?->lat !== null ? (string) $defaultAddress->lat : ($profile?->lat !== null ? (string) $profile->lat : ''),
            'Long' => $defaultAddress?->lng !== null ? (string) $defaultAddress->lng : ($profile?->lng !== null ? (string) $profile->lng : ''),
            'Codekarbar' => (string) ($this->setting->default_visitor_code ?: '1'),
        ], fn($v) => $v !== null && $v !== '');

        $res = $this->client->callAction('Update_BuyerInfo_Json', [
            'inputStringJson' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ]);

        if (!$res['success']) {
            return [
                'success' => false,
                'message' => 'خطا در بروزرسانی اطلاعات مشتری در ویژن: ' . $res['message'],
            ];
        }

        if ($defaultAddress && $defaultAddress->lat !== null && $defaultAddress->lng !== null) {
            $this->client->callAction('Update_BuyerLocation_Json', [
                'inputStringJson' => json_encode([
                    'BuyerCode' => $buyerCode,
                    'Lat' => (string) $defaultAddress->lat,
                    'Long' => (string) $defaultAddress->lng,
                    'Code' => (string) ($this->setting->default_visitor_code ?: '1'),
                    'Type' => '1',
                ], JSON_UNESCAPED_UNICODE),
            ]);
        }

        if ($profile) {
            $profile->update(['last_pushed_at' => now()]);
        }

        return [
            'success' => true,
            'message' => "اطلاعات مشتری (کد {$buyerCode}) با موفقیت در ویژن بروزرسانی شد.",
        ];
    }

    /**
     * Extract BuyerCode from Insert_Buyer_Mobile_Service response formats.
     */
    protected function extractReturnedBuyerCode($data): ?string
    {
        if (is_numeric($data) && (int) $data > 0) {
            return (string) $data;
        }

        if (is_array($data)) {
            $code = $data['BuyerCode'] ?? $data['buyerCode'] ?? $data['Code'] ?? $data['code'] ?? $data['id'] ?? null;
            if ($code !== null && trim((string) $code) !== '' && (string) $code !== '0' && (string) $code !== '-1') {
                return trim((string) $code);
            }
        }

        if (is_string($data)) {
            $trimmed = trim($data);
            if ($trimmed !== '' && $trimmed !== '0' && $trimmed !== '-1' && !str_starts_with(strtolower($trimmed), 'error')) {
                if (preg_match('/^\d{3,}$/', $trimmed)) {
                    return $trimmed;
                }
            }
        }

        return null;
    }
}
