<?php

namespace Modules\FieldService\App\Livewire\Admin;

use Livewire\Component;
use Livewire\WithPagination;
use Modules\FieldService\App\Enums\TechnicianStatus;
use Modules\FieldService\App\Enums\TechnicianTier;
use Modules\FieldService\App\Models\Section;
use Modules\FieldService\App\Models\ServiceGroup;
use Modules\FieldService\App\Models\Technician;
use Modules\FieldService\App\Services\TechnicianLifecycleService;
use Modules\FieldService\App\Support\TechnicianCustomFieldsHelper;

class TechniciansManager extends Component
{
    use WithPagination;

    public string $search = '';
    public string $statusFilter = 'all';
    public string $tierFilter = 'all';
    public string $sectionFilter = 'all';
    public string $groupFilter = 'all';

    // Dossier / Details Modal State
    public bool $showDossierModal = false;
    public ?int $dossierTechnicianId = null;

    // ContractForge Manual Issuance Modal State
    public bool $showContractModal = false;
    public ?int $contractTechnicianId = null;
    public string $contractTechnicianName = '';
    public ?int $selectedTemplateId = null;
    public string $contractInitialStatus = 'active';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingTierFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSectionFilter(): void
    {
        $this->groupFilter = 'all';
        $this->resetPage();
    }

    public function updatedGroupFilter(): void
    {
        $this->resetPage();
    }

    public static function getCityCoordinates(string $province, string $city): array
    {
        $coords = [
            'بابل'         => ['lat' => 36.5444, 'lng' => 52.6780],
            'ساری'         => ['lat' => 36.5659, 'lng' => 53.0586],
            'قائم‌شهر'     => ['lat' => 36.4647, 'lng' => 52.8598],
            'آمل'          => ['lat' => 36.4676, 'lng' => 52.3507],
            'بابلسر'       => ['lat' => 36.7020, 'lng' => 52.6570],
            'چالوس'        => ['lat' => 36.6550, 'lng' => 51.4204],
            'نوشهر'        => ['lat' => 36.6492, 'lng' => 51.4960],
            'تنکابن'       => ['lat' => 36.8163, 'lng' => 50.8738],
            'رامسر'        => ['lat' => 36.9174, 'lng' => 50.6477],
            'نور'          => ['lat' => 36.5714, 'lng' => 52.0142],
            'محمودآباد'    => ['lat' => 36.6319, 'lng' => 52.2629],
            'بهشهر'        => ['lat' => 36.6980, 'lng' => 53.5510],
            'نکا'          => ['lat' => 36.6508, 'lng' => 53.2990],
            'فریدونکنار'   => ['lat' => 36.6853, 'lng' => 52.5186],
            'سوادکوه'      => ['lat' => 36.0833, 'lng' => 52.9333],
            'سوادکوه شمالی'=> ['lat' => 36.2917, 'lng' => 52.8750],
            'جویبار'       => ['lat' => 36.6410, 'lng' => 52.9122],
            'گلوگاه'       => ['lat' => 36.7289, 'lng' => 53.8097],
            'میاندرود'     => ['lat' => 36.6500, 'lng' => 53.2000],
            'کلاردشت'      => ['lat' => 36.4950, 'lng' => 51.1560],
            'عباس‌آباد'     => ['lat' => 36.7170, 'lng' => 51.1070],
        ];

        if (isset($coords[$city])) {
            return $coords[$city];
        }

        return [
            'lat' => (float) config('fieldservice.map.default_lat', 36.5444),
            'lng' => (float) config('fieldservice.map.default_lng', 52.6780),
        ];
    }

    public function openDossierModal(int $id): void
    {
        $this->dossierTechnicianId = $id;
        $this->showDossierModal = true;
    }

    public function closeDossierModal(): void
    {
        $this->showDossierModal = false;
        $this->dossierTechnicianId = null;
    }

