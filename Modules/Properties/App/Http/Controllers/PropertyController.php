<?php

namespace Modules\Properties\App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Modules\Properties\Entities\Property;
use Modules\Properties\Entities\PropertyAttribute;
use Modules\Properties\Entities\PropertySetting;
use Modules\Properties\Entities\PropertyCategory;
use Modules\Properties\Entities\PropertyBuilding;
use Modules\Properties\Entities\PropertyRentalBooking;
use Modules\Properties\Services\RentalBookingService;
use Modules\Clients\Entities\Client;
use Modules\Clients\Entities\ClientForm;
use Modules\Properties\Services\RentalPublicService;
use Morilog\Jalali\Jalalian;
use Morilog\Jalali\CalendarUtils;
use App\Services\GapGPTService;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class PropertyController extends Controller
{
    public function index(Request $request)
    {
        if (!auth()->check()) {
            if (PropertySetting::get('restrict_public_index_guests', 0)) {
                return redirect()->route('login')->with('error', 'برای مشاهده لیست املاک ابتدا باید وارد سیستم شوید.');
            }
        }

        $isLafoorTheme = false;
        try {
            $themeChain = app(\App\Services\ThemeManager::class)->getThemeChain();
            $isLafoorTheme = in_array('mrvilalafoor', $themeChain, true);
        } catch (\Throwable $e) {}

        // Start with the visibleToUser scope (or strict publishedAndApproved for mrvilalafoor storefront)
        $query = $isLafoorTheme
            ? Property::publishedAndApproved()
            : Property::visibleToUser()->where('publication_status', 'published');

        $query->whereHas('status', function ($q) {
                $q->where('show_in_crm', true);
            })
            ->with(['status', 'attributeValues', 'category', 'categories', 'building', 'rentalConfig', 'host', 'images']);

        // Check if user has permission to see all properties and requested to do so
        $user = auth()->user();
        if ($user && ($user->hasRole(['super-admin', 'admin']) || $user->can('properties.view.all') || $user->can('properties.manage'))) {
            if ($request->has('show_all') && $request->show_all == '0') {
                $query->where(function ($q) use ($user) {
                    $q->where('created_by', $user->id)
                      ->orWhere('agent_id', $user->id);
                });
            }
        } else {
            // Guest user or restricted user (Agent)
            // visibleToUser() handles the restriction for Agents.
            // For Guests, we show all properties (as per request).
        }

        $this->applyFilters($query, $request);

        $properties = $query->paginate(12)->withQueryString();
        $showFeatures = PropertySetting::get('show_features_in_card', 1);

        $filterableAttributes = PropertyAttribute::where('is_filterable', true)
            ->where('section', 'details')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $features = PropertyAttribute::where('section', 'features')
            ->where('is_active', true)
            ->where('is_filterable', true)
            ->orderBy('sort_order')
            ->get();

        // Fetch Categories and Buildings for filter
        $categories = PropertyCategory::all();
        $buildings = PropertyBuilding::latest()->get();

        // مقاصد در دسترس (استان‌ها و شهرهای دارای ملک قابل نمایش)
        $destQuery = $isLafoorTheme
            ? Property::publishedAndApproved()
            : Property::visibleToUser()->where('publication_status', 'published');

        $availableDestinations = $destQuery
            ->whereNotNull('province')
            ->select('province', 'city')
            ->distinct()
            ->get()
            ->groupBy('province')
            ->map(function ($items, $province) {
                return [
                    'province' => $province,
                    'cities' => $items->pluck('city')->filter()->unique()->values()->all()
                ];
            })
            ->values()
            ->all();

        // Visibility Settings for View
        $visibilitySettings = [
            'price_info' => json_decode(PropertySetting::get('visibility_price_info', '[]'), true),
            'cover_image' => json_decode(PropertySetting::get('visibility_cover_image', '[]'), true),
            'min_price' => json_decode(PropertySetting::get('visibility_min_price', '[]'), true),
            'convertible' => json_decode(PropertySetting::get('visibility_convertible', '[]'), true),
            'convertible_with' => json_decode(PropertySetting::get('visibility_convertible_with', '[]'), true),
        ];

        $currency = PropertySetting::getCurrency();
        $currencyLabel = PropertySetting::getCurrencyLabel();

        $rentalModeEnabled = (bool) PropertySetting::get('rental_mode_enabled', 1);
        $multiHostEnabled = (bool) PropertySetting::get('rental_multi_host_enabled', 0);
        $rentalPropertyTypes = Property::getRentalPropertyTypes(true);
        $activeHosts = $multiHostEnabled ? \Modules\Properties\Entities\PropertyHost::where('status', 'active')->get() : collect();

        return view('properties::index', compact('properties', 'showFeatures', 'filterableAttributes', 'features', 'categories', 'buildings', 'visibilitySettings', 'availableDestinations', 'currency', 'currencyLabel', 'rentalModeEnabled', 'multiHostEnabled', 'rentalPropertyTypes', 'activeHosts'));
    }

    public function map(Request $request)
    {
        if (!auth()->check()) {
            if (PropertySetting::get('restrict_public_map_guests', 0)) {
                return redirect()->route('login')->with('error', 'برای مشاهده نقشه املاک ابتدا باید وارد سیستم شوید.');
            }
        }

        $isLafoorTheme = false;
        try {
            $themeChain = app(\App\Services\ThemeManager::class)->getThemeChain();
            $isLafoorTheme = in_array('mrvilalafoor', $themeChain, true);
        } catch (\Throwable $e) {}

        // Start with the visibleToUser scope (or strict publishedAndApproved for mrvilalafoor storefront)
        $query = $isLafoorTheme
            ? Property::publishedAndApproved()
            : Property::visibleToUser()->where('publication_status', 'published');

        $query->whereHas('status', function ($q) {
                $q->where('show_in_crm', true);
            })
            ->with(['status', 'attributeValues', 'category', 'categories', 'building', 'rentalConfig', 'host', 'images']);

        // Check if user has permission to see all properties and requested to do so
        $user = auth()->user();
        $isCrmUser = $user && !($user instanceof \Modules\Clients\Entities\Client);
        if ($isCrmUser && method_exists($user, 'hasRole') && ($user->hasRole(['super-admin', 'admin']) || $user->can('properties.view.all') || $user->can('properties.manage'))) {
            if ($request->has('show_all') && $request->show_all == '0') {
                $query->where(function ($q) use ($user) {
                    $q->where('created_by', $user->id)
                      ->orWhere('agent_id', $user->id);
                });
            }
        } elseif (!$isLafoorTheme) {
            // Guest user or restricted user (CRM mode only; storefront shows all publishedAndApproved)
            if ($isCrmUser) {
                // User CANNOT see all (e.g. Agent). Always restrict.
                $query->where(function ($q) use ($user) {
                    $q->where('created_by', $user->id)
                      ->orWhere('agent_id', $user->id);
                });
            }
        }

        // Check Map Visibility
        $visibilityMapInfo = json_decode(PropertySetting::get('visibility_map_info', '[]'), true);
        $canViewMap = false;

        if (empty($visibilityMapInfo)) {
             // If empty, it's public (default for map info)
             $canViewMap = true;
        } else {
            if ($isCrmUser && method_exists($user, 'hasRole')) {
                if ($user->hasRole('super-admin') || $user->hasAnyRole($visibilityMapInfo)) {
                    $canViewMap = true;
                }
            } else {
                // Guest or Client portal user
                if (in_array('guest', $visibilityMapInfo)) {
                    $canViewMap = true;
                }
            }
        }

        if (!$canViewMap) {
            // If user cannot view map, return empty properties
            $properties = collect([]);
        } else {
            // Only properties with coordinates
            $query->whereNotNull('latitude')->whereNotNull('longitude');
            $this->applyFilters($query, $request);
            $properties = $query->get(); // Get all for map (or limit if too many)
        }

        $filterableAttributes = PropertyAttribute::where('is_filterable', true)
            ->where('section', 'details')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $features = PropertyAttribute::where('section', 'features')
            ->where('is_active', true)
            ->where('is_filterable', true)
            ->orderBy('sort_order')
            ->get();

        // Office Location
        $officeLocation = [
            'lat' => PropertySetting::get('office_location_lat'),
            'lng' => PropertySetting::get('office_location_lng'),
            'title' => PropertySetting::get('office_location_title', 'دفتر مرکزی'),
        ];

        // Visibility Settings for View
        $visibilitySettings = [
            'price_info' => json_decode(PropertySetting::get('visibility_price_info', '[]'), true),
            'cover_image' => json_decode(PropertySetting::get('visibility_cover_image', '[]'), true),
            'min_price' => json_decode(PropertySetting::get('visibility_min_price', '[]'), true),
            'convertible' => json_decode(PropertySetting::get('visibility_convertible', '[]'), true),
            'convertible_with' => json_decode(PropertySetting::get('visibility_convertible_with', '[]'), true),
        ];

        $categories = PropertyCategory::all();

        $destQuery = $isLafoorTheme
            ? Property::publishedAndApproved()
            : Property::visibleToUser()->where('publication_status', 'published');

        $availableDestinations = $destQuery
            ->whereNotNull('province')
            ->select('province', 'city')
            ->distinct()
            ->get()
            ->groupBy('province')
            ->map(function ($items, $province) {
                return [
                    'province' => $province,
                    'cities' => $items->pluck('city')->filter()->unique()->values()->all()
                ];
            })
            ->values()
            ->all();

        $currency = PropertySetting::getCurrency();
        $currencyLabel = PropertySetting::getCurrencyLabel();
        $rentalModeEnabled = (bool) PropertySetting::get('rental_mode_enabled', 1);
        $multiHostEnabled = (bool) PropertySetting::get('rental_multi_host_enabled', 0);
        $rentalPropertyTypes = Property::getRentalPropertyTypes(true);
        $activeHosts = $multiHostEnabled ? \Modules\Properties\Entities\PropertyHost::where('status', 'active')->get() : collect();

        $rentalDisplaySettings = [
            'show_host_box' => PropertySetting::get('rental_show_host_box', 'all'),
            'host_show_avatar' => (bool) PropertySetting::get('rental_host_show_avatar', 1),
            'host_show_badge' => (bool) PropertySetting::get('rental_host_show_badge', 1),
            'host_show_about' => (bool) PropertySetting::get('rental_host_show_about', 1),
            'host_show_phone' => PropertySetting::get('rental_host_show_phone', 'confirmed_booking'),
            'show_address' => PropertySetting::get('rental_show_address', 'all'),
            'show_map' => PropertySetting::get('rental_show_map', 'all'),
            'map_display_type' => PropertySetting::get('rental_map_display_type', 'circle_then_exact'),
            'map_circle_radius' => (int) PropertySetting::get('rental_map_circle_radius', 300),
            'show_navigation_btns' => PropertySetting::get('rental_show_navigation_btns', 'with_exact_location'),
            'navigation_apps' => PropertySetting::get('rental_navigation_apps', null),
            'show_direct_call_btn' => PropertySetting::get('rental_show_direct_call_btn', 'all'),
        ];

        $isPrivilegedViewer = false;
        $unlockedPropertyIds = [];
        if ($isCrmUser && method_exists($user, 'hasRole')) {
            if ($user->hasRole(['super-admin', 'admin']) ||
                (method_exists($user, 'can') && ($user->can('properties.view.all') || $user->can('properties.manage')))) {
                $isPrivilegedViewer = true;
            }
        }
        if (!$isPrivilegedViewer && $properties->isNotEmpty()) {
            if ($isCrmUser && isset($user->id)) {
                foreach ($properties as $prop) {
                    if ($prop->created_by === $user->id ||
                        $prop->agent_id === $user->id ||
                        ($prop->host && $prop->host->user_id === $user->id)) {
                        $unlockedPropertyIds[] = (int) $prop->id;
                    }
                }
            }
            $client = null;
            if ($user instanceof \Modules\Clients\Entities\Client) {
                $client = $user;
            } elseif (auth('client')->check()) {
                $client = auth('client')->user();
            } elseif ($user) {
                $client = \Modules\Clients\Entities\Client::where(function ($q) use ($user) {
                    if (!empty($user->mobile)) $q->orWhere('phone', $user->mobile);
                    if (!empty($user->phone)) $q->orWhere('phone', $user->phone);
                    if (!empty($user->email)) $q->orWhere('email', $user->email);
                })->first();
            }
            if ($client) {
                $bookedIds = \Modules\Properties\Entities\PropertyRentalBooking::where('client_id', $client->id)
                    ->whereIn('property_id', $properties->pluck('id')->all())
                    ->whereIn('status', [
                        \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CONFIRMED,
                        \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CHECKED_IN,
                    ])
                    ->whereDate('check_out_date', '>=', now()->toDateString())
                    ->pluck('property_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                $unlockedPropertyIds = array_values(array_unique(array_merge($unlockedPropertyIds, $bookedIds)));
            }
        }

        return view('properties::map', compact(
            'properties',
            'filterableAttributes',
            'features',
            'officeLocation',
            'visibilitySettings',
            'categories',
            'availableDestinations',
            'currency',
            'currencyLabel',
            'rentalModeEnabled',
            'multiHostEnabled',
            'rentalPropertyTypes',
            'activeHosts',
            'canViewMap',
            'rentalDisplaySettings',
            'unlockedPropertyIds',
            'isPrivilegedViewer'
        ));
    }

    private function applyFilters($query, Request $request)
    {
        // 1. جستجوی متنی
        if ($request->filled('search')) {
            $search = trim($request->search);
            $persianDigits = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
            $englishDigits = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
            $enSearch = str_replace($persianDigits, $englishDigits, $search);

            $query->where(function ($q) use ($search, $enSearch) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$enSearch}%")
                  ->orWhere('id', $search)
                  ->orWhere('id', $enSearch)
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%");
            });
        }

        // فیلتر رزرو آنی
        if ($request->filled('instant_booking') && ($request->instant_booking == '1' || $request->instant_booking === 'true')) {
            $query->whereHas('rentalConfig', function ($rq) {
                $rq->where('instant_booking', true);
            });
        }

        // 2. نوع معامله
        if ($request->filled('listing_type')) {
            $query->where('listing_type', $request->listing_type);
        }

        // 2.1 فیلتر استان و شهر
        if ($request->filled('province')) {
            $query->where('province', $request->province);
        }
        if ($request->filled('city')) {
            $query->where('city', $request->city);
        }

        // 3. نوع ملک
        if ($request->filled('property_type')) {
            $query->where('property_type', $request->property_type);
        }

        // 4. نوع سند
        if ($request->filled('document_type')) {
            $query->where('document_type', $request->document_type);
        }

        // 5. فیلتر قیمت
        $listingType = $request->get('listing_type');
        $cleanNumber = function($val) {
            if ($val === null || $val === '') return null;
            $p = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
            $e = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
            $v = str_replace($p, $e, (string)$val);
            $v = preg_replace('/[^0-9]/', '', $v);
            return $v !== '' ? (int)$v : null;
        };

        $priceMultiplier = PropertySetting::getFrontendPriceDivisor();

        if ($listingType === 'rent') {
            if ($request->filled('min_deposit_price') && ($v = $cleanNumber($request->min_deposit_price)) !== null) {
                $query->where('deposit_price', '>=', $v * $priceMultiplier);
            }
            if ($request->filled('max_deposit_price') && ($v = $cleanNumber($request->max_deposit_price)) !== null) {
                $query->where('deposit_price', '<=', $v * $priceMultiplier);
            }
            if ($request->filled('min_rent_price') && ($v = $cleanNumber($request->min_rent_price)) !== null) {
                $query->where('rent_price', '>=', $v * $priceMultiplier);
            }
            if ($request->filled('max_rent_price') && ($v = $cleanNumber($request->max_rent_price)) !== null) {
                $query->where('rent_price', '<=', $v * $priceMultiplier);
            }
        } else {
            $effectivePriceSql = "COALESCE((SELECT NULLIF(prc.price_per_night, 0) FROM property_rental_configs prc WHERE prc.property_id = properties.id LIMIT 1), NULLIF(properties.price, 0), 0)";
            if ($request->filled('min_price') && ($v = $cleanNumber($request->min_price)) !== null) {
                $query->whereRaw("({$effectivePriceSql}) >= ?", [$v * $priceMultiplier]);
            }
            if ($request->filled('max_price') && ($v = $cleanNumber($request->max_price)) !== null) {
                $query->whereRaw("({$effectivePriceSql}) <= ?", [$v * $priceMultiplier]);
            }
        }

        // 6. فیلتر متراژ
        if ($request->filled('min_area')) {
            $query->where('area', '>=', $request->min_area);
        }
        if ($request->filled('max_area')) {
            $query->where('area', '<=', $request->max_area);
        }

        // 7. فیلتر ویژگی‌های داینامیک
        $attributes = PropertyAttribute::where('is_filterable', true)
            ->where('is_active', true)
            ->get();

        foreach ($attributes as $attribute) {
            if ($attribute->is_range_filter && $attribute->type === 'number') {
                $minInput = 'min_attr_' . $attribute->id;
                $maxInput = 'max_attr_' . $attribute->id;

                if ($request->filled($minInput) || $request->filled($maxInput)) {
                    $query->whereHas('attributeValues', function ($q) use ($attribute, $request, $minInput, $maxInput) {
                        $q->where('attribute_id', $attribute->id);
                        if ($request->filled($minInput)) {
                            $q->whereRaw('CAST(value AS DECIMAL) >= ?', [$request->input($minInput)]);
                        }
                        if ($request->filled($maxInput)) {
                            $q->whereRaw('CAST(value AS DECIMAL) <= ?', [$request->input($maxInput)]);
                        }
                    });
                }
            } elseif ($attribute->section === 'features') {
                if ($request->filled('features') && is_array($request->features)) {
                    if (in_array($attribute->id, $request->features)) {
                        $query->whereHas('attributeValues', function ($q) use ($attribute) {
                            $q->where('attribute_id', $attribute->id)
                              ->where('value', '1');
                        });
                    }
                }
            } else {
                $inputName = 'attr_' . $attribute->id;
                if ($request->filled($inputName)) {
                    $value = $request->input($inputName);
                    $query->whereHas('attributeValues', function ($q) use ($attribute, $value) {
                        $q->where('attribute_id', $attribute->id);
                        if ($attribute->type === 'text') {
                            $q->where('value', 'like', "%{$value}%");
                        } else {
                            $q->where('value', $value);
                        }
                    });
                }
            }
        }

        // 8. فیلتر املاک ویژه
        if ($request->filled('special') && $request->special == '1') {
            $query->where('meta->is_special', true);
        }

        // 9. Category (پشتیبانی از انتخاب چند دسته‌بندی)
        $catIds = array_filter(array_map('intval', (array) $request->input('category_ids', [])));
        if ($request->filled('category_id')) {
            $rawCatId = is_array($request->category_id) ? $request->category_id : explode(',', (string) $request->category_id);
            $catIds = array_merge($catIds, array_filter(array_map('intval', $rawCatId)));
        }
        $catIds = array_values(array_unique($catIds));

        if (!empty($catIds)) {
            $query->where(function ($q) use ($catIds) {
                $q->whereHas('categories', function ($cq) use ($catIds) {
                    $cq->whereIn('property_categories.id', $catIds);
                })->orWhereIn('category_id', $catIds);
            });
        } elseif ($request->filled('category') && $request->category !== 'all') {
            $catVal = $request->category;
            $query->where(function ($q) use ($catVal) {
                $q->where('category_id', $catVal)
                  ->orWhereHas('category', function ($cq) use ($catVal) {
                      $cq->where('slug', $catVal)
                         ->orWhere('name', $catVal);
                  })
                  ->orWhereHas('categories', function ($cq) use ($catVal) {
                      $cq->where('property_categories.id', $catVal)
                         ->orWhere('slug', $catVal)
                         ->orWhere('name', $catVal);
                  });
            });
        }

        // 10. Building
        if ($request->filled('building_id')) {
            $query->where('building_id', $request->building_id);
        }

        // 11. Multi-Host Filter
        if ($request->filled('host_id')) {
            $query->where('host_id', $request->host_id);
        }

        // 12. Guests / Capacity Filter
        if ($request->filled('guests') && (int)$request->guests > 0) {
            $guestsCount = (int)$request->guests;
            $query->where(function($q) use ($guestsCount) {
                $q->whereHas('rentalConfig', function($rq) use ($guestsCount) {
                    $rq->where('max_guests', '>=', $guestsCount);
                })->orWhere('meta->max_guests', '>=', $guestsCount);
            });
        }

        // 13. Bedrooms / Rooms Filter
        if ($request->filled('rooms') && (int)$request->rooms > 0) {
            $roomsCount = (int)$request->rooms;
            $query->where(function($q) use ($roomsCount) {
                $q->where('meta->rooms', '>=', $roomsCount)
                  ->orWhere('meta->bedrooms', '>=', $roomsCount)
                  ->orWhereHas('attributeValues', function($aq) use ($roomsCount) {
                      $aq->whereHas('attribute', function($attrQ) {
                          $attrQ->where('name', 'like', '%خواب%')
                                ->orWhere('name', 'like', '%اتاق%');
                      })->whereRaw('CAST(value AS DECIMAL) >= ?', [$roomsCount]);
                  });
            });
        }

        // 14. Discounted Properties Filter (تخفیف لحظه آخری فعال با حداقل یک تاریخ خالی در بازه ۴۸ ساعته جاری)
        if ($request->filled('has_discount') && ($request->has_discount == '1' || $request->has_discount === 'true')) {
            $todayStr = \Carbon\Carbon::today()->format('Y-m-d');
            $tomorrowStr = \Carbon\Carbon::tomorrow()->format('Y-m-d');

            $query->whereHas('rentalConfig', function($rq) {
                $rq->where('has_discount', true)
                   ->where(function($vq) {
                       $vq->where('discount_value', '>', 0)
                          ->orWhere('discount_percent', '>', 0);
                   });
            })->where(function($q) use ($todayStr, $tomorrowStr) {
                $nextTodayStr = \Carbon\Carbon::parse($todayStr)->addDay()->format('Y-m-d');
                $nextTomorrowStr = \Carbon\Carbon::parse($tomorrowStr)->addDay()->format('Y-m-d');
                $availService = app(\Modules\Properties\Services\RentalAvailabilityService::class);

                $q->where(function ($sub) use ($availService, $todayStr, $nextTodayStr) {
                    $availService->applyNoConflictFilter($sub, $todayStr, $nextTodayStr);
                })->orWhere(function ($sub) use ($availService, $tomorrowStr, $nextTomorrowStr) {
                    $availService->applyNoConflictFilter($sub, $tomorrowStr, $nextTomorrowStr);
                });
            });
        }

        // 14.1 Check-in / Check-out Availability Filter
        if ($request->filled('check_in')) {
            try {
                $parseFilterDate = function ($rawDate) {
                    $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
                    $arabic  = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
                    $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
                    $clean = str_replace($persian, $english, trim((string) $rawDate));
                    $clean = str_replace($arabic, $english, $clean);
                    $clean = str_replace('-', '/', $clean);
                    $parts = explode('/', $clean);
                    if (count($parts) === 3 && (int) $parts[0] < 1900) {
                        return \Morilog\Jalali\Jalalian::fromFormat('Y/m/d', sprintf('%04d/%02d/%02d', (int) $parts[0], (int) $parts[1], (int) $parts[2]))->toCarbon()->startOfDay();
                    }
                    return \Carbon\Carbon::parse(str_replace('/', '-', $clean))->startOfDay();
                };

                $checkInCarbon = $parseFilterDate($request->check_in);
                $checkOutCarbon = $request->filled('check_out')
                    ? $parseFilterDate($request->check_out)
                    : $checkInCarbon->copy()->addDay();

                if ($checkOutCarbon->lte($checkInCarbon)) {
                    $checkOutCarbon = $checkInCarbon->copy()->addDay();
                }

                $checkInStr = $checkInCarbon->format('Y-m-d');
                $checkOutStr = $checkOutCarbon->format('Y-m-d');

                app(\Modules\Properties\Services\RentalAvailabilityService::class)
                    ->applyNoConflictFilter($query, $checkInStr, $checkOutStr);
            } catch (\Throwable $e) {
                // Ignore invalid date filter format gracefully
            }
        }

        // 15. Sorting
        $effectivePriceSql = $effectivePriceSql ?? "COALESCE((SELECT NULLIF(prc.price_per_night, 0) FROM property_rental_configs prc WHERE prc.property_id = properties.id LIMIT 1), NULLIF(properties.price, 0), 0)";
        $sort = $request->get('sort', 'newest');
        switch ($sort) {
            case 'price_asc':
                $query->orderByRaw("CASE WHEN ({$effectivePriceSql}) > 0 THEN 0 ELSE 1 END ASC")
                      ->orderByRaw("({$effectivePriceSql}) ASC")
                      ->orderBy('id', 'desc');
                break;
            case 'price_desc':
                $query->orderByRaw("({$effectivePriceSql}) DESC")
                      ->orderBy('id', 'desc');
                break;
            case 'rating':
                if (\Illuminate\Support\Facades\Schema::hasColumn('properties', 'rating')) {
                    $query->orderByDesc('rating')->orderByDesc('id');
                } else {
                    $query->latest();
                }
                break;
            case 'popular':
                if (\Illuminate\Support\Facades\Schema::hasColumn('properties', 'rating')) {
                    $query->orderByDesc('rating')->orderByDesc('created_at');
                } else {
                    $query->latest();
                }
                break;
            case 'newest':
            default:
                $query->latest();
                break;
        }
    }

    public function show($slug)
    {
        Log::info("Show Property Slug: " . $slug);

        if (strlen($slug) > 15) {
            $identifier = substr($slug, 15);
        } else {
            $parts = explode('-', $slug);
            $identifier = end($parts);
        }

        // Added 'building' to eager loading
        $property = Property::with(['status', 'creator', 'attributeValues.attribute', 'images', 'owner', 'category', 'categories', 'building'])
            ->where(function($query) use ($identifier) {
                $query->where('code', $identifier)
                      ->orWhere('id', $identifier);
            })
            ->first();

        if (!$property) {
            abort(404);
        }

        // Check visibility
        $user = auth()->user();
        $isCreatorOrAgent = $user && ($property->created_by === $user->id || $property->agent_id === $user->id);
        $isAdminOrManager = $user && ($user->hasRole(['super-admin', 'admin']) || $user->can('properties.view.all') || $user->can('properties.manage'));

        if (!$isAdminOrManager && !$isCreatorOrAgent) {
            if ($property->publication_status !== 'published' || !$property->status || !$property->status->show_in_crm) {
                abort(404);
            }
        }

        // Fetch Visibility Settings
        $visibilitySettings = [
            'owner_info' => json_decode(PropertySetting::get('visibility_owner_info', '[]'), true),
            'confidential_notes' => json_decode(PropertySetting::get('visibility_confidential_notes', '[]'), true),
            'price_info' => json_decode(PropertySetting::get('visibility_price_info', '[]'), true),
            'map_info' => json_decode(PropertySetting::get('visibility_map_info', '[]'), true),
            'cover_image' => json_decode(PropertySetting::get('visibility_cover_image', '[]'), true),
            'gallery_images' => json_decode(PropertySetting::get('visibility_gallery_images', '[]'), true),
            'min_price' => json_decode(PropertySetting::get('visibility_min_price', '[]'), true),
            'convertible' => json_decode(PropertySetting::get('visibility_convertible', '[]'), true),
            'convertible_with' => json_decode(PropertySetting::get('visibility_convertible_with', '[]'), true),
        ];

        // در صورت اختصاصی بودن فایل از نوع اجاره روزانه / اقامتگاه، هدایت به قالب تخصصی اقامتگاه
        if ($property->listing_type === 'daily_rental') {
            $property->loadMissing(['host.user', 'rentalConfig', 'seasonalPrices', 'rentalBlocks']);
            $rentalPublicService = app(\Modules\Properties\Services\RentalPublicService::class);
            $calendarData = $rentalPublicService->getCalendarData($property);
            $currency = PropertySetting::getCurrency();
            $currencyLabel = PropertySetting::getCurrencyLabel();

            // وضعیت احراز رزرو تأیید شده مسافر یا مدیریت
            $hasConfirmedBooking = $rentalPublicService->hasConfirmedBooking($property, $user);

            // استخراج تنظیمات اختصاصی نمایش اقامتگاه، نقشه و تماس
            $rentalDisplaySettings = [
                'show_host_box' => PropertySetting::get('rental_show_host_box', 'all'),
                'host_show_avatar' => (bool) PropertySetting::get('rental_host_show_avatar', 1),
                'host_show_badge' => (bool) PropertySetting::get('rental_host_show_badge', 1),
                'host_show_about' => (bool) PropertySetting::get('rental_host_show_about', 1),
                'host_show_phone' => PropertySetting::get('rental_host_show_phone', 'confirmed_booking'),
                'show_address' => PropertySetting::get('rental_show_address', 'all'),
                'show_map' => PropertySetting::get('rental_show_map', 'all'),
                'map_display_type' => PropertySetting::get('rental_map_display_type', 'circle_then_exact'),
                'map_circle_radius' => (int) PropertySetting::get('rental_map_circle_radius', 300),
                'show_navigation_btns' => PropertySetting::get('rental_show_navigation_btns', 'with_exact_location'),
                'navigation_apps' => PropertySetting::get('rental_navigation_apps', null),
                'show_direct_call_btn' => PropertySetting::get('rental_show_direct_call_btn', 'all'),
            ];

            $similarBaseQuery = Property::with(['rentalConfig', 'host', 'images', 'categories', 'category'])
                ->where('listing_type', 'daily_rental')
                ->where('publication_status', 'published')
                ->where('approval_status', 'approved')
                ->where('id', '!=', $property->id);

            $propertyCatIds = $property->all_categories->pluck('id')->all();
            $similarProperties = collect();

            if (!empty($propertyCatIds)) {
                $similarProperties = (clone $similarBaseQuery)
                    ->where(function ($q) use ($propertyCatIds) {
                        $q->whereHas('categories', fn ($cq) => $cq->whereIn('property_categories.id', $propertyCatIds))
                          ->orWhereIn('category_id', $propertyCatIds);
                    })
                    ->withCount(['categories as shared_categories_count' => function ($cq) use ($propertyCatIds) {
                        $cq->whereIn('property_categories.id', $propertyCatIds);
                    }])
                    ->orderByDesc('shared_categories_count')
                    ->latest()
                    ->take(4)
                    ->get();
            }

            if ($similarProperties->count() < 4) {
                $excludeIds = $similarProperties->pluck('id')->push($property->id)->all();
                $fallbackSimilar = (clone $similarBaseQuery)
                    ->whereNotIn('id', $excludeIds)
                    ->when(!empty($property->city), fn ($q) => $q->orderByRaw('CASE WHEN city = ? THEN 0 ELSE 1 END', [$property->city]))
                    ->latest()
                    ->take(4 - $similarProperties->count())
                    ->get();

                $similarProperties = $similarProperties->concat($fallbackSimilar);
            }

            return view('properties::rental.show', compact('property', 'visibilitySettings', 'rentalDisplaySettings', 'hasConfirmedBooking', 'calendarData', 'currency', 'currencyLabel', 'similarProperties'));
        }

        $currency = PropertySetting::getCurrency();
        $currencyLabel = PropertySetting::getCurrencyLabel();

        return view('properties::show', compact('property', 'visibilitySettings', 'currency', 'currencyLabel'));
    }

    public function aiSearch(Request $request, GapGPTService $gapGPT)
    {
        try {
            if (!PropertySetting::get('ai_property_search', 0)) {
                return response()->json(['error' => 'قابلیت جستجوی هوشمند غیرفعال است.'], 403);
            }

            $request->validate([
                'query' => 'required|string|min:3',
            ]);

            $query = $request->input('query');
            Log::info("Public AI Search Started for query: " . $query);

            // Fetch dynamic data for the prompt
            $categories = PropertyCategory::pluck('name', 'id')->toArray();
            $categoriesList = implode(', ', array_map(fn($k, $v) => "$k:$v", array_keys($categories), $categories));

            $detailAttributes = PropertyAttribute::where('section', 'details')->where('is_active', true)->get(['id', 'name', 'type']);
            $detailAttributesList = $detailAttributes->map(fn($a) => "{$a->id}:{$a->name}:{$a->type}")->implode('; ');

            $featureAttributes = PropertyAttribute::where('section', 'features')->where('is_active', true)->get(['id', 'name']);
            $featureAttributesList = $featureAttributes->map(fn($a) => "{$a->id}:{$a->name}")->implode('; ');

            $prompt = "
            You are an intelligent real estate search assistant. A user has provided a text description of a property they are looking for in Persian. Your task is to extract all possible search parameters from this text and return them as a valid JSON object.

            User's query:
            \"$query\"

            Please extract the following fields. The output must be ONLY a valid JSON object, with no extra text or markdown formatting.

            1.  `search`: Specific keywords ONLY. This should include locations (e.g., \"سعادت آباد\", \"فرشته\"), building names, or unique features. **Do NOT put generic terms like 'آپارتمان' or 'فروشی' in this field if you have already identified `property_type` or `listing_type`.**
            2.  `listing_type`: The type of listing. Possible values: `sale`, `rent`, `presale`. If not specified, leave it null.
            3.  `property_type`: The type of property. Possible values: `apartment`, `villa`, `land`, `office`.
            4.  `category_id`: If the user mentions a category, provide its ID from this list (ID:Name): [$categoriesList].
            5.  `prices`: An object containing price information in Toman. Convert all values to numbers.
                -   `price_min`: Minimum total price (for sale/presale).
                -   `price_max`: Maximum total price (for sale/presale).
                -   `deposit_min`: Minimum deposit/mortgage price (for rent).
                -   `deposit_max`: Maximum deposit/mortgage price (for rent).
                -   `rent_min`: Minimum monthly rent.
                -   `rent_max`: Maximum monthly rent.
            6.  `details`: An object where the key is the attribute ID and the value is the desired value. Extract values for the following attributes if mentioned.
                List of available detail attributes (ID:Name:Type): [$detailAttributesList]
                - For numeric types (like area, bedrooms, age), the value should be an object like `{\"min\": 100, \"max\": 120}` or `{\"min\": 3}`.
                - For boolean types, use `true` or `false`.
                - For select types, use the string value mentioned.
                Example: `{\"5\": {\"min\": 2, \"max\": 3}, \"8\": \"شمالی\"}` (e.g., 5 is bedrooms, 8 is direction).
            7.  `features`: An array of IDs for required features from the list below.
                List of available features (ID:Name): [$featureAttributesList]
                Example: `[1, 4, 12]`

            Important Notes:
            - Convert prices like '2.5 میلیارد' to `2500000000`.
            - If a range is mentioned (e.g., \"بین 100 تا 120 متر\"), extract `min` and `max`. If a single value is given (e.g., \"حدود 100 متر\"), you can set `min` to that value.
            - **CRITICAL LOGIC FOR AMBIGUOUS PRICES:**
                - If the user mentions a price but **does not** specify 'فروش', 'خرید', 'اجاره', or 'رهن', you must consider both possibilities.
                - **Example:** For a query 'آپارتمان از 30 میلیون', the user's intent is unclear. It could be a sale OR a rent.
                - In this case, populate **both** the sale and rent price fields. Set `prices.price_min` to `30000000` AND `prices.deposit_min` to `30000000`.
                - If the user explicitly says 'فروش' or 'خرید', only populate the `price_min`/`price_max` fields.
                - If the user explicitly says 'رهن' or 'اجاره', only populate the `deposit_min`/`deposit_max` and `rent_min`/`rent_max` fields.
            - The final output must be only the JSON object. Do not include any explanation.
            ";

            $response = $gapGPT->ask($prompt, "You are an expert real estate search query parser.", null, 2000);

            if (!$response) {
                Log::error("AI Search Failed: No response from service.");
                return response()->json(['error' => 'پاسخی از سرویس هوش مصنوعی دریافت نشد.'], 500);
            }

            $jsonStr = $this->cleanJson($response);
            $data = json_decode($jsonStr, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                Log::error("AI Search JSON Error: " . json_last_error_msg() . " | Raw: " . substr($response, 0, 100));
                return response()->json(['error' => 'پاسخ نامعتبر از سرویس هوش مصنوعی.', 'raw' => $response], 500);
            }

            Log::info("AI Search Parsed Data: " . json_encode($data, JSON_UNESCAPED_UNICODE));

            $queryParams = [];
            if (!empty($data['search'])) $queryParams['search'] = $data['search'];
            if (!empty($data['listing_type'])) $queryParams['listing_type'] = $data['listing_type'];
            if (!empty($data['property_type'])) $queryParams['property_type'] = $data['property_type'];
            if (!empty($data['category_id'])) $queryParams['category_id'] = $data['category_id'];

            // Flatten prices, details, and features for query string
            if (!empty($data['prices'])) {
                $priceMapping = [
                    'price_min' => 'min_price',
                    'price_max' => 'max_price',
                    'deposit_min' => 'min_deposit_price',
                    'deposit_max' => 'max_deposit_price',
                    'rent_min' => 'min_rent_price',
                    'rent_max' => 'max_rent_price',
                ];
                foreach ($data['prices'] as $key => $value) {
                    if (!empty($value) && isset($priceMapping[$key])) {
                        $queryParams[$priceMapping[$key]] = $value;
                    }
                }
            }
            if (!empty($data['details'])) {
                $queryParams['details'] = $data['details'];
            }
            if (!empty($data['features'])) {
                $queryParams['features'] = $data['features'];
            }

            // Add a flag to indicate this is an AI search
            $queryParams['ai_search'] = 1;

            $redirectUrl = route('properties.index', $queryParams);

            return response()->json([
                'data' => $data,
                'redirect_url' => $redirectUrl
            ]);

        } catch (\Exception $e) {
            Log::error("AI Search Exception: " . $e->getMessage() . ' (SQL: ' . (method_exists($e, 'getSql') ? $e->getSql() : 'N/A') . ')');
            return response()->json(['error' => 'خطای سرور: ' . $e->getMessage()], 500);
        }
    }

    private function cleanJson($string)
    {
        $string = preg_replace('/^```json\s*/i', '', $string);
        $string = preg_replace('/^```\s*/i', '', $string);
        $string = preg_replace('/\s*```$/', '', $string);
        return trim($string);
    }

    private function resolveProperty($slug): Property
    {
        if (strlen($slug) > 15) {
            $identifier = substr($slug, 15);
        } else {
            $parts = explode('-', $slug);
            $identifier = end($parts);
        }

        $property = Property::with(['status', 'rentalConfig', 'host'])
            ->where(function($query) use ($identifier) {
                $query->where('code', $identifier)
                      ->orWhere('id', $identifier);
            })
            ->first();

        if (!$property) {
            abort(404, 'اقامتگاه مورد نظر یافت نشد.');
        }

        return $property;
    }

    public function calculateQuote(Request $request, $slug)
    {
        $property = $this->resolveProperty($slug);

        $request->validate([
            'check_in_date'  => 'required|string',
            'check_out_date' => 'required|string',
            'guests_count'   => 'nullable|integer|min:1',
        ]);

        try {
            $bookingService = app(RentalBookingService::class);
            $quote = $bookingService->calculateQuote(
                $property,
                $request->check_in_date,
                $request->check_out_date,
                (int)($request->guests_count ?? 1)
            );

            return response()->json([
                'success' => true,
                'quote'   => $quote,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first(),
                'errors'  => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function checkout(Request $request, $slug)
    {
        $property = $this->resolveProperty($slug);

        if ($property->listing_type !== 'daily_rental') {
            return redirect()->route('properties.show', $property->slug ?: $property->code);
        }

        $property->loadMissing(['host.user', 'rentalConfig', 'category', 'categories', 'seasonalPrices', 'rentalBlocks']);

        $checkIn = $request->input('check_in') ?: $request->input('check_in_date');
        $checkOut = $request->input('check_out') ?: $request->input('check_out_date');
        $guests = (int) ($request->input('guests') ?: $request->input('guests_count', $property->rentalConfig->base_guests ?? 1));

        // اگر در کوئری نبود، بررسی سشن پیش‌نویس
        if (!$checkIn || !$checkOut) {
            $draft = session('rental_booking_draft');
            if ($draft && isset($draft['property_id']) && $draft['property_id'] == $property->id) {
                $checkIn = $draft['check_in'] ?? null;
                $checkOut = $draft['check_out'] ?? null;
                $guests = (int) ($draft['guests'] ?? $guests);
            }
        }

        // اگر هنوز تاریخ‌ها موجود نیستند، بازگشت به صفحه اقامتگاه جهت انتخاب در تقویم
        if (!$checkIn || !$checkOut) {
            return redirect()->route('properties.show', $property->slug ?: $property->code)
                ->with('error', 'لطفاً ابتدا تاریخ ورود و خروج مورد نظر خود را در تقویم انتخاب نمایید.');
        }

        // اگر کاربر با گارد کلاینت وارد نشده باشد (حتی اگر ادمین/کاربر سیستم باشد)، مشابه کلاینت مهمان به لاگین کلاینت هدایت می‌شود
        if (!auth('client')->check()) {
            session([
                'rental_booking_draft' => [
                    'property_id' => $property->id,
                    'slug'        => $property->slug ?: $property->code,
                    'check_in'    => $checkIn,
                    'check_out'   => $checkOut,
                    'guests'      => $guests,
                ]
            ]);

            $checkoutUrl = route('properties.checkout', [
                'slug'      => $property->slug ?: $property->code,
                'check_in'  => $checkIn,
                'check_out' => $checkOut,
                'guests'    => $guests,
            ]);

            session()->put('url.intended', $checkoutUrl);

            return redirect()->route('client.login')->with('info', 'برای مشاهده پیش‌فاکتور و نهایی‌سازی رزرو، لطفاً وارد حساب کاربری خود شوید یا با شماره همراه ثبت‌نام کنید.');
        }

        $client = auth('client')->user();

        // محاسبه پیش‌فاکتور شفاف
        $bookingService = app(RentalBookingService::class);
        try {
            $quote = $bookingService->calculateQuote(
                $property,
                $checkIn,
                $checkOut,
                $guests
            );
        } catch (\Throwable $e) {
            return redirect()->route('properties.show', $property->slug ?: $property->code)
                ->with('error', $e->getMessage());
        }

        $currency = PropertySetting::get('currency', 'toman');
        $currencyLabel = match ($currency) {
            'rial' => 'ریال',
            'million_toman' => 'میلیون تومان',
            'billion_toman' => 'میلیارد تومان',
            default => 'تومان',
        };

        $config = $property->rentalConfig;

        // آماده‌سازی تقویم ۶ ماهه جهت مدال تعاملی تقویم در صفحه پیش‌فاکتور
        $rentalPublicService = app(RentalPublicService::class);
        $calendarData = $rentalPublicService->getCalendarData($property);

        // آماده‌سازی فیلدهای اطلاعات کلاینت بر اساس فرم‌ساز کلاینت (/user/settings/clients/forms)
        // و الزام بر اساس گزینه «احراز هویت کاربر (ویرایش در پروفایل)» (client_auth == true)
        $clientForm = ClientForm::active();
        $rawFields = $clientForm ? ($clientForm->schema['fields'] ?? []) : [];
        $excludedFieldIds = ['password', 'status_id', 'notes', 'booking_waitlist', 'case_number'];
        $clientFormFields = [];

        foreach ($rawFields as $f) {
            $fId = $f['id'] ?? '';
            if (empty($fId) || in_array($fId, $excludedFieldIds, true)) {
                continue;
            }

            $isPhone = ($fId === 'phone');
            $isRequired = !empty($f['client_auth']);
            $currentVal = null;
            if ($client && is_object($client)) {
                if (in_array($fId, ['full_name', 'phone', 'email', 'national_code', 'username'], true)) {
                    $currentVal = $client->{$fId} ?? null;
                    if ($fId === 'full_name' && empty($currentVal) && (!empty($client->first_name) || !empty($client->last_name))) {
                        $currentVal = trim(($client->first_name ?? '') . ' ' . ($client->last_name ?? ''));
                    }
                } else {
                    $meta = is_array($client->meta ?? null) ? $client->meta : [];
                    $currentVal = $meta[$fId] ?? null;
                }
            }

            $clientFormFields[] = [
                'id'          => $fId,
                'label'       => $f['label'] ?? $fId,
                'type'        => $f['type'] ?? 'text',
                'placeholder' => $f['placeholder'] ?? '',
                'required'    => $isRequired,
                'client_auth' => $isRequired,
                'locked'      => $isPhone, // شماره تماس به عنوان هویت اصلی احراز شده قفل است
                'options'     => !empty($f['options_json']) ? $f['options_json'] : ($f['options'] ?? []),
                'value'       => $currentVal,
            ];
        }

        if (empty($clientFormFields)) {
            $clientFormFields = [
                [
                    'id'          => 'full_name',
                    'label'       => 'نام و نام خانوادگی',
                    'type'        => 'text',
                    'placeholder' => 'مثلاً: علی محمدی',
                    'required'    => true,
                    'client_auth' => true,
                    'locked'      => false,
                    'options'     => [],
                    'value'       => $client->full_name ?? ($client->name ?? ''),
                ],
                [
                    'id'          => 'phone',
                    'label'       => 'شماره تماس',
                    'type'        => 'tel',
                    'placeholder' => '۰۹۱۲۰۰۰۰۰۰۰',
                    'required'    => true,
                    'client_auth' => true,
                    'locked'      => true,
                    'options'     => [],
                    'value'       => $client->phone ?? '',
                ],
                [
                    'id'          => 'national_code',
                    'label'       => 'کد ملی',
                    'type'        => 'text',
                    'placeholder' => 'کد ملی ۱۰ رقمی',
                    'required'    => true,
                    'client_auth' => true,
                    'locked'      => false,
                    'options'     => [],
                    'value'       => $client->national_code ?? '',
                ],
            ];
        }

        // سیاست لغو رزرو اقامتگاه
        $cancellationPolicyService = app(\Modules\Properties\Services\CancellationPolicyService::class);
        $activeCancellationPolicy = $cancellationPolicyService->resolveForProperty($config);
        $allCancellationPolicies = $cancellationPolicyService->getPolicies();
        $commonCancellationRules = $cancellationPolicyService->getCommonRules();
        $cancellationPolicy = trim($config?->cancellation_policy ?: ($property->meta['cancellation_policy'] ?? ''));

        // مقررات مهم اقامتگاه دقیقاً مطابق با بخش قوانین و مقررات صفحه اقامتگاه (rental/show)
        $allHouseRules = $config?->house_rules ?? [];
        $ruleKeys = is_array($allHouseRules) ? $allHouseRules : [];

        $smokingAllowed = !in_array('no_smoking', $ruleKeys, true);
        $petsAllowed = !in_array('no_pets', $ruleKeys, true);
        $partiesAllowed = !in_array('no_party', $ruleKeys, true);
        $idRequired = in_array('national_card_required', $ruleKeys, true);

        $houseRulesStructured = [
            [
                'title' => 'استعمال دخانیات',
                'status_text' => $smokingAllowed ? 'مجاز' : 'ممنوع در فضای بسته',
                'status_type' => $smokingAllowed ? 'emerald' : 'rose',
            ],
            [
                'title' => 'ورود حیوانات خانگی',
                'status_text' => $petsAllowed ? 'مجاز' : 'ممنوع',
                'status_type' => $petsAllowed ? 'emerald' : 'rose',
            ],
            [
                'title' => 'برگزاری جشن و مهمانی',
                'status_text' => $partiesAllowed ? 'مجاز با هماهنگی' : 'ممنوع',
                'status_type' => $partiesAllowed ? 'emerald' : 'rose',
            ],
            [
                'title' => 'ارائه مدارک شناسایی',
                'status_text' => $idRequired ? 'الزامی (کارت ملی هوشمند)' : 'طبق ضوابط میزبان',
                'status_type' => 'emerald',
            ],
        ];

        // اطلاعات تماس پشتیبانی و پلتفرم از دیتابیس
        $appName = function_exists('get_setting') ? get_setting('app_name', 'مستر ویلا لفور') : 'مستر ویلا لفور';
        $supportPhone = (function_exists('get_setting') ? get_setting('contact_phone') : null)
            ?: \Modules\Properties\Entities\PropertySetting::get('support_phone')
            ?: ($property->agent?->phone ?: $property->agent?->mobile ?: $property->creator?->phone ?: null);

        // اطلاعات میزبان و ارزیابی قوانین حریم خصوصی و نمایش (/user/settings/properties#rentals)
        $host = $property->host;
        $hostPhone = $host && $host->phone ? $host->phone : ($property->agent?->mobile ?? $property->agent?->phone ?? null);
        $hasConfirmedBooking = $rentalPublicService->hasConfirmedBooking($property, $client);

        $showHostBoxSetting = PropertySetting::get('rental_show_host_box', 'all');
        $hostShowPhoneSetting = PropertySetting::get('rental_host_show_phone', 'confirmed_booking');
        $showDirectCallSetting = PropertySetting::get('rental_show_direct_call_btn', 'all');

        $evalPrivacyRule = function (string $settingVal) use ($hasConfirmedBooking): bool {
            if ($settingVal === 'none') {
                return false;
            }
            if ($settingVal === 'confirmed_booking') {
                return $hasConfirmedBooking;
            }
            return true;
        };

        $canShowHostBox = $evalPrivacyRule($showHostBoxSetting);
        $canShowHostPhoneInBox = $evalPrivacyRule($hostShowPhoneSetting);
        $canShowDirectCall = $evalPrivacyRule($showDirectCallSetting);
        $hostDisplayName = $host ? ($host->display_name ?: $host->user?->name) : ($property->agent?->name ?: 'میزبان اقامتگاه');

        return view('properties::rental.checkout', compact(
            'property',
            'config',
            'quote',
            'client',
            'clientFormFields',
            'calendarData',
            'cancellationPolicy',
            'activeCancellationPolicy',
            'allCancellationPolicies',
            'commonCancellationRules',
            'houseRulesStructured',
            'currency',
            'currencyLabel',
            'checkIn',
            'checkOut',
            'guests',
            'appName',
            'supportPhone',
            'hostPhone',
            'hasConfirmedBooking',
            'canShowHostBox',
            'canShowHostPhoneInBox',
            'canShowDirectCall',
            'hostShowPhoneSetting',
            'showDirectCallSetting',
            'hostDisplayName'
        ));
    }

    public function book(Request $request, $slug)
    {
        $property = $this->resolveProperty($slug);

        // انطباق کلیدهای ارسالی فرم با قواعد اعتبارسنجی
        if ($request->has('check_in') && !$request->has('check_in_date')) {
            $request->merge(['check_in_date' => $request->check_in]);
        }
        if ($request->has('check_out') && !$request->has('check_out_date')) {
            $request->merge(['check_out_date' => $request->check_out]);
        }
        if ($request->has('guest_notes') && !$request->has('notes')) {
            $request->merge(['notes' => $request->guest_notes]);
        }

        // مهمان (یا کاربری که با گارد کلاینت وارد نشده) باید ابتدا وارد حساب کاربری پرتال کلاینت شود
        if (!auth('client')->check()) {
            $returnUrl = route('properties.checkout', [
                'slug'      => $property->slug ?: $property->code,
                'check_in'  => $request->input('check_in_date'),
                'check_out' => $request->input('check_out_date'),
                'guests'    => $request->input('guests_count', 1),
            ]);
            session()->put('url.intended', $returnUrl);

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success'       => false,
                    'require_login' => true,
                    'message'       => 'برای ثبت رزرو اقامتگاه، لطفاً ابتدا وارد حساب کاربری خود شوید.',
                    'redirect_url'  => route('client.login'),
                ], 401);
            }

            return redirect()->route('client.login');
        }

        $client = auth('client')->user();

        // استخراج قواعد اعتبارسنجی داینامیک از فرم‌ساز کلاینت بر اساس قاعده الزام احراز هویت
        $clientForm = ClientForm::active();
        $rawFields = $clientForm ? ($clientForm->schema['fields'] ?? []) : [];
        $excludedFieldIds = ['password', 'status_id', 'notes', 'booking_waitlist', 'case_number', 'phone'];

        $rules = [
            'check_in_date'  => 'required|string',
            'check_out_date' => 'required|string',
            'guests_count'   => 'required|integer|min:1',
            'notes'          => 'nullable|string|max:1000',
        ];

        $messages = [
            'check_in_date.required'  => 'لطفاً تاریخ ورود را انتخاب فرمایید.',
            'check_out_date.required' => 'لطفاً تاریخ خروج را انتخاب فرمایید.',
            'guests_count.required'   => 'لطفاً تعداد مهمانان را مشخص فرمایید.',
            'notes.max'               => 'متن پیام به میزبان نمی‌تواند بیش از ۱۰۰۰ کاراکتر باشد.',
        ];

        $dynamicClientData = [];

        foreach ($rawFields as $field) {
            $fId = $field['id'] ?? '';
            if (empty($fId) || in_array($fId, $excludedFieldIds, true)) {
                continue;
            }

            $isRequired = !empty($field['client_auth']);
            $fType = $field['type'] ?? 'text';

            $ruleArr = [];
            $ruleArr[] = $isRequired ? 'required' : 'nullable';

            if ($fId === 'national_code') {
                $ruleArr[] = 'string';
                $ruleArr[] = 'regex:/^[0-9]{10}$/';
                $messages[$fId . '.regex'] = 'کد ملی باید یک عدد ۱۰ رقمی معتبر باشد.';
                $messages['guest_' . $fId . '.regex'] = 'کد ملی باید یک عدد ۱۰ رقمی معتبر باشد.';
            } elseif ($fType === 'email' || $fId === 'email') {
                $ruleArr[] = 'email:filter';
                $ruleArr[] = 'max:255';
                $messages[$fId . '.email'] = 'فرمت ایمیل وارد شده نامعتبر است.';
                $messages['guest_' . $fId . '.email'] = 'فرمت ایمیل وارد شده نامعتبر است.';
            } elseif ($fType === 'number') {
                $ruleArr[] = 'numeric';
                $messages[$fId . '.numeric'] = 'فیلد «' . ($field['label'] ?? $fId) . '» باید عددی باشد.';
                $messages['guest_' . $fId . '.numeric'] = 'فیلد «' . ($field['label'] ?? $fId) . '» باید عددی باشد.';
            } else {
                $ruleArr[] = 'string';
                $ruleArr[] = 'max:255';
            }

            $inputKey = $fId;
            if (!$request->has($fId) && $request->has('guest_' . $fId)) {
                $inputKey = 'guest_' . $fId;
            }

            $rules[$inputKey] = implode('|', $ruleArr);
            $messages[$inputKey . '.required'] = 'تکمیل فیلد «' . ($field['label'] ?? $fId) . '» الزامی است.';

            $dynamicClientData[$fId] = $request->input($inputKey);
        }

        // نام و نام خانوادگی در صورتی که در فرم‌ساز تعیین شده باشد
        $fullNameField = collect($rawFields)->firstWhere('id', 'full_name');
        if ($fullNameField && !empty($fullNameField['client_auth'])) {
            $nameKey = $request->has('guest_full_name') ? 'guest_full_name' : 'full_name';
            $rules[$nameKey] = 'required|string|min:3|max:190';
            $messages[$nameKey . '.required'] = 'تکمیل نام و نام خانوادگی الزامی است.';
        }

        $request->validate($rules, $messages);

        // همگام‌سازی و به‌روزرسانی اطلاعات کلاینت (شماره همراه احراز شده و غیرقابل تغییر است)
        if ($client instanceof Client) {
            $updates = [];
            $meta = is_array($client->meta) ? $client->meta : [];

            foreach ($dynamicClientData as $key => $val) {
                if ($val === null || $key === 'phone') continue; // شماره همراه هرگز از فرم دستخوش تغییر نمی‌شود
                if (in_array($key, ['full_name', 'email', 'national_code', 'username'], true)) {
                    $updates[$key] = $val;
                    if ($key === 'full_name') {
                        $parts = explode(' ', trim($val), 2);
                        $updates['first_name'] = $parts[0] ?? $val;
                        $updates['last_name'] = $parts[1] ?? '';
                    }
                } else {
                    $meta[$key] = $val;
                }
            }

            if (!empty($updates)) {
                $client->fill($updates);
            }
            $client->meta = $meta;
            $client->save();
        }

        try {
            // ثبت رزرو توسط سرویس مرکزی با شماره همراه معتبر و قطعی کلاینت
            $bookingData = $request->all();
            $bookingData['guest_phone'] = $client->phone; // هویت کلاینت احراز شده و غیرقابل جعل

            if (!empty($dynamicClientData['full_name'])) {
                $bookingData['guest_full_name'] = $dynamicClientData['full_name'];
            } elseif (!empty($client->full_name)) {
                $bookingData['guest_full_name'] = $client->full_name;
            }

            if (!empty($dynamicClientData['national_code'])) {
                $bookingData['guest_national_code'] = $dynamicClientData['national_code'];
            } elseif (!empty($client->national_code)) {
                $bookingData['guest_national_code'] = $client->national_code;
            }

            $bookingData['client_form_data'] = $dynamicClientData;

            $bookingService = app(RentalBookingService::class);
            $booking = $bookingService->createBooking($property, $client, $bookingData);

            // پاک‌سازی پیش‌نویس از سشن
            session()->forget('rental_booking_draft');

            $isAwaitingPayment = $booking->status === PropertyRentalBooking::STATUS_AWAITING_PAYMENT;
            $msg = $isAwaitingPayment
                ? 'رزرو آنی شما با موفقیت ثبت شد. در حال هدایت به درگاه پرداخت...'
                : 'درخواست رزرو شما با موفقیت ثبت شد و جهت تأیید برای میزبان ارسال گردید.';

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success'      => true,
                    'message'      => $msg,
                    'booking_id'   => $booking->id,
                    'booking_code' => $booking->booking_code,
                    'status'       => $booking->status,
                    'redirect_url' => route('client.rental-bookings.show', $booking->id),
                ]);
            }

            return redirect()->route('client.rental-bookings.show', $booking->id)->with('success', $msg);

        } catch (ValidationException $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => collect($e->errors())->flatten()->first(),
                    'errors'  => $e->errors(),
                ], 422);
            }
            return back()->withErrors($e->errors())->withInput();
        } catch (\Throwable $e) {
            Log::error('Booking creation error: ' . $e->getMessage());
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'خطا در ثبت رزرو: ' . $e->getMessage(),
                ], 500);
            }
            return back()->with('error', 'خطا در ثبت رزرو: ' . $e->getMessage())->withInput();
        }
    }
}
