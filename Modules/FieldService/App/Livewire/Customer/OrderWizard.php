<?php

namespace Modules\FieldService\App\Livewire\Customer;

use App\Helpers\ProvinceCity;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Modules\Clients\Entities\Client;
use Modules\Clients\Entities\ClientAddress;
use Modules\FieldService\App\Enums\OrderStatus;
use Modules\FieldService\App\Models\Category;
use Modules\FieldService\App\Models\FieldServiceSetting;
use Modules\FieldService\App\Models\Section;
use Modules\FieldService\App\Models\ServiceGroup;
use Modules\FieldService\App\Models\ServiceOrder;
use Modules\FieldService\App\Models\VendorPartner;
use Modules\FieldService\App\Services\DispatchRadarService;
use Modules\FieldService\App\Services\FieldServiceWorkflowBridgeService;
use Modules\FieldService\App\Services\ReverseGeocodingService;

class OrderWizard extends Component
{
    // Mode: 'create' (register order wizard) or 'lookup' (track existing order)
    public string $mode = 'create';
    public string $lookupPhone = '';
    public string $lookupOrderNumber = '';
    public string $lookupError = '';

    // Wizard Step: 1: Service Selection (Group -> Category -> conditional Section), 2: Map Origin, 3: Details & Dispatch, 4: Live Tracking
    public int $step = 1;

    // Selection sub-stage inside Step 1: 'group' | 'category' | 'section'
    public string $selectionStage = 'group';

    // Whether inline address details (province, city, editable address) are open under search bar in Step 2
    public bool $addressDetailsOpen = false;

    // Form inputs
    public ?int $selectedGroupId = null;
    public ?int $selectedCategoryId = null;
    public ?int $selectedSectionId = null;
    public string $appliance_brand_model = '';
    public string $problem_description = '';
    public string $priority = 'normal';
    public array $customAnswers = [];

    public string $province = 'مازندران';
    public string $city = 'بابل';
    public string $district = '';
    public string $location_name = 'مازندران، بابل';
    public string $address = '';
    public string $building_details = '';
    public float $lat = 36.5444;
    public float $lng = 52.6780;

    public string $customer_name = '';
    public string $customer_phone = '';
    public bool $isAuthenticated = false;
    public ?int $clientId = null;
    public ?string $referral_code = null;
    public string $referralStatusMessage = '';

    // Snapp-style order delegation: 'self' (default) or 'other'
    public string $order_for = 'self';
    public string $recipient_name = '';
    public string $recipient_phone = '';
    public array $savedAddresses = [];

    // Pricing Calculation (in Tomans)
    public float $baseFee = 350000;
    public float $dispatchFee = 0;
    public float $totalEstimatedFee = 350000;

    // Sub-tab navigation in Step 3: 'main', 'options', 'discount'
    public string $activeSubTab = 'main';
    public string $categorySearch = '';

    public ?int $createdOrderId = null;

    protected $listeners = [
        'map-coordinates-updated'     => 'updateCoordinates',
        'city-selected'               => 'selectCity',
        'client-authenticated'        => 'syncAuthenticatedClient',
        'client-logged-out'           => 'syncLoggedOutClient',
        'set-order-for'               => 'setOrderFor',
        'select-saved-address'        => 'selectSavedAddress',
        'confirm-origin'              => 'confirmLocation',
        'confirm-location'            => 'confirmLocation',
        'return-to-map'               => 'returnToMap',
        'return-to-address-details'   => 'returnToAddressDetails',
        'return-to-service-selection' => 'backToServiceSelection',
        'step-back'                   => 'goBackOneStep',
        'start-new-order'             => 'startNewOrder',
        'order-cancelled-by-customer' => '$refresh',
    ];

    protected function rules(): array
    {
        $step3Rules = [
            'selectedCategoryId'  => 'required|exists:field_service_categories,id',
            'priority'            => 'required|in:normal,emergency',
            'problem_description' => 'required|string|min:3',
            'address'             => 'required|string|min:3',
        ];

        if ($this->order_for === 'other') {
            $step3Rules['recipient_name'] = 'required|string|min:3';
            $step3Rules['recipient_phone'] = 'required|string|min:10';
        }

        return [
            1 => ['selectedCategoryId' => 'required|exists:field_service_categories,id'],
            2 => ['address' => 'required|string|min:2'],
            3 => $step3Rules,
        ];
    }

    public function mount()
    {
        $this->syncAuthUser();

        $this->selectionStage = $this->hasActiveGroupsWithCategories() ? 'group' : 'category';
        $this->calculatePricing();

        if (empty($this->address)) {
            $geo = app(ReverseGeocodingService::class)->reverse($this->lat, $this->lng);
            $this->location_name = $geo['formatted_address'];
            $this->address = $geo['formatted_address'];
        }

        // Auto-check for active unresolved order (by client ID, session, or query param)
        $clientId = Auth::guard('client')->id();
        $sessionOrderId = session('fieldservice_active_order_id');
        $orderIdParam = request()->query('order_id');

        $activeOrder = ServiceOrder::resolveActiveForClient($clientId, $sessionOrderId, $orderIdParam);
        if ($activeOrder) {
            $this->createdOrderId = $activeOrder->id;
            $this->step = 4;
            $this->lat = (float) $activeOrder->lat;
            $this->lng = (float) $activeOrder->lng;
            $this->address = $activeOrder->address ?: '';
            $this->location_name = $activeOrder->address ?: '';
            session(['fieldservice_active_order_id' => $activeOrder->id]);
        } elseif ($sessionOrderId) {
            session()->forget('fieldservice_active_order_id');
        }
    }