    public function toggleVerify(int $techId): void
    {
        $tech = Technician::find($techId);
        if ($tech) {
            if ($tech->status === TechnicianStatus::ACTIVE) {
                $tech->status = TechnicianStatus::SUSPENDED;
                $tech->is_online = false;
                $msg = "تکنسین {$tech->full_name} تعلیق شد.";
            } else {
                $tech->status = TechnicianStatus::ACTIVE;
                $tech->verified_at = now();
                $tech->skills()->update(['is_verified' => true]);
                $msg = "مدارک و صلاحیت تکنسین {$tech->full_name} تایید و فعال شد.";

                if (!empty($tech->mobile) && class_exists(\App\Models\RegistrationRequest::class)) {
                    \App\Models\RegistrationRequest::where('mobile', $tech->mobile)
                        ->where('status', 'pending')
                        ->update([
                            'status'      => 'approved',
                            'reviewed_by' => auth()->id(),
                            'reviewed_at' => now(),
                        ]);
                }
            }
            $tech->save();

            if ($tech->status === TechnicianStatus::ACTIVE) {
                TechnicianLifecycleService::triggerApprovalContract($tech);
            }

            $this->dispatch('notify', [
                'type' => 'success',
                'text' => $msg,
            ]);
        }
    }

    public function updateTier(int $techId, string $newTier): void
    {
        $tech = Technician::find($techId);
        if ($tech) {
            $tech->tier = TechnicianTier::from($newTier);
            $tech->save();

            if ($tech->status === TechnicianStatus::ACTIVE) {
                TechnicianLifecycleService::triggerApprovalContract($tech);
            }

            $this->dispatch('notify', [
                'type' => 'success',
                'text' => "سطح تکنسین {$tech->full_name} به {$tech->tier->label()} ارتقا یافت.",
            ]);
        }
    }

    protected function isContractForgeActive(): bool
    {
        return class_exists(\Modules\ContractForge\Services\ContractModuleHelper::class)
            && class_exists(\Modules\ContractForge\Services\ContractEngine::class)
            && \Modules\ContractForge\Services\ContractModuleHelper::isModuleActive('ContractForge');
    }

    public function openContractModal(int $techId): void
    {
        if (! $this->isContractForgeActive()) {
            return;
        }

        $tech = Technician::findOrFail($techId);
        $this->contractTechnicianId = $tech->id;
        $this->contractTechnicianName = $tech->full_name;
        $this->selectedTemplateId = \Modules\ContractForge\App\Models\ContractTemplate::where('entity_type', 'field_service_technician')
            ->where('is_active', true)
            ->orderBy('id')
            ->value('id');
        $this->contractInitialStatus = 'active';
        $this->resetErrorBag();
        $this->showContractModal = true;
    }

    public function closeContractModal(): void
    {
        $this->showContractModal = false;
        $this->contractTechnicianId = null;
        $this->contractTechnicianName = '';
        $this->selectedTemplateId = null;
    }

    public function issueContract(): void
    {
        if (! $this->isContractForgeActive() || ! $this->contractTechnicianId) {
            return;
        }

        $this->validate([
            'selectedTemplateId'    => 'required|integer|exists:contract_templates,id',
            'contractInitialStatus' => 'required|in:active,draft',
        ], [
            'selectedTemplateId.required' => 'انتخاب قالب قرارداد الزامی است.',
        ]);

        $tech = Technician::findOrFail($this->contractTechnicianId);
        $template = \Modules\ContractForge\App\Models\ContractTemplate::findOrFail($this->selectedTemplateId);

        $contract = \Modules\ContractForge\Services\ContractEngine::generate(
            $template,
            $tech,
            null,
            auth()->id(),
            $this->contractInitialStatus
        );

        $this->closeContractModal();

        $this->dispatch('notify', [
            'type' => 'success',
            'text' => "قرارداد {$contract->contract_number} برای {$tech->full_name} صادر شد.",
        ]);
    }

