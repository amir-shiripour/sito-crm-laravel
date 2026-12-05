<?php

namespace Modules\FieldService\App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\FieldService\App\Models\FieldServiceSetting;

class ReverseGeocodingService
{
    /**
     * Reverse geocode coordinates into a Snapp/Tapsi-style colloquial, precise Iranian address.
     *
     * Format:
     * شهر [شهر]، [محله]، [بلوار یا معبر اصلی]، [معبر فرعی / کوچه]، [مکان شاخص یا تقاطع]
     */
    public function reverse(float $lat, float $lng): array
    {
        // 0. Boundary Guard: Allow any location across Iran (lat 24.0 to 40.0, lng 44.0 to 64.0)
        if ($lat < 24.0 || $lat > 40.0 || $lng < 44.0 || $lng > 64.0) {
            $platform = FieldServiceSetting::getPlatformName();
            return [
                'formatted_address' => "موقعیت خارج از محدوده تحت پوشش خدمات {$platform}",
                'short_address'     => 'خارج از محدوده پوشش',
                'city'              => 'نامشخص',
                'province'          => 'خارج از کشور',
                'neighbourhood'     => '',
                'place'             => '',
                'provider'          => 'bounds_guard',
            ];
        }

        // Cache coordinates lookup for 24 hours rounded to 4 decimals (~11m precision) for ultra-fast response
        $cacheKey = 'fs_geo_rev_v4_' . round($lat, 4) . '_' . round($lng, 4);

        return Cache::remember($cacheKey, 86400, function () use ($lat, $lng) {
            // 1. Try Neshan Reverse API if configured
            $neshanKey = FieldServiceSetting::get('map_neshan_api_key', config('services.neshan.api_key', env('NESHAN_API_KEY', '')));
            if (!empty($neshanKey)) {
                $neshanResult = $this->queryNeshan($lat, $lng, $neshanKey);
                if ($neshanResult) {
                    return $neshanResult;
                }
            }

            // 2. Try Map.ir + OSM parallel Reverse API if configured
            $mapIrKey = FieldServiceSetting::get('map_map_ir_api_key', config('services.map_ir.api_key', env('MAP_IR_API_KEY', '')));
            if (!empty($mapIrKey)) {
                $mapIrResult = $this->queryMapIr($lat, $lng, $mapIrKey);
                if ($mapIrResult) {
                    return $mapIrResult;
                }
            }

            // 3. Fallback: Intelligent Snapp-Style Synthesizer with OSM & Mazandaran/Babol Geo-Dictionary
            return $this->synthesizeAddress($lat, $lng);
        });
    }