    protected function hasActiveGroupsWithCategories(): bool
    {
        return ServiceGroup::where('is_active', true)
            ->whereHas('services', fn ($q) => $q->where('is_active', true))
            ->exists();
    }

    public function calculatePricing(): void
    {
        $cat = $this->selectedCategoryId ? Category::find($this->selectedCategoryId) : null;
        if ($cat && $cat->base_labor_fee) {
            $this->baseFee = round($cat->base_labor_fee / 10);
        } else {
            $this->baseFee = 350000;
        }

        // Emergency fee: 100,000 Tomans for immediate priority dispatch
        $this->dispatchFee = ($this->priority === 'emergency') ? 100000 : 0;
        $this->totalEstimatedFee = $this->baseFee + $this->dispatchFee;
    }

    public function setPriority(string $priority): void
    {
        $this->priority = in_array($priority, ['normal', 'emergency'], true) ? $priority : 'normal';
        $this->calculatePricing();
    }

    public function syncAuthUser()
    {
        $client = Auth::guard('client')->user();
        if ($client) {
            $this->isAuthenticated = true;
            $this->clientId = $client->id;
            $this->customer_name = $client->full_name ?: 'کاربر گرامی';
            $this->customer_phone = $client->phone ?: '';

            // Load saved addresses
            $this->savedAddresses = $client->addresses()->latest()->take(6)->get()->toArray();

            // Load default address if available
            $defaultAddr = $client->addresses()->where('is_default', true)->first() ?: $client->addresses()->latest()->first();
            if ($defaultAddr && empty($this->address)) {
                $this->province = $defaultAddr->province ?: $this->province;
                $this->city = $defaultAddr->city ?: $this->city;
                $this->address = $defaultAddr->address ?: $this->address;
                if ($defaultAddr->lat && $defaultAddr->lng) {
                    $this->lat = (float) $defaultAddr->lat;
                    $this->lng = (float) $defaultAddr->lng;
                    $this->location_name = "مازندران، {$this->city}";
                }
            }
        } else {
            $this->isAuthenticated = false;
            $this->clientId = null;
            $this->savedAddresses = [];
        }
    }

    public function setOrderFor(string $target)
    {
        if (!(bool) FieldServiceSetting::get('allow_order_for_other', false)) {
            $this->order_for = 'self';
            return;
        }

        $this->order_for = in_array($target, ['self', 'other'], true) ? $target : 'self';
    }

    public function selectSavedAddress(int $addressId)
    {
        if (!$this->isAuthenticated || !$this->clientId) {
            $this->dispatch('open-customer-auth');
            return;
        }

        $addr = ClientAddress::where('client_id', $this->clientId)->find($addressId);
        if ($addr) {
            $this->province = $addr->province ?: $this->province;
            $this->city = $addr->city ?: $this->city;
            $this->address = $addr->address ?: $this->address;
            if ($addr->lat && $addr->lng) {
                $this->lat = (float) $addr->lat;
                $this->lng = (float) $addr->lng;
                $this->location_name = "مازندران، {$this->city} - {$addr->title}";
                $this->dispatch('center-map-on-coords', lat: $this->lat, lng: $this->lng, zoom: 15);
            }
        }
    }

    // =========================================================================
    // STEP 1: SERVICE SELECTION (GROUP -> CATEGORY -> CONDITIONAL SECTION)
    // =========================================================================

    public function selectGroup(int $groupId): void
    {
        if (!$this->isAuthenticated) {
            $this->dispatch('open-customer-auth');
            return;
        }

        if ($this->selectedGroupId !== $groupId) {
            $this->selectedGroupId = $groupId;
            $this->selectedCategoryId = null;
            $this->selectedSectionId = null;
            $this->calculatePricing();
        }

        $this->categorySearch = '';
        $this->selectionStage = 'category';
    }

    public function selectCategory(int $catId): void
    {
        if (!$this->isAuthenticated) {
            $this->dispatch('open-customer-auth');
            return;
        }

        $cat = Category::with(['sections', 'section', 'group.section'])->find($catId);
        if (!$cat) {
            return;
        }

        $isSameCategory = $this->selectedCategoryId === $cat->id;
        $this->selectedCategoryId = $cat->id;
        $this->selectedGroupId = $cat->group_id ? (int) $cat->group_id : 0;
        $this->initializeCustomAnswersForCategory($cat, !$isSameCategory);
        $this->calculatePricing();

        $activeSections = $cat->resolveActiveSections();
        $count = $activeSections->count();

        if ($count > 1) {
            $this->selectedSectionId = null;
            $this->selectionStage = 'section';
            return;
        }

        if ($count === 1) {
            $this->selectedSectionId = (int) $activeSections->first()->id;
        } else {
            $this->selectedSectionId = null;
        }

        $this->goToMapStep();
    }

    public function selectSection(int $sectionId): void
    {
        if (!$this->isAuthenticated) {
            $this->dispatch('open-customer-auth');
            return;
        }

        if (!$this->selectedCategoryId) {
            $this->selectionStage = $this->hasActiveGroupsWithCategories() ? 'group' : 'category';
            return;
        }

        $cat = Category::with(['sections', 'section', 'group.section'])->find($this->selectedCategoryId);
        if (!$cat) {
            $this->selectionStage = $this->hasActiveGroupsWithCategories() ? 'group' : 'category';
            return;
        }

        $activeSections = $cat->resolveActiveSections();
        if (!$activeSections->contains('id', $sectionId)) {
            return;
        }

        $this->selectedSectionId = $sectionId;
        $this->goToMapStep();
    }

