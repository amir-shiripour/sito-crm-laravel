<?php

namespace Modules\FieldService\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FieldService\App\Services\ReverseGeocodingService;

class ReverseGeocodeController extends Controller
{
    public function reverse(Request $request, ReverseGeocodingService $service): JsonResponse
    {
        $validated = $request->validate([
            'lat' => 'required|numeric',
            'lng' => 'required|numeric',
        ]);

        $result = $service->reverse((float) $validated['lat'], (float) $validated['lng']);

        return response()->json($result);
    }

    public function search(Request $request, ReverseGeocodingService $service): JsonResponse
    {
        $validated = $request->validate([
            'q'   => 'required|string|min:2|max:150',
            'lat' => 'nullable|numeric',
            'lng' => 'nullable|numeric',
        ]);

        $results = $service->search(
            $validated['q'],
            isset($validated['lat']) ? (float) $validated['lat'] : null,
            isset($validated['lng']) ? (float) $validated['lng'] : null
        );

        return response()->json(['results' => $results]);
    }

    /**
     * Approximate IP-based geolocation fallback when browser GPS is unavailable (e.g. non-HTTPS dev/LAN).
     */
    public function ipLocation(Request $request): JsonResponse
    {
        $clientIp = $request->ip();
        $isPrivate = !$clientIp || filter_var($clientIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        $cacheKey = 'fs_ip_loc_' . ($isPrivate ? 'self' : md5($clientIp));

        $payload = \Illuminate\Support\Facades\Cache::remember($cacheKey, 900, function () use ($clientIp, $isPrivate) {
            $url = $isPrivate
                ? 'http://ip-api.com/json/?fields=status,lat,lon,city,countryCode'
                : "http://ip-api.com/json/{$clientIp}?fields=status,lat,lon,city,countryCode";

            try {
                $res = \Illuminate\Support\Facades\Http::timeout(2)->get($url);
                if ($res->successful()) {
                    $data = $res->json();
                    if (($data['status'] ?? '') === 'success' && isset($data['lat'], $data['lon'])) {
                        $lat = (float)$data['lat'];
                        $lng = (float)$data['lon'];
                        if ($lat >= 24.0 && $lat <= 40.0 && $lng >= 44.0 && $lng <= 64.0) {
                            return [
                                'lat'    => $lat,
                                'lng'    => $lng,
                                'city'   => $data['city'] ?? null,
                                'source' => 'ip',
                            ];
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Fall back to default covered city coordinates
            }

            $cities = \Modules\FieldService\App\Models\FieldServiceSetting::getCoveredCitiesWithCoords();
            $firstName = array_key_first($cities) ?? 'بابل';
            $firstCoords = $cities[$firstName] ?? ['lat' => 36.5444, 'lng' => 52.6780];

            return [
                'lat'    => (float)($firstCoords['lat'] ?? 36.5444),
                'lng'    => (float)($firstCoords['lng'] ?? 52.6780),
                'city'   => $firstName,
                'source' => 'default_city',
            ];
        });

        return response()->json($payload);
    }
}