    public function render()
    {
        $contractForgeActive = $this->isContractForgeActive();
        $withRelations = [
            'categories.group.section',
            'categories.section',
            'orders',
            'user',
        ];
        if ($contractForgeActive) {
            $withRelations[] = 'contracts';
        }

        $query = Technician::query()->with($withRelations)->latest();

        if (!empty($this->search)) {
            $query->where(function ($q) {
                $q->where('first_name', 'like', "%{$this->search}%")
                  ->orWhere('last_name', 'like', "%{$this->search}%")
                  ->orWhere('mobile', 'like', "%{$this->search}%")
                  ->orWhere('national_code', 'like', "%{$this->search}%")
                  ->orWhere('city', 'like', "%{$this->search}%");
            });
        }

        if ($this->statusFilter !== 'all') {
            $query->where('status', $this->statusFilter);
        }

        if ($this->tierFilter !== 'all') {
            $query->where('tier', $this->tierFilter);
        }

        if ($this->sectionFilter !== 'all') {
            $secId = (int) $this->sectionFilter;
            $query->whereHas('categories', function ($q) use ($secId) {
                $q->where('section_id', $secId)
                  ->orWhereHas('group', fn ($g) => $g->where('section_id', $secId));
            });
        }

        if ($this->groupFilter !== 'all') {
            $grpId = (int) $this->groupFilter;
            $query->whereHas('categories', function ($q) use ($grpId) {
                $q->where('group_id', $grpId);
            });
        }

        $technicians = $query->paginate(24);

        $sections = Section::where('is_active', true)->orderBy('sort_order')->get();

        if ($this->sectionFilter !== 'all') {
            $secId = (int) $this->sectionFilter;
            $filterGroups = ServiceGroup::where('is_active', true)
                ->where(function ($q) use ($secId) {
                    $q->where('section_id', $secId)
                      ->orWhereHas('services', fn ($sq) => $sq->where('section_id', $secId));
                })
                ->orderBy('sort_order')
                ->get();
        } else {
            $filterGroups = ServiceGroup::where('is_active', true)->orderBy('sort_order')->get();
        }

        $technicianTemplates = $contractForgeActive
            ? \Modules\ContractForge\App\Models\ContractTemplate::where('entity_type', 'field_service_technician')
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
            : collect();

        $totalCount = Technician::count();
        $activeCount = Technician::where('status', TechnicianStatus::ACTIVE)->count();
        $onlineCount = Technician::where('is_online', true)->count();
        $vipCount = Technician::whereIn('tier', [TechnicianTier::GOLD, TechnicianTier::MASTER])->count();
        $pendingContractCount = $contractForgeActive
            ? Technician::whereHas('contracts', fn ($q) => $q->where('status', 'active'))->count()
            : 0;

        $dossierTech = null;
        $dossierExtraFields = collect();
        $dossierExtraValues = [];
        if ($this->showDossierModal && $this->dossierTechnicianId) {
            $dossierTech = Technician::with([
                'user',
                'categories.group.section',
                'categories.section',
                'orders' => fn ($q) => $q->latest()->take(6),
                'contracts' => fn ($q) => $q->latest(),
            ])->find($this->dossierTechnicianId);

            if ($dossierTech) {
                $dossierExtraFields = TechnicianCustomFieldsHelper::getFields('profile')
                    ->reject(fn ($f) => in_array($f->field_name, TechnicianForm::CORE_PROFILE_FIELDS, true))
                    ->values();
                if ($dossierExtraFields->isNotEmpty()) {
                    $dossierExtraValues = TechnicianCustomFieldsHelper::loadExistingValues(
                        $dossierTech->user,
                        $dossierTech,
                        $dossierExtraFields
                    );
                }
            }
        }

        return view('fieldservice::livewire.admin.technicians-manager', [
            'technicians'          => $technicians,
            'sections'             => $sections,
            'filterGroups'         => $filterGroups,
            'contractForgeActive'  => $contractForgeActive,
            'technicianTemplates'  => $technicianTemplates,
            'totalCount'           => $totalCount,
            'activeCount'          => $activeCount,
            'onlineCount'          => $onlineCount,
            'vipCount'             => $vipCount,
            'pendingContractCount' => $pendingContractCount,
            'dossierTech'          => $dossierTech,
            'dossierExtraFields'   => $dossierExtraFields,
            'dossierExtraValues'   => $dossierExtraValues,
            'showDossierModal'     => $this->showDossierModal,
            'showContractModal'    => $this->showContractModal,
        ]);
    }
}
