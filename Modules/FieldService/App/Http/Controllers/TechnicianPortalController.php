<?php

namespace Modules\FieldService\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\FieldService\App\Enums\OrderStatus;
use Modules\FieldService\App\Models\FieldServiceSetting;
use Modules\FieldService\App\Models\ServiceOrder;
use Modules\FieldService\App\Models\Technician;
use Modules\FieldService\App\Services\MapProviderService;
use Spatie\Permission\Models\Role;

class TechnicianPortalController extends Controller
{
    public function index(MapProviderService $mapProvider): View
    {
        $mapConfig = $mapProvider->getMapConfig();
        $coveredCities = FieldServiceSetting::getCoveredCitiesWithCoords();

        // Resolve authenticated user & linked technician record
        $user = auth()->user();
        $technician = null;

        if ($user && $user->hasRole('technician')) {
            $technician = Technician::where('user_id', $user->id)->first();

            // Fallback match by mobile if user_id was not linked yet
            if (!$technician && !empty($user->mobile)) {
                $technician = Technician::where('mobile', $user->mobile)->first();
                if ($technician) {
                    $technician->user_id = $user->id;
                    $technician->save();
                }
            }
        }

        $activeMission = null;
        $availableMissions = collect();
        $todayStats = [
            'completed_count' => 0,
            'net_earnings'    => 0,
            'rating'          => 0.0,
            'acceptance_rate' => 100,
        ];

        // If authenticated as a valid technician, load their cockpit data
        if ($technician) {
            // Guarantee coordinates for map placement (defaults to their operational city or Bابل)
            if (!$technician->lat || !$technician->lng) {
                $cityData = $coveredCities[$technician->city] ?? ['lat' => 36.5444, 'lng' => 52.6780];
                $technician->lat = $cityData['lat'] ?? 36.5444;
                $technician->lng = $cityData['lng'] ?? 52.6780;
            }

            // 1. Active Mission
            $activeMission = ServiceOrder::where('technician_id', $technician->id)
                ->whereIn('status', [
                    OrderStatus::ACCEPTED,
                    OrderStatus::EN_ROUTE,
                    OrderStatus::ARRIVED,
                    OrderStatus::IN_PROGRESS,
                    OrderStatus::INVOICE_PENDING
                ])
                ->with(['client', 'category', 'invoice.items'])
                ->latest()
                ->first();

            // 2. Available Missions Filtered by Technician's Skills, City, and Operational Radius
            if ($technician->is_online) {
                $techCategoryIds = $technician->categories()->pluck('field_service_categories.id')->toArray();
                
                $missionsQuery = ServiceOrder::whereIn('status', [OrderStatus::SEARCHING, OrderStatus::DISPATCHED])
                    ->whereNull('technician_id')
                    ->with(['client', 'category'])
                    ->latest();

                if (!empty($techCategoryIds)) {
                    $missionsQuery->whereIn('category_id', $techCategoryIds);
                }

                if (!empty($technician->city)) {
                    $missionsQuery->where(function ($q) use ($technician) {
                        $q->where('city', $technician->city)
                          ->orWhereNull('city');
                    });
                }

                $availableMissions = $missionsQuery->take(12)->get();

                // Calculate distance to technician for each available mission and filter by operational radius
                $techLat = (float) $technician->lat;
                $techLng = (float) $technician->lng;
                $maxRadius = (int) ($technician->operational_radius_km ?: \Modules\FieldService\App\Models\FieldServiceSetting::get('default_technician_radius_km', 25));

                $availableMissions = $availableMissions->map(function ($order) use ($techLat, $techLng) {
                    if ($order->lat && $order->lng) {
                        $order->distance_km = self::haversineDistance($techLat, $techLng, (float) $order->lat, (float) $order->lng);
                    } else {
                        $order->distance_km = null;
                    }
                    return $order;
                })->filter(function ($order) use ($maxRadius) {
                    return is_null($order->distance_km) || $order->distance_km <= $maxRadius;
                })->take(8)->values();
            } else {
                $availableMissions = collect();
            }

            // Real count of open searching/dispatched orders for offline status banner
            $realOpenQuery = ServiceOrder::whereIn('status', [OrderStatus::SEARCHING, OrderStatus::DISPATCHED])
                ->whereNull('technician_id');
            $techCategoryIds = $technician->categories()->pluck('field_service_categories.id')->toArray();
            if (!empty($techCategoryIds)) {
                $realOpenQuery->whereIn('category_id', $techCategoryIds);
            }
            if (!empty($technician->city)) {
                $realOpenQuery->where(function ($q) use ($technician) {
                    $q->where('city', $technician->city)
                      ->orWhereNull('city');
                });
            }
            $realOfflineOpenOrdersCount = $realOpenQuery->count();

            // 3. Today's stats
            $todayOrders = ServiceOrder::where('technician_id', $technician->id)
                ->whereDate('completed_at', today())
                ->where('status', OrderStatus::COMPLETED)
                ->with('invoice')
                ->get();

            $todayCompletedCount = $todayOrders->count();
            $todayEarnings = $todayOrders->sum(function ($order) {
                return $order->invoice ? ($order->invoice->total_amount * 0.85) : 0;
            });

            $todayStats = [
                'completed_count' => $todayCompletedCount,
                'net_earnings'    => round($todayEarnings),
                'rating'          => $technician->rating_avg ?? 0.0,
                'acceptance_rate' => $technician->acceptance_rate ?: 100,
            ];
        }

        if (!isset($realOfflineOpenOrdersCount)) {
            $realOfflineOpenOrdersCount = ServiceOrder::whereIn('status', [OrderStatus::SEARCHING, OrderStatus::DISPATCHED])
                ->whereNull('technician_id')
                ->count();
        }

        // Active database categories matching /user/fieldservice/categories
        $activeCategories = \Modules\FieldService\App\Models\Category::where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'slug', 'base_labor_fee', 'description'])
            ->toArray();

        $techSkills = [];
        if ($technician) {
            $techSkills = $technician->categories()
                ->where('is_active', true)
                ->get(['field_service_categories.id', 'field_service_categories.name', 'field_service_categories.base_labor_fee', 'field_service_categories.description'])
                ->toArray();
        }

        $isPendingApproval = $technician && $technician->status !== \Modules\FieldService\App\Enums\TechnicianStatus::ACTIVE;
        $hasPendingContract = $technician && $technician->hasPendingContract();
        $verificationSubmitted = $technician && !empty($technician->meta['verification_submitted']);

        $technicianAvatarUrl = null;
        if ($technician) {
            $techUser = $user ?: $technician->user;
            if (!empty($techUser?->profile_photo_path)) {
                $technicianAvatarUrl = $techUser->profile_photo_url;
            } elseif (!empty($technician->avatar)) {
                $technicianAvatarUrl = str_starts_with($technician->avatar, 'http')
                    ? $technician->avatar
                    : (str_starts_with($technician->avatar, 'storage/') || str_starts_with($technician->avatar, 'uploads/')
                        ? asset($technician->avatar)
                        : asset('storage/' . ltrim($technician->avatar, '/')));
            }
        }

        $appLogoUrl = null;
        if (class_exists(\Modules\Settings\Entities\Setting::class)) {
            $appLogoVal = \Modules\Settings\Entities\Setting::where('key', 'app_logo')->value('value');
            if (!empty($appLogoVal)) {
                $appLogoUrl = str_starts_with($appLogoVal, 'http')
                    ? $appLogoVal
                    : (str_starts_with($appLogoVal, 'storage/') || str_starts_with($appLogoVal, 'uploads/')
                        ? asset($appLogoVal)
                        : asset('storage/' . ltrim($appLogoVal, '/')));
            }
        }

        $technicianDisplayAvatarUrl = $technicianAvatarUrl ?: $appLogoUrl;

        $countdownEndAtMs = \Morilog\Jalali\Jalalian::fromFormat(
            'Y-m-d H:i:s',
            '1405-12-01 00:00:00',
            new \DateTimeZone('Asia/Tehran')
        )->toCarbon()->getTimestampMs();
        $serverNowMs = now('Asia/Tehran')->getTimestampMs();

        return view('fieldservice::technician.index', compact(
            'mapConfig',
            'technician',
            'activeMission',
            'availableMissions',
            'todayStats',
            'activeCategories',
            'techSkills',
            'isPendingApproval',
            'hasPendingContract',
            'verificationSubmitted',
            'technicianAvatarUrl',
            'technicianDisplayAvatarUrl',
            'realOfflineOpenOrdersCount',
            'countdownEndAtMs',
            'serverNowMs'
        ));
    }

    public function logout(): RedirectResponse
    {
        $user = auth()->user();
        if ($user) {
            $tech = Technician::where('user_id', $user->id)->first();
            if ($tech) {
                $tech->is_online = false;
                $tech->save();
            }
            auth()->logout();
            request()->session()->invalidate();
            request()->session()->regenerateToken();
        }

        return redirect()->route('fieldservice.technician');
    }

    /**
     * Calculate Great Circle distance between two coordinates in Kilometers
     */
    private static function haversineDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371; // km

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return round($earthRadius * $c, 1);
    }
}
