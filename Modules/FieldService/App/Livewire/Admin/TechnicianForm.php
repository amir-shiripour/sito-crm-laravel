<?php

namespace Modules\FieldService\App\Livewire\Admin;

use App\Helpers\ProvinceCity;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithFileUploads;
use Modules\FieldService\App\Enums\TechnicianStatus;
use Modules\FieldService\App\Enums\TechnicianTier;
use Modules\FieldService\App\Models\Category;
use Modules\FieldService\App\Models\FieldServiceSetting;
use Modules\FieldService\App\Models\Section;
use Modules\FieldService\App\Models\ServiceGroup;
use Modules\FieldService\App\Models\Technician;
use Modules\FieldService\App\Models\TechnicianSkill;
use Modules\FieldService\App\Services\TechnicianLifecycleService;
use Modules\FieldService\App\Support\TechnicianCustomFieldsHelper;

class TechnicianForm extends Component
{
    use WithFileUploads;

    public const CORE_PROFILE_FIELDS = [
        'national_code',
        'shaba_number',
        'province',
        'city',
        'address',
        'national_card_image',
    ];

    public ?int $technicianId = null;

    public string $firstName = '';
    public string $lastName = '';
    public string $mobile = '';
    public string $nationalCode = '';
    public string $shabaNumber = '';
    public string $province = 'مازندران';
    public string $city = 'بابل';
    public string $address = '';
    public int $operationalRadiusKm = 25;
    public string $tier = 'silver';
    public string $status = 'active';
    public array $selectedCategories = [];
    public array $selectedStandaloneGroups = [];
    public ?int $activeSectionId = null;
    public $nationalCardFile = null;
    public ?string $existingNationalCardPath = null;

    // Dynamic custom fields (harmonized with TechnicianVerificationForm / CustomUserField)
    public array $customFields = [];
    public array $customFiles = [];
    public array $existingFiles = [];

    // Create-mode ContractForge Options
    public bool $autoIssueContract = true;
    public ?int $createTemplateId = null;
    public string $createContractStatus = 'active';

    public function mount(?int $technicianId = null): void
    {
        $this->technicianId = $technicianId;
        $this->activeSectionId = Section::where('is_active', true)->orderBy('sort_order')->value('id');

        $extraFields = $this->getExtraProfileFields();

        if ($this->technicianId) {
            $tech = Technician::with(['categories.group.section', 'categories.section', 'user'])->findOrFail($this->technicianId);
            $this->firstName = (string) ($tech->first_name ?? '');
            $this->lastName = (string) ($tech->last_name ?? '');
            $this->mobile = (string) ($tech->mobile ?? '');
            $this->nationalCode = (string) ($tech->national_code ?? '');
            $this->shabaNumber = (string) ($tech->shaba_number ?? '');
            $this->province = (string) ($tech->province ?: 'مازندران');
            $this->city = (string) ($tech->city ?: 'بابل');
            $this->address = (string) ($tech->address ?? '');
            $this->operationalRadiusKm = (int) ($tech->operational_radius_km ?? 25);
            $this->tier = $tech->tier?->value ?? 'silver';
            $this->status = $tech->status?->value ?? 'active';
            $this->selectedCategories = $tech->categories->pluck('id')->map(fn ($v) => (int) $v)->toArray();

            $meta = is_array($tech->meta) ? $tech->meta : [];
            $this->existingNationalCardPath = $meta['national_card_image'] ?? $meta['custom_fields']['national_card_image'] ?? null;

            $loaded = TechnicianCustomFieldsHelper::loadExistingValues($tech->user, $tech, $extraFields);
            foreach ($extraFields as $field) {
                $name = $field->field_name;
                $type = strtolower($field->field_type ?? 'text');
                if ($type === 'file') {
                    $this->existingFiles[$name] = !empty($loaded[$name]) ? (string) $loaded[$name] : null;
                } else {
                    $this->customFields[$name] = $loaded[$name] ?? '';
                }
            }

            $this->autoIssueContract = false;
        } else {
            $this->operationalRadiusKm = (int) FieldServiceSetting::get('default_technician_radius_km', 25);

            foreach ($extraFields as $field) {
                $name = $field->field_name;
                $type = strtolower($field->field_type ?? 'text');
                if ($type !== 'file') {
                    $opts = TechnicianCustomFieldsHelper::extractOptions($field);
                    $this->customFields[$name] = ($type === 'checkbox' && !empty($opts)) ? [] : '';
                }
            }

            if ($this->isContractForgeActive()) {
                $this->autoIssueContract = true;
                $this->createTemplateId = \Modules\ContractForge\App\Models\ContractTemplate::where('entity_type', 'field_service_technician')
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->value('id');
                $this->createContractStatus = 'active';
            } else {
                $this->autoIssueContract = false;
                $this->createTemplateId = null;
            }
        }
    }