    protected function goToMapStep(): void
    {
        $this->step = 2;
        $this->addressDetailsOpen = false;
        $this->activeSubTab = 'main';
        $this->dispatch('location-cleared');
        $this->dispatch('origin-cleared');
        $this->dispatch('collapse-sheet');
        $this->dispatch('order-step-changed', step: 2);
    }

    public function backToGroups(): void
    {
        $this->step = 1;
        $this->selectionStage = $this->hasActiveGroupsWithCategories() ? 'group' : 'category';
        $this->dispatch('order-step-changed', step: 1);
    }

    public function backToCategories(): void
    {
        $this->step = 1;
        $this->selectionStage = 'category';
        $this->dispatch('order-step-changed', step: 1);
    }

    public function backToServiceSelection(): void
    {
        $this->step = 1;
        $this->addressDetailsOpen = false;
        $this->activeSubTab = 'main';

        if ($this->selectedCategoryId) {
            $cat = Category::with(['sections', 'section', 'group.section'])->find($this->selectedCategoryId);
            if ($cat && $cat->resolveActiveSections()->count() > 1) {
                $this->selectionStage = 'section';
            } else {
                $this->selectionStage = 'category';
            }
        } else {
            $this->selectionStage = $this->hasActiveGroupsWithCategories() ? 'group' : 'category';
        }

        $this->dispatch('location-cleared');
        $this->dispatch('origin-cleared');
        $this->dispatch('order-step-changed', step: 1);
    }

    // =========================================================================
    // STEP 2: MAP LOCATION CONFIRMATION -> STEP 3: DETAILS & DISPATCH
    // =========================================================================

    protected function normalizeLocationLabel(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $value = strtr($value, ['ي' => 'ی', 'ك' => 'ک', 'ة' => 'ه']);
        $value = (string) preg_replace('/^(استان|شهرستان|شهر)\s+/u', '', $value);
        $value = (string) preg_replace('/\s+/u', ' ', $value);

        return trim($value);
    }

    protected function matchProvinceAndCity(?string $rawProvince, ?string $rawCity): void
    {
        $all = ProvinceCity::getAll();
        if (empty($all)) {
            return;
        }

        $normProv = $this->normalizeLocationLabel($rawProvince);
        $normCity = $this->normalizeLocationLabel($rawCity);

        $matchedProvince = null;
        $matchedCity = null;

        if ($normProv !== '') {
            foreach (array_keys($all) as $provName) {
                $n = $this->normalizeLocationLabel($provName);
                if ($n === $normProv || str_contains($normProv, $n) || str_contains($n, $normProv)) {
                    $matchedProvince = $provName;
                    break;
                }
            }
        }

        if ($matchedProvince && $normCity !== '') {
            foreach ($all[$matchedProvince] as $cityName) {
                $n = $this->normalizeLocationLabel($cityName);
                if ($n === $normCity) {
                    $matchedCity = $cityName;
                    break;
                }
            }
            if (!$matchedCity) {
                foreach ($all[$matchedProvince] as $cityName) {
                    $n = $this->normalizeLocationLabel($cityName);
                    if (str_contains($normCity, $n) || str_contains($n, $normCity)) {
                        $matchedCity = $cityName;
                        break;
                    }
                }
            }
        }

        // If province wasn't matched or city wasn't found in it, search all provinces by city
        if (!$matchedCity && $normCity !== '') {
            foreach ($all as $provName => $cityList) {
                foreach ($cityList as $cityName) {
                    if ($this->normalizeLocationLabel($cityName) === $normCity) {
                        $matchedProvince = $provName;
                        $matchedCity = $cityName;
                        break 2;
                    }
                }
            }
        }

        if ($matchedProvince) {
            $this->province = $matchedProvince;
        } elseif ($normProv !== '') {
            $this->province = $normProv;
        }

        if ($matchedCity) {
            $this->city = $matchedCity;
        } elseif ($normCity !== '') {
            $this->city = $normCity;
        }
    }

    public function confirmPinWithAddress(float $lat, float $lng, ?string $locationText = null, ?string $cityName = null, ?string $provinceName = null, bool $forceRefresh = false): void
    {
        if (!$this->isAuthenticated) {
            $this->dispatch('open-customer-auth');
            return;
        }

        if (!$this->selectedCategoryId) {
            $this->backToGroups();
            $this->dispatch('notify', [
                'type' => 'warning',
                'text' => 'لطفاً ابتدا دسته و زیر دسته خدمت مورد نظر خود را انتخاب کنید.',
            ]);
            return;
        }

        $this->lat = $lat;
        $this->lng = $lng;

        $geoProvince = $provinceName;
        $geoCity = $cityName;
        $geoAddress = trim((string) $locationText);

        $isInvalidLabel = $geoAddress === ''
            || str_contains($geoAddress, 'در حال')
            || str_contains($geoAddress, 'خارج از محدوده');

        if ($forceRefresh || $isInvalidLabel || empty($geoProvince) || empty($geoCity)) {
            $geo = app(ReverseGeocodingService::class)->reverse($lat, $lng);
            if (!empty($geo['formatted_address'])) {
                $geoAddress = (string) $geo['formatted_address'];
            }
            if (!empty($geo['province'])) {
                $geoProvince = $geo['province'];
            }
            if (!empty($geo['city'])) {
                $geoCity = $geo['city'];
            }
        }

        $this->matchProvinceAndCity($geoProvince, $geoCity);

        if ($geoAddress !== '') {
            $this->location_name = $geoAddress;
            $this->address = $geoAddress;
        }

        $this->addressDetailsOpen = true;
        $this->dispatch('location-confirmed', lat: $this->lat, lng: $this->lng, locationText: $this->location_name);
        $this->dispatch('origin-confirmed', lat: $this->lat, lng: $this->lng, locationText: $this->location_name);
    }

