<?php

namespace Modules\FieldService\App\Livewire\Admin;

use Livewire\Component;
use Livewire\WithPagination;
use Modules\FieldService\App\Models\Category;
use Modules\FieldService\App\Models\Section;
use Modules\FieldService\App\Models\ServiceGroup;

class CategoriesManager extends Component
{
    use WithPagination;

    public string $search = '';
    public string $statusFilter = 'all';
    public string $sectionFilter = 'all';
    public string $groupFilter = 'all';

    // Bulk group assignment
    public array $selectedIds = [];
    public ?string $bulkGroupId = '';

    // Quick View Modal State
    public ?int $viewingCategoryId = null;

    // Delete Confirmation Modal State
    public bool $showDeleteModal = false;
    public ?int $deletingCategoryId = null;
    public ?string $deletingCategoryName = null;
    public int $deletingCategoryTechniciansCount = 0;
    public int $deletingCategoryOrdersCount = 0;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingSectionFilter(): void
    {
        $this->resetPage();
    }

    public function updatingGroupFilter(): void
    {
        $this->resetPage();
    }

    public function openQuickView(int $id): void
    {
        $this->viewingCategoryId = $id;
    }

    public function closeQuickView(): void
    {
        $this->viewingCategoryId = null;
    }

    public function assignSelectedToGroup(): void
    {
        $ids = array_values(array_filter(array_map('intval', $this->selectedIds)));
        if (empty($ids)) {
            return;
        }

        if ($this->bulkGroupId === '' || $this->bulkGroupId === null) {
            Category::whereIn('id', $ids)->update(['group_id' => null]);
            session()->flash('message', count($ids) . ' خدمت به حالت «بدون دسته» منتقل شدند.');
        } else {
            $group = ServiceGroup::findOrFail((int) $this->bulkGroupId);
            Category::whereIn('id', $ids)->update([
                'group_id' => $group->id,
            ]);
            session()->flash('message', count($ids) . " خدمت به دسته «{$group->name}» منتقل شدند.");
        }

        $this->selectedIds = [];
        $this->bulkGroupId = '';
    }

    public function toggleStatus(int $id): void
    {
        $cat = Category::findOrFail($id);
        $cat->is_active = !$cat->is_active;
        $cat->save();

        $statusText = $cat->is_active ? 'فعال' : 'غیرفعال';
        session()->flash('message', "وضعیت خدمت «{$cat->name}» به {$statusText} تغییر یافت.");
    }

    public function confirmDelete(int $id): void
    {
        $cat = Category::withCount(['technicians', 'orders'])->findOrFail($id);
        $this->viewingCategoryId = null;
        $this->deletingCategoryId = $cat->id;
        $this->deletingCategoryName = $cat->name;
        $this->deletingCategoryTechniciansCount = $cat->technicians_count;
        $this->deletingCategoryOrdersCount = $cat->orders_count;
        $this->showDeleteModal = true;
    }

    public function cancelDelete(): void
    {
        $this->showDeleteModal = false;
        $this->deletingCategoryId = null;
        $this->deletingCategoryName = null;
    }

    public function deleteCategory(): void
    {
        if (!$this->deletingCategoryId) {
            return;
        }

        $cat = Category::findOrFail($this->deletingCategoryId);

        if ($cat->orders()->exists()) {
            session()->flash('error', "امکان حذف خدمت «{$cat->name}» وجود ندارد زیرا {$cat->orders()->count()} سفارش با این خدمت ثبت شده است. می‌توانید آن را غیرفعال فرمایید.");
            $this->showDeleteModal = false;
            return;
        }

        $catName = $cat->name;
        $cat->technicians()->detach();
        $cat->delete();

        session()->flash('message', "خدمت «{$catName}» با موفقیت حذف گردید.");
        $this->showDeleteModal = false;
    }

    public function render()
    {
        $query = Category::with(['section', 'sections', 'group.section'])->withCount(['technicians', 'orders']);

        if (!empty(trim($this->search))) {
            $search = trim($this->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('slug', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($this->statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($this->statusFilter === 'inactive') {
            $query->where('is_active', false);
        }

        if ($this->sectionFilter !== 'all') {
            $sectionId = (int) $this->sectionFilter;
            $query->where(function ($q) use ($sectionId) {
                $q->where('section_id', $sectionId)
                  ->orWhereHas('sections', fn ($sq) => $sq->where('field_service_sections.id', $sectionId))
                  ->orWhereHas('group', fn ($gq) => $gq->where('section_id', $sectionId));
            });
        }

        if ($this->groupFilter === 'none') {
            $query->whereNull('group_id');
        } elseif ($this->groupFilter !== 'all') {
            $query->where('group_id', (int) $this->groupFilter);
        }

        $categories = $query->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->paginate(15);

        $sections = Section::orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get();
        $allGroups = ServiceGroup::with('section')->orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get();

        $viewingCategory = $this->viewingCategoryId
            ? Category::with(['section', 'sections', 'group.section'])->withCount(['technicians', 'orders'])->find($this->viewingCategoryId)
            : null;

        $createParams = [];
        if ($this->sectionFilter !== 'all') {
            $createParams['section_id'] = (int) $this->sectionFilter;
        }
        if ($this->groupFilter !== 'all' && $this->groupFilter !== 'none') {
            $createParams['group_id'] = (int) $this->groupFilter;
        }

        return view('fieldservice::livewire.admin.categories-manager', [
            'categories'      => $categories,
            'sections'        => $sections,
            'allGroups'       => $allGroups,
            'filterGroups'    => $allGroups,
            'viewingCategory' => $viewingCategory,
            'questionTypes'   => Category::QUESTION_TYPES,
            'createUrl'       => route('user.fieldservice.categories.create', $createParams),
            'totalCount'      => Category::count(),
            'activeCount'     => Category::where('is_active', true)->count(),
        ]);
    }
}