    protected function getExtraProfileFields(): Collection
    {
        return TechnicianCustomFieldsHelper::getFields('profile')
            ->reject(fn ($field) => in_array($field->field_name, self::CORE_PROFILE_FIELDS, true))
            ->values();
    }

    protected function isContractForgeActive(): bool
    {
        return class_exists(\Modules\ContractForge\Services\ContractModuleHelper::class)
            && class_exists(\Modules\ContractForge\Services\ContractEngine::class)
            && \Modules\ContractForge\Services\ContractModuleHelper::isModuleActive('ContractForge');
    }

    public function updatedProvince($value): void
    {
        $cities = ProvinceCity::getCities($value);
        if ($value === 'مازندران' && in_array('بابل', $cities, true)) {
            $this->city = 'بابل';
        } else {
            $this->city = $cities[0] ?? '';
        }
    }

    public function setActiveSection(int $sectionId): void
    {
        $this->activeSectionId = $sectionId;
    }

    public function toggleGroup(int $groupId): void
    {
        $serviceIds = Category::where('group_id', $groupId)->where('is_active', true)->pluck('id')->toArray();
        $intSelected = array_map('intval', $this->selectedCategories);
        $allSelected = !empty($serviceIds) && empty(array_diff($serviceIds, $intSelected));

        if ($allSelected) {
            $this->selectedCategories = array_values(array_diff($intSelected, $serviceIds));
        } else {
            $this->selectedCategories = array_values(array_unique(array_merge($intSelected, $serviceIds)));
        }
    }

    public function toggleSection(int $sectionId): void
    {
        $serviceIds = Category::where('section_id', $sectionId)->where('is_active', true)->pluck('id')->toArray();
        $intSelected = array_map('intval', $this->selectedCategories);
        $allSelected = !empty($serviceIds) && empty(array_diff($serviceIds, $intSelected));

        if ($allSelected) {
            $this->selectedCategories = array_values(array_diff($intSelected, $serviceIds));
        } else {
            $this->selectedCategories = array_values(array_unique(array_merge($intSelected, $serviceIds)));
        }
    }