    public function editMapLocation(): void
    {
        $this->addressDetailsOpen = false;
        $this->dispatch('location-cleared');
        $this->dispatch('origin-cleared');
    }

    public function setAddressProvince(string $province): void
    {
        $this->province = trim($province);
        $cities = ProvinceCity::getCities($this->province);
        if (!empty($cities) && !in_array($this->city, $cities, true)) {
            $this->city = $cities[0];
        }
    }

    public function setAddressCity(string $city): void
    {
        $this->city = trim($city);
    }

    public function confirmLocationWithAddress(float $lat, float $lng, ?string $locationText = null, ?string $cityName = null)
    {
        $this->lat = $lat;
        $this->lng = $lng;

        if (!empty($cityName)) {
            $this->city = $cityName;
        }

        if (!empty($locationText)) {
            $this->location_name = $locationText;
            $this->address = $locationText;
        }

        $this->confirmLocation();
    }

    public function confirmLocation()
    {
        if (!$this->isAuthenticated) {
            $this->dispatch('open-customer-auth');
            return;
        }

        if (!$this->selectedCategoryId) {
            $this->backToGroups();
            $this->dispatch('notify', [
                'type' => 'warning',
                'text' => 'لطفاً ابتدا دسته و زیر دسته خدمت مورد نظر خود را انتخاب کنید.',
            ]);
            return;
        }

        $this->validate([
            'province' => 'required|string|min:2',
            'city'     => 'required|string|min:2',
            'address'  => 'required|string|min:3',
        ], [
            'province.required' => 'لطفاً استان را انتخاب کنید.',
            'city.required'     => 'لطفاً شهر را انتخاب کنید.',
            'address.required'  => 'لطفاً آدرس کامل را وارد کنید.',
            'address.min'       => 'آدرس کامل باید حداقل ۳ کاراکتر باشد.',
        ]);

        $this->location_name = trim($this->address);
        $this->step = 3;
        $this->activeSubTab = 'main';
        $this->calculatePricing();
        $this->dispatch('location-confirmed', lat: $this->lat, lng: $this->lng, locationText: $this->location_name);
        $this->dispatch('origin-confirmed', lat: $this->lat, lng: $this->lng, locationText: $this->location_name);
        $this->dispatch('expand-sheet');
        $this->dispatch('order-step-changed', step: 3);
    }

    public function confirmOrigin()
    {
        $this->confirmLocation();
    }

    public function returnToAddressDetails(): void
    {
        $this->step = 2;
        $this->addressDetailsOpen = true;
        $this->activeSubTab = 'main';
        $this->dispatch('collapse-sheet');
        $this->dispatch('order-step-changed', step: 2);
        $this->dispatch('location-confirmed', lat: $this->lat, lng: $this->lng, locationText: $this->address ?: $this->location_name);
        $this->dispatch('origin-confirmed', lat: $this->lat, lng: $this->lng, locationText: $this->address ?: $this->location_name);
    }

    public function goBackOneStep(): void
    {
        if ($this->step === 3) {
            $this->returnToAddressDetails();
            return;
        }

        if ($this->step === 2) {
            if ($this->addressDetailsOpen) {
                $this->editMapLocation();
                return;
            }
            $this->backToServiceSelection();
            return;
        }

        if ($this->step === 1) {
            if ($this->selectionStage === 'section') {
                $this->backToCategories();
                return;
            }
            if ($this->selectionStage === 'category' && $this->hasActiveGroupsWithCategories()) {
                $this->backToGroups();
                return;
            }
        }
    }

    public function returnToMap()
    {
        $this->step = 2;
        $this->addressDetailsOpen = false;
        $this->activeSubTab = 'main';
        $this->dispatch('location-cleared');
        $this->dispatch('origin-cleared');
        $this->dispatch('collapse-sheet');
        $this->dispatch('order-step-changed', step: 2);
    }

    public function syncAuthenticatedClient($data = [])
    {
        $this->syncAuthUser();

        if ($this->clientId) {
            $activeOrder = ServiceOrder::resolveActiveForClient($this->clientId);
            if ($activeOrder) {
                $this->createdOrderId = $activeOrder->id;
                $this->step = 4;
                $this->lat = (float) $activeOrder->lat;
                $this->lng = (float) $activeOrder->lng;
                $this->address = $activeOrder->address ?: '';
                $this->location_name = $activeOrder->address ?: '';
                session(['fieldservice_active_order_id' => $activeOrder->id]);

                $this->dispatch('active-order-resumed', [
                    'orderId' => $activeOrder->id,
                    'lat' => (float) $activeOrder->lat,
                    'lng' => (float) $activeOrder->lng,
                    'status' => $activeOrder->status->value,
                    'technician' => $activeOrder->technician ? [
                        'lat' => (float) $activeOrder->technician->lat,
                        'lng' => (float) $activeOrder->technician->lng,
                        'name' => $activeOrder->technician->full_name,
                        'mobile' => $activeOrder->technician->mobile,
                        'avatar_url' => $activeOrder->technician->resolveAvatarUrl(),
                    ] : null,
                ]);
            } else {
                session()->forget('fieldservice_active_order_id');
                if ($this->step === 4) {
                    $this->createdOrderId = null;
                    $this->step = 1;
                    $this->dispatch('order-step-changed', step: 1);
                }
            }
        }
    }

