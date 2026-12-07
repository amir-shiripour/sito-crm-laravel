<?php

namespace Modules\Properties\App\Http\Controllers\User;

use Illuminate\Routing\Controller;
use Modules\Properties\Entities\Property;
use Modules\Properties\Entities\PropertyImage;
use Modules\Properties\Entities\PropertySetting;
use Modules\Properties\Entities\PropertyAttribute;
use Modules\Properties\Entities\PropertyAttributeValue;
use Modules\Properties\Entities\PropertyOwner;
use Modules\Properties\Entities\PropertyStatus;
use Modules\Properties\Entities\PropertyCategory;
use Modules\Properties\Entities\PropertyBuilding;
use Modules\Properties\Entities\PropertyRentalConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Morilog\Jalali\Jalalian;
use App\Models\User;
use App\Traits\FileUploadTrait;

class PropertyController extends Controller
{
    use FileUploadTrait;

    public function index(Request $request)
    {
        $user = auth()->user();

        // دسترسی میزبان: کاربران با نقش میزبان که دسترسی مدیریتی املاک ندارند، به پروفایل میزبانی خود هدایت می‌شوند
        $canViewAll = $user->hasRole(['super-admin', 'admin']) || $user->can('properties.view.all') || $user->can('properties.manage');
        if ($user->hasRole('property_host') && !$canViewAll) {
            return redirect()->route('user.properties.hosts.dashboard');
        }

        // Start Query manually to control visibility logic
        $query = Property::query()
            ->with('status', 'creator', 'agent', 'category', 'categories', 'building', 'host');

        // Check for trash view
        if ($request->has('trashed') && $request->trashed == '1') {
            $query->onlyTrashed();
        }

        // Visibility Logic:
        $canViewAll = $user->hasRole(['super-admin', 'admin']) || $user->can('properties.view.all') || $user->can('properties.manage');

        if ($canViewAll) {
            if ($request->has('show_all') && $request->show_all == '0') {
                $query->where(function ($q) use ($user) {
                    $q->where('created_by', $user->id)
                        ->orWhere('agent_id', $user->id);
                });
            }
        } else {
            $query->where(function ($q) use ($user) {
                $q->where('created_by', $user->id)
                    ->orWhere('agent_id', $user->id);
            });
        }

        // Standard Filters
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%");
            });
        }
        if ($request->filled('listing_type')) {
            $query->where('listing_type', $request->listing_type);
        }
        if ($request->filled('property_type')) {
            $query->where('property_type', $request->property_type);
        }
        if ($request->filled('status_id')) {
            $query->where('status_id', $request->status_id);
        }
        if ($request->filled('publication_status')) {
            $query->where('publication_status', $request->publication_status);
        }
        if ($request->filled('approval_status')) {
            $query->where('approval_status', $request->approval_status);
        }
        if ($request->filled('agent_id') && $canViewAll) {
            $query->where('agent_id', $request->agent_id);
        }
        if ($request->filled('host_id') && $canViewAll) {
            $query->where('host_id', $request->host_id);
        }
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
        }
        if ($request->filled('building_id')) {
            $query->where('building_id', $request->building_id);
        }

        // AI Search Filters
        if ($request->has('ai_search')) {
            if ($request->filled('price_min') && $request->filled('deposit_min')) {
                $query->where(function ($q) use ($request) {
                    $q->where('price', '>=', (float)$request->price_min)
                        ->orWhere('deposit_price', '>=', (float)$request->deposit_min);
                });
            } else {
                if ($request->filled('price_min')) $query->where('price', '>=', (float)$request->price_min);
                if ($request->filled('deposit_min')) $query->where('deposit_price', '>=', (float)$request->deposit_min);
            }

            if ($request->filled('price_max')) $query->where('price', '<=', (float)$request->price_max);
            if ($request->filled('deposit_max')) $query->where('deposit_price', '<=', (float)$request->deposit_max);
            if ($request->filled('rent_min')) $query->where('rent_price', '>=', (float)$request->rent_min);
            if ($request->filled('rent_max')) $query->where('rent_price', '<=', (float)$request->rent_max);

            if ($request->has('details') && is_array($request->details)) {
                foreach ($request->details as $attrId => $value) {
                    $query->whereHas('attributeValues', function ($q) use ($attrId, $value) {
                        $q->where('attribute_id', $attrId);
                        if (is_array($value)) {
                            if (isset($value['min'])) $q->whereRaw('CAST(value AS UNSIGNED) >= ?', [$value['min']]);
                            if (isset($value['max'])) $q->whereRaw('CAST(value AS UNSIGNED) <= ?', [$value['max']]);
                        } else {
                            $q->where('value', $value);
                        }
                    });
                }
            }

            if ($request->has('features') && is_array($request->features)) {
                foreach ($request->features as $featureId) {
                    $query->whereHas('attributeValues', function ($q) use ($featureId) {
                        $q->where('attribute_id', $featureId)->where('value', '1');
                    });
                }
            }
        }

        $properties = $query->latest()->paginate(10)->withQueryString();

        // Data for filters
        $statuses = PropertyStatus::where('is_active', true)->orderBy('sort_order')->get();
        
        $categories = PropertyCategory::orderBy('name')->get();
        
        $buildings = PropertyBuilding::latest()->get();
        $propertyAttributes = PropertyAttribute::where('is_active', true)->get()->keyBy('id');

        // Agents list for filter
        $agents = [];
        if ($canViewAll) {
            $agentRoles = json_decode(PropertySetting::get('agent_roles', '[]'), true);
            if (!empty($agentRoles)) {
                $agents = User::role($agentRoles)->get(['id', 'name']);
            }
        }

        // لیست میزبان‌ها برای فیلتر در صورت فعال بودن اجاره روزانه و چندمیزبانی
        $hosts = [];
        $rentalModeEnabled = (bool) PropertySetting::get('rental_mode_enabled', 0);
        $rentalMultiHostEnabled = (bool) PropertySetting::get('rental_multi_host_enabled', 0);
        if ($canViewAll && $rentalModeEnabled && $rentalMultiHostEnabled) {
            $hosts = \Modules\Properties\Entities\PropertyHost::where('status', 'active')->orderBy('display_name')->get(['id', 'display_name']);
        }

        // شمارش اقامتگاه‌های در انتظار بررسی
        $pendingReviewCount = 0;
        if (\Modules\Properties\Services\PropertyRevisionService::canManagePublication($user)) {
            $pendingReviewCount = Property::where('approval_status', 'pending_review')->count();
        }

        // وضعیت فعال بودن ساختمان در حالت اجاره روزانه
        $rentalBuildingEnabled = (bool) PropertySetting::get('rental_building_enabled', 1);

        $currency = PropertySetting::getCurrency();
        $currencyLabel = PropertySetting::getCurrencyLabel();

        return view('properties::user.index', compact('properties', 'statuses', 'agents', 'hosts', 'categories', 'buildings', 'propertyAttributes', 'pendingReviewCount', 'rentalBuildingEnabled', 'rentalModeEnabled', 'rentalMultiHostEnabled', 'currency', 'currencyLabel'));
    }

    public function create(Request $request)
    {
        $user = auth()->user();
        $isAdmin = $user->hasRole(['super-admin', 'admin']) || $user->can('properties.manage');
        $userRoles = $user->getRoleNames();
        $isOnlyHost = $userRoles->contains('property_host') && $userRoles->count() === 1;
        $currentUserHost = \Modules\Properties\Entities\PropertyHost::where('user_id', $user->id)->first();

        // میزبان پیش‌انتخاب‌شده در صورت ارسال از صفحه مدیریت میزبانان
        $preselectedHost = null;
        if ($request->filled('host_id') && ($isAdmin || $user->can('properties.hosts.manage') || $user->can('properties.manage'))) {
            $preselectedHost = \Modules\Properties\Entities\PropertyHost::find($request->host_id);
        }

        // بررسی محدودیت میزبان در وضعیت در انتظار تایید یا معلق (صرفاً برای کاربران تک‌نقشی میزبان)
        if (!$isAdmin && $isOnlyHost && $currentUserHost && $currentUserHost->status !== 'active') {
            $pendingCanCreate = (bool) PropertySetting::get('rental_pending_host_can_create', 0);
            if (!$pendingCanCreate) {
                $statusText = $currentUserHost->status === 'suspended' ? 'معلق است' : 'در انتظار تایید مدیریت است';
                return redirect()->route('user.properties.hosts.dashboard')
                    ->with('error', "حساب کاربری میزبانی شما {$statusText}. تا زمان بررسی و فعال‌سازی حساب توسط مدیریت، امکان ثبت اقامتگاه جدید وجود ندارد.");
            }
        }

        $maxGalleryImages = PropertySetting::get('max_gallery_images', 10);
        $maxFileSize = PropertySetting::get('max_file_size', 10240);
        $allowedFileTypes = PropertySetting::get('allowed_file_types', 'jpeg,png,jpg,gif');
        $maxVideoSize = PropertySetting::get('max_video_size', 20480);
        $allowedVideoTypes = PropertySetting::get('allowed_video_types', 'mp4,mov,avi');

        $statuses = PropertyStatus::where('is_active', true)->orderBy('sort_order')->get();
        $agentRoles = json_decode(PropertySetting::get('agent_roles', '[]'), true);
        $agents = User::role($agentRoles)->get();
        $owners = PropertyOwner::latest()->get();
        $rentalMultiHostEnabled = (bool) PropertySetting::get('rental_multi_host_enabled', 0);
        $hosts = $rentalMultiHostEnabled ? \Modules\Properties\Entities\PropertyHost::where('status', 'active')->latest()->get() : collect();
        $rentalVideoEnabled = (bool) PropertySetting::get('rental_video_enabled', 1);
        $rentalBuildingEnabled = (bool) PropertySetting::get('rental_building_enabled', 1);
        $rentalPropertyTypes = Property::getRentalPropertyTypes(true);
        $provincesData = \App\Helpers\ProvinceCity::getAll();
        $mapBoundsConfig = PropertySetting::getMapBoundsConfig();

        return view('properties::user.create', compact('maxGalleryImages', 'maxFileSize', 'allowedFileTypes', 'maxVideoSize', 'allowedVideoTypes', 'statuses', 'agents', 'owners', 'hosts', 'currentUserHost', 'preselectedHost', 'rentalVideoEnabled', 'rentalBuildingEnabled', 'rentalPropertyTypes', 'rentalMultiHostEnabled', 'provincesData', 'mapBoundsConfig'));
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        $isAdmin = $user->hasRole(['super-admin', 'admin']) || $user->can('properties.manage');
        $userRoles = $user->getRoleNames();
        $isOnlyHost = $userRoles->contains('property_host') && $userRoles->count() === 1;
        $currentUserHost = \Modules\Properties\Entities\PropertyHost::where('user_id', $user->id)->first();

        // بررسی محدودیت میزبان در وضعیت در انتظار تایید یا معلق (صرفاً برای کاربران تک‌نقشی میزبان)
        if (!$isAdmin && $isOnlyHost && $currentUserHost && $currentUserHost->status !== 'active') {
            $pendingCanCreate = (bool) PropertySetting::get('rental_pending_host_can_create', 0);
            if (!$pendingCanCreate) {
                $statusText = $currentUserHost->status === 'suspended' ? 'معلق است' : 'در انتظار تایید مدیریت است';
                return back()->withInput()->with('error', "حساب کاربری میزبانی شما {$statusText}. تا زمان بررسی و فعال‌سازی حساب توسط مدیریت، امکان ثبت اقامتگاه جدید وجود ندارد.");
            }
        }

        // تبدیل تاریخ جلالی
        if ($request->has('delivery_date') && !empty($request->delivery_date)) {
            try { $request->merge(['delivery_date' => Jalalian::fromFormat('Y/m/d', $request->delivery_date)->toCarbon()->format('Y-m-d')]); } catch (\Exception $e) { $request->merge(['delivery_date' => null]); }
        }
        if ($request->has('registered_at') && !empty($request->registered_at)) {
            try { $request->merge(['registered_at' => Jalalian::fromFormat('Y/m/d', $request->registered_at)->toCarbon()->format('Y-m-d')]); } catch (\Exception $e) { $request->merge(['registered_at' => null]); }
        } else { $request->merge(['registered_at' => now()->format('Y-m-d')]); }

        // اصلاح مبالغ عددی و مدیریت رشته‌های خالی برای جلوگیری از ارور دیتابیس
        $priceFields = ['price', 'min_price', 'deposit_price', 'rent_price', 'advance_price'];
        foreach ($priceFields as $field) {
            if ($request->has($field)) {
                $val = $request->input($field);
                $request->merge([
                    $field => (is_null($val) || $val === '') ? null : str_replace(',', '', $val)
                ]);
            }
        }

        $maxSize = PropertySetting::get('max_file_size', 10240);
        $allowedTypes = str_replace(' ', '', PropertySetting::get('allowed_file_types', 'jpeg,png,jpg,gif'));
        $maxVideoSize = PropertySetting::get('max_video_size', 20480);
        $allowedVideoTypes = str_replace(' ', '', PropertySetting::get('allowed_video_types', 'mp4,mov,avi'));
        $maxGalleryImages = PropertySetting::get('max_gallery_images', 10);
        $rentalModeEnabled = (bool) PropertySetting::get('rental_mode_enabled', 0);
        $allowedListingTypes = $rentalModeEnabled ? 'daily_rental' : 'sale,presale,rent';

        if ($rentalModeEnabled) {
            $request->merge(['listing_type' => 'daily_rental']);
        }

        $canManagePublication = \Modules\Properties\Services\PropertyRevisionService::canManagePublication(auth()->user());
        if (!$canManagePublication) {
            $request->merge([
                'publication_status' => 'draft',
                'registered_at' => Jalalian::now()->format('Y/m/d'),
            ]);
        }

        if ($request->input('listing_type') === 'daily_rental') {
            $allowedRentalTypes = array_keys(Property::getRentalPropertyTypes());
            $allowedRentalTypes = array_unique(array_merge($allowedRentalTypes, ['apartment', 'villa', 'cottage', 'ecolodge', 'resort']));
            $propertyTypeRule = 'required|in:' . implode(',', $allowedRentalTypes);
        } else {
            $propertyTypeRule = 'required|in:apartment,villa,land,office';
        }

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'listing_type' => 'required|in:' . $allowedListingTypes,
            'property_type' => $propertyTypeRule,
            'document_type' => 'nullable|string',
            'building_id' => 'nullable|integer',
            'owner_id' => 'nullable|exists:property_owners,id',
            'registered_at' => 'nullable|date',
            'status_id' => 'nullable|exists:property_statuses,id',
            'publication_status' => 'required|in:draft,published',
            'confidential_notes' => 'nullable|string',
            'usage_type' => 'nullable|required_if:property_type,land|in:residential,industrial,commercial,agricultural,garden,outsideTheTissue',
            'delivery_date' => 'nullable|required_if:listing_type,presale|date',
            'code' => 'nullable|string|max:255',
            'category_id' => 'nullable|exists:property_categories,id',
            'category_ids' => 'nullable|array',
            'category_ids.*' => 'exists:property_categories,id',
            'province' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
            'address' => 'nullable|string',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'cover_image' => "nullable|image|mimes:{$allowedTypes}|max:{$maxSize}",
            'gallery_images' => "nullable|array|max:{$maxGalleryImages}",
            'gallery_images.*' => "nullable|image|mimes:{$allowedTypes}|max:{$maxSize}",
            'video' => "nullable|file|mimes:{$allowedVideoTypes}|max:{$maxVideoSize}",
            'is_special' => 'nullable|boolean',
            'show_on_site' => 'nullable|boolean',
            'agent_id' => 'nullable|exists:users,id',
            'host_id' => 'nullable|exists:property_hosts,id',
            'price' => 'nullable|numeric|min:0',
            'min_price' => 'nullable|numeric|min:0',
            'deposit_price' => 'nullable|numeric|min:0',
            'rent_price' => 'nullable|numeric|min:0',
            'advance_price' => 'nullable|numeric|min:0',
            'attributes' => 'nullable|array',
            'features' => 'nullable|array',
            'attribute_descriptions' => 'nullable|array',
            'meta' => 'nullable|array',
        ]);

        $attributesData = $request->input('attributes', []);
        $featuresData = $request->input('features', []);
        $attributeDescriptions = $request->input('attribute_descriptions', []);

        $categoryIds = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('category_ids', [])))));
        if (empty($categoryIds) && !empty($data['category_id'])) {
            $categoryIds = [(int) $data['category_id']];
        }
        $data['category_id'] = $categoryIds[0] ?? null;
        unset($data['attributes'], $data['features'], $data['attribute_descriptions'], $data['category_ids']);

        if ($request->input('code_type') === 'auto' || empty($data['code'])) {
            $data['code'] = $this->generateUniquePropertyCode($data['category_id'] ?? null);
        } else {
            $prefix = $this->getPropertyCodePrefix($data['category_id'] ?? null);
            $data['code'] = $prefix . $data['code'];
            if (Property::withTrashed()->where('code', $data['code'])->exists()) return back()->withInput()->with('error', 'کد ملک تکراری است.');
        }

        if ($request->hasFile('cover_image')) {
            $data['cover_image'] = $this->uploadFile($request->file('cover_image'), 'properties/covers');
        }

        if (($data['listing_type'] ?? '') === 'daily_rental') {
            $rentalVideoEnabled = (bool) PropertySetting::get('rental_video_enabled', 1);
            $rentalBuildingEnabled = (bool) PropertySetting::get('rental_building_enabled', 1);

            if (!$rentalBuildingEnabled) {
                $data['building_id'] = null;
            }
        } else {
            $rentalVideoEnabled = true;
        }

        if ($rentalVideoEnabled && $request->hasFile('video')) {
            $data['video'] = $this->uploadFile($request->file('video'), 'properties/videos');
        } else {
            unset($data['video']);
        }

        $data['created_by'] = auth()->id();
        $agentRoles = json_decode(PropertySetting::get('agent_roles', '[]'), true);
        if (auth()->user()->hasRole(['super-admin', 'admin']) || !auth()->user()->hasAnyRole($agentRoles)) {
            $data['agent_id'] = $request->input('agent_id') ?: auth()->id();
        } else { $data['agent_id'] = auth()->id(); }

        if (empty($data['status_id'])) {
            $data['status_id'] = PropertyStatus::where('is_default', true)->first()?->id ?? PropertyStatus::where('is_active', true)->orderBy('sort_order')->first()?->id;
        }

        // بررسی دسترسی به فیلدهای حساس و مدیریت انتشار
        $canManagePublication = \Modules\Properties\Services\PropertyRevisionService::canManagePublication(auth()->user());
        if (!$canManagePublication) {
            // مقادیر اجباری و ایمن برای کاربر بدون دسترسی مدیریتی
            $data['registered_at'] = now()->format('Y-m-d');
            $data['status_id'] = PropertyStatus::where('is_default', true)->first()?->id ?? PropertyStatus::where('is_active', true)->orderBy('sort_order')->first()?->id;
            $data['publication_status'] = 'draft';
            $data['confidential_notes'] = null;
        }

        $metaRequest = $request->input('meta', []);
        $processedMeta = [
            'is_special' => $canManagePublication ? $request->has('is_special') : false,
            'show_on_site' => $canManagePublication ? $request->has('show_on_site') : true,
        ];
        if (isset($metaRequest['details'])) {
            foreach ($metaRequest['details'] as $k => $v) {
                if (is_array($v) && !empty($v['key'])) {
                    $processedMeta['details'][$v['key']] = [
                        'value' => $v['value'] ?? '',
                        'description' => !empty($v['description']) ? trim($v['description']) : '',
                    ];
                } elseif (!empty($k)) {
                    $processedMeta['details'][$k] = is_array($v) ? $v : ['value' => $v, 'description' => ''];
                }
            }
        }
        if (isset($metaRequest['features'])) {
            foreach ($metaRequest['features'] as $f) {
                if (is_array($f) && !empty($f['value'])) {
                    $processedMeta['features'][] = [
                        'value' => $f['value'],
                        'description' => !empty($f['description']) ? trim($f['description']) : '',
                    ];
                } elseif (is_string($f) && !empty($f)) {
                    $processedMeta['features'][] = ['value' => $f, 'description' => ''];
                }
            }
        }
        $data['meta'] = $processedMeta;

        // انتساب هوشمند میزبان
        $user = auth()->user();
        $isAdmin = $user->hasRole(['super-admin', 'admin']) || $user->can('properties.hosts.manage') || $user->can('properties.manage');
        $rentalMultiHostEnabled = (bool) PropertySetting::get('rental_multi_host_enabled', 0);
        $currentUserHost = $rentalMultiHostEnabled ? \Modules\Properties\Entities\PropertyHost::where('user_id', $user->id)->first() : null;

        if ($rentalMultiHostEnabled) {
            if ($isAdmin && $request->has('host_id')) {
                $data['host_id'] = $request->filled('host_id') ? $request->host_id : null;
                if ($data['host_id'] && empty($data['owner_id'])) {
                    $chosenHost = \Modules\Properties\Entities\PropertyHost::find($data['host_id']);
                    if ($chosenHost && $chosenHost->owner_id) {
                        $data['owner_id'] = $chosenHost->owner_id;
                    }
                }
            } elseif ($currentUserHost && ($data['listing_type'] ?? '') === 'daily_rental') {
                $data['host_id'] = $currentUserHost->id;
                if (empty($data['owner_id']) && $currentUserHost->owner_id) {
                    $data['owner_id'] = $currentUserHost->owner_id;
                }
            }
        } else {
            // در حالت مدیریت متمرکز (تک‌میزبانی)، اقامتگاه به عنوان ملک پلتفرم ثبت می‌شود
            $data['host_id'] = null;
        }

        // وضعیت تایید برای اقامتگاه روزانه
        $autoApproveProperty = (bool) PropertySetting::get('rental_property_auto_approve', 0);
        $isHostActive = $currentUserHost ? ($currentUserHost->status === 'active') : true;

        if (($data['listing_type'] ?? '') === 'daily_rental') {
            // اگر خود میزبان تایید نشده باشد، ملک به هیچ وجه نمی‌تواند به صورت خودکار تایید یا منتشر شود
            if (!$isHostActive && !$isAdmin) {
                $data['approval_status'] = 'pending_review';
                $data['publication_status'] = 'draft';
            } else {
                $data['approval_status'] = ($canManagePublication || $autoApproveProperty) ? 'approved' : 'pending_review';
            }
        } else {
            $data['approval_status'] = 'approved';
        }

        $property = Property::create($data);
        $property->syncCategories($categoryIds);

        if ($request->hasFile('gallery_images')) {
            foreach ($request->file('gallery_images') as $idx => $img) {
                if ($idx < PropertySetting::get('max_gallery_images', 10) && $img->isValid()) {
                    PropertyImage::create(['property_id' => $property->id, 'path' => $this->uploadFile($img, 'properties/gallery'), 'sort_order' => $idx]);
                }
            }
        }

        foreach ($attributesData as $id => $val) {
            $desc = !empty($attributeDescriptions[$id]) ? trim($attributeDescriptions[$id]) : null;
            if (!empty($val)) PropertyAttributeValue::create(['property_id' => $property->id, 'attribute_id' => $id, 'value' => $val, 'description' => $desc]);
        }

        foreach ($featuresData as $fid) {
            $desc = !empty($attributeDescriptions[$fid]) ? trim($attributeDescriptions[$fid]) : null;
            PropertyAttributeValue::create(['property_id' => $property->id, 'attribute_id' => $fid, 'value' => '1', 'description' => $desc]);
        }

        if ($property->listing_type === 'daily_rental') {
            PropertyRentalConfig::firstOrCreate(
                ['property_id' => $property->id],
                [
                    'base_guests' => 2,
                    'max_guests' => 4,
                    'check_in_time' => '14:00:00',
                    'check_out_time' => '12:00:00',
                    'min_stay_nights' => 1,
                    'weekend_days' => ['4', '5'],
                    'has_discount' => false,
                    'discount_type' => 'percent',
                    'discount_value' => null,
                    'discount_percent' => null,
                    'instant_booking' => false,
                ]
            );
            $redirectUrl = route('user.properties.rental.config', ['property' => $property, 'wizard' => 1]);
            $successMsg = 'مشخصات اولیه اقامتگاه ثبت شد. لطفاً ظرفیت، قیمت شبانه و قوانین را تنظیم کنید.';
        } else {
            $redirectUrl = route('user.properties.pricing', $property);
            $successMsg = 'مشخصات اولیه ثبت شد. لطفا قیمت‌گذاری را انجام دهید.';
        }

        \Modules\Properties\Services\PropertyWorkflowDispatcher::dispatch('property_created', 'PROPERTY', $property->id, [
            'property_id'     => $property->id,
            'listing_type'    => $property->listing_type,
            'approval_status' => $property->approval_status,
            'host_id'         => $property->host_id,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $successMsg,
                'redirect_url' => $redirectUrl
            ]);
        }

        return redirect($redirectUrl)->with('success', $successMsg);
    }

    public function pricing(Property $property)
    {
        $user = auth()->user();
        $isOwnerOrAgent = $property->created_by === $user->id || $property->agent_id === $user->id;

        if (!$user->hasRole('super-admin') &&
            !$user->can('properties.edit.all') &&
            !($user->can('properties.edit') && ($isOwnerOrAgent || $user->can('properties.manage')))) {
            abort(403);
        }

        // برای اقامتگاه‌ها، مرحله قیمت‌گذاری سنتی اعمال نشده و مستقیماً به تنظیمات اقامتگاه هدایت می‌شود
        if ($property->listing_type === 'daily_rental') {
            return redirect()->route('user.properties.rental.config', $property)
                ->with('info', 'نرخ‌گذاری و شرایط مالی این اقامتگاه از طریق بخش تنظیمات و تقویم اقامتگاه مدیریت می‌شود.');
        }

        $currency = PropertySetting::getCurrency();
        $currencyLabel = PropertySetting::getCurrencyLabel();
        return view('properties::user.pricing', compact('property', 'currency', 'currencyLabel'));
    }

    public function updatePricing(Request $request, Property $property)
    {
        $user = auth()->user();
        $isOwnerOrAgent = $property->created_by === $user->id || $property->agent_id === $user->id;

        if (!$user->hasRole('super-admin') &&
            !$user->can('properties.edit.all') &&
            !($user->can('properties.edit') && ($isOwnerOrAgent || $user->can('properties.manage')))) {
            abort(403);
        }

        if ($property->listing_type === 'daily_rental') {
            return redirect()->route('user.properties.rental.config', $property);
        }

        // تمیز کردن فیلدهای قیمت و جلوگیری از خطای Unable to cast value to a decimal
        $priceFields = ['price', 'min_price', 'deposit_price', 'rent_price', 'advance_price'];
        foreach ($priceFields as $field) {
            if ($request->has($field)) {
                $val = $request->input($field);
                $request->merge([
                    $field => (is_null($val) || $val === '') ? null : str_replace(',', '', $val)
                ]);
            }
        }

        $request->merge([
            'is_convertible' => $request->has('is_convertible') ? 1 : 0,
        ]);

        $rules = [
            'is_convertible' => 'boolean',
            'convertible_with' => 'nullable|string|max:255',
        ];

        if ($property->listing_type === 'sale') {
            $rules = array_merge($rules, [
                'price' => 'required|numeric|min:0',
                'min_price' => 'nullable|numeric|min:0|lte:price',
            ]);
        } elseif ($property->listing_type === 'rent') {
            $rules = array_merge($rules, [
                'deposit_price' => 'required|numeric|min:0',
                'rent_price' => 'required|numeric|min:0',
            ]);
        } elseif ($property->listing_type === 'presale') {
            $rules = array_merge($rules, [
                'advance_price' => 'required|numeric|min:0',
                'price' => 'required|numeric|min:0',
                'min_price' => 'nullable|numeric|min:0|lte:price',
            ]);
        }

        $data = $request->validate($rules);
        $property->update($data);

        return redirect()->route('user.properties.details', $property)->with('success', 'قیمت‌گذاری ثبت شد. لطفا اطلاعات تکمیلی را وارد کنید.');
    }

    public function details(Property $property)
    {
        $user = auth()->user();
        $isOwnerOrAgent = $property->created_by === $user->id || $property->agent_id === $user->id;

        if (!$user->hasRole('super-admin') &&
            !$user->can('properties.edit.all') &&
            !($user->can('properties.edit') && ($isOwnerOrAgent || $user->can('properties.manage')))) {
            abort(403);
        }

        $propertyAttributes = PropertyAttribute::where('section', 'details')->where('is_active', true)->orderBy('sort_order')->get();

        $customDetails = [];
        if (isset($property->meta['details']) && is_array($property->meta['details'])) {
            foreach ($property->meta['details'] as $key => $value) {
                if (is_array($value)) {
                    $customDetails[] = [
                        'key' => $key,
                        'value' => $value['value'] ?? '',
                        'description' => $value['description'] ?? '',
                    ];
                } else {
                    $customDetails[] = ['key' => $key, 'value' => $value, 'description' => ''];
                }
            }
        }

        return view('properties::user.details', compact('property', 'propertyAttributes', 'customDetails'));
    }

    public function updateDetails(Request $request, Property $property)
    {
        $user = auth()->user();
        $isOwnerOrAgent = $property->created_by === $user->id || $property->agent_id === $user->id;

        if (!$user->hasRole('super-admin') &&
            !$user->can('properties.edit.all') &&
            !($user->can('properties.edit') && ($isOwnerOrAgent || $user->can('properties.manage')))) {
            abort(403);
        }

        $data = $request->validate([
            'attributes' => 'array',
            'attributes.*' => 'nullable|string|max:255',
            'attribute_descriptions' => 'nullable|array',
            'attribute_descriptions.*' => 'nullable|string|max:1000',
            'meta' => 'array',
            'meta.*.key' => 'required_with:meta.*.value|string|max:255',
            'meta.*.value' => 'nullable|string|max:255',
            'meta.*.description' => 'nullable|string|max:1000',
        ]);

        if (isset($data['attributes'])) {
            $attributeDescriptions = $request->input('attribute_descriptions', []);
            foreach ($data['attributes'] as $attributeId => $value) {
                if (!empty($value)) {
                    $desc = !empty($attributeDescriptions[$attributeId]) ? trim($attributeDescriptions[$attributeId]) : null;
                    PropertyAttributeValue::updateOrCreate(
                        ['property_id' => $property->id, 'attribute_id' => $attributeId],
                        ['value' => $value, 'description' => $desc]
                    );
                } else {
                    PropertyAttributeValue::where('property_id', $property->id)
                        ->where('attribute_id', $attributeId)
                        ->delete();
                }
            }
        }

        $rawMeta = $property->meta;
        if (is_string($rawMeta)) {
            $decoded = json_decode($rawMeta, true);
            $rawMeta = is_array($decoded) ? $decoded : [];
        }
        $meta = is_array($rawMeta) ? $rawMeta : [];
        $meta['details'] = [];

        if (isset($data['meta'])) {
            foreach ($data['meta'] as $item) {
                if (!empty($item['key'])) {
                    $meta['details'][$item['key']] = [
                        'value' => $item['value'] ?? '',
                        'description' => !empty($item['description']) ? trim($item['description']) : '',
                    ];
                }
            }
        }

        $property->meta = $meta;
        $property->save();

        return redirect()->route('user.properties.features', $property)->with('success', 'اطلاعات تکمیلی ثبت شد. لطفا امکانات را انتخاب کنید.');
    }

    public function features(Property $property)
    {
        $user = auth()->user();
        $isOwnerOrAgent = $property->created_by === $user->id || $property->agent_id === $user->id;

        if (!$user->hasRole('super-admin') &&
            !$user->can('properties.edit.all') &&
            !($user->can('properties.edit') && ($isOwnerOrAgent || $user->can('properties.manage')))) {
            abort(403);
        }

        $propertyAttributes = PropertyAttribute::where('section', 'features')->where('is_active', true)->orderBy('sort_order')->get();

        $customFeatures = [];
        if (isset($property->meta['features']) && is_array($property->meta['features'])) {
            foreach ($property->meta['features'] as $feature) {
                if (is_array($feature)) {
                    $customFeatures[] = [
                        'value' => $feature['value'] ?? '',
                        'description' => $feature['description'] ?? '',
                    ];
                } else {
                    $customFeatures[] = ['value' => $feature, 'description' => ''];
                }
            }
        }

        return view('properties::user.features', compact('property', 'propertyAttributes', 'customFeatures'));
    }

    public function updateFeatures(Request $request, Property $property)
    {
        $user = auth()->user();
        $isOwnerOrAgent = $property->created_by === $user->id || $property->agent_id === $user->id;

        if (!$user->hasRole('super-admin') &&
            !$user->can('properties.edit.all') &&
            !($user->can('properties.edit') && ($isOwnerOrAgent || $user->can('properties.manage')))) {
            abort(403);
        }

        $data = $request->validate([
            'attributes' => 'nullable|array',
            'attribute_descriptions' => 'nullable|array',
            'attribute_descriptions.*' => 'nullable|string|max:1000',
            'meta' => 'nullable|array',
            'meta.*.value' => 'nullable|string|max:255',
            'meta.*.description' => 'nullable|string|max:1000',
        ]);

        $featureAttributeIds = PropertyAttribute::where('section', 'features')->pluck('id')->toArray();

        PropertyAttributeValue::where('property_id', $property->id)
            ->whereIn('attribute_id', $featureAttributeIds)
            ->delete();

        if (isset($data['attributes'])) {
            $attributeDescriptions = $request->input('attribute_descriptions', []);
            foreach ($data['attributes'] as $attributeId => $value) {
                if (!empty($value)) {
                    $desc = !empty($attributeDescriptions[$attributeId]) ? trim($attributeDescriptions[$attributeId]) : null;
                    PropertyAttributeValue::create([
                        'property_id' => $property->id,
                        'attribute_id' => $attributeId,
                        'value' => $value,
                        'description' => $desc,
                    ]);
                }
            }
        }

        $rawMeta = $property->meta;
        if (is_string($rawMeta)) {
            $decoded = json_decode($rawMeta, true);
            $rawMeta = is_array($decoded) ? $decoded : [];
        }
        $meta = is_array($rawMeta) ? $rawMeta : [];
        $meta['features'] = [];

        if (isset($request->meta) && is_array($request->meta)) {
            foreach ($request->meta as $item) {
                if (is_array($item) && !empty($item['value'])) {
                    $meta['features'][] = [
                        'value' => $item['value'],
                        'description' => !empty($item['description']) ? trim($item['description']) : '',
                    ];
                } elseif (is_string($item) && !empty($item)) {
                    $meta['features'][] = ['value' => $item, 'description' => ''];
                }
            }
        }

        $property->meta = $meta;
        $property->save();

        return redirect()->route('user.properties.index')->with('success', 'ملک با موفقیت ثبت نهایی شد.');
    }

    public function edit(Property $property)
    {
        $user = auth()->user();
        $isOwnerOrAgent = $property->created_by === $user->id || $property->agent_id === $user->id;

        if (!$user->hasRole('super-admin') &&
            !$user->can('properties.edit.all') &&
            !($user->can('properties.edit') && ($isOwnerOrAgent || $user->can('properties.manage')))) {
            abort(403);
        }

        $property->load('building', 'host', 'owner', 'agent');

        $maxGalleryImages = PropertySetting::get('max_gallery_images', 10);
        $maxFileSize = PropertySetting::get('max_file_size', 10240);
        $allowedFileTypes = PropertySetting::get('allowed_file_types', 'jpeg,png,jpg,gif');
        $maxVideoSize = PropertySetting::get('max_video_size', 20480);
        $allowedVideoTypes = PropertySetting::get('allowed_video_types', 'mp4,mov,avi');
        $owners = PropertyOwner::latest()->get();
        $statuses = PropertyStatus::where('is_active', true)->orderBy('sort_order')->get();

        if ($property->delivery_date) {
            $property->delivery_date_jalali = Jalalian::fromCarbon($property->delivery_date)->format('Y/m/d');
        }

        if ($property->registered_at) {
            $property->registered_at_jalali = Jalalian::fromCarbon($property->registered_at)->format('Y/m/d');
        }

        $customDetails = [];
        if (isset($property->meta['details']) && is_array($property->meta['details'])) {
            foreach ($property->meta['details'] as $key => $value) {
                if (is_array($value)) {
                    $customDetails[] = [
                        'key' => $key,
                        'value' => $value['value'] ?? '',
                        'description' => $value['description'] ?? '',
                    ];
                } else {
                    $customDetails[] = ['key' => $key, 'value' => $value, 'description' => ''];
                }
            }
        }

        $customFeatures = [];
        if (isset($property->meta['features']) && is_array($property->meta['features'])) {
            foreach ($property->meta['features'] as $feature) {
                if (is_array($feature)) {
                    $customFeatures[] = [
                        'value' => $feature['value'] ?? '',
                        'description' => $feature['description'] ?? '',
                    ];
                } else {
                    $customFeatures[] = ['value' => $feature, 'description' => ''];
                }
            }
        }

        $agentRoles = json_decode(PropertySetting::get('agent_roles', '[]'), true);
        $agents = User::role($agentRoles)->get();
        $rentalMultiHostEnabled = (bool) PropertySetting::get('rental_multi_host_enabled', 0);
        $hosts = $rentalMultiHostEnabled ? \Modules\Properties\Entities\PropertyHost::where('status', 'active')->latest()->get() : collect();
        $currentUserHost = \Modules\Properties\Entities\PropertyHost::where('user_id', auth()->id())->first();
        $rentalVideoEnabled = (bool) PropertySetting::get('rental_video_enabled', 1);
        $rentalBuildingEnabled = (bool) PropertySetting::get('rental_building_enabled', 1);
        $rentalPropertyTypes = Property::getRentalPropertyTypes(true);
        if ($property->listing_type === 'daily_rental' && $property->property_type) {
            $allRentalTypes = Property::getRentalPropertyTypes();
            if (isset($allRentalTypes[$property->property_type]) && !isset($rentalPropertyTypes[$property->property_type])) {
                $rentalPropertyTypes[$property->property_type] = $allRentalTypes[$property->property_type];
            }
        }
        $provincesData = \App\Helpers\ProvinceCity::getAll();
        $currency = PropertySetting::getCurrency();
        $currencyLabel = PropertySetting::getCurrencyLabel();
        $mapBoundsConfig = PropertySetting::getMapBoundsConfig();

        return view('properties::user.edit', compact('property', 'maxGalleryImages', 'maxFileSize', 'allowedFileTypes', 'maxVideoSize', 'allowedVideoTypes', 'customDetails', 'customFeatures', 'owners', 'statuses', 'agents', 'hosts', 'currentUserHost', 'rentalVideoEnabled', 'rentalBuildingEnabled', 'rentalPropertyTypes', 'rentalMultiHostEnabled', 'provincesData', 'currency', 'currencyLabel', 'mapBoundsConfig'));
    }

    public function update(Request $request, Property $property)
    {
        $user = auth()->user();
        $isOwnerOrAgent = $property->created_by === $user->id || $property->agent_id === $user->id;

        if (!$user->hasRole('super-admin') &&
            !$user->can('properties.edit.all') &&
            !($user->can('properties.edit') && ($isOwnerOrAgent || $user->can('properties.manage')))) {
            abort(403);
        }

        if ($request->has('delivery_date') && !empty($request->delivery_date)) {
            try {
                $date = Jalalian::fromFormat('Y/m/d', $request->delivery_date)->toCarbon();
                $request->merge(['delivery_date' => $date->format('Y-m-d')]);
            } catch (\Exception $e) {
                $request->merge(['delivery_date' => null]);
            }
        }

        if ($request->has('registered_at') && !empty($request->registered_at)) {
            try {
                $date = Jalalian::fromFormat('Y/m/d', $request->registered_at)->toCarbon();
                $request->merge(['registered_at' => $date->format('Y-m-d')]);
            } catch (\Exception $e) {
                $request->merge(['registered_at' => null]);
            }
        }

        $maxSize = PropertySetting::get('max_file_size', 10240);
        $allowedTypes = PropertySetting::get('allowed_file_types', 'jpeg,png,jpg,gif');
        $allowedTypes = str_replace(' ', '', $allowedTypes);
        $maxVideoSize = PropertySetting::get('max_video_size', 20480);
        $allowedVideoTypes = str_replace(' ', '', PropertySetting::get('allowed_video_types', 'mp4,mov,avi'));

        // تمیز کردن فیلدهای قیمت و مدیریت رشته‌های خالی
        $priceFields = ['price', 'min_price', 'deposit_price', 'rent_price', 'advance_price'];
        foreach ($priceFields as $field) {
            if ($request->has($field)) {
                $val = $request->input($field);
                $request->merge([
                    $field => (is_null($val) || $val === '') ? null : str_replace(',', '', $val)
                ]);
            }
        }

        $rentalModeEnabled = (bool) PropertySetting::get('rental_mode_enabled', 0);
        $allowedListingTypes = 'sale,presale,rent' . ($rentalModeEnabled ? ',daily_rental' : '');

        $canManagePublication = \Modules\Properties\Services\PropertyRevisionService::canManagePublication($user);
        if (!$canManagePublication) {
            $request->merge([
                'publication_status' => $property->publication_status ?? 'draft',
            ]);
        }

        $isDailyRental = ($request->input('listing_type') === 'daily_rental') || ($property->listing_type === 'daily_rental' && !$request->has('listing_type'));
        if ($isDailyRental) {
            $allowedRentalTypes = array_keys(Property::getRentalPropertyTypes());
            $allowedRentalTypes = array_unique(array_merge($allowedRentalTypes, ['apartment', 'villa', 'cottage', 'ecolodge', 'resort']));
            if ($property->property_type) {
                $allowedRentalTypes[] = $property->property_type;
                $allowedRentalTypes = array_unique($allowedRentalTypes);
            }
            $propertyTypeRule = 'required|in:' . implode(',', $allowedRentalTypes);
        } else {
            $propertyTypeRule = 'required|in:apartment,villa,land,office';
        }

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'listing_type' => 'required|in:' . $allowedListingTypes,
            'property_type' => $propertyTypeRule,
            'document_type' => 'nullable|string',
            'building_id' => 'nullable|integer',
            'registered_at' => 'nullable|date',
            'status_id' => 'nullable|exists:property_statuses,id',
            'publication_status' => 'required|in:draft,published',
            'confidential_notes' => 'nullable|string',
            'usage_type' => 'nullable|required_if:property_type,land|in:residential,industrial,commercial,agricultural,garden,outsideTheTissue',
            'delivery_date' => 'nullable|required_if:listing_type,presale|date',
            'code' => 'nullable|string|max:255|unique:properties,code,' . $property->id,
            'category_id' => 'nullable|exists:property_categories,id',
            'category_ids' => 'nullable|array',
            'category_ids.*' => 'exists:property_categories,id',
            'owner_id' => 'nullable|exists:property_owners,id',
            'province' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
            'address' => 'nullable|string',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'cover_image' => "nullable|image|mimes:{$allowedTypes}|max:{$maxSize}",
            'remove_cover_image' => 'nullable|boolean',
            'gallery_images' => "nullable|array",
            'gallery_images.*' => "nullable|image|mimes:{$allowedTypes}|max:{$maxSize}",
            'video' => "nullable|file|mimes:{$allowedVideoTypes}|max:{$maxVideoSize}",
            'is_special' => 'nullable|boolean',
            'show_on_site' => 'nullable|boolean',
            'agent_id' => 'nullable|exists:users,id',
            'host_id' => 'nullable|exists:property_hosts,id',
            'price' => 'nullable|numeric|min:0',
            'min_price' => 'nullable|numeric|min:0',
            'deposit_price' => 'nullable|numeric|min:0',
            'rent_price' => 'nullable|numeric|min:0',
            'advance_price' => 'nullable|numeric|min:0',
            'is_convertible' => 'nullable|boolean',
            'convertible_with' => 'nullable|string|max:255',
            'attributes' => 'nullable|array',
            'attributes.*' => 'nullable|string|max:255',
            'features' => 'nullable|array',
            'features.*' => 'exists:property_attributes,id',
            'attribute_descriptions' => 'nullable|array',
            'attribute_descriptions.*' => 'nullable|string|max:1000',
            'meta' => 'nullable|array',
            'meta.features' => 'nullable|array',
            'meta.features.*.value' => 'nullable|string|max:255',
            'meta.features.*.description' => 'nullable|string|max:1000',
            'meta.details' => 'nullable|array',
            'meta.details.*.key' => 'required_with:meta.details.*.value|string|max:255',
            'meta.details.*.value' => 'nullable|string|max:255',
            'meta.details.*.description' => 'nullable|string|max:1000',
        ]);

        $categoryIds = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('category_ids', [])))));
        if (empty($categoryIds) && !empty($data['category_id']) && !$request->has('category_ids')) {
            $categoryIds = [(int) $data['category_id']];
        }
        $data['category_id'] = $categoryIds[0] ?? null;
        unset($data['category_ids']);

        if ($request->input('remove_cover_image') == '1') {
            if ($property->cover_image) {
                Storage::disk('public')->delete($property->cover_image);
            }
            $data['cover_image'] = null;
        } elseif ($request->hasFile('cover_image')) {
            $file = $request->file('cover_image');
            if ($file->isValid()) {
                if ($property->cover_image) {
                    Storage::disk('public')->delete($property->cover_image);
                }
                $data['cover_image'] = $this->uploadFile($file, 'properties/covers');
            }
        }

        if (($data['listing_type'] ?? $property->listing_type) === 'daily_rental') {
            $rentalVideoEnabled = (bool) PropertySetting::get('rental_video_enabled', 1);
            $rentalBuildingEnabled = (bool) PropertySetting::get('rental_building_enabled', 1);

            if (!$rentalBuildingEnabled) {
                $data['building_id'] = null;
            }
        } else {
            $rentalVideoEnabled = true;
        }

        if ($rentalVideoEnabled && $request->hasFile('video')) {
            $file = $request->file('video');
            if ($file->isValid()) {
                if ($property->video) {
                    Storage::disk('public')->delete($property->video);
                }
                $data['video'] = $this->uploadFile($file, 'properties/videos');
            }
        }

        $rawMeta = $property->meta;
        if (is_string($rawMeta)) {
            $decoded = json_decode($rawMeta, true);
            $rawMeta = is_array($decoded) ? $decoded : [];
        }
        $processedMeta = is_array($rawMeta) ? $rawMeta : [];
        $processedMeta['is_special'] = $request->has('is_special');
        $processedMeta['show_on_site'] = $request->has('show_on_site');
        $processedMeta['details'] = [];
        $processedMeta['features'] = [];

        if (isset($request->meta['details']) && is_array($request->meta['details'])) {
            foreach ($request->meta['details'] as $item) {
                if (!empty($item['key'])) {
                    $processedMeta['details'][$item['key']] = [
                        'value' => $item['value'] ?? '',
                        'description' => !empty($item['description']) ? trim($item['description']) : '',
                    ];
                }
            }
        }

        if (isset($request->meta['features']) && is_array($request->meta['features'])) {
            foreach ($request->meta['features'] as $item) {
                if (is_array($item) && !empty($item['value'])) {
                    $processedMeta['features'][] = [
                        'value' => $item['value'],
                        'description' => !empty($item['description']) ? trim($item['description']) : '',
                    ];
                } elseif (is_string($item) && !empty($item)) {
                    $processedMeta['features'][] = ['value' => $item, 'description' => ''];
                }
            }
        }

        $canManagePublication = \Modules\Properties\Services\PropertyRevisionService::canManagePublication($user);
        if (!$canManagePublication) {
            // سلب اختیار از تغییر فیلدهای حساس توسط میزبان
            unset($data['registered_at']);
            unset($data['status_id']);
            unset($data['publication_status']);
            unset($data['confidential_notes']);
            // حفظ تنظیمات قبلی آگهی ویژه و نمایش در سایت
            $isSpecialPrev = is_array($property->meta) ? ($property->meta['is_special'] ?? false) : false;
            $showOnSitePrev = is_array($property->meta) ? ($property->meta['show_on_site'] ?? true) : true;
            $processedMeta['is_special'] = (bool) $isSpecialPrev;
            $processedMeta['show_on_site'] = (bool) $showOnSitePrev;
        }

        $data['meta'] = $processedMeta;

        $isAdmin = $user->hasRole(['super-admin', 'admin']);
        $canManageHosts = $isAdmin || $user->can('properties.hosts.manage') || $user->can('properties.manage');
        $rentalMultiHostEnabled = (bool) PropertySetting::get('rental_multi_host_enabled', 0);
        if ($rentalMultiHostEnabled && $canManageHosts && $request->has('host_id')) {
            $data['host_id'] = $request->filled('host_id') ? $request->host_id : null;
        } else {
            unset($data['host_id']);
        }

        $agentRoles = json_decode(PropertySetting::get('agent_roles', '[]'), true);
        if (!$isAdmin && $user->hasAnyRole($agentRoles)) {
            unset($data['agent_id']);
        }

        // بررسی و ثبت تغییرات بازبینی در صورت ویرایش اقامتگاه روزانه یا ملک میزبان
        $isRentalOrHost = ($property->listing_type === 'daily_rental' || $property->host_id);
        $dirtyAttributes = [];
        $addedGalleryPaths = [];

        // پر کردن موقت مدل برای سنجش getDirty
        $property->fill($data);
        $dirtyAttributes = $property->getDirty();

        if ($request->hasFile('gallery_images')) {
            $currentCount = $property->images()->count();
            $maxGallery = PropertySetting::get('max_gallery_images', 10);
            if ($currentCount + count($request->file('gallery_images')) <= $maxGallery) {
                foreach ($request->file('gallery_images') as $idx => $img) {
                    if ($img->isValid()) {
                        $uploadedPath = $this->uploadFile($img, 'properties/gallery');
                        PropertyImage::create([
                            'property_id' => $property->id,
                            'path' => $uploadedPath,
                            'sort_order' => $currentCount + $idx,
                        ]);
                        $addedGalleryPaths[] = $uploadedPath;
                    }
                }
            } else {
                return back()->with('error', "حداکثر تعداد مجاز برای گالری تصاویر {$maxGallery} عدد می‌باشد.");
            }
        }

        // بررسی اینکه آیا ملک در حال حاضر زنده و تاییدشده است و کاربر اجازه انتشار مستقیم ندارد
        $isLiveProperty = ($property->approval_status === 'approved' || $property->publication_status === 'published');
        $mustStageForReview = (!$canManagePublication && $isLiveProperty);

        $revision = null;
        if ($isRentalOrHost) {
            $revisionService = app(\Modules\Properties\Services\PropertyRevisionService::class);
            $revision = $revisionService->recordPropertyChanges($property, $dirtyAttributes, $user, [
                'gallery_added' => $addedGalleryPaths,
                'attributes' => $data['attributes'] ?? [],
                'features' => $data['features'] ?? [],
                'attribute_descriptions' => $request->input('attribute_descriptions', []),
                'meta_details' => $processedMeta['details'] ?? [],
                'meta_features' => $processedMeta['features'] ?? [],
            ]);

            if ($revision) {
                if ($mustStageForReview) {
                    // انتقال وضعیت اقامتگاه به در انتظار بررسی مجدد در صورت ویرایش توسط میزبان
                    $property->approval_status = 'pending_review';
                } else {
                    // برای مدیران، بازبینی به عنوان تاریخچه تغییرات مستقیماً تأییدشده ثبت می‌شود
                    $revision->update([
                        'status' => 'approved',
                        'reviewer_id' => $user->id,
                        'reviewed_at' => now(),
                        'notes' => 'ثبت و اعمال مستقیم توسط ' . $user->name,
                    ]);
                }
            }
        }

        if ($mustStageForReview && $revision) {
            // در صورتی که ملک زنده است و کاربر میزبان است:
            // تغییرات در PropertyRevision ذخیره شده است. مقادیر زنده و دیتابیس عمومی تا زمان تأیید مدیر تغییر نمی‌کنند.
            \Modules\Properties\Entities\Property::where('id', $property->id)->update([
                'approval_status' => 'pending_review',
            ]);
            $property->refresh();
        } else {
            // برای مدیران یا در زمان ثبت اولیه اقامتگاه (پیش از اولین تأیید):
            $property->save();
            $property->syncCategories($categoryIds);

            $attributeDescriptions = $request->input('attribute_descriptions', []);

            if (isset($data['attributes'])) {
                foreach ($data['attributes'] as $attributeId => $value) {
                    if (!empty($value)) {
                        $desc = !empty($attributeDescriptions[$attributeId]) ? trim($attributeDescriptions[$attributeId]) : null;
                        PropertyAttributeValue::updateOrCreate(
                            ['property_id' => $property->id, 'attribute_id' => $attributeId],
                            ['value' => $value, 'description' => $desc]
                        );
                    } else {
                        PropertyAttributeValue::where('property_id', $property->id)
                            ->where('attribute_id', $attributeId)
                            ->delete();
                    }
                }
            }

            $featureIds = PropertyAttribute::where('section', 'features')->pluck('id');
            PropertyAttributeValue::where('property_id', $property->id)->whereIn('attribute_id', $featureIds)->delete();

            if (isset($data['features'])) {
                foreach ($data['features'] as $fId) {
                    $desc = !empty($attributeDescriptions[$fId]) ? trim($attributeDescriptions[$fId]) : null;
                    PropertyAttributeValue::create([
                        'property_id' => $property->id,
                        'attribute_id' => $fId,
                        'value' => '1',
                        'description' => $desc,
                    ]);
                }
            }
        }

        if ($mustStageForReview && $revision) {
            \Modules\Properties\Services\PropertyWorkflowDispatcher::dispatch('property_revision_submitted', 'PROPERTY', $property->id, [
                'property_id' => $property->id,
                'revision_id' => $revision->id,
            ]);
            return back()->with('success', 'تغییرات اقامتگاه ثبت شد و پس از بررسی و تأیید مدیریت در سایت اعمال خواهد شد.');
        }

        \Modules\Properties\Services\PropertyWorkflowDispatcher::dispatch('property_updated', 'PROPERTY', $property->id, [
            'property_id'  => $property->id,
            'listing_type' => $property->listing_type,
        ]);

        if (array_key_exists('status_id', $dirtyAttributes)) {
            \Modules\Properties\Services\PropertyWorkflowDispatcher::dispatch('property_status_changed', 'PROPERTY', $property->id, [
                'property_id' => $property->id,
                'status_id'   => $property->status_id,
            ]);
        }

        if ($isRentalOrHost) {
            return back()->with('success', 'تغییرات اقامتگاه با موفقیت ذخیره و در سایت اعمال شد.');
        }

        return back()->with('success', 'تغییرات ملک با موفقیت ذخیره شد.');
    }

    public function destroy(Property $property)
    {
        $user = auth()->user();
        $isOwnerOrAgent = $property->created_by === $user->id || $property->agent_id === $user->id;

        if (!$user->hasRole('super-admin') &&
            !$user->can('properties.delete.all') &&
            !($user->can('properties.delete') && ($isOwnerOrAgent || $user->can('properties.manage')))) {
            abort(403);
        }

        $property->delete();

        $canViewAll = $user->hasRole(['super-admin', 'admin']) || $user->can('properties.view.all') || $user->can('properties.manage');
        if ($user->hasRole('property_host') && !$canViewAll) {
            return redirect()->route('user.properties.hosts.dashboard')->with('success', 'اقامتگاه به سطل زباله منتقل شد.');
        }

        return redirect()->route('user.properties.index')->with('success', 'ملک به سطل زباله منتقل شد.');
    }

    public function restore($id)
    {
        $property = Property::withTrashed()->findOrFail($id);
        $user = auth()->user();
        $isOwnerOrAgent = $property->created_by === $user->id || $property->agent_id === $user->id;

        if (!$user->hasRole('super-admin') &&
            !$user->can('properties.delete.all') &&
            !($user->can('properties.delete') && ($isOwnerOrAgent || $user->can('properties.manage')))) {
            abort(403, 'شما اجازه بازیابی این ملک را ندارید.');
        }

        $property->restore();

        return redirect()->route('user.properties.index', ['trashed' => 1])->with('success', 'ملک با موفقیت بازیابی شد.');
    }

    public function forceDelete($id)
    {
        $property = Property::withTrashed()->findOrFail($id);
        $user = auth()->user();

        if (!$user->hasRole('super-admin') && !$user->can('properties.delete.all')) {
            abort(403, 'شما اجازه حذف دائم این ملک را ندارید.');
        }

        if ($property->cover_image) {
            Storage::disk('public')->delete($property->cover_image);
        }
        if ($property->video) {
            Storage::disk('public')->delete($property->video);
        }
        foreach ($property->images as $image) {
            Storage::disk('public')->delete($image->path);
            $image->delete();
        }

        $property->attributeValues()->delete();
        $property->forceDelete();

        return redirect()->route('user.properties.index', ['trashed' => 1])->with('success', 'ملک برای همیشه حذف شد.');
    }

    public function destroyImage(PropertyImage $image)
    {
        $user = auth()->user();
        $property = $image->property;
        $isOwnerOrAgent = $property->created_by === $user->id || $property->agent_id === $user->id;

        if (!$user->hasRole('super-admin') &&
            !$user->can('properties.edit.all') &&
            !($user->can('properties.edit') && ($isOwnerOrAgent || $user->can('properties.manage')))) {
            abort(403);
        }

        Storage::disk('public')->delete($image->path);
        $image->delete();

        return response()->json(['success' => true]);
    }

    public function storeOwner(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'phone' => 'required|string|max:255|unique:property_owners,phone',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();
        $data['created_by'] = auth()->id();

        $owner = PropertyOwner::create($data);

        return response()->json([
            'success' => true,
            'owner' => $owner
        ]);
    }

    public function searchAgents(Request $request)
    {
        $query = $request->get('q');
        $agentRoles = json_decode(PropertySetting::get('agent_roles', '[]'), true);

        if (empty($agentRoles)) {
            return response()->json([]);
        }

        $agents = User::role($agentRoles)
            ->where(function($q) use ($query) {
                $q->where('name', 'like', "%{$query}%")
                    ->orWhere('mobile', 'like', "%{$query}%")
                    ->orWhere('email', 'like', "%{$query}%");
            })
            ->limit(10)
            ->get(['id', 'name', 'mobile', 'email']);

        return response()->json($agents);
    }

    private function getPropertyCodePrefix($categoryId = null): string
    {
        $useCategorySlug = PropertySetting::get('property_code_use_category_slug', 0);
        $prefix = PropertySetting::get('property_code_prefix', 'P');
        $separator = PropertySetting::get('property_code_separator', '-');
        $includeYear = PropertySetting::get('property_code_include_year', 1);

        if ($useCategorySlug && $categoryId) {
            $category = PropertyCategory::find($categoryId);
            if ($category && !empty($category->slug)) {
                $prefix = $category->slug;
            }
        }

        $code = '';

        if ($includeYear) {
            $year = Jalalian::now()->getYear();
            $code .= $year . $separator;
        }

        if (!empty($prefix)) {
            $code .= $prefix . $separator;
        }

        return $code;
    }

    private function generateUniquePropertyCode($categoryId = null): string
    {
        $prefixPart = $this->getPropertyCodePrefix($categoryId);

        $lastProperty = Property::withTrashed()
            ->where('code', 'like', "{$prefixPart}%")
            ->orderBy('id', 'desc')
            ->first();

        if ($lastProperty) {
            $lastCode = $lastProperty->code;
            $numberPart = str_replace($prefixPart, '', $lastCode);

            if (is_numeric($numberPart)) {
                $newNumber = intval($numberPart) + 1;
            } else {
                $newNumber = 1001;
            }
        } else {
            $newNumber = 1001;
        }

        $newCode = $prefixPart . $newNumber;

        while (Property::withTrashed()->where('code', $newCode)->exists()) {
            $newNumber++;
            $newCode = $prefixPart . $newNumber;
        }

        return $newCode;
    }
}