    public function save()
    {
        $rules = [
            'firstName'           => 'required|string|max:100',
            'lastName'            => 'required|string|max:100',
            'mobile'              => 'required|string|regex:/^09[0-9]{9}$/',
            'nationalCode'        => 'nullable|string|size:10',
            'shabaNumber'         => 'nullable|string|max:34',
            'province'            => 'required|string',
            'city'                => 'required|string',
            'operationalRadiusKm' => 'required|integer|min:1|max:200',
            'tier'                => 'required|in:silver,gold,master',
            'status'              => 'required|in:active,pending_approval,suspended,inactive',
            'selectedCategories'  => 'nullable|array',
            'nationalCardFile'    => 'nullable|file|mimes:jpeg,png,jpg,webp,pdf|max:5120',
        ];

        $messages = [
            'firstName.required'           => 'وارد کردن نام متخصص الزامی است.',
            'lastName.required'            => 'وارد کردن نام خانوادگی الزامی است.',
            'mobile.required'              => 'شماره موبایل الزامی است.',
            'mobile.regex'                 => 'شماره موبایل باید با ۰۹ شروع شده و ۱۱ رقم باشد (مثال: 09112110000).',
            'nationalCode.size'            => 'کد ملی باید دقیقاً ۱۰ رقم باشد.',
            'province.required'            => 'انتخاب استان الزامی است.',
            'city.required'                => 'انتخاب شهر الزامی است.',
            'operationalRadiusKm.required' => 'شعاع فعالیت را مشخص نمایید.',
            'nationalCardFile.mimes'       => 'فرمت فایل مدرک شناسایی باید JPG، PNG، WEBP یا PDF باشد.',
            'nationalCardFile.max'         => 'حجم فایل مدرک حداکثر ۵ مگابایت است.',
        ];

        $extraFields = $this->getExtraProfileFields();
        if ($extraFields->isNotEmpty()) {
            $dynamic = TechnicianCustomFieldsHelper::buildValidation($extraFields, $this->existingFiles, false);
            $rules = array_merge($rules, $dynamic['rules']);
            $messages = array_merge($messages, $dynamic['messages']);
        }

        $this->validate($rules, $messages);

        $cleanShaba = $this->shabaNumber ? trim($this->shabaNumber) : '';
        if (!empty($cleanShaba)) {
            $numeric = preg_replace('/[^0-9]/', '', $cleanShaba);
            $cleanShaba = $numeric !== '' ? ('IR' . $numeric) : '';
        }

        $selectedIds = $this->resolveSelectedCategoryIds();

        if ($this->technicianId) {
            $tech = Technician::with('user')->findOrFail($this->technicianId);
            $prevStatus = $tech->status->value;

            $tech->first_name = $this->firstName;
            $tech->last_name = $this->lastName;
            $tech->mobile = $this->mobile;
            $tech->national_code = $this->nationalCode;
            $tech->shaba_number = $cleanShaba;
            $tech->province = $this->province;
            $tech->city = $this->city;
            $tech->address = $this->address;
            $tech->operational_radius_km = $this->operationalRadiusKm;
            $tech->tier = TechnicianTier::from($this->tier);
            $tech->status = TechnicianStatus::from($this->status);

            if ($tech->status === TechnicianStatus::ACTIVE) {
                if (!$tech->verified_at) {
                    $tech->verified_at = now();
                }
                $meta = is_array($tech->meta) ? $tech->meta : [];
                $meta['verification_submitted'] = true;
                $tech->meta = $meta;
            }

            if (empty($tech->lat) || empty($tech->lng)) {
                $coords = TechniciansManager::getCityCoordinates($this->province, $this->city);
                $tech->lat = $coords['lat'];
                $tech->lng = $coords['lng'];
            }

            $tech->save();

            if ($tech->user) {
                $tech->user->update([
                    'name'   => $tech->full_name,
                    'mobile' => $tech->mobile,
                ]);
            }

            $this->syncAllCustomFields($tech, $cleanShaba);
            $this->syncTechnicianSkills($tech, $selectedIds);

            if ($tech->status === TechnicianStatus::ACTIVE && $prevStatus !== 'active') {
                TechnicianLifecycleService::triggerApprovalContract($tech, $prevStatus);
            }

            session()->flash('success', "اطلاعات تکنسین {$tech->full_name} با موفقیت به‌روزرسانی شد.");
            return $this->redirectRoute('user.fieldservice.technicians.index');
        }

        // Create mode
        $coords = TechniciansManager::getCityCoordinates($this->province, $this->city);

        $meta = [];
        if ($this->status === TechnicianStatus::ACTIVE->value) {
            $meta['verification_submitted'] = true;
        }

        $tech = TechnicianLifecycleService::createDirectTechnician([
            'first_name'            => $this->firstName,
            'last_name'             => $this->lastName,
            'mobile'                => $this->mobile,
            'national_code'         => $this->nationalCode,
            'shaba_number'          => $cleanShaba,
            'province'              => $this->province,
            'city'                  => $this->city,
            'address'               => $this->address,
            'lat'                   => $coords['lat'],
            'lng'                   => $coords['lng'],
            'operational_radius_km' => $this->operationalRadiusKm,
            'tier'                  => $this->tier,
            'status'                => $this->status,
            'categories'            => $selectedIds,
            'meta'                  => $meta,
        ]);

        $tech->load('user');
        $this->syncAllCustomFields($tech, $cleanShaba);

        $contractIssued = false;
        if ($this->autoIssueContract && $this->isContractForgeActive() && $this->createTemplateId) {
            try {
                $template = \Modules\ContractForge\App\Models\ContractTemplate::find($this->createTemplateId);
                if ($template) {
                    \Modules\ContractForge\Services\ContractEngine::generate(
                        $template,
                        $tech,
                        null,
                        auth()->id(),
                        $this->createContractStatus
                    );
                    $contractIssued = true;
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('ContractForge auto issue on create technician: ' . $e->getMessage());
            }
        } elseif ($tech->status === TechnicianStatus::ACTIVE) {
            TechnicianLifecycleService::triggerApprovalContract($tech);
        }

        $platform = FieldServiceSetting::getPlatformName();
        $msg = "تکنسین {$tech->full_name} با موفقیت در ناوگان {$platform} ثبت گردید.";
        if ($contractIssued) {
            $msg .= ' قرارداد همکاری نیز صادر و آماده امضا شد.';
        }

        session()->flash('success', $msg);
        return $this->redirectRoute('user.fieldservice.technicians.index');
    }

    protected function resolveSelectedCategoryIds(): array
    {
        $selectedIds = array_values(array_unique(array_filter(array_map('intval', $this->selectedCategories))));
        foreach (array_unique(array_filter(array_map('intval', $this->selectedStandaloneGroups))) as $grpId) {
            $grp = ServiceGroup::find($grpId);
            if ($grp && $grp->is_active) {
                $autoCat = Category::firstOrCreate(
                    ['group_id' => $grp->id, 'name' => $grp->name],
                    [
                        'section_id' => $grp->section_id,
                        'slug'       => Str::slug($grp->name, '-', null) ?: ('group-' . $grp->id . '-' . uniqid()),
                        'is_active'  => true,
                        'sort_order' => $grp->sort_order ?? 0,
                    ]
                );
                $selectedIds[] = (int) $autoCat->id;
            }
        }

        return array_values(array_unique($selectedIds));
    }

    protected function syncTechnicianSkills(Technician $tech, array $selectedIds): void
    {
        $tech->skills()->whereNotIn('category_id', $selectedIds)->delete();
        foreach ($selectedIds as $catId) {
            if (Category::where('id', $catId)->exists()) {
                TechnicianSkill::firstOrCreate([
                    'technician_id' => $tech->id,
                    'category_id'   => $catId,
                ], [
                    'is_verified'      => ($tech->status === TechnicianStatus::ACTIVE),
                    'experience_years' => 1,
                ]);
            }
        }
    }

    protected function syncAllCustomFields(Technician $tech, string $cleanShaba): void
    {
        if (!$tech->user) {
            return;
        }

        $allProfileFields = TechnicianCustomFieldsHelper::getFields('profile');
        if ($allProfileFields->isEmpty()) {
            return;
        }

        $allCustomValues = array_merge($this->customFields, [
            'national_code' => $this->nationalCode,
            'shaba_number'  => $cleanShaba,
            'province'      => $this->province,
            'city'          => $this->city,
            'address'       => $this->address,
        ]);

        $allCustomFiles = $this->customFiles;
        if ($this->nationalCardFile) {
            $allCustomFiles['national_card_image'] = $this->nationalCardFile;
        }

        TechnicianCustomFieldsHelper::syncValues(
            $tech->user,
            $tech,
            $allProfileFields,
            $allCustomValues,
            $allCustomFiles
        );

        if ($this->nationalCardFile || $tech->status === TechnicianStatus::ACTIVE) {
            $meta = is_array($tech->meta) ? $tech->meta : [];
            $meta['verification_submitted'] = true;
            $tech->meta = $meta;
            $tech->save();
        }
    }

    public function render()
    {
        $contractForgeActive = $this->isContractForgeActive();
        $provincesData = ProvinceCity::getAll();
        $extraProfileFields = $this->getExtraProfileFields();

        $sections = Section::with([
            'groups' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')->with([
                'services' => fn ($sq) => $sq->where('is_active', true)->orderBy('sort_order')
            ]),
            'services' => fn ($q) => $q->where('is_active', true)->whereNull('group_id')->orderBy('sort_order')
        ])->where('is_active', true)->orderBy('sort_order')->get();

        $technicianTemplates = $contractForgeActive
            ? \Modules\ContractForge\App\Models\ContractTemplate::where('entity_type', 'field_service_technician')
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
            : collect();

        $defaultRadius = (int) FieldServiceSetting::get('default_technician_radius_km', 25);

        return view('fieldservice::livewire.admin.technician-form', [
            'provincesData'       => $provincesData,
            'sections'            => $sections,
            'extraProfileFields'  => $extraProfileFields,
            'contractForgeActive' => $contractForgeActive,
            'technicianTemplates' => $technicianTemplates,
            'defaultRadius'       => $defaultRadius,
        ]);
    }
}