    public function syncLoggedOutClient()
    {
        $this->isAuthenticated = false;
        $this->clientId = null;
        $this->customer_name = '';
        $this->customer_phone = '';
        $this->createdOrderId = null;
        $this->step = 1;
        session()->forget('fieldservice_active_order_id');
    }

    public function updatedProvince($value)
    {
        $provinceCities = ProvinceCity::getCities($value);
        $coveredCities = FieldServiceSetting::getCoveredCities();
        $cities = array_values(array_intersect($provinceCities, $coveredCities));
        if (empty($cities)) {
            $cities = $provinceCities;
        }

        if (in_array('بابل', $cities, true)) {
            $this->city = 'بابل';
        } else {
            $this->city = $cities[0] ?? '';
        }

        if (!empty($this->city)) {
            $this->selectCity($this->city);
        }
    }

    public function updatedReferralCode($value)
    {
        $value = trim((string) $value);
        if (!empty($value)) {
            $vendor = VendorPartner::where('referral_code', $value)->where('status', 'active')->first();
            if ($vendor) {
                $this->referralStatusMessage = "فروشگاه همکار: {$vendor->store_name} ({$vendor->city}) تایید شد.";
            } else {
                $this->referralStatusMessage = "کد معرف نامعتبر است.";
            }
        } else {
            $this->referralStatusMessage = '';
        }
    }

    public function updateCoordinates(float $lat, float $lng, ?string $cityName = null, ?string $locationText = null)
    {
        $this->lat = $lat;
        $this->lng = $lng;

        if (!empty($cityName)) {
            $this->city = $cityName;
        }

        if (!empty($locationText)) {
            $this->location_name = $locationText;
            $this->address = $locationText;
        } else {
            $geo = app(ReverseGeocodingService::class)->reverse($lat, $lng);
            $this->location_name = $geo['formatted_address'];
            $this->address = $geo['formatted_address'];
        }
    }

    public function selectCity(string $cityName)
    {
        $this->city = $cityName;
        $cityCoords = FieldServiceSetting::getCoveredCitiesWithCoords();

        if (isset($cityCoords[$cityName])) {
            $this->lat = (float) $cityCoords[$cityName]['lat'];
            $this->lng = (float) $cityCoords[$cityName]['lng'];
            $geo = app(ReverseGeocodingService::class)->reverse($this->lat, $this->lng);
            $this->location_name = $geo['formatted_address'];
            $this->address = $geo['formatted_address'];
            $this->dispatch('center-map-on-coords', lat: $this->lat, lng: $this->lng, zoom: 14);
        }
    }

    public function addProblemTag(string $tag)
    {
        $current = trim($this->problem_description);
        if (empty($current)) {
            $this->problem_description = $tag;
        } elseif (!str_contains($current, $tag)) {
            $this->problem_description = $current . '، ' . $tag;
        }
    }

    public function setMode(string $newMode)
    {
        if (!$this->isAuthenticated) {
            $this->dispatch('open-customer-auth');
            return;
        }

        $this->mode = $newMode;
        $this->lookupError = '';
    }

    public function setSubTab(string $tab): void
    {
        $this->activeSubTab = in_array($tab, ['main', 'options', 'discount'], true) ? $tab : 'main';
    }

    public function toggleCustomCheckboxOption(string $questionId, string $option): void
    {
        $current = $this->customAnswers[$questionId] ?? [];
        if (!is_array($current)) {
            $current = [];
        }

        if (in_array($option, $current, true)) {
            $current = array_values(array_filter($current, fn ($v) => $v !== $option));
        } else {
            $current[] = $option;
        }

        $this->customAnswers[$questionId] = $current;
        $this->resetErrorBag("customAnswers.{$questionId}");
    }

    protected function initializeCustomAnswersForCategory(?Category $cat, bool $reset = false): void
    {
        $questions = $cat ? $cat->getNormalizedCustomQuestions() : [];
        $next = [];

        foreach ($questions as $q) {
            $id = $q['id'];
            if (!$reset && array_key_exists($id, $this->customAnswers)) {
                $next[$id] = $q['type'] === 'checkbox'
                    ? (is_array($this->customAnswers[$id]) ? array_values($this->customAnswers[$id]) : [])
                    : $this->customAnswers[$id];
                continue;
            }
            $next[$id] = $q['type'] === 'checkbox' ? [] : '';
        }

        $this->customAnswers = $next;
        $this->resetErrorBag();
    }

