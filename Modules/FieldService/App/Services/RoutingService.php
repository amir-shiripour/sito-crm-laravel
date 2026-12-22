<?php

namespace Modules\FieldService\App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\FieldService\App\Models\FieldServiceSetting;

class RoutingService
{
    /**
     * Get road driving route with traffic-aware ETA when supported by configured provider.
     */
    public function getRoute(float $originLat, float $originLng, float $destLat, float $destLng): array
    {
        $cacheKey = sprintf('fs_route_v2_%s_%s_%s_%s', round($originLat, 4), round($originLng, 4), round($destLat, 4), round($destLng, 4));

        return Cache::remember($cacheKey, 120, function () use ($originLat, $originLng, $destLat, $destLng) {
            // 1. Try Map.ir Driving Route API (traffic-aware) if API key is configured
            $mapIrKey = FieldServiceSetting::get('map_map_ir_api_key', config('services.map_ir.api_key', env('MAP_IR_API_KEY', '')));
            if (!empty($mapIrKey)) {
                $mapIrRoute = $this->queryMapIr($originLat, $originLng, $destLat, $destLng, (string) $mapIrKey);
                if ($mapIrRoute) {
                    return $mapIrRoute;
                }
            }

            // 2. Try Neshan Driving Direction API (traffic-aware) if API key is configured
            $neshanKey = FieldServiceSetting::get('map_neshan_api_key', config('services.neshan.api_key', env('NESHAN_API_KEY', '')));
            if (!empty($neshanKey)) {
                $neshanRoute = $this->queryNeshan($originLat, $originLng, $destLat, $destLng, (string) $neshanKey);
                if ($neshanRoute) {
                    return $neshanRoute;
                }
            }

            // 3. Try OSRM Driving Route API (road geometry + estimated urban traffic buffer)
            $osrmRoute = $this->queryOsrm($originLat, $originLng, $destLat, $destLng);
            if ($osrmRoute) {
                return $osrmRoute;
            }

            // 4. Graceful fallback only if every road routing provider is unreachable
            $dist = round($this->haversine($originLat, $originLng, $destLat, $destLng) * 1.25, 1);
            $eta = max(2, (int) round(($dist / 25) * 60));

            return [
                'success'     => false,
                'provider'    => 'fallback',
                'has_traffic' => false,
                'coordinates' => [
                    [$originLat, $originLng],
                    [$destLat, $destLng],
                ],
                'distance_km' => $dist,
                'eta_minutes' => $eta,
                'eta_text'    => "حدود {$eta} دقیقه",
            ];
        });
    }

    /**
     * Query Map.ir driving route API (returns GeoJSON road coordinates and traffic-aware duration where supported).
     */
    private function queryMapIr(float $originLat, float $originLng, float $destLat, float $destLng, string $apiKey): ?array
    {
        try {
            $url = sprintf(
                'https://map.ir/routes/route/v1/driving/%s,%s;%s,%s?overview=full&geometries=geojson&alternatives=false',
                $originLng,
                $originLat,
                $destLng,
                $destLat
            );

            $response = Http::timeout(6)
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'Accept'    => 'application/json',
                ])
                ->get($url);

