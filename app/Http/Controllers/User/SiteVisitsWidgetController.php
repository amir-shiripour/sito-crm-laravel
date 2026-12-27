<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\SiteVisitAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SiteVisitsWidgetController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * دریافت داده JSON آمار بازدید برای به‌روزرسانی پویا و تغییر بازه در ویجت داشبورد
     */
    public function widgetData(Request $request, SiteVisitAnalyticsService $analytics): JsonResponse
    {
        $range = $request->query('range');
        if ($range !== null && !in_array($range, SiteVisitAnalyticsService::VALID_RANGES, true)) {
            $range = '7d';
        }

        if ($request->boolean('refresh')) {
            $analytics->clearWidgetCache();
        }

        return response()->json($analytics->getWidgetSummary($range));
    }
}
