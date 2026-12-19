<?php

namespace Modules\Properties\App\Http\Controllers\User;

use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Modules\Properties\Entities\PropertySetting;
use Modules\Properties\Entities\Property;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

class SettingsController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:properties.settings.manage')->only(['index', 'update']);
    }

    public function index()
    {
        $currency = PropertySetting::get('currency', 'toman');
        $max_file_size = PropertySetting::get('max_file_size', 10240);
        $max_gallery_images = PropertySetting::get('max_gallery_images', 10);
        $allowed_file_types = PropertySetting::get('allowed_file_types', 'jpeg,png,jpg,gif');

        // Video Settings
        $max_video_size = PropertySetting::get('max_video_size', 20480); // 20MB default
        $allowed_video_types = PropertySetting::get('allowed_video_types', 'mp4,mov,avi');

        // Code Settings
        $property_code_prefix = PropertySetting::get('property_code_prefix', 'P');
        $property_code_separator = PropertySetting::get('property_code_separator', '-');
        $property_code_include_year = PropertySetting::get('property_code_include_year', 1);
        $property_code_use_category_slug = PropertySetting::get('property_code_use_category_slug', 0);

        // Card Display Settings
        $show_features_in_card = PropertySetting::get('show_features_in_card', 1);
        $show_bookmark_button = PropertySetting::get('show_bookmark_button', 1);

        // Guest Restriction Settings
        $restrict_public_index_guests = PropertySetting::get('restrict_public_index_guests', 0);
        $restrict_public_map_guests = PropertySetting::get('restrict_public_map_guests', 0);

        // AI Settings
        $ai_property_completion = PropertySetting::get('ai_property_completion', 0);
        $ai_property_search = PropertySetting::get('ai_property_search', 0);

        // Visibility Settings
        $roles = Role::all();

        // Helper to get setting or default
        $getSetting = function($key, $default = []) {
            $val = PropertySetting::get($key);
            $decoded = $val ? json_decode($val, true) : [];
            // If decoded is empty (e.g. "[]" or null), use default.
            // This ensures that if the setting was saved as empty previously (or never set), defaults are applied.
            return !empty($decoded) ? $decoded : $default;
        };

        // For sensitive data, default to admin/super-admin if not set
        $visibility_owner_info = $getSetting('visibility_owner_info', ['super-admin', 'admin', 'guest']);
        $visibility_confidential_notes = $getSetting('visibility_confidential_notes', ['super-admin', 'admin', 'guest']);

        // For public data, default to empty (public)
        $visibility_price_info = $getSetting('visibility_price_info', ['super-admin', 'admin', 'guest']);
        $visibility_map_info = $getSetting('visibility_map_info', ['super-admin', 'admin', 'guest']);
        $visibility_cover_image = $getSetting('visibility_cover_image', ['super-admin', 'admin', 'guest']);
        $visibility_gallery_images = $getSetting('visibility_gallery_images', ['super-admin', 'admin', 'guest']);
        $visibility_min_price = $getSetting('visibility_min_price', ['super-admin', 'admin', 'guest']);
        $visibility_convertible = $getSetting('visibility_convertible', ['super-admin', 'admin', 'guest']);
        $visibility_convertible_with = $getSetting('visibility_convertible_with', ['super-admin', 'admin', 'guest']);

        // Agent Roles
        $agent_roles = $getSetting('agent_roles', []);

        // Office Location Settings
        $office_location_lat = PropertySetting::get('office_location_lat');
        $office_location_lng = PropertySetting::get('office_location_lng');
        $office_location_title = PropertySetting::get('office_location_title', 'دفتر مرکزی');

        // Map Service Settings
        $map_service = PropertySetting::get('map_service', 'leaflet');
        $map_ir_api_key = PropertySetting::get('map_ir_api_key');
        $map_boundary_scope = PropertySetting::get('map_boundary_scope', 'iran');
        $rawMapProvinces = PropertySetting::get('map_selected_provinces');
        $map_selected_provinces = is_array($rawMapProvinces) 
            ? $rawMapProvinces 
            : (!empty($rawMapProvinces) ? json_decode($rawMapProvinces, true) : []);
        if (!is_array($map_selected_provinces)) {
            $map_selected_provinces = [];
        }
        $map_all_provinces = \Modules\Properties\Services\MapBoundaryService::getProvinceNames();
        $map_bounds_config = \Modules\Properties\Services\MapBoundaryService::getBoundsConfig();

        // Rental Mode & Multi-Host Settings
        $rental_mode_enabled = PropertySetting::get('rental_mode_enabled', 0);
        $rental_video_enabled = PropertySetting::get('rental_video_enabled', 1);
        $rental_building_enabled = PropertySetting::get('rental_building_enabled', 1);
        $rental_multi_host_enabled = PropertySetting::get('rental_multi_host_enabled', 0);
        $rental_host_auto_approve = PropertySetting::get('rental_host_auto_approve', 0);
        $rental_property_auto_approve = PropertySetting::get('rental_property_auto_approve', 0);
        $rental_pending_host_can_create = PropertySetting::get('rental_pending_host_can_create', 0);
        $rental_redirect_host_to_dashboard = PropertySetting::get('rental_redirect_host_to_dashboard', 1);
        $rental_default_commission = PropertySetting::get('rental_default_commission', 10);
        $rental_payment_deadline_minutes = PropertySetting::get('rental_payment_deadline_minutes');
        if ($rental_payment_deadline_minutes === null || $rental_payment_deadline_minutes === '') {
            $legacyHours = PropertySetting::get('rental_payment_deadline_hours');
            $rental_payment_deadline_minutes = ($legacyHours !== null && $legacyHours !== '' && (int) $legacyHours > 0)
                ? ((int) $legacyHours * 60)
                : 20;
        }
        $rental_property_types = Property::getRentalPropertyTypes();

        // Settlement Rules Settings
        $rental_settlement_rules_title = PropertySetting::get('rental_settlement_rules_title', 'قوانین و رویه تسویه حساب درآمد:');
        $rawSettlementRules = PropertySetting::get('rental_settlement_rules');
        $rental_settlement_rules = $rawSettlementRules ? json_decode($rawSettlementRules, true) : null;
        if (empty($rental_settlement_rules) || !is_array($rental_settlement_rules)) {
            $rental_settlement_rules = [
                [
                    'title' => 'زمان تسویه',
                    'text' => 'مبالغ رزروها پس از تحویل اقامتگاه به مسافر و ورود بدون مغایرت در اولین سیکل پایا واریز می‌گردد.',
                ],
                [
                    'title' => 'کارمزد پلتفرم',
                    'text' => 'سهم پلتفرم از هر رزرو {commission}٪ بوده و مابقی مستقیماً به شبا واریز می‌شود.',
                ],
                [
                    'title' => 'تطابق حساب',
                    'text' => 'نام صاحب حساب باید با اطلاعات هویتی و کد ملی همخوانی کامل داشته باشد.',
                ],
            ];
        }

        // Rental Cancellation Policies (سیاست‌های لغو رزرو)
        $cancellationPolicyService = app(\Modules\Properties\Services\CancellationPolicyService::class);
        $rental_cancellation_policies = $cancellationPolicyService->getPolicies();
        $rental_cancellation_common_rules = $cancellationPolicyService->getCommonRules();
        $rental_default_cancellation_policy_key = $cancellationPolicyService->getDefaultPolicyKey();

        // Rental Display & Host Privacy Settings (تنظیمات نمایش جزئیات اقامتگاه، نقشه و تماس)
        $rental_show_host_box = PropertySetting::get('rental_show_host_box', 'all');
        $rental_host_show_avatar = PropertySetting::get('rental_host_show_avatar', 1);
        $rental_host_show_badge = PropertySetting::get('rental_host_show_badge', 1);
        $rental_host_show_about = PropertySetting::get('rental_host_show_about', 1);
        $rental_host_show_phone = PropertySetting::get('rental_host_show_phone', 'confirmed_booking');

        $rental_show_address = PropertySetting::get('rental_show_address', 'confirmed_booking');
        $rental_show_map = PropertySetting::get('rental_show_map', 'all');
        $rental_map_display_type = PropertySetting::get('rental_map_display_type', 'circle_then_exact');
        $rental_map_circle_radius = PropertySetting::get('rental_map_circle_radius', 300);
        $rental_show_navigation_btns = PropertySetting::get('rental_show_navigation_btns', 'with_exact_location');
        $rawNavApps = PropertySetting::get('rental_navigation_apps', null);
        $rental_navigation_apps = $rawNavApps === null
            ? ['google_maps', 'balad', 'neshan', 'waze']
            : (is_array($rawNavApps) ? $rawNavApps : (is_array($decodedNav = json_decode((string) $rawNavApps, true)) ? $decodedNav : ['google_maps', 'balad', 'neshan', 'waze']));

        $rental_show_direct_call_btn = PropertySetting::get('rental_show_direct_call_btn', 'all');
        $rental_default_cancellation_policy = PropertySetting::get('rental_default_cancellation_policy', '');

        $bookingWindowService = app(\Modules\Properties\Services\RentalBookingWindowService::class);
        $rental_booking_window_months = $bookingWindowService->getAllowedMonthsCount();
        $rental_booking_extra_ranges = $bookingWindowService->getExtraRanges();

        // Hero Promotional Banners / Slides (اسلایدر و بنرهای تبلیغاتی)
        $rawHeroSlides = PropertySetting::get('rental_hero_slides');
        $rental_hero_slides = $rawHeroSlides ? json_decode($rawHeroSlides, true) : [];
        if (!is_array($rental_hero_slides)) {
            $rental_hero_slides = [];
        }

        // Hero Section Background Images & Alignment (تصویر پس‌زمینه هیرو سکشن و چیدمان عمودی)
        $rental_hero_bg_image = PropertySetting::get('rental_hero_bg_image');
        $rental_hero_mobile_bg_image = PropertySetting::get('rental_hero_mobile_bg_image');
        $rental_hero_valign = PropertySetting::get('rental_hero_valign', 'center');
        $rental_hero_bg_position = PropertySetting::get('rental_hero_bg_position', 'center');
        $rental_hero_mobile_bg_position = PropertySetting::get('rental_hero_mobile_bg_position', 'center');

        // Host Tips Settings (نکات کلیدی میزبانی موفق)
        $rental_host_tips_enabled = PropertySetting::get('rental_host_tips_enabled', 1);
        $rental_host_tips_title = PropertySetting::get('rental_host_tips_title', 'نکات کلیدی میزبانی موفق');
        $rawHostTips = PropertySetting::get('rental_host_tips');
        $rental_host_tips = $rawHostTips ? json_decode($rawHostTips, true) : null;
        if (empty($rental_host_tips) || !is_array($rental_host_tips)) {
            $rental_host_tips = [
                [
                    'title' => 'بروزرسانی تقویم',
                    'text' => 'روزهایی که اقامتگاه خارج از پلتفرم پر شده است را از بخش «مدیریت تقویم» مسدود نمایید تا از تداخل رزرو جلوگیری شود.',
                ],
                [
                    'title' => 'نرخ‌گذاری فصلی و پیک',
                    'text' => 'تعیین نرخ دقیق آخر هفته و ایام پیک باعث افزایش رتبه نمایش اقامتگاه شما در نتایج جستجو می‌شود.',
                ],
                [
                    'title' => 'ویرایش مدارک هویتی',
                    'text' => 'در صورت تغییر اطلاعات احراز هویت پس از تأیید، وضعیت مدارک مجدداً جهت بررسی امنیتی به حالت «در انتظار بررسی» تغییر می‌یابد.',
                ],
            ];
        }

        // Host Tutorial Video Settings (ویدیو آموزش ثبت اقامتگاه در داشبورد میزبان)
        $rental_host_tutorial_title = PropertySetting::get('rental_host_tutorial_title', 'آموزش گام‌به‌گام ثبت اقامتگاه جدید');
        $rental_host_tutorial_description = PropertySetting::get('rental_host_tutorial_description', 'برای آشنایی سریع با نحوه ثبت اطلاعات، تصاویر، تقویم و قیمت‌گذاری اقامتگاه، ویدیوی آموزشی زیر را مشاهده فرمایید.');
        $rental_host_tutorial_video = PropertySetting::get('rental_host_tutorial_video');

        // Rental Homepage SEO & About Content (محتوای متنی، معرفی و سئو صفحه اصلی)
        $rental_seo_content_enabled = PropertySetting::get('rental_seo_content_enabled', 1);
        $rental_seo_content_title = PropertySetting::get('rental_seo_content_title', 'مستر ویلا؛ سامانه رزرواسیون و اجاره آنلاین ویلا و اقامتگاه در شمال');
        $rental_seo_content_body = PropertySetting::get('rental_seo_content_body', "مستر ویلا سال‌ها است که به عنوان مرجع تخصصی رزرو و اجاره آنلاین انواع اقامتگاه، کلبه‌های جنگلی، سوئیت و ویلاهای استخردار در زیباترین مناطق شمال کشور به‌ویژه منطقه سرسبز لفور و سوادکوه شناخته می‌شود. هدف ما ایجاد تجربه‌ای بی‌دغدغه و مطمئن از سفر برای تمام میهمانان گرامی است. تضمین تطابق کامل تصاویر با اقامتگاه، پشتیبانی ۲۴ ساعته در تمام روزهای هفته، تحویل تضمین‌شده و تسویه با میزبان پس از رضایت و ورود میهمان، از استانداردهای بنیادین مستر ویلا می‌باشد. با خیالی آسوده اقامتگاه رویایی خود را بررسی کرده و تنها با چند کلیک، خاطره‌ای ماندگار در دل طبیعت بسازید.");

        // Storage Report
        $storagePath = 'properties';
        $totalSize = 0;
        $fileCount = 0;

        if (Storage::disk('public')->exists($storagePath)) {
            $files = Storage::disk('public')->allFiles($storagePath);
            $fileCount = count($files);
            foreach ($files as $file) {
                $totalSize += Storage::disk('public')->size($file);
            }
        }

        $formattedSize = $this->formatBytes($totalSize);

        return view('properties::user.settings.index', compact(
            'currency',
            'max_file_size',
            'max_gallery_images',
            'allowed_file_types',
            'max_video_size',
            'allowed_video_types',
            'property_code_prefix',
            'property_code_separator',
            'property_code_include_year',
            'property_code_use_category_slug',
            'show_features_in_card',
            'show_bookmark_button',
            'restrict_public_index_guests',
            'restrict_public_map_guests',
            'ai_property_completion',
            'ai_property_search',
            'formattedSize',
            'fileCount',
            'roles',
            'visibility_owner_info',
            'visibility_confidential_notes',
            'visibility_price_info',
            'visibility_map_info',
            'visibility_cover_image',
            'visibility_gallery_images',
            'visibility_min_price',
            'visibility_convertible',
            'visibility_convertible_with',
            'agent_roles',
            'office_location_lat',
            'office_location_lng',
            'office_location_title',
            'map_service',
            'map_ir_api_key',
            'map_boundary_scope',
            'map_selected_provinces',
            'map_all_provinces',
            'map_bounds_config',
            'rental_mode_enabled',
            'rental_video_enabled',
            'rental_building_enabled',
            'rental_multi_host_enabled',
            'rental_host_auto_approve',
            'rental_property_auto_approve',
            'rental_pending_host_can_create',
            'rental_redirect_host_to_dashboard',
            'rental_default_commission',
            'rental_payment_deadline_minutes',
            'rental_settlement_rules_title',
            'rental_settlement_rules',
            'rental_host_tips_enabled',
            'rental_host_tips_title',
            'rental_host_tips',
            'rental_host_tutorial_title',
            'rental_host_tutorial_description',
            'rental_host_tutorial_video',
            'rental_property_types',
            'rental_show_host_box',
            'rental_host_show_avatar',
            'rental_host_show_badge',
            'rental_host_show_about',
            'rental_host_show_phone',
            'rental_show_address',
            'rental_show_map',
            'rental_map_display_type',
            'rental_map_circle_radius',
            'rental_show_direct_call_btn',
            'rental_default_cancellation_policy',
            'rental_cancellation_policies',
            'rental_cancellation_common_rules',
            'rental_default_cancellation_policy_key',
            'rental_hero_slides',
            'rental_hero_bg_image',
            'rental_hero_mobile_bg_image',
            'rental_hero_valign',
            'rental_hero_bg_position',
            'rental_hero_mobile_bg_position',
            'rental_seo_content_enabled',
            'rental_seo_content_title',
            'rental_seo_content_body',
            'rental_booking_window_months',
            'rental_booking_extra_ranges',
            'rental_show_navigation_btns',
            'rental_navigation_apps'
        ));
    }

    public function update(Request $request)
    {
        $request->validate([
            'currency' => 'required|in:toman,rial',
            'max_file_size' => 'required|integer|min:1024',
            'max_gallery_images' => 'required|integer|min:1|max:50',
            'allowed_file_types' => 'required|string',
            'max_video_size' => 'required|integer|min:1024',
            'allowed_video_types' => 'required|string',
            'property_code_prefix' => 'nullable|string|max:10',
            'property_code_separator' => 'nullable|string|max:5',
            'property_code_include_year' => 'nullable|boolean',
            'property_code_use_category_slug' => 'nullable|boolean',
            'show_features_in_card' => 'nullable|boolean',
            'show_bookmark_button' => 'nullable|boolean',
            'restrict_public_index_guests' => 'nullable|boolean',
            'restrict_public_map_guests' => 'nullable|boolean',
            'ai_property_completion' => 'nullable|boolean',
            'ai_property_search' => 'nullable|boolean',
            'visibility_owner_info' => 'nullable|array',
            'visibility_confidential_notes' => 'nullable|array',
            'visibility_price_info' => 'nullable|array',
            'visibility_map_info' => 'nullable|array',
            'visibility_cover_image' => 'nullable|array',
            'visibility_gallery_images' => 'nullable|array',
            'visibility_min_price' => 'nullable|array',
            'visibility_convertible' => 'nullable|array',
            'visibility_convertible_with' => 'nullable|array',
            'agent_roles' => 'nullable|array',
            'office_location_lat' => 'nullable|numeric',
            'office_location_lng' => 'nullable|numeric',
            'office_location_title' => 'nullable|string|max:255',
            'map_service' => 'required|in:leaflet,map_ir',
            'map_ir_api_key' => 'nullable|string',
            'map_boundary_scope' => 'required|in:iran,custom_provinces',
            'rental_payment_deadline_minutes' => 'nullable|integer|min:1|max:10080',
            'map_selected_provinces' => 'nullable|array',
            'map_selected_provinces.*' => 'string',
            'rental_mode_enabled' => 'nullable|boolean',
            'rental_video_enabled' => 'nullable|boolean',
            'rental_building_enabled' => 'nullable|boolean',
            'rental_multi_host_enabled' => 'nullable|boolean',
            'rental_host_auto_approve' => 'nullable|boolean',
            'rental_property_auto_approve' => 'nullable|boolean',
            'rental_pending_host_can_create' => 'nullable|boolean',
            'rental_redirect_host_to_dashboard' => 'nullable|boolean',
            'rental_default_commission' => 'nullable|numeric|min:0|max:100',
            'rental_settlement_rules_title' => 'nullable|string|max:255',
            'rental_settlement_rules' => 'nullable|array',
            'rental_host_tips_enabled' => 'nullable|boolean',
            'rental_host_tips_title' => 'nullable|string|max:255',
            'rental_host_tips' => 'nullable|array',
            'rental_host_tutorial_title' => 'nullable|string|max:255',
            'rental_host_tutorial_description' => 'nullable|string|max:1000',
            'rental_host_tutorial_video_file' => 'nullable|file|mimes:mp4,webm,mov,m4v|max:102400',
            'rental_property_types' => 'nullable|array',
            'rental_show_host_box' => 'nullable|in:all,confirmed_booking,none',
            'rental_host_show_avatar' => 'nullable|boolean',
            'rental_host_show_badge' => 'nullable|boolean',
            'rental_host_show_about' => 'nullable|boolean',
            'rental_host_show_phone' => 'nullable|in:all,confirmed_booking,none',
            'rental_show_address' => 'nullable|in:all,confirmed_booking,none',
            'rental_show_map' => 'nullable|in:all,confirmed_booking,none',
            'rental_map_display_type' => 'nullable|in:circle,exact,circle_then_exact',
            'rental_map_circle_radius' => 'nullable|integer|min:50|max:5000',
            'rental_show_navigation_btns' => 'nullable|in:with_exact_location,confirmed_booking,none',
            'rental_navigation_apps' => 'nullable|array',
            'rental_navigation_apps.*' => 'in:google_maps,balad,neshan,waze',
            'rental_show_direct_call_btn' => 'nullable|in:all,confirmed_booking,none',
            'rental_default_cancellation_policy' => 'nullable|string',
            'rental_default_cancellation_policy_key' => 'nullable|in:easy,moderate,strict,peak,non_refundable',
            'rental_booking_window_months' => 'nullable|integer|min:1|max:24',
            'rental_booking_extra_ranges' => 'nullable|array',
            'rental_booking_extra_ranges.*.title' => 'nullable|string|max:120',
            'rental_booking_extra_ranges.*.from_jalali' => 'nullable|string|max:30',
            'rental_booking_extra_ranges.*.to_jalali' => 'nullable|string|max:30',
            'rental_cancellation_policies' => 'nullable|array',
            'rental_cancellation_common_rules' => 'nullable|array',
            'rental_hero_slides' => 'nullable|array',
            'rental_hero_slides.*.id' => 'nullable|string|max:100',
            'rental_hero_slides.*.title' => 'nullable|string|max:255',
            'rental_hero_slides.*.link' => 'nullable|string|max:500',
            'rental_hero_slides.*.target' => 'nullable|in:_self,_blank',
            'rental_hero_slides.*.is_active' => 'nullable|boolean',
            'rental_hero_slides.*.order' => 'nullable|integer',
            'rental_hero_slides.*.image' => 'nullable|string|max:500',
            'rental_hero_slides.*.image_file' => 'nullable|file|mimes:jpeg,png,jpg,webp,gif,avif|max:15360',
            'rental_hero_bg_image_file' => 'nullable|file|mimes:jpeg,png,jpg,webp,gif,avif|max:15360',
            'delete_rental_hero_bg_image' => 'nullable|boolean',
            'rental_hero_mobile_bg_image_file' => 'nullable|file|mimes:jpeg,png,jpg,webp,gif,avif|max:15360',
            'delete_rental_hero_mobile_bg_image' => 'nullable|boolean',
            'rental_hero_valign' => 'nullable|in:center,top',
            'rental_hero_bg_position' => 'nullable|in:center,top,bottom,left,right',
            'rental_hero_mobile_bg_position' => 'nullable|in:center,top,bottom,left,right',
            'rental_seo_content_enabled' => 'nullable|boolean',
            'rental_seo_content_title' => 'nullable|string|max:255',
            'rental_seo_content_body' => 'nullable|string',
        ]);

        $allowedFileTypes = str_replace(' ', '', $request->allowed_file_types);
        $allowedVideoTypes = str_replace(' ', '', $request->allowed_video_types);

        PropertySetting::set('currency', $request->currency);
        PropertySetting::set('max_file_size', $request->max_file_size);
        PropertySetting::set('max_gallery_images', $request->max_gallery_images);
        PropertySetting::set('allowed_file_types', $allowedFileTypes);

        PropertySetting::set('max_video_size', $request->max_video_size);
        PropertySetting::set('allowed_video_types', $allowedVideoTypes);

        PropertySetting::set('property_code_prefix', $request->property_code_prefix);
        PropertySetting::set('property_code_separator', $request->property_code_separator);
        PropertySetting::set('property_code_include_year', $request->has('property_code_include_year') ? 1 : 0);
        PropertySetting::set('property_code_use_category_slug', $request->has('property_code_use_category_slug') ? 1 : 0);

        PropertySetting::set('show_features_in_card', $request->has('show_features_in_card') ? 1 : 0);
        PropertySetting::set('show_bookmark_button', $request->has('show_bookmark_button') ? 1 : 0);
        PropertySetting::set('restrict_public_index_guests', $request->has('restrict_public_index_guests') ? 1 : 0);
        PropertySetting::set('restrict_public_map_guests', $request->has('restrict_public_map_guests') ? 1 : 0);

        // Save AI Settings
        PropertySetting::set('ai_property_completion', $request->has('ai_property_completion') ? 1 : 0);
        PropertySetting::set('ai_property_search', $request->has('ai_property_search') ? 1 : 0);

        // Save Visibility Settings
        PropertySetting::set('visibility_owner_info', json_encode($request->input('visibility_owner_info', [])));
        PropertySetting::set('visibility_confidential_notes', json_encode($request->input('visibility_confidential_notes', [])));
        PropertySetting::set('visibility_price_info', json_encode($request->input('visibility_price_info', [])));
        PropertySetting::set('visibility_map_info', json_encode($request->input('visibility_map_info', [])));
        PropertySetting::set('visibility_cover_image', json_encode($request->input('visibility_cover_image', [])));
        PropertySetting::set('visibility_gallery_images', json_encode($request->input('visibility_gallery_images', [])));
        PropertySetting::set('visibility_min_price', json_encode($request->input('visibility_min_price', [])));
        PropertySetting::set('visibility_convertible', json_encode($request->input('visibility_convertible', [])));
        PropertySetting::set('visibility_convertible_with', json_encode($request->input('visibility_convertible_with', [])));

        // Save Agent Roles
        PropertySetting::set('agent_roles', json_encode($request->input('agent_roles', [])));

        // Save Office Location
        PropertySetting::set('office_location_lat', $request->office_location_lat);
        PropertySetting::set('office_location_lng', $request->office_location_lng);
        PropertySetting::set('office_location_title', $request->office_location_title);

        // Save Map Service Settings
        PropertySetting::set('map_service', $request->map_service);
        PropertySetting::set('map_ir_api_key', $request->map_ir_api_key);
        PropertySetting::set('map_boundary_scope', $request->input('map_boundary_scope', 'iran'));
        $selectedProvinces = $request->input('map_selected_provinces', []);
        if (is_array($selectedProvinces)) {
            $selectedProvinces = array_values(array_filter($selectedProvinces));
        } else {
            $selectedProvinces = [];
        }
        PropertySetting::set('map_selected_provinces', json_encode($selectedProvinces, JSON_UNESCAPED_UNICODE));

        // Save Rental & Multi-Host Settings
        PropertySetting::set('rental_mode_enabled', $request->has('rental_mode_enabled') ? 1 : 0);
        PropertySetting::set('rental_video_enabled', $request->has('rental_video_enabled') ? 1 : 0);
        PropertySetting::set('rental_building_enabled', $request->has('rental_building_enabled') ? 1 : 0);
        PropertySetting::set('rental_multi_host_enabled', $request->has('rental_multi_host_enabled') ? 1 : 0);
        PropertySetting::set('rental_host_auto_approve', $request->has('rental_host_auto_approve') ? 1 : 0);
        PropertySetting::set('rental_property_auto_approve', $request->has('rental_property_auto_approve') ? 1 : 0);
        PropertySetting::set('rental_pending_host_can_create', $request->has('rental_pending_host_can_create') ? 1 : 0);
        PropertySetting::set('rental_redirect_host_to_dashboard', $request->has('rental_redirect_host_to_dashboard') ? 1 : 0);
        PropertySetting::set('rental_default_commission', $request->input('rental_default_commission', 10));

        $deadlineMinutes = (int) $request->input('rental_payment_deadline_minutes', 20);
        $deadlineMinutes = max(1, min(10080, $deadlineMinutes));
        PropertySetting::set('rental_payment_deadline_minutes', $deadlineMinutes);

        // Save Settlement Rules Settings
        if ($request->has('rental_settlement_rules_title')) {
            PropertySetting::set('rental_settlement_rules_title', $request->input('rental_settlement_rules_title', 'قوانین و رویه تسویه حساب درآمد:'));
        }
        if ($request->has('rental_settlement_rules') && is_array($request->rental_settlement_rules)) {
            $cleanRules = [];
            foreach ($request->rental_settlement_rules as $r) {
                if (!empty($r['text']) || !empty($r['title'])) {
                    $cleanRules[] = [
                        'title' => trim($r['title'] ?? ''),
                        'text' => trim($r['text'] ?? ''),
                    ];
                }
            }
            PropertySetting::set('rental_settlement_rules', json_encode($cleanRules, JSON_UNESCAPED_UNICODE));
        }

        // Save Host Tips Settings
        PropertySetting::set('rental_host_tips_enabled', $request->has('rental_host_tips_enabled') ? 1 : 0);
        if ($request->has('rental_host_tips_title')) {
            PropertySetting::set('rental_host_tips_title', $request->input('rental_host_tips_title', 'نکات کلیدی میزبانی موفق'));
        }
        if ($request->has('rental_host_tips') && is_array($request->rental_host_tips)) {
            $cleanTips = [];
            foreach ($request->rental_host_tips as $t) {
                if (!empty($t['text']) || !empty($t['title'])) {
                    $cleanTips[] = [
                        'title' => trim($t['title'] ?? ''),
                        'text' => trim($t['text'] ?? ''),
                    ];
                }
            }
            PropertySetting::set('rental_host_tips', json_encode($cleanTips, JSON_UNESCAPED_UNICODE));
        }

        // Save Cancellation Policies Settings
        if ($request->has('rental_default_cancellation_policy_key')) {
            PropertySetting::set(
                \Modules\Properties\Services\CancellationPolicyService::SETTING_DEFAULT_KEY,
                $request->input('rental_default_cancellation_policy_key', 'moderate')
            );
        }
        if ($request->has('rental_cancellation_policies') && is_array($request->rental_cancellation_policies)) {
            $defaults = \Modules\Properties\Services\CancellationPolicyService::getDefaultPolicies();
            $cleanPolicies = [];
            foreach ($defaults as $pKey => $def) {
                $inputPol = $request->rental_cancellation_policies[$pKey] ?? [];
                $tiers = [];
                if (isset($inputPol['tiers']) && is_array($inputPol['tiers'])) {
                    foreach ($inputPol['tiers'] as $tier) {
                        $tTitle = trim((string) ($tier['title'] ?? ''));
                        $tText = trim((string) ($tier['text'] ?? ''));
                        if ($tTitle !== '' || $tText !== '') {
                            $tiers[] = [
                                'color' => in_array($tier['color'] ?? '', ['emerald', 'amber', 'rose'], true) ? $tier['color'] : 'emerald',
                                'title' => $tTitle,
                                'time'  => trim((string) ($tier['time'] ?? '۱۲ ظهر')),
                                'text'  => $tText,
                            ];
                        }
                    }
                } else {
                    $tiers = $def['tiers'];
                }

                $cleanPolicies[$pKey] = [
                    'key'         => $pKey,
                    'label'       => trim((string) ($inputPol['label'] ?? '')) ?: $def['label'],
                    'badge_color' => $def['badge_color'],
                    'summary'     => trim((string) ($inputPol['summary'] ?? '')) ?: $def['summary'],
                    'description' => trim((string) ($inputPol['description'] ?? ($def['description'] ?? ''))),
                    'note'        => trim((string) ($inputPol['note'] ?? ($def['note'] ?? ''))),
                    'tiers'       => $tiers,
                ];
            }
            PropertySetting::set(
                \Modules\Properties\Services\CancellationPolicyService::SETTING_POLICIES,
                json_encode($cleanPolicies, JSON_UNESCAPED_UNICODE)
            );
        }
        if ($request->has('rental_cancellation_common_rules') && is_array($request->rental_cancellation_common_rules)) {
            $cleanCommon = array_values(array_filter(array_map(fn($r) => trim((string) $r), $request->rental_cancellation_common_rules)));
            PropertySetting::set(
                \Modules\Properties\Services\CancellationPolicyService::SETTING_COMMON_RULES,
                json_encode($cleanCommon, JSON_UNESCAPED_UNICODE)
            );
        }

        // Save Rental Property Types Settings
        if ($request->has('rental_property_types') && is_array($request->rental_property_types)) {
            $cleanRentalTypes = [];
            foreach ($request->rental_property_types as $key => $item) {
                $typeKey = trim($item['key'] ?? $key);
                $typeLabel = trim($item['label'] ?? '');
                $isActive = !empty($item['is_active']);
                $icon = trim($item['icon'] ?? '');
                $image = trim($item['image'] ?? '');

                if (!empty($typeKey) && !empty($typeLabel)) {
                    $cleanRentalTypes[$typeKey] = [
                        'key' => $typeKey,
                        'label' => $typeLabel,
                        'is_active' => $isActive,
                        'icon' => $icon ?: $typeKey,
                        'image' => $image,
                    ];
                }
            }
            if (!empty($cleanRentalTypes)) {
                PropertySetting::set('rental_property_types', json_encode($cleanRentalTypes, JSON_UNESCAPED_UNICODE));
            }
        }

        // Save Rental Display & Privacy Settings
        PropertySetting::set('rental_show_host_box', $request->input('rental_show_host_box', 'all'));
        PropertySetting::set('rental_host_show_avatar', $request->has('rental_host_show_avatar') ? 1 : 0);
        PropertySetting::set('rental_host_show_badge', $request->has('rental_host_show_badge') ? 1 : 0);
        PropertySetting::set('rental_host_show_about', $request->has('rental_host_show_about') ? 1 : 0);
        PropertySetting::set('rental_host_show_phone', $request->input('rental_host_show_phone', 'confirmed_booking'));

        PropertySetting::set('rental_show_address', $request->input('rental_show_address', 'confirmed_booking'));
        PropertySetting::set('rental_show_map', $request->input('rental_show_map', 'all'));
        PropertySetting::set('rental_map_display_type', $request->input('rental_map_display_type', 'circle_then_exact'));
        PropertySetting::set('rental_map_circle_radius', (int) $request->input('rental_map_circle_radius', 300));

        if ($request->has('rental_show_navigation_btns')) {
            PropertySetting::set('rental_show_navigation_btns', $request->input('rental_show_navigation_btns', 'with_exact_location'));
        }
        if ($request->has('rental_navigation_apps_submitted')) {
            $allowedNavKeys = ['google_maps', 'balad', 'neshan', 'waze'];
            $selectedNavApps = array_values(array_intersect($allowedNavKeys, (array) $request->input('rental_navigation_apps', [])));
            PropertySetting::set('rental_navigation_apps', json_encode($selectedNavApps, JSON_UNESCAPED_UNICODE));
        }

        PropertySetting::set('rental_show_direct_call_btn', $request->input('rental_show_direct_call_btn', 'all'));
        PropertySetting::set('rental_default_cancellation_policy', $request->input('rental_default_cancellation_policy'));

        // Save Guest Booking Date Window Restrictions (محدودیت بازه زمانی و ماه‌های مجاز رزرو)
        if ($request->filled('rental_booking_window_months')) {
            $monthsWindow = max(1, min(24, (int) $request->input('rental_booking_window_months', 2)));
            PropertySetting::set('rental_booking_window_months', $monthsWindow);
        }

        if ($request->has('rental_booking_extra_ranges') && is_array($request->rental_booking_extra_ranges)) {
            $windowService = app(\Modules\Properties\Services\RentalBookingWindowService::class);
            $cleanRanges = [];
            foreach ($request->rental_booking_extra_ranges as $idx => $rangeItem) {
                if (!is_array($rangeItem)) {
                    continue;
                }
                $fromRaw = trim((string) ($rangeItem['from_jalali'] ?? ''));
                $toRaw = trim((string) ($rangeItem['to_jalali'] ?? ''));
                if ($fromRaw === '' && $toRaw === '') {
                    continue;
                }
                if ($fromRaw === '') {
                    $fromRaw = $toRaw;
                }
                if ($toRaw === '') {
                    $toRaw = $fromRaw;
                }

                $fromCarbon = $windowService->parseDateToCarbon($fromRaw);
                $toCarbon = $windowService->parseDateToCarbon($toRaw);
                if (!$fromCarbon || !$toCarbon) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        "rental_booking_extra_ranges.{$idx}.from_jalali" => 'فرمت تاریخ شمسی واردشده در بازه‌های استثناء معتبر نیست (مثال: 1406/01/01).',
                    ]);
                }

                if ($toCarbon->lt($fromCarbon)) {
                    [$fromCarbon, $toCarbon] = [$toCarbon, $fromCarbon];
                }

                $cleanRanges[] = [
                    'title' => trim((string) ($rangeItem['title'] ?? '')),
                    'from_jalali' => $windowService->formatJalali($fromCarbon),
                    'to_jalali' => $windowService->formatJalali($toCarbon),
                    'from_iso' => $fromCarbon->format('Y-m-d'),
                    'to_iso' => $toCarbon->format('Y-m-d'),
                ];
            }
            PropertySetting::set('rental_booking_extra_ranges', json_encode($cleanRanges, JSON_UNESCAPED_UNICODE));
        } elseif ($request->has('rental_booking_extra_ranges_submitted')) {
            PropertySetting::set('rental_booking_extra_ranges', json_encode([], JSON_UNESCAPED_UNICODE));
        }

        // Save Hero Promotional Banners / Slides (یکپارچه با ImageOptimizerService جهت بهینه‌سازی و تبدیل WebP)
        if ($request->has('rental_hero_slides') && is_array($request->rental_hero_slides)) {
            $cleanSlides = [];
            $optimizer = app(\App\Services\ImageOptimizerService::class);

            foreach ($request->rental_hero_slides as $index => $item) {
                $imagePath = $item['image'] ?? null;

                // بررسی آپلود فایل تصویر جدید
                if ($request->hasFile("rental_hero_slides.{$index}.image_file")) {
                    try {
                        $uploadedFile = $request->file("rental_hero_slides.{$index}.image_file");
                        // بهینه‌سازی و تبدیل به webp با حداکثر عرض ۱۴۰۰ پیکسل متناسب با ابعاد ۱۲۰۰×۴۶۵
                        $optimizedRelPath = $optimizer->uploadAndOptimize($uploadedFile, 'properties/slides', 'public', 1400, 85);
                        $imagePath = 'storage/' . $optimizedRelPath;
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::error("Hero slide image upload failed at index {$index}: " . $e->getMessage());
                    }
                }

                // اگر مسیر عکس مشخص بود، اسلاید را ذخیره کن
                if (!empty($imagePath)) {
                    $cleanSlides[] = [
                        'id' => !empty($item['id']) ? trim($item['id']) : 'slide_' . uniqid(),
                        'image' => $imagePath,
                        'title' => trim($item['title'] ?? ''),
                        'link' => trim($item['link'] ?? ''),
                        'target' => ($item['target'] ?? '_self') === '_blank' ? '_blank' : '_self',
                        'is_active' => !empty($item['is_active']),
                        'order' => isset($item['order']) ? (int) $item['order'] : count($cleanSlides),
                    ];
                }
            }

            usort($cleanSlides, fn($a, $b) => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));
            PropertySetting::set('rental_hero_slides', json_encode($cleanSlides, JSON_UNESCAPED_UNICODE));
        } elseif ($request->has('rental_hero_slides_submitted')) {
            PropertySetting::set('rental_hero_slides', json_encode([], JSON_UNESCAPED_UNICODE));
        }

        // Hero Section Content Vertical Alignment & Background Positions
        if ($request->has('rental_hero_valign')) {
            PropertySetting::set('rental_hero_valign', $request->input('rental_hero_valign', 'center'));
        }
        if ($request->has('rental_hero_bg_position')) {
            PropertySetting::set('rental_hero_bg_position', $request->input('rental_hero_bg_position', 'center'));
        }
        if ($request->has('rental_hero_mobile_bg_position')) {
            PropertySetting::set('rental_hero_mobile_bg_position', $request->input('rental_hero_mobile_bg_position', 'center'));
        }

        // Hero Section Background Image (مدیریت تصویر پس‌زمینه هیرو سکشن دسکتاپ)
        if ($request->boolean('delete_rental_hero_bg_image')) {
            $currentBg = PropertySetting::get('rental_hero_bg_image');
            if ($currentBg) {
                $relPath = str_replace('storage/', '', $currentBg);
                \Illuminate\Support\Facades\Storage::disk('public')->delete($relPath);
            }
            PropertySetting::set('rental_hero_bg_image', null);
        } elseif ($request->hasFile('rental_hero_bg_image_file')) {
            try {
                $uploadedBgFile = $request->file('rental_hero_bg_image_file');
                $optimizer = app(\App\Services\ImageOptimizerService::class);
                // بهینه‌سازی و تبدیل خودکار به WebP با حداکثر عرض ۱۹۲۰ و کیفیت ۸۵%
                $optimizedBgRel = $optimizer->uploadAndOptimize($uploadedBgFile, 'properties/hero', 'public', 1920, 85);
                PropertySetting::set('rental_hero_bg_image', 'storage/' . $optimizedBgRel);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error("Hero background image upload failed: " . $e->getMessage());
            }
        }

        // Hero Section Mobile Background Image (مدیریت تصویر پس‌زمینه اختصاصی موبایل هیرو)
        if ($request->boolean('delete_rental_hero_mobile_bg_image')) {
            $currentMobileBg = PropertySetting::get('rental_hero_mobile_bg_image');
            if ($currentMobileBg) {
                $relPath = str_replace('storage/', '', $currentMobileBg);
                \Illuminate\Support\Facades\Storage::disk('public')->delete($relPath);
            }
            PropertySetting::set('rental_hero_mobile_bg_image', null);
        } elseif ($request->hasFile('rental_hero_mobile_bg_image_file')) {
            try {
                $uploadedMobileBgFile = $request->file('rental_hero_mobile_bg_image_file');
                $optimizer = app(\App\Services\ImageOptimizerService::class);
                // بهینه‌سازی و تبدیل خودکار به WebP برای موبایل با حداکثر عرض ۱۰۸۰ و کیفیت ۸۵%
                $optimizedMobileBgRel = $optimizer->uploadAndOptimize($uploadedMobileBgFile, 'properties/hero', 'public', 1080, 85);
                PropertySetting::set('rental_hero_mobile_bg_image', 'storage/' . $optimizedMobileBgRel);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error("Hero mobile background image upload failed: " . $e->getMessage());
            }
        }

        // Save Host Tutorial Video Settings (ویدیوی آموزش ایجاد اقامتگاه در داشبورد میزبان)
        if ($request->has('rental_host_tutorial_title')) {
            PropertySetting::set('rental_host_tutorial_title', $request->input('rental_host_tutorial_title', 'آموزش گام‌به‌گام ثبت اقامتگاه جدید'));
        }
        if ($request->has('rental_host_tutorial_description')) {
            PropertySetting::set('rental_host_tutorial_description', $request->input('rental_host_tutorial_description'));
        }
        if ($request->boolean('delete_rental_host_tutorial_video')) {
            $currentTutorialVideo = PropertySetting::get('rental_host_tutorial_video');
            if ($currentTutorialVideo) {
                $relPath = str_replace('storage/', '', $currentTutorialVideo);
                Storage::disk('public')->delete($relPath);
            }
            PropertySetting::set('rental_host_tutorial_video', null);
        } elseif ($request->hasFile('rental_host_tutorial_video_file')) {
            $oldTutorialVideo = PropertySetting::get('rental_host_tutorial_video');
            if ($oldTutorialVideo) {
                $relOldPath = str_replace('storage/', '', $oldTutorialVideo);
                Storage::disk('public')->delete($relOldPath);
            }
            $storedVideoPath = $request->file('rental_host_tutorial_video_file')->store('properties/tutorials', 'public');
            PropertySetting::set('rental_host_tutorial_video', 'storage/' . $storedVideoPath);
        }

        // Save Homepage SEO & About Content (محتوای متنی و سئو صفحه اصلی)
        PropertySetting::set('rental_seo_content_enabled', $request->has('rental_seo_content_enabled') ? 1 : 0);
        if ($request->has('rental_seo_content_title')) {
            PropertySetting::set('rental_seo_content_title', $request->input('rental_seo_content_title'));
        }
        if ($request->has('rental_seo_content_body')) {
            PropertySetting::set('rental_seo_content_body', $request->input('rental_seo_content_body'));
        }

        return back()->with('success', 'تنظیمات با موفقیت ذخیره شد.');
    }

    private function formatBytes($bytes, $precision = 2)
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);

        $bytes /= pow(1024, $pow);

        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}
