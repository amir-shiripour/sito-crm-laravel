<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Settings\Entities\Setting;
use Illuminate\Support\Facades\Route;

class PageController extends Controller
{
    /**
     * نمایش صفحه اصلی سایت (فرانت).
     */
    public function home()
    {
        $siteDisplayType = 'landing';
        $appTheme = 'default';

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('settings')) {
                $siteDisplayType = Setting::where('key', 'site_display_type')->value('value') ?? 'landing';
                $appTheme = Setting::where('key', 'app_theme')->value('value') ?? 'default';
            }
        } catch (\Throwable $e) {
            $siteDisplayType = 'landing';
            $appTheme = 'default';
        }

        if ($siteDisplayType === 'admin') {
            return $this->redirectToDashboard();
        }

        $appThemeLower = strtolower($appTheme);

        $data = [
            'appTheme' => $appThemeLower,
        ];

        // [Architecture Note]: واکشی دیتای واقعی برای تم‌هایی که نیاز به لیست سرویس‌های رزرو دارند
        // استفاده از class_exists برای جلوگیری از خطای سیستمی در صورت غیرفعال بودن ماژول Booking
        if (in_array($appThemeLower, ['booking', 'default'])) {
            if (class_exists(\Modules\Booking\Entities\BookingService::class) && \App\Services\Modules\BaseModuleInstaller::isInstalled('Booking') && \Illuminate\Support\Facades\Schema::hasTable('booking_settings')) {

                $engine = app(\Modules\Booking\Services\BookingEngine::class);
                $settings = \Modules\Booking\Entities\BookingSetting::current();

                $services = \Modules\Booking\Entities\BookingService::query()
                    ->where('status', \Modules\Booking\Entities\BookingService::STATUS_ACTIVE)
                    ->with(['serviceProviders' => function ($query) {
                        $query->where('is_active', true)->with('provider');
                    }])
                    ->orderBy('name')
                    ->get();

                // فیلتر کردن سرویس‌هایی که قابلیت رزرو آنلاین دارند
                $availableServices = $services->filter(function ($service) use ($engine, $settings) {
                    if (!$settings->global_online_booking_enabled) {
                        return false;
                    }
                    foreach ($service->serviceProviders as $sp) {
                        if ($sp->is_active && $engine->isOnlineBookingEnabled($service->id, $sp->provider_user_id)) {
                            return true;
                        }
                    }
                    return false;
                });

                // منطق محاسبه مالیات (مانند کنترلر OnlineBookingController)
                $applyTax = function($price) use ($settings) {
                    if (!$settings->tax_enabled || empty($price)) return $price;
                    $amount = (float) $settings->tax_amount;
                    if ($settings->tax_type === 'PERCENT') return $price + ($price * $amount / 100);
                    return $price + $amount;
                };

                // محاسبه قیمت نهایی برای همه سرویس‌ها
                $availableServices->transform(function ($service) use ($applyTax) {
                    $service->final_price = $applyTax($service->base_price);
                    return $service;
                });

                // بررسی جریان ثبت نوبت کاربر
                $flow = $settings->user_appointment_flow ?? 'SERVICE_FIRST';
                $data['flow'] = $flow;
                $data['bookingSettings'] = $settings;

                if ($flow === 'PROVIDER_FIRST') {
                    $providers = collect();
                    foreach ($availableServices as $service) {
                        foreach ($service->serviceProviders as $sp) {
                            if ($sp->is_active && $engine->isOnlineBookingEnabled($service->id, $sp->provider_user_id)) {
                                $prov = $sp->provider;
                                if ($prov && !$providers->contains('id', $prov->id)) {
                                    $prov->min_price = $service->final_price;
                                    $providers->push($prov);
                                } else if ($prov) {
                                    $existingProv = $providers->firstWhere('id', $prov->id);
                                    $existingProv->min_price = min($existingProv->min_price, $service->final_price);
                                }
                            }
                        }
                    }
                    $data['bookingItems'] = $providers;
                } else {
                    $data['bookingItems'] = $availableServices;
                }

            } else {
                $data['bookingItems'] = collect();
                $data['flow'] = 'SERVICE_FIRST';
            }
        }

        // [Architecture Note]: واکشی دیتای واقعی برای تم املاک (Properties) و تم اختصاصی مستر ویلا لفور (MrVilaLafoor)
        if (in_array($appThemeLower, ['properties', 'mrvilalafoor'])) {
            if (class_exists(\Modules\Properties\Entities\Property::class)) {
                // دریافت املاک و اقامتگاه‌ها برای نمایش در صفحه اصلی با بررسی وضعیت انتشار، تایید و میزبان فعال
                $propertiesQuery = \Modules\Properties\Entities\Property::publishedAndApproved();

                // برای تم اختصاصی لفور، فقط اقامتگاه‌های اجاره روزانه واکشی شوند
                if ($appThemeLower === 'mrvilalafoor') {
                    $propertiesQuery->where('listing_type', 'daily_rental');
                }

                $withRelations = ['status', 'category', 'attributeValues.attribute', 'rentalConfig', 'host.user', 'images', 'revisions'];

                $propertiesLimit = $appThemeLower === 'mrvilalafoor' ? 100 : 16;
                $latestProperties = (clone $propertiesQuery)
                    ->with($withRelations)
                    ->latest()
                    ->take($propertiesLimit)
                    ->get();

                // واکشی جداگانه اقامتگاه‌های دارای تخفیف فعال تا در صورت قدیمی‌تر بودن از لیست محدودشده جا نمانند
                $discountedProperties = (clone $propertiesQuery)
                    ->whereHas('rentalConfig', function ($q) {
                        $q->where('has_discount', 1)->where('discount_value', '>', 0);
                    })
                    ->with($withRelations)
                    ->latest()
                    ->get();

                // واکشی جداگانه اقامتگاه‌های ویژه تا در صورت قدیمی‌تر بودن از لیست محدودشده جا نمانند
                $specialProperties = (clone $propertiesQuery)
                    ->where(function ($q) {
                        $q->where('meta->is_special', true)
                          ->orWhere('meta->is_special', 1)
                          ->orWhere('meta->is_special', '1');
                    })
                    ->with($withRelations)
                    ->latest()
                    ->get();

                $data['latestProperties'] = $latestProperties
                    ->merge($discountedProperties)
                    ->merge($specialProperties)
                    ->unique('id')
                    ->values();
                $data['properties'] = $data['latestProperties'];

                if ($appThemeLower === 'mrvilalafoor') {
                    $data['allSearchProperties'] = (clone $propertiesQuery)
                        ->latest()
                        ->get(['id', 'title', 'code', 'slug', 'city', 'province', 'cover_image']);
                }

                // واکشی امن تنظیمات دسترسی برای جلوگیری از ارور در View
                $getSetting = function($key) {
                    $val = \Modules\Properties\Entities\PropertySetting::get($key);
                    return $val ? json_decode($val, true) : [];
                };

                $data['priceRoles'] = $getSetting('visibility_price_info');
                $data['coverRoles'] = $getSetting('visibility_cover_image');
                $data['mapRoles'] = $getSetting('visibility_map_info');
                $data['showFeaturesInCard'] = \Modules\Properties\Entities\PropertySetting::get('show_features_in_card', 1);

                // تنظیمات جستجوی هوشمند را برای ویو ارسال می‌کنیم
                $data['aiSearchEnabled'] = \Modules\Properties\Entities\PropertySetting::get('ai_property_search', 0);
                $data['currency'] = \Modules\Properties\Entities\PropertySetting::getCurrency();
                $data['currencyLabel'] = \Modules\Properties\Entities\PropertySetting::getCurrencyLabel();

                // تنظیمات اختصاصی اجاره روزانه و بازار چندمیزبانی
                $data['rentalModeEnabled'] = (bool) \Modules\Properties\Entities\PropertySetting::get('rental_mode_enabled', 1);
                $data['rentalMultiHostEnabled'] = (bool) \Modules\Properties\Entities\PropertySetting::get('rental_multi_host_enabled', 0);

                // محتوای متنی، معرفی و سئو صفحه اصلی
                $data['rentalSeoContentEnabled'] = (bool) \Modules\Properties\Entities\PropertySetting::get('rental_seo_content_enabled', 1);
                $data['rentalSeoContentTitle'] = \Modules\Properties\Entities\PropertySetting::get('rental_seo_content_title', 'مستر ویلا؛ سامانه رزرواسیون و اجاره آنلاین ویلا و اقامتگاه در شمال');
                $data['rentalSeoContentBody'] = \Modules\Properties\Entities\PropertySetting::get('rental_seo_content_body', "مستر ویلا سال‌ها است که به عنوان مرجع تخصصی رزرو و اجاره آنلاین انواع اقامتگاه، کلبه‌های جنگلی، سوئیت و ویلاهای استخردار در زیباترین مناطق شمال کشور به‌ویژه منطقه سرسبز لفور و سوادکوه شناخته می‌شود. هدف ما ایجاد تجربه‌ای بی‌دغدغه و مطمئن از سفر برای تمام میهمانان گرامی است. تضمین تطابق کامل تصاویر با اقامتگاه، پشتیبانی ۲۴ ساعته در تمام روزهای هفته، تحویل تضمین‌شده و تسویه با میزبان پس از رضایت و ورود میهمان، از استانداردهای بنیادین مستر ویلا می‌باشد. با خیالی آسوده اقامتگاه رویایی خود را بررسی کرده و تنها با چند کلیک، خاطره‌ای ماندگار در دل طبیعت بسازید.");

                // مقاصد در دسترس (استان‌ها و شهرهایی که اقامتگاه فعال و قابل رزرو دارند)
                $data['availableDestinations'] = \Modules\Properties\Entities\Property::publishedAndApproved()
                    ->where('listing_type', 'daily_rental')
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
                $data['rentalDisplaySettings'] = [
                    'show_host_box' => \Modules\Properties\Entities\PropertySetting::get('rental_show_host_box', 'all'),
                    'host_show_avatar' => (bool) \Modules\Properties\Entities\PropertySetting::get('rental_host_show_avatar', 1),
                    'host_show_badge' => (bool) \Modules\Properties\Entities\PropertySetting::get('rental_host_show_badge', 1),
                    'host_show_about' => (bool) \Modules\Properties\Entities\PropertySetting::get('rental_host_show_about', 1),
                    'host_show_phone' => \Modules\Properties\Entities\PropertySetting::get('rental_host_show_phone', 'confirmed_booking'),
                    'show_address' => \Modules\Properties\Entities\PropertySetting::get('rental_show_address', 'all'),
                    'show_map' => \Modules\Properties\Entities\PropertySetting::get('rental_show_map', 'all'),
                    'map_display_type' => \Modules\Properties\Entities\PropertySetting::get('rental_map_display_type', 'circle_then_exact'),
                    'map_circle_radius' => (int) \Modules\Properties\Entities\PropertySetting::get('rental_map_circle_radius', 300),
                    'show_direct_call_btn' => \Modules\Properties\Entities\PropertySetting::get('rental_show_direct_call_btn', 'all'),
                ];
            } else {
                $data['latestProperties'] = collect();
                $data['properties'] = collect();
                $data['priceRoles'] = [];
                $data['coverRoles'] = [];
                $data['mapRoles'] = [];
                $data['showFeaturesInCard'] = 1;
                $data['aiSearchEnabled'] = 0;
                $data['rentalModeEnabled'] = true;
                $data['rentalMultiHostEnabled'] = false;
                $data['rentalDisplaySettings'] = [];
                $data['currency'] = 'toman';
                $data['currencyLabel'] = 'تومان';
            }
        }

        // [Architecture Note]: واکشی دیتای واقعی برای تم نصاب‌باشی (FieldService)
        if ($appThemeLower === 'fieldservice') {
            if (class_exists(\Modules\FieldService\App\Models\Category::class) && \Illuminate\Support\Facades\Schema::hasTable('field_service_categories')) {
                $data['fsCategories'] = \Modules\FieldService\App\Models\Category::where('is_active', true)->get();
                $data['activeTechCount'] = \Modules\FieldService\App\Models\Technician::where('is_online', true)->count();
                $data['totalTechCount'] = \Modules\FieldService\App\Models\Technician::count();
                $data['technicianPayoutShare'] = 85;
                $data['baseTravelFee'] = (float) config('fieldservice.default_travel_fee', 60000);
                $data['defaultWarrantyDays'] = (int) config('fieldservice.default_warranty_days', 90);
                $data['completedOrdersCount'] = \Modules\FieldService\App\Models\ServiceOrder::where('status', \Modules\FieldService\App\Enums\OrderStatus::COMPLETED)->count();
                $data['landingAnnouncement'] = \Modules\FieldService\App\Models\FieldServiceSetting::get('landing_announcement_text', 'جذب و استخدام سراسری تکنسین و متخصصان فنی در مازندران');
                $data['supportPhone'] = \Modules\FieldService\App\Models\FieldServiceSetting::getSupportPhone();
                $data['companyName'] = \Modules\FieldService\App\Models\FieldServiceSetting::get('landing_company_name', 'شرکت زانیار آزادیار سهند');
                $data['companyRegistrationNumber'] = \Modules\FieldService\App\Models\FieldServiceSetting::get('landing_company_registration_number', '');
            } else {
                $data['fsCategories'] = collect();
                $data['activeTechCount'] = 0;
                $data['totalTechCount'] = 0;
                $data['technicianPayoutShare'] = 85;
                $data['baseTravelFee'] = 60000;
                $data['defaultWarrantyDays'] = 90;
                $data['completedOrdersCount'] = 0;
                $data['landingAnnouncement'] = 'جذب و استخدام سراسری تکنسین و متخصصان فنی در مازندران';
                $data['supportPhone'] = class_exists(\Modules\FieldService\App\Models\FieldServiceSetting::class)
                    ? \Modules\FieldService\App\Models\FieldServiceSetting::getSupportPhone()
                    : (function_exists('get_setting') ? get_setting('contact_phone') : null);
                $data['companyName'] = 'شرکت زانیار آزادیار سهند';
                $data['companyRegistrationNumber'] = '';
            }
        }

        if ($siteDisplayType === 'theme') {
            if ($appThemeLower === 'booking') {
                return redirect()->route('booking.public.index');
            } elseif ($appThemeLower === 'properties') {
                return redirect()->route('properties.index');
            } elseif ($appThemeLower === 'market' || $appThemeLower === 'shop') {
                if (Route::has('market.public.index')) {
                    return redirect()->route('market.public.index');
                }
                return $this->redirectToDashboard();
            } elseif ($appThemeLower === 'fieldservice') {
                return redirect()->route('fieldservice.customer');
            } else {
                // شرکتی و سایر مواردی که هنوز تعریف نشده‌اند
                return $this->redirectToDashboard();
            }
        }

        // بررسی و رندرینگ پویای قالب از طریق ThemeManager
        $themeManager = app(\App\Services\ThemeManager::class);
        if ($themeManager->isSpaTheme()) {
            return $themeManager->handleSpaResponse();
        }

        $viewPath = $themeManager->resolveView('index', "themes.{$appThemeLower}.index");

        return view($viewPath, $data);
    }

    /**
     * نمایش صفحه قوانین و مقررات سایت.
     */
    public function terms()
    {
        $globalSettings = [];
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('settings')) {
                $globalSettings = Setting::pluck('value', 'key')->toArray();
            }
        } catch (\Throwable $e) {
            $globalSettings = [];
        }

        $appName = $globalSettings['app_name'] ?? $globalSettings['site_title'] ?? config('app.name', 'مستر ویلا لفور');
        $contactPhone = $globalSettings['contact_phone'] ?? $globalSettings['company_phone'] ?? $globalSettings['phone'] ?? null;
        $contactEmail = $globalSettings['contact_email'] ?? null;
        $address = $globalSettings['address'] ?? $globalSettings['identity_full_address'] ?? null;

        $themeManager = app(\App\Services\ThemeManager::class);
        $viewPath = $themeManager->resolveView('pages.terms', 'themes.mrvilalafoor.pages.terms');

        return view($viewPath, [
            'appName' => $appName,
            'contactPhone' => $contactPhone,
            'contactEmail' => $contactEmail,
            'address' => $address,
        ]);
    }

    /**
     * هدایت کاربر به داشبورد مربوطه بر اساس نقش کاربر
     */
    protected function redirectToDashboard()
    {
        if (auth()->check()) {
            $user = auth()->user();
            if (method_exists($user, 'hasRole') && $user->hasRole('super-admin')) {
                return redirect()->route('admin.dashboard');
            }
            return redirect()->route('user.dashboard');
        }

        return redirect()->route('admin.dashboard');
    }
}
