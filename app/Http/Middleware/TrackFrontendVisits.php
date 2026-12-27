<?php

namespace App\Http\Middleware;

use App\Services\SiteVisitTrackerService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrackFrontendVisits
{
    public function __construct(protected SiteVisitTrackerService $tracker)
    {
    }

    /**
     * هیچ سرباری پیش از ارسال پاسخ به مرورگر ایجاد نمی‌شود.
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    /**
     * ثبت آمار پس از ارسال کامل پاسخ HTTP به کاربر (Terminable Middleware)
     */
    public function terminate(Request $request, Response $response): void
    {
        $this->tracker->record($request, $response);
    }
}