    protected function normalizeNumericInput(string $value): string
    {
        return trim(strtr($value, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '٫' => '.', '،' => '', ',' => '',
        ]));
    }

    protected function validateAndSerializeCustomAnswers(?Category $cat): ?array
    {
        $questions = $cat ? $cat->getNormalizedCustomQuestions() : [];
        if (empty($questions)) {
            return [];
        }

        $serialized = [];
        $hasError = false;

        foreach ($questions as $q) {
            $id = $q['id'];
            $label = $q['label'];
            $type = $q['type'];
            $required = (bool) $q['required'];
            $options = $q['options'] ?? [];
            $raw = $this->customAnswers[$id] ?? ($type === 'checkbox' ? [] : '');

            if ($type === 'checkbox') {
                $selected = is_array($raw) ? array_values(array_unique(array_map('strval', $raw))) : [];
                $selected = array_values(array_intersect($selected, $options));

                if ($required && empty($selected)) {
                    $this->addError("customAnswers.{$id}", "پاسخ به «{$label}» الزامی است.");
                    $hasError = true;
                    continue;
                }

                if (!empty($selected)) {
                    $serialized[] = [
                        'id'            => $id,
                        'label'         => $label,
                        'type'          => $type,
                        'value'         => $selected,
                        'display_value' => implode('، ', $selected),
                    ];
                }
                continue;
            }

            $value = trim((string) $raw);

            if ($value === '') {
                if ($required) {
                    $this->addError("customAnswers.{$id}", "پاسخ به «{$label}» الزامی است.");
                    $hasError = true;
                }
                continue;
            }

            if ($type === 'number') {
                $normalizedNum = $this->normalizeNumericInput($value);
                if (!is_numeric($normalizedNum)) {
                    $this->addError("customAnswers.{$id}", "برای «{$label}» یک مقدار عددی معتبر وارد کنید.");
                    $hasError = true;
                    continue;
                }
                $serialized[] = [
                    'id'            => $id,
                    'label'         => $label,
                    'type'          => $type,
                    'value'         => $normalizedNum,
                    'display_value' => $normalizedNum,
                ];
                continue;
            }

            if ($type === 'boolean') {
                if (!in_array($value, ['yes', 'no'], true)) {
                    $this->addError("customAnswers.{$id}", "گزینه انتخاب‌شده برای «{$label}» معتبر نیست.");
                    $hasError = true;
                    continue;
                }
                $serialized[] = [
                    'id'            => $id,
                    'label'         => $label,
                    'type'          => $type,
                    'value'         => $value,
                    'display_value' => $value === 'yes' ? 'بله' : 'خیر',
                ];
                continue;
            }

            if (in_array($type, ['select', 'radio'], true)) {
                if (!in_array($value, $options, true)) {
                    $this->addError("customAnswers.{$id}", "گزینه انتخاب‌شده برای «{$label}» معتبر نیست.");
                    $hasError = true;
                    continue;
                }
            }

            $serialized[] = [
                'id'            => $id,
                'label'         => $label,
                'type'          => $type,
                'value'         => $value,
                'display_value' => $value,
            ];
        }

        if ($hasError) {
            return null;
        }

        return $serialized;
    }

    public function submitOrder()
    {
        if (!$this->isAuthenticated) {
            $this->dispatch('open-customer-auth');
            return;
        }

        if (!$this->selectedCategoryId) {
            $this->backToGroups();
            $this->dispatch('notify', [
                'type' => 'warning',
                'text' => 'لطفاً ابتدا دسته و زیر دسته خدمت مورد نظر خود را انتخاب کنید.',
            ]);
            return;
        }

        $selectedCategoryModel = Category::with(['sections', 'section', 'group.section'])->find($this->selectedCategoryId);
        $this->resetErrorBag();
        $customAnswersPayload = $this->validateAndSerializeCustomAnswers($selectedCategoryModel);
        if ($customAnswersPayload === null) {
            return;
        }

        if (!(bool) FieldServiceSetting::get('allow_order_for_other', false)) {
            $this->order_for = 'self';
        }

        // Validate recipient if order is for other
        if ($this->order_for === 'other') {
            if (empty($this->recipient_phone) || empty($this->recipient_name)) {
                $this->activeSubTab = 'options';
                $this->validate([
                    'recipient_name'  => 'required|string|min:3',
                    'recipient_phone' => 'required|string|min:10',
                ]);
                return;
            }
        }

        if (empty($this->problem_description)) {
            $this->problem_description = 'درخواست بررسی و کارشناسی فنی در محل';
        }

        if (empty($this->address)) {
            $this->address = $this->location_name ?: "مازندران، {$this->city}";
        }

        $fullAddress = trim($this->address);
        if (!empty($this->building_details)) {
            $fullAddress .= ' (' . trim($this->building_details) . ')';
        }

        // 1. Strictly manage customer via CRM Clients module (Auto-register or fetch logged in client)
        if ($this->isAuthenticated && $this->clientId) {
            $client = Client::find($this->clientId);
        } else {
            $client = Client::where('phone', $this->customer_phone)->first();
            if (!$client) {
                $username = $this->customer_phone;
                if (Client::where('username', $username)->exists()) {
                    $username .= '_' . \Illuminate\Support\Str::random(4);
                }
                $client = Client::create([
                    'username'  => $username,
                    'full_name' => $this->customer_name,
                    'phone'     => $this->customer_phone,
                ]);
            }
        }

        // Guard: Prevent duplicate order if customer already has an active unresolved order
        if ($client) {
            $existingActive = ServiceOrder::resolveActiveForClient($client->id);
            if ($existingActive) {
                $this->createdOrderId = $existingActive->id;
                $this->step = 4;
                session(['fieldservice_active_order_id' => $existingActive->id]);
                $this->dispatch('notify', [
                    'type' => 'warning',
                    'text' => 'شما دارای یک درخواست در حال پیگیری باز هستید و به صفحه رهگیری متصل شدید.',
                ]);
                $this->dispatch('active-order-resumed', [
                    'orderId'    => $existingActive->id,
                    'lat'        => (float) $existingActive->lat,
                    'lng'        => (float) $existingActive->lng,
                    'status'     => $existingActive->status->value,
                    'technician' => $existingActive->technician ? [
                        'lat'        => (float) $existingActive->technician->lat,
                        'lng'        => (float) $existingActive->technician->lng,
                        'name'       => $existingActive->technician->full_name,
                        'mobile'     => $existingActive->technician->mobile,
                        'avatar_url' => $existingActive->technician->resolveAvatarUrl(),
                    ] : null,
                ]);
                return;
            }
        }

        // Update address in client addresses if not present
        if ($client && class_exists(ClientAddress::class)) {
            $existingAddress = $client->addresses()->where('address', $fullAddress)->first();
            if (!$existingAddress) {
                $client->addresses()->create([
                    'title'      => 'محل اعزام تکنسین',
                    'province'   => $this->province,
                    'city'       => $this->city,
                    'address'    => $fullAddress,
                    'lat'        => $this->lat,
                    'lng'        => $this->lng,
                    'is_default' => $client->addresses()->count() === 0,
                ]);
            }
        }

        // 2. Resolve Vendor Partner if referral_code provided
        $vendorId = null;
        if (!empty($this->referral_code)) {
            $vendor = VendorPartner::where('referral_code', trim($this->referral_code))->where('status', 'active')->first();
            if ($vendor) {
                $vendorId = $vendor->id;
            }
        }

        // 3. Resolve recipient name & phone based on order_for
        $customerName = ($this->order_for === 'other' && !empty($this->recipient_name)) ? trim($this->recipient_name) : ($client->full_name ?: $this->customer_name);
        $customerPhone = ($this->order_for === 'other' && !empty($this->recipient_phone)) ? trim($this->recipient_phone) : ($client->phone ?: $this->customer_phone);

        $orderNotes = null;
        if ($this->order_for === 'other' && !empty($this->recipient_name)) {
            $orderNotes = "سفارش توسط کاربر {$client->full_name} ({$client->phone}) برای تحویل‌گیرنده در محل ثبت شده است: {$this->recipient_name} ({$this->recipient_phone})";
        }

        // Resolve effective section_id (keep null if category has no active sections)
        $resolvedSectionId = $this->selectedSectionId ?: null;
        if (!$resolvedSectionId && $selectedCategoryModel) {
            $catSections = $selectedCategoryModel->resolveActiveSections();
            if ($catSections->count() === 1) {
                $resolvedSectionId = (int) $catSections->first()->id;
            }
        }

        $orderMeta = !empty($customAnswersPayload)
            ? ['custom_answers' => $customAnswersPayload]
            : null;

        // 4. Create Service Order
        $order = ServiceOrder::create([
            'order_number'          => ServiceOrder::generateOrderNumber(),
            'client_id'             => $client->id,
            'category_id'           => $this->selectedCategoryId,
            'section_id'            => $resolvedSectionId,
            'vendor_id'             => $vendorId,
            'appliance_brand_model' => $this->appliance_brand_model,
            'problem_description'   => $this->problem_description,
            'status'                => OrderStatus::SEARCHING,
            'priority'              => $this->priority,
            'is_emergency'          => $this->priority === 'emergency',
            'province'              => $this->province,
            'city'                  => $this->city,
            'district'              => $this->district,
            'address'               => $fullAddress,
            'lat'                   => $this->lat,
            'lng'                   => $this->lng,
            'customer_name'         => $customerName,
            'customer_phone'        => $customerPhone,
            'notes'                 => $orderNotes,
            'meta'                  => $orderMeta,
            'search_radius_km'      => 3,
            'dispatched_at'         => now(),
        ]);

        $this->createdOrderId = $order->id;
        session(['fieldservice_active_order_id' => $order->id]);

        // 5. Trigger initial workflow event
        app(FieldServiceWorkflowBridgeService::class)->triggerOrderCreated($order);

        // 6. Activate Snapp-like dispatch radar
        app(DispatchRadarService::class)->dispatchOrder($order);

        $this->step = 4;
        $this->dispatch('order-created', orderId: $order->id);
        $this->dispatch('order-step-changed', step: 4);
        $this->dispatch('start-radar-animation', lat: $this->lat, lng: $this->lng, radiusKm: 3);
    }

    public function lookupOrder()
    {
        if (!$this->isAuthenticated) {
            $this->dispatch('open-customer-auth');
            return;
        }

        $this->lookupError = '';

        if (empty($this->lookupPhone) && empty($this->lookupOrderNumber)) {
            $this->lookupError = 'لطفاً شماره همراه یا کد پیگیری سفارش را وارد کنید.';
            return;
        }

        $query = ServiceOrder::query();

        if (!empty($this->lookupOrderNumber)) {
            $query->where('order_number', trim($this->lookupOrderNumber));
        } elseif (!empty($this->lookupPhone)) {
            $query->where('customer_phone', trim($this->lookupPhone))
                  ->whereNotIn('status', [OrderStatus::COMPLETED, OrderStatus::CANCELLED]);
        }

        $order = $query->latest()->first();

        if ($order) {
            $this->createdOrderId = $order->id;
            $this->mode = 'create';
            $this->step = 4;
            if ($order->isActive()) {
                session(['fieldservice_active_order_id' => $order->id]);
            }
            $this->dispatch('order-step-changed', step: 4);
            $this->dispatch('active-order-resumed', [
                'orderId'    => $order->id,
                'lat'        => (float) $order->lat,
                'lng'        => (float) $order->lng,
                'status'     => $order->status->value,
                'technician' => $order->technician ? [
                    'lat'        => (float) $order->technician->lat,
                    'lng'        => (float) $order->technician->lng,
                    'name'       => $order->technician->full_name,
                    'mobile'     => $order->technician->mobile,
                    'avatar_url' => $order->technician->resolveAvatarUrl(),
                ] : null,
            ]);
        } else {
            $this->lookupError = 'سفارش فعالی با این مشخصات یافت نشد.';
        }
    }

    public function startNewOrder()
    {
        if ($this->createdOrderId) {
            $order = ServiceOrder::find($this->createdOrderId);
            if ($order && $order->isActive()) {
                $this->dispatch('notify', [
                    'type' => 'warning',
                    'text' => 'امکان ثبت سفارش جدید وجود ندارد. لطفاً ابتدا سفارش فعال فعلی را به اتمام رسانده یا لغو نمایید.',
                ]);
                return;
            }
        }

        session()->forget('fieldservice_active_order_id');
        $this->reset([
            'step',
            'createdOrderId',
            'selectedGroupId',
            'selectedCategoryId',
            'selectedSectionId',
            'appliance_brand_model',
            'problem_description',
            'customAnswers',
            'district',
            'address',
            'referral_code',
            'referralStatusMessage',
            'activeSubTab',
            'categorySearch',
            'addressDetailsOpen',
        ]);
        $this->selectionStage = $this->hasActiveGroupsWithCategories() ? 'group' : 'category';
        $this->priority = 'normal';
        $this->calculatePricing();
        $this->mode = 'create';
        $this->step = 1;
        $this->dispatch('location-cleared');
        $this->dispatch('origin-cleared');
        $this->dispatch('collapse-sheet');
        $this->dispatch('order-step-changed', step: 1);
    }

    public function render()
    {
        $allCategories = Category::where('is_active', true)
            ->with(['sections', 'section', 'group.section'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        // Count active subcategories (technical services) per group
        $groupCounts = [];
        $ungroupedCategories = collect();
        foreach ($allCategories as $cat) {
            if ($cat->group_id) {
                $gid = (int) $cat->group_id;
                $groupCounts[$gid] = ($groupCounts[$gid] ?? 0) + 1;
            } else {
                $ungroupedCategories->push($cat);
            }
        }

        $activeGroups = ServiceGroup::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->filter(fn ($grp) => ($groupCounts[$grp->id] ?? 0) > 0)
            ->values();

        if ($activeGroups->isEmpty() && $this->selectionStage === 'group') {
            $this->selectionStage = 'category';
        }

        // Subcategories for the currently selected group (or all if no active groups exist)
        $search = trim($this->categorySearch);
        if ($activeGroups->isEmpty()) {
            $groupCategories = $allCategories;
        } elseif ($this->selectedGroupId === 0) {
            $groupCategories = $ungroupedCategories;
        } elseif ($this->selectedGroupId !== null) {
            $groupCategories = $allCategories
                ->filter(fn ($cat) => (int) $cat->group_id === $this->selectedGroupId)
                ->values();
        } else {
            $groupCategories = collect();
        }

        if ($search !== '') {
            $groupCategories = $allCategories->filter(function ($cat) use ($search) {
                $grpName = $cat->group?->name ?? '';
                return str_contains($cat->name, $search)
                    || str_contains($cat->description ?? '', $search)
                    || str_contains($grpName, $search);
            })->values();
        }

        $selectedGroup = ($this->selectedGroupId && $this->selectedGroupId > 0)
            ? $activeGroups->firstWhere('id', $this->selectedGroupId)
            : null;

        $selectedCategory = $this->selectedCategoryId
            ? $allCategories->firstWhere('id', $this->selectedCategoryId)
            : null;

        $categoryQuestions = $selectedCategory
            ? $selectedCategory->getNormalizedCustomQuestions()
            : [];

        $categorySections = $selectedCategory
            ? $selectedCategory->resolveActiveSections()
            : collect();

        $selectedSection = $this->selectedSectionId
            ? ($categorySections->firstWhere('id', $this->selectedSectionId) ?: Section::find($this->selectedSectionId))
            : null;

        $allProvincesCities = ProvinceCity::getAll();
        $provinces = array_keys($allProvincesCities);
        if (!empty($this->province) && !in_array($this->province, $provinces, true)) {
            array_unshift($provinces, $this->province);
            $allProvincesCities[$this->province] = $allProvincesCities[$this->province] ?? [];
        }

        $cities = $allProvincesCities[$this->province] ?? [];
        if (!empty($this->city) && !in_array($this->city, $cities, true)) {
            array_unshift($cities, $this->city);
        }

        return view('fieldservice::livewire.customer.order-wizard', [
            'groups'              => $activeGroups,
            'groupCounts'         => $groupCounts,
            'hasUngrouped'        => $ungroupedCategories->isNotEmpty(),
            'ungroupedCount'      => $ungroupedCategories->count(),
            'groupCategories'     => $groupCategories,
            'categorySections'    => $categorySections,
            'selectedGroup'       => $selectedGroup,
            'selectedCategory'    => $selectedCategory,
            'categoryQuestions'   => $categoryQuestions,
            'selectedSection'     => $selectedSection,
            'hasMultipleSections' => $categorySections->count() > 1,
            'categories'          => $allCategories,
            'provinces'           => $provinces,
            'cities'              => $cities,
            'allProvincesCities'  => $allProvincesCities,
        ]);
    }
}