            if ($response->successful()) {
                $data = $response->json();
                $route = $data['routes'][0] ?? null;
                if ($route && !empty($route['geometry'])) {
                    $coords = $this->extractLeafletCoords($route['geometry']);
                    if (count($coords) > 1) {
                        $distanceMeters = (float) ($route['distance'] ?? 0);
                        $durationSeconds = (float) ($route['duration'] ?? 0);
                        $distanceKm = round($distanceMeters / 1000, 1);
                        // Apply gentle urban buffer if duration looks unrealistically short for city driving
                        $rawMin = $durationSeconds / 60;
                        $etaMinutes = max(2, (int) round($rawMin));

                        return [
                            'success'     => true,
                            'provider'    => 'map_ir',
                            'has_traffic' => true,
                            'coordinates' => $coords,
                            'distance_km' => $distanceKm,
                            'eta_minutes' => $etaMinutes,
                            'eta_text'    => "حدود {$etaMinutes} دقیقه",
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Map.ir route calculation error: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Query Neshan v4 direction API (real-time traffic).
     */
    private function queryNeshan(float $originLat, float $originLng, float $destLat, float $destLng, string $apiKey): ?array
    {
        try {
            $response = Http::timeout(6)
                ->withHeaders(['Api-Key' => $apiKey])
                ->get('https://api.neshan.org/v4/direction', [
                    'type'        => 'car',
                    'origin'      => "{$originLat},{$originLng}",
                    'destination' => "{$destLat},{$destLng}",
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $route = $data['routes'][0] ?? null;
                $leg = $route['legs'][0] ?? null;
                $encoded = $route['overview_polyline']['points'] ?? null;

                if ($leg && is_string($encoded) && $encoded !== '') {
                    $coords = $this->decodePolyline($encoded);
                    if (count($coords) > 1) {
                        $distanceMeters = (float) ($leg['distance']['value'] ?? 0);
                        $durationSeconds = (float) ($leg['duration']['value'] ?? 0);
                        $distanceKm = round($distanceMeters / 1000, 1);
                        $etaMinutes = max(2, (int) round($durationSeconds / 60));

                        return [
                            'success'     => true,
                            'provider'    => 'neshan',
                            'has_traffic' => true,
                            'coordinates' => $coords,
                            'distance_km' => $distanceKm,
                            'eta_minutes' => $etaMinutes,
                            'eta_text'    => "حدود {$etaMinutes} دقیقه",
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Neshan route calculation error: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Query OSRM driving route API (road geometry without live traffic; adds modest urban traffic factor).
     */
    private function queryOsrm(float $originLat, float $originLng, float $destLat, float $destLng): ?array
    {
        try {
            $url = sprintf(
                'https://router.project-osrm.org/route/v1/driving/%s,%s;%s,%s?overview=full&geometries=geojson',
                $originLng,
                $originLat,
                $destLng,
                $destLat
            );

            $response = Http::timeout(5)
                ->withHeaders(['User-Agent' => 'LaravelCRM-RoutingService/1.0'])
                ->get($url);

            if ($response->successful()) {
                $data = $response->json();
                if (($data['code'] ?? '') === 'Ok' && !empty($data['routes'][0]['geometry']['coordinates'])) {
                    $rawCoords = $data['routes'][0]['geometry']['coordinates'];
                    $leafletCoords = array_map(fn ($pt) => [(float) $pt[1], (float) $pt[0]], $rawCoords);

                    $distanceMeters = (float) ($data['routes'][0]['distance'] ?? 0);
                    $durationSeconds = (float) ($data['routes'][0]['duration'] ?? 0);
                    $distanceKm = round($distanceMeters / 1000, 1);
                    // Add 1.25 urban traffic multiplier since OSRM has no live traffic feed
                    $etaMinutes = max(2, (int) round(($durationSeconds * 1.25) / 60));

                    return [
                        'success'     => true,
                        'provider'    => 'osrm',
                        'has_traffic' => false,
                        'coordinates' => $leafletCoords,
                        'distance_km' => $distanceKm,
                        'eta_minutes' => $etaMinutes,
                        'eta_text'    => "حدود {$etaMinutes} دقیقه",
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('OSRM route calculation error: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Extract Leaflet [lat, lng] coordinates from either GeoJSON geometry or encoded polyline string.
     */
    private function extractLeafletCoords(mixed $geometry): array
    {
        if (is_array($geometry) && !empty($geometry['coordinates'])) {
            return array_map(fn ($pt) => [(float) $pt[1], (float) $pt[0]], $geometry['coordinates']);
        }

        if (is_string($geometry) && $geometry !== '') {
            return $this->decodePolyline($geometry);
        }

        return [];
    }

    /**
     * Decode Google-encoded polyline string into Leaflet [lat, lng] coordinate pairs.
     */
    private function decodePolyline(string $encoded): array
    {
        $length = strlen($encoded);
        $index = 0;
        $points = [];
        $lat = 0;
        $lng = 0;

        while ($index < $length) {
            $b = 0;
            $shift = 0;
            $result = 0;
            do {
                $b = ord($encoded[$index++]) - 63;
                $result |= ($b & 0x1f) << $shift;
                $shift += 5;
            } while ($b >= 0x20 && $index < $length);
            $dlat = (($result & 1) ? ~($result >> 1) : ($result >> 1));
            $lat += $dlat;

            $shift = 0;
            $result = 0;
            do {
                if ($index >= $length) {
                    break 2;
                }
                $b = ord($encoded[$index++]) - 63;
                $result |= ($b & 0x1f) << $shift;
                $shift += 5;
            } while ($b >= 0x20 && $index < $length);
            $dlng = (($result & 1) ? ~($result >> 1) : ($result >> 1));
            $lng += $dlng;

            $points[] = [$lat * 1e-5, $lng * 1e-5];
        }

        return $points;
    }

    private function haversine(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon / 2) * sin($dLon / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return $earthRadius * $c;
    }
}