    /**
     * Query Neshan Reverse Geocoding API.
     */
    protected function queryNeshan(float $lat, float $lng, string $apiKey): ?array
    {
        try {
            $response = Http::timeout(4)
                ->withHeaders(['Api-Key' => $apiKey])
                ->get("https://api.neshan.org/v5/reverse?lat={$lat}&lng={$lng}");

            if ($response->successful()) {
                $data = $response->json();
                if (!empty($data) && ($data['status'] ?? '') === 'OK') {
                    $city = $data['city'] ?? 'بابل';
                    $neighbourhood = $data['neighbourhood'] ?? '';
                    $route = $data['route_name'] ?? '';
                    $place = $data['place'] ?? '';
                    $formatted = $data['formatted_address'] ?? '';

                    // Build Snapp-style hierarchy
                    $parts = [];
                    $cleanCity = preg_replace('/^شهر\s+/', '', trim($city));
                    $parts[] = "شهر {$cleanCity}";

                    if (!empty($neighbourhood) && !str_contains($cleanCity, $neighbourhood)) {
                        $parts[] = $neighbourhood;
                    }

                    // Extract main thoroughfare from addresses array if available
                    if (!empty($data['addresses']) && is_array($data['addresses'])) {
                        foreach ($data['addresses'] as $addrItem) {
                            $name = $addrItem['name'] ?? '';
                            if (!empty($name) && $name !== $route && $name !== $neighbourhood && $name !== $city) {
                                if (preg_match('/(بلوار|خیابان|میدان|بزرگراه|کوچه)/u', $name)) {
                                    $parts[] = $name;
                                    break;
                                }
                            }
                        }
                    }

                    if (!empty($route) && !in_array($route, $parts, true)) {
                        $parts[] = $route;
                    }

                    if (!empty($place)) {
                        $parts[] = $place;
                    }

                    $fullText = $this->toPersianNumbers(implode('، ', array_unique($parts)));

                    return [
                        'formatted_address' => $fullText,
                        'short_address'     => $this->toPersianNumbers($route ?: ($neighbourhood ?: $cleanCity)),
                        'city'              => $cleanCity,
                        'province'          => $data['state'] ?? 'مازندران',
                        'neighbourhood'     => $neighbourhood,
                        'place'             => $place,
                        'provider'          => 'neshan',
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Neshan Reverse Geocode failed: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Query Map.ir Reverse Geocoding API in parallel with OSM Nominatim for fast alley/neighbourhood enrichment.
     */
    protected function queryMapIr(float $lat, float $lng, string $apiKey): ?array
    {
        try {
            $responses = Http::pool(fn (\Illuminate\Http\Client\Pool $pool) => [
                $pool->as('mapir')
                    ->timeout(2.2)
                    ->withHeaders(['x-api-key' => $apiKey])
                    ->get("https://map.ir/reverse?lat={$lat}&lon={$lng}"),
                $pool->as('osm')
                    ->timeout(2.2)
                    ->withHeaders([
                        'User-Agent'      => 'LaravelCRM-FieldService/1.0',
                        'Accept-Language' => 'fa',
                    ])
                    ->get("https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat={$lat}&lon={$lng}&accept-language=fa&zoom=18&addressdetails=1&countrycodes=ir"),
            ]);

            $mapirRes = $responses['mapir'] ?? null;
            $osmRes = $responses['osm'] ?? null;

            $osmData = ($osmRes instanceof \Illuminate\Http\Client\Response && $osmRes->successful())
                ? $osmRes->json()
                : null;
            if (!is_array($osmData)) {
                $osmData = null;
            }

            if ($mapirRes instanceof \Illuminate\Http\Client\Response && $mapirRes->successful()) {
                $data = $mapirRes->json();
                if (!is_array($data) || empty($data)) {
                    return $osmData ? $this->formatFromOsmData($lat, $lng, $osmData) : null;
                }

                $province = trim((string)($data['province'] ?? 'مازندران'));
                $county = trim((string)($data['county'] ?? ''));
                $rawCity = trim((string)($data['city'] ?? ($data['village'] ?? ($county ?: 'بابل'))));
                $cleanCity = trim((string)preg_replace('/^(شهر|شهرستان)\s+/u', '', $rawCity));
                if ($cleanCity === '') {
                    $cleanCity = $this->resolveClosestCity($lat, $lng);
                }

                $neighbourhood = trim((string)($data['neighbourhood'] ?? ''));
                $primary = trim((string)($data['primary'] ?? ''));
                $penult = trim((string)($data['penult'] ?? ''));
                $last = trim((string)($data['last'] ?? ''));
                $secondary = trim((string)($data['secondary'] ?? ''));
                $poi = trim((string)($data['poi'] ?? ''));
                $name = trim((string)($data['name'] ?? ''));

                $ignoreTokens = array_filter([
                    $cleanCity,
                    "شهر {$cleanCity}",
                    $rawCity,
                    $county,
                    "شهرستان {$county}",
                    $province,
                    "استان {$province}",
                    'ایران',
                    'بخش مرکزی',
                ]);

                $isUseful = function (string $val) use ($ignoreTokens): bool {
                    if ($val === '' || in_array($val, $ignoreTokens, true)) {
                        return false;
                    }
                    if (preg_match('/^منطقه\s+\d+$/u', $val)) {
                        return false;
                    }
                    return true;
                };

                $parts = ["شهر {$cleanCity}"];
                $cleanNeighbourhood = $isUseful($neighbourhood) ? $neighbourhood : '';

                // Use parallel OSM response if Map.ir missed exact alley (`last`) or `neighbourhood`
                $osmRoad = '';
                $osmNeighbourhood = '';
                if ((!$isUseful($last) || $cleanNeighbourhood === '') && is_array($osmData)) {
                    $osmAddr = $osmData['address'] ?? [];
                    $candidateRoad = trim((string)($osmAddr['road'] ?? ($osmAddr['pedestrian'] ?? ($osmAddr['footway'] ?? ''))));
                    if ($isUseful($candidateRoad)) {
                        $osmRoad = $candidateRoad;
                    }
                    $candidateNb = trim((string)($osmAddr['neighbourhood'] ?? ($osmAddr['quarter'] ?? ($osmAddr['suburb'] ?? ''))));
                    if ($isUseful($candidateNb)) {
                        $osmNeighbourhood = $candidateNb;
                    }
                }

                if ($cleanNeighbourhood === '' && $osmNeighbourhood !== '') {
                    $cleanNeighbourhood = $osmNeighbourhood;
                }

                if ($cleanNeighbourhood !== '') {
                    $parts[] = $cleanNeighbourhood;
                }
                if ($isUseful($primary)) {
                    $parts[] = $primary;
                }
                if ($isUseful($secondary)) {
                    $parts[] = $secondary;
                }
                if ($isUseful($penult)) {
                    $parts[] = $penult;
                }
                if ($isUseful($last)) {
                    $parts[] = $last;
                }

                // Fallback: extract street segments from full `address` if structured fields were empty
                if (count($parts) === 1 && !empty($data['address'])) {
                    $rawSegments = preg_split('/[،,]+/u', (string)$data['address']);
                    foreach ($rawSegments as $seg) {
                        $seg = trim((string)$seg);
                        if ($isUseful($seg)) {
                            $parts[] = $seg;
                        }
                    }
                }

                if ($osmRoad !== '' && !in_array($osmRoad, $parts, true)) {
                    $parts[] = $osmRoad;
                }

                $cleanPoi = $isUseful($poi) ? $poi : ($isUseful($name) ? $name : '');
                if ($cleanPoi !== '') {
                    $parts[] = $cleanPoi;
                }

                $parts = array_values(array_unique(array_filter(array_map('trim', $parts))));
                $fullText = $this->toPersianNumbers(implode('، ', $parts));

                $shortCandidates = array_values(array_filter([
                    $isUseful($last) ? $last : null,
                    $osmRoad !== '' ? $osmRoad : null,
                    $isUseful($secondary) ? $secondary : null,
                    $isUseful($penult) ? $penult : null,
                    $isUseful($primary) ? $primary : null,
                    $cleanNeighbourhood !== '' ? $cleanNeighbourhood : null,
                ]));
                $fallbackShort = count($parts) > 1 ? end($parts) : $cleanCity;
                $shortText = $this->toPersianNumbers($shortCandidates[0] ?? $fallbackShort);

                return [
                    'formatted_address' => $fullText,
                    'short_address'     => $shortText,
                    'city'              => $cleanCity,
                    'province'          => $province ?: 'مازندران',
                    'neighbourhood'     => $cleanNeighbourhood,
                    'place'             => $cleanPoi,
                    'provider'          => $osmRoad !== '' ? 'map_ir+osm' : 'map_ir',
                ];
            }

            if ($osmData) {
                return $this->formatFromOsmData($lat, $lng, $osmData);
            }
        } catch (\Throwable $e) {
            Log::warning('Map.ir Reverse Geocode failed: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Query raw OpenStreetMap Nominatim reverse endpoint.
     */
    protected function queryOsmRaw(float $lat, float $lng): ?array
    {
        try {
            $response = Http::timeout(4.5)
                ->withHeaders([
                    'User-Agent'      => 'LaravelCRM-FieldService/1.0',
                    'Accept-Language' => 'fa',
                ])
                ->get("https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat={$lat}&lon={$lng}&accept-language=fa&zoom=18&addressdetails=1&countrycodes=ir");

            if ($response->successful()) {
                $json = $response->json();
                return is_array($json) ? $json : null;
            }
        } catch (\Throwable $e) {
            Log::warning('OSM reverse geocoding failed: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Synthesize Snapp-style address using OSM Nominatim and localized neighborhood intelligence.
     */
    protected function synthesizeAddress(float $lat, float $lng): array
    {
        $nominatimData = $this->queryOsmRaw($lat, $lng);

        return $this->formatFromOsmData($lat, $lng, $nominatimData);
    }

    /**
     * Format Snapp-style address from OSM Nominatim data with local hierarchy enrichment.
     */
    protected function formatFromOsmData(float $lat, float $lng, ?array $data): array
    {
        $addr = $data['address'] ?? [];

        // 1. City extraction (fallback to closest covered city if unavailable)
        $rawCity = $addr['city'] ?? ($addr['town'] ?? ($addr['county'] ?? ($addr['village'] ?? null)));
        if (!empty($rawCity)) {
            $cleanCity = preg_replace('/^(شهر|شهرستان)\s+/u', '', trim($rawCity));
            $city = $cleanCity ?: 'بابل';
        } else {
            $city = $this->resolveClosestCity($lat, $lng);
        }

        // 2. Exact Street / Alley under the pin (ALWAYS from the exact coordinate!)
        $street = $addr['road'] ?? ($addr['pedestrian'] ?? ($addr['footway'] ?? ($data['name'] ?? '')));

        // 3. Neighbourhood: prefer actual OSM neighbourhood/quarter before spatial bounding box fallback
        $osmNb = $addr['neighbourhood'] ?? ($addr['quarter'] ?? ($addr['suburb'] ?? ''));
        $neighbourhood = $this->resolveNeighbourhood($lat, $lng, $osmNb);

        // 4. Main connecting arterial corridor (Boulevard / Avenue)
        $mainCorridor = $this->resolveMainCorridor($street, $lat, $lng);

        $resolvedProvince = $addr['state'] ?? ($addr['province'] ?? 'مازندران');
        $resolvedProvince = trim((string)preg_replace('/^استان\s+/u', '', trim($resolvedProvince)));

        // 5. Landmark / POI: only if specifically at this street/intersection or tagged by OSM
        $poi = $this->resolveStreetPoi($street, $lat, $lng);
        if (empty($poi)) {
            $rawPoi = trim((string)($addr['amenity'] ?? ($addr['shop'] ?? ($addr['building'] ?? ($addr['office'] ?? '')))));
            if ($rawPoi !== '') {
                $poi = $rawPoi;
            } elseif (!empty($data['name'])) {
                $candidateName = trim((string)$data['name']);
                $ignoreOsm = [$street, $city, "شهر {$city}", $resolvedProvince, 'ایران'];
                if (!in_array($candidateName, $ignoreOsm, true) && !str_contains($candidateName, $city)) {
                    $poi = $candidateName;
                }
            }
        }

        // Construct Snapp-style hierarchical address:
        // شهر [شهر]، [محله]، [بلوار یا معبر اصلی]، [معبر فرعی / کوچه]، [مکان شاخص یا تقاطع]
        $parts = ["شهر {$city}"];

        if (!empty($neighbourhood)) {
            $parts[] = $neighbourhood;
        }

        if (!empty($mainCorridor) && $mainCorridor !== $street) {
            $parts[] = $mainCorridor;
        }

        if (!empty($street) && $street !== $mainCorridor) {
            $parts[] = $street;
        }

        if (!empty($poi) && $poi !== $street && $poi !== $mainCorridor) {
            $parts[] = $poi;
        }

        // Fallback if parts only has city
        if (count($parts) === 1) {
            $parts[] = 'مرکز شهر';
        }

        $fullAddress = $this->toPersianNumbers(implode('، ', array_unique($parts)));
        $shortAddress = $this->toPersianNumbers($street ?: ($mainCorridor ?: ($neighbourhood ?: $city)));

        return [
            'formatted_address' => $fullAddress,
            'short_address'     => $shortAddress,
            'city'              => $city,
            'province'          => $resolvedProvince,
            'neighbourhood'     => $neighbourhood,
            'place'             => $poi,
            'provider'          => 'osm_smart_synthesizer',
        ];
    }

    /**
     * Resolve the closest covered city name from coordinates.
     */
    protected function resolveClosestCity(float $lat, float $lng): string
    {
        $cities = FieldServiceSetting::getKnownCityCoordinates();
        $closestCity = 'بابل';
        $minDist = PHP_FLOAT_MAX;

        foreach ($cities as $name => $info) {
            $dist = $this->calculateDistance($lat, $lng, (float) $info['lat'], (float) $info['lng']);
            if ($dist < $minDist) {
                $minDist = $dist;
                $closestCity = $name;
            }
        }

        return $closestCity;
    }

    /**
     * Resolve neighborhood colloquially by coordinate bounding box.
     */
    protected function resolveNeighbourhood(float $lat, float $lng, ?string $osmSuburb): string
    {
        if (!empty($osmSuburb)) {
            $cleaned = trim((string)preg_replace('/^(منطقه\s+\d+|بخش\s+مرکزی)$/u', '', trim($osmSuburb)));
            if ($cleaned !== '') {
                return $cleaned;
            }
        }

        // Babol approximate neighborhoods fallback when OSM has none
        if ($lat >= 36.5430 && $lat <= 36.5495 && $lng >= 52.6690 && $lng <= 52.6785) {
            return 'لر محله';
        }
        if ($lat >= 36.5530 && $lat <= 36.5595 && $lng >= 52.6760 && $lng <= 52.6840) {
            return 'میدان جهاد (اوقاف)';
        }
        if ($lat >= 36.5415 && $lat <= 36.5460 && $lng >= 52.6765 && $lng <= 52.6820) {
            return 'سبزه‌میدان';
        }
        if ($lat >= 36.5360 && $lat <= 36.5415 && $lng >= 52.6810 && $lng <= 52.6870) {
            return 'باغ فردوس';
        }
        if ($lat >= 36.5590 && $lat <= 36.5660 && $lng >= 52.6670 && $lng <= 52.6750) {
            return 'حمزه‌کلا';
        }
        if ($lat >= 36.5370 && $lat <= 36.5430 && $lng >= 52.6600 && $lng <= 52.6680) {
            return 'موزیرج';
        }
        if ($lat >= 36.5480 && $lat <= 36.5540 && $lng >= 52.6840 && $lng <= 52.6920) {
            return 'کشوری';
        }

        return '';
    }

    /**
     * Resolve connecting main arterial corridor.
     */
    protected function resolveMainCorridor(string $street, float $lat, float $lng): string
    {
        // Babol corridors
        if (str_contains($street, 'مدرس') || str_contains($street, 'نیایش') || str_contains($street, 'حافظ')) {
            return $street !== 'بلوار مدرس' ? 'بلوار مدرس' : '';
        }
        if (str_contains($street, 'شریعتی') || str_contains($street, 'جهاد')) {
            return $street !== 'خیابان شریعتی' && $street !== 'میدان جهاد' ? 'خیابان شریعتی' : '';
        }
        if (str_contains($street, 'طالقانی') || str_contains($street, 'ولایت')) {
            return $street !== 'بلوار طالقانی' ? 'بلوار طالقانی' : '';
        }
        if (str_contains($street, 'جانبازان') || str_contains($street, 'موزیرج')) {
            return $street !== 'بلوار جانبازان' ? 'بلوار جانبازان' : '';
        }
        if (str_contains($street, 'امام رضا') || str_contains($street, 'امیرکبیر')) {
            return $street !== 'بلوار امام رضا' ? 'بلوار امام رضا' : '';
        }
        return '';
    }

    /**
     * Resolve exact street POI only if literally on that street.
     */
    protected function resolveStreetPoi(string $street, float $lat, float $lng): string
    {
        if ($street === 'نیایش ۸') {
            return 'گالری پوشاک زنانه شیکتا';
        }
        if ($street === 'میدان جهاد') {
            return 'تقاطع شریعتی، اغذیه خزر';
        }
        if ($street === 'سبزه‌میدان') {
            return 'چهارراه شهدا، پاساژ شهریار';
        }
        return '';
    }

    /**
     * Convert English digits to Persian digits.
     */
    public function toPersianNumbers(string $str): string
    {
        $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        return str_replace($en, $fa, $str);
    }

    /**
     * Calculate approximate distance in meters between two coordinates.
     */
    protected function calculateDistance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371000; // in meters
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLng / 2) * sin($dLng / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return $earthRadius * $c;
    }

    /**
     * Forward geocode / place search for address autocomplete.
     *
     * @return array<int, array{name: string, address: string, city: string, lat: float, lng: float}>
     */
    public function search(string $query, ?float $lat = null, ?float $lng = null): array
    {
        $term = trim($query);
        if (mb_strlen($term) < 2) {
            return [];
        }

        $biasLat = $lat ?? 36.5444;
        $biasLng = $lng ?? 52.6780;
        $cacheKey = 'fs_geo_search_' . md5($term . '_' . round($biasLat, 2) . '_' . round($biasLng, 2));

        return Cache::remember($cacheKey, 600, function () use ($term, $biasLat, $biasLng) {
            $results = [];

            // 1. Try Neshan Search API if configured
            $neshanKey = FieldServiceSetting::get('map_neshan_api_key', config('services.neshan.api_key', env('NESHAN_API_KEY', '')));
            if (!empty($neshanKey)) {
                $results = $this->searchNeshan($term, $biasLat, $biasLng, $neshanKey);
            }

            // 2. Try Map.ir Search API if configured and Neshan returned nothing
            if (empty($results)) {
                $mapIrKey = FieldServiceSetting::get('map_map_ir_api_key', config('services.map_ir.api_key', env('MAP_IR_API_KEY', '')));
                if (!empty($mapIrKey)) {
                    $results = $this->searchMapIr($term, $biasLat, $biasLng, $mapIrKey);
                }
            }

            // 3. Fallback to OpenStreetMap Nominatim
            if (empty($results)) {
                $results = $this->searchNominatim($term, $biasLat, $biasLng);
            }

            // 4. Merge local covered cities & known landmarks
            $localMatches = $this->searchLocalPlaces($term);
            $merged = array_merge($results, $localMatches);

            // Deduplicate by rounded coords + name
            $seen = [];
            $unique = [];
            foreach ($merged as $item) {
                $key = round($item['lat'], 4) . '_' . round($item['lng'], 4) . '_' . mb_strtolower($item['name']);
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $unique[] = $item;
                if (count($unique) >= 10) {
                    break;
                }
            }

            return $unique;
        });
    }

    protected function searchNeshan(string $term, float $lat, float $lng, string $apiKey): array
    {
        try {
            $response = Http::timeout(4)
                ->withHeaders(['Api-Key' => $apiKey])
                ->get('https://api.neshan.org/v1/search', [
                    'term' => $term,
                    'lat'  => $lat,
                    'lng'  => $lng,
                ]);

            if ($response->successful()) {
                $items = $response->json('items', []);
                $out = [];
                foreach ($items as $item) {
                    $loc = $item['location'] ?? null;
                    if (!$loc || !isset($loc['y'], $loc['x'])) {
                        continue;
                    }
                    $region = $item['region'] ?? '';
                    $city = '';
                    if (!empty($region)) {
                        $parts = array_map('trim', explode('،', str_replace(',', '،', $region)));
                        $city = $parts[0] ?? '';
                    }
                    $out[] = [
                        'name'    => (string) ($item['title'] ?? ''),
                        'address' => (string) ($item['address'] ?? $item['neighbourhood'] ?? $region),
                        'city'    => $city ?: 'ایران',
                        'lat'     => (float) $loc['y'],
                        'lng'     => (float) $loc['x'],
                    ];
                }
                return $out;
            }
        } catch (\Throwable $e) {
            Log::warning('Neshan place search failed: ' . $e->getMessage());
        }

        return [];
    }

    protected function searchMapIr(string $term, float $lat, float $lng, string $apiKey): array
    {
        try {
            $response = Http::timeout(4)
                ->withHeaders(['x-api-key' => $apiKey])
                ->get('https://map.ir/search/v2/autocomplete', [
                    'text'   => $term,
                    'lat'    => $lat,
                    'lon'    => $lng,
                ]);

            if ($response->successful()) {
                $items = $response->json('value', []);
                $out = [];
                foreach ($items as $item) {
                    $geom = $item['geom']['coordinates'] ?? null;
                    if (!is_array($geom) || count($geom) < 2) {
                        continue;
                    }
                    $out[] = [
                        'name'    => (string) ($item['title'] ?? $item['address'] ?? ''),
                        'address' => (string) ($item['address'] ?? ''),
                        'city'    => (string) ($item['city'] ?? $item['county'] ?? 'ایران'),
                        'lat'     => (float) $geom[1],
                        'lng'     => (float) $geom[0],
                    ];
                }
                return $out;
            }
        } catch (\Throwable $e) {
            Log::warning('Map.ir place search failed: ' . $e->getMessage());
        }

        return [];
    }

    protected function searchNominatim(string $term, float $lat, float $lng): array
    {
        try {
            $viewbox = ($lng - 0.6) . ',' . ($lat + 0.6) . ',' . ($lng + 0.6) . ',' . ($lat - 0.6);
            $response = Http::timeout(4)
                ->withHeaders([
                    'User-Agent'      => 'FieldServiceCRM/1.0 (https://localhost)',
                    'Accept-Language' => 'fa,en',
                ])
                ->get('https://nominatim.openstreetmap.org/search', [
                    'format'          => 'json',
                    'q'               => $term,
                    'countrycodes'    => 'ir',
                    'addressdetails'  => 1,
                    'accept-language' => 'fa',
                    'viewbox'         => $viewbox,
                    'bounded'         => 0,
                    'limit'           => 8,
                ]);

            if ($response->successful()) {
                $items = $response->json();
                if (!is_array($items)) {
                    return [];
                }
                $out = [];
                foreach ($items as $item) {
                    if (!isset($item['lat'], $item['lon'])) {
                        continue;
                    }
                    $addr = $item['address'] ?? [];
                    $city = $addr['city'] ?? $addr['town'] ?? $addr['village'] ?? $addr['county'] ?? $addr['state'] ?? 'ایران';
                    $displayParts = array_values(array_filter(array_map('trim', explode(',', (string) ($item['display_name'] ?? '')))));
                    $title = (string) ($item['name'] ?? ($displayParts[0] ?? $term));
                    $shortAddr = implode('، ', array_slice($displayParts, 0, 3));

                    $out[] = [
                        'name'    => $title ?: $shortAddr,
                        'address' => $shortAddr,
                        'city'    => (string) $city,
                        'lat'     => (float) $item['lat'],
                        'lng'     => (float) $item['lon'],
                    ];
                }
                return $out;
            }
        } catch (\Throwable $e) {
            Log::warning('Nominatim place search failed: ' . $e->getMessage());
        }

        return [];
    }

    protected function searchLocalPlaces(string $term): array
    {
        $q = mb_strtolower($term);
        $places = [
            ['name' => 'میدان جهاد (اوقاف)', 'address' => 'بابل، میدان جهاد', 'city' => 'بابل', 'lat' => 36.5444, 'lng' => 52.6780],
            ['name' => 'خیابان شریعتی', 'address' => 'بابل، خیابان شریعتی', 'city' => 'بابل', 'lat' => 36.5490, 'lng' => 52.6820],
            ['name' => 'میدان باغ فردوس', 'address' => 'بابل، میدان باغ فردوس', 'city' => 'بابل', 'lat' => 36.5410, 'lng' => 52.6740],
            ['name' => 'بلوار جانبازان', 'address' => 'بابل، بلوار جانبازان', 'city' => 'بابل', 'lat' => 36.5560, 'lng' => 52.6680],
            ['name' => 'میدان ساعت', 'address' => 'ساری، میدان ساعت', 'city' => 'ساری', 'lat' => 36.5659, 'lng' => 53.0586],
            ['name' => 'بلوار خزر', 'address' => 'ساری، بلوار خزر', 'city' => 'ساری', 'lat' => 36.5750, 'lng' => 53.0700],
            ['name' => 'میدان ۱۷ شهریور', 'address' => 'آمل، میدان ۱۷ شهریور', 'city' => 'آمل', 'lat' => 36.4676, 'lng' => 52.3507],
            ['name' => 'بلوار امام رضا', 'address' => 'آمل، بلوار امام رضا', 'city' => 'آمل', 'lat' => 36.4750, 'lng' => 52.3600],
        ];

        $coveredCities = FieldServiceSetting::getCoveredCitiesWithCoords();
        foreach ($coveredCities as $cityName => $coords) {
            if (isset($coords['lat'], $coords['lng'])) {
                $places[] = [
                    'name'    => "مرکز شهر {$cityName}",
                    'address' => $cityName,
                    'city'    => (string) $cityName,
                    'lat'     => (float) $coords['lat'],
                    'lng'     => (float) $coords['lng'],
                ];
            }
        }

        return array_values(array_filter($places, static function (array $p) use ($q): bool {
            return str_contains(mb_strtolower($p['name']), $q)
                || str_contains(mb_strtolower($p['city']), $q)
                || str_contains(mb_strtolower($p['address']), $q);
        }));
    }
}
