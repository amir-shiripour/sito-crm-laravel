<?php

namespace Modules\FieldService\App\Livewire\Admin;

use Illuminate\Support\Str;
use Livewire\Component;
use Modules\FieldService\App\Models\Category;
use Modules\FieldService\App\Models\Section;
use Modules\FieldService\App\Models\ServiceGroup;

class CategoryForm extends Component
{
    public ?int $categoryId = null;

    public ?int $selectedSectionId = null;
    public array $selectedSectionIds = [];
    public ?int $groupId = null;
    public string $name = '';
    public string $slug = '';
    public string $icon = '🛠️';
    public ?string $baseLaborFeeToman = '300,000';
    public int $warrantyDays = 90;
    public int $sortOrder = 0;
    public bool $isActive = true;
    public string $description = '';

    // Custom service questions builder state
    public array $customQuestions = [];

    public function mount(?int $categoryId = null): void
    {
        $this->categoryId = $categoryId;

        if ($this->categoryId) {
            $cat = Category::with(['group', 'sections'])->findOrFail($this->categoryId);
            $this->groupId = $cat->group_id;

            $pivotIds = $cat->sections->pluck('id')->map(fn ($v) => (string) $v)->values()->all();
            if (empty($pivotIds) && ($cat->section_id || $cat->group?->section_id)) {
                $pivotIds = [(string) ($cat->section_id ?: $cat->group?->section_id)];
            }
            $this->selectedSectionIds = $pivotIds;
            $this->selectedSectionId = !empty($pivotIds) ? (int) $pivotIds[0] : null;

            $this->name = $cat->name;
            $this->slug = $cat->slug;
            $this->icon = $cat->icon ?? '🛠️';
            $this->baseLaborFeeToman = number_format($cat->base_labor_fee / 10);
            $this->warrantyDays = (int) $cat->warranty_days;
            $this->sortOrder = (int) $cat->sort_order;
            $this->isActive = (bool) $cat->is_active;
            $this->description = $cat->description ?? '';
            $this->customQuestions = $this->mapQuestionsForForm($cat->getNormalizedCustomQuestions());
            return;
        }

        // Create mode defaults + optional query preselection
        $querySectionId = request()->query('section_id');
        if ($querySectionId && is_numeric($querySectionId)) {
            $this->selectedSectionId = (int) $querySectionId;
            $this->selectedSectionIds = [(string) $querySectionId];
        }

        $queryGroupId = request()->query('group_id');
        if ($queryGroupId && is_numeric($queryGroupId)) {
            $grp = ServiceGroup::find((int) $queryGroupId);
            if ($grp) {
                $this->groupId = $grp->id;
                if ($grp->section_id && empty($this->selectedSectionIds)) {
                    $this->selectedSectionId = $grp->section_id;
                    $this->selectedSectionIds = [(string) $grp->section_id];
                }
            }
        }

        $this->icon = '🛠️';
        $this->baseLaborFeeToman = '300,000';
        $this->warrantyDays = 90;
        $this->sortOrder = ((int) Category::max('sort_order')) + 1;
        $this->isActive = true;
        $this->customQuestions = [];
    }

    protected function mapQuestionsForForm(array $questions): array
    {
        return array_values(array_map(fn (array $q) => [
            'id'          => $q['id'],
            'label'       => $q['label'],
            'type'        => $q['type'],
            'required'    => (bool) $q['required'],
            'placeholder' => $q['placeholder'] ?? '',
            'options'     => array_values(array_map('strval', $q['options'] ?? [])),
        ], $questions));
    }

    public function updatedName($value): void
    {
        if (empty($this->slug) || !$this->categoryId) {
            $this->slug = $this->generateUniqueSlug((string) $value, $this->groupId, $this->categoryId);
        }
    }

    public function updatedGroupId(): void
    {
        if (!$this->categoryId && !empty(trim($this->name))) {
            $this->slug = $this->generateUniqueSlug($this->name, $this->groupId, $this->categoryId);
        }
    }

    protected function generateUniqueSlug(string $name, ?int $groupId = null, ?int $ignoreId = null): string
    {
        $base = Str::slug($name, '-', null);
        if ($base === '') {
            $base = 'service';
        }

        $exists = fn (string $candidate): bool => Category::query()
            ->where('slug', $candidate)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if (!$exists($base)) {
            return $base;
        }

        if ($groupId) {
            $groupSlug = ServiceGroup::whereKey($groupId)->value('slug');
            if ($groupSlug) {
                $withGroup = Str::limit("{$groupSlug}-{$base}", 100, '');
                if (!$exists($withGroup)) {
                    return $withGroup;
                }
            }
        }

        $counter = 2;
        do {
            $suffix = "-{$counter}";
            $candidate = Str::limit($base, 100 - strlen($suffix), '') . $suffix;
            $counter++;
        } while ($exists($candidate));

        return $candidate;
    }

    public function addQuestion(): void
    {
        $this->customQuestions[] = [
            'id'          => 'q_' . Str::lower(Str::random(8)),
            'label'       => '',
            'type'        => 'text',
            'required'    => false,
            'placeholder' => '',
            'options'     => [],
        ];
    }

    public function removeQuestion(int $index): void
    {
        if (!isset($this->customQuestions[$index])) {
            return;
        }

        unset($this->customQuestions[$index]);
        $this->customQuestions = array_values($this->customQuestions);
        $this->resetErrorBag();
    }

    public function moveQuestionUp(int $index): void
    {
        if ($index <= 0 || !isset($this->customQuestions[$index])) {
            return;
        }

        $temp = $this->customQuestions[$index - 1];
        $this->customQuestions[$index - 1] = $this->customQuestions[$index];
        $this->customQuestions[$index] = $temp;
        $this->customQuestions = array_values($this->customQuestions);
    }

    public function moveQuestionDown(int $index): void
    {
        if ($index >= count($this->customQuestions) - 1 || !isset($this->customQuestions[$index])) {
            return;
        }

        $temp = $this->customQuestions[$index + 1];
        $this->customQuestions[$index + 1] = $this->customQuestions[$index];
        $this->customQuestions[$index] = $temp;
        $this->customQuestions = array_values($this->customQuestions);
    }

    protected function validateAndNormalizeQuestions(): ?array
    {
        $allowedTypes = array_keys(Category::QUESTION_TYPES);
        $normalized = [];
        $hasError = false;
        $usedIds = [];

        foreach (array_values($this->customQuestions) as $idx => $q) {
            $label = trim((string) ($q['label'] ?? ''));
            $type = (string) ($q['type'] ?? 'text');
            $placeholder = trim((string) ($q['placeholder'] ?? ''));
            $required = (bool) ($q['required'] ?? false);

            if ($label === '') {
                $this->addError("customQuestions.{$idx}.label", 'وارد کردن عنوان سوال الزامی است.');
                $hasError = true;
            }

            if (!in_array($type, $allowedTypes, true)) {
                $this->addError("customQuestions.{$idx}.type", 'نوع فیلد انتخاب‌شده معتبر نیست.');
                $hasError = true;
            }

            $options = [];
            if (Category::questionTypeHasOptions($type)) {
                $rawOptions = $q['options'] ?? null;
                if (is_array($rawOptions)) {
                    $lines = $rawOptions;
                } else {
                    $lines = preg_split('/\r\n|\r|\n/', (string) ($q['options_text'] ?? '')) ?: [];
                }
                foreach ($lines as $line) {
                    $clean = trim((string) $line);
                    if ($clean !== '' && !in_array($clean, $options, true)) {
                        $options[] = $clean;
                    }
                }
                if (empty($options)) {
                    $this->addError("customQuestions.{$idx}.options", 'برای این نوع فیلد حداقل یک گزینه اضافه کنید.');
                    $hasError = true;
                }
            }

            $id = trim((string) ($q['id'] ?? ''));
            if ($id === '' || in_array($id, $usedIds, true)) {
                $id = 'q_' . Str::lower(Str::random(8));
            }
            $usedIds[] = $id;

            $normalized[] = [
                'id'          => $id,
                'label'       => $label,
                'type'        => $type,
                'required'    => $required,
                'placeholder' => in_array($type, ['text', 'number', 'textarea'], true) ? $placeholder : '',
                'options'     => $options,
            ];
        }

        return $hasError ? null : $normalized;
    }

    public function save()
    {
        $normalizedSectionIds = array_values(array_unique(array_filter(array_map('intval', $this->selectedSectionIds))));
        $this->selectedSectionIds = array_map('strval', $normalizedSectionIds);
        $this->selectedSectionId = $normalizedSectionIds[0] ?? null;
        $this->groupId = $this->groupId ?: null;

        if (empty(trim($this->slug)) && !empty(trim($this->name))) {
            $this->slug = $this->generateUniqueSlug($this->name, $this->groupId, $this->categoryId);
        } else {
            $this->slug = Str::slug($this->slug, '-', null);
        }

        $uniqueRule = 'unique:field_service_categories,slug';
        if ($this->categoryId) {
            $uniqueRule .= ',' . $this->categoryId;
        }

        $this->validate([
            'selectedSectionId'    => 'nullable|integer|exists:field_service_sections,id',
            'selectedSectionIds'   => 'array',
            'selectedSectionIds.*' => 'integer|exists:field_service_sections,id',
            'groupId'              => 'nullable|integer|exists:field_service_service_groups,id',
            'name'                 => 'required|string|max:100',
            'slug'                 => 'required|string|max:100|' . $uniqueRule,
            'icon'                 => 'nullable|string|max:20',
            'warrantyDays'         => 'required|integer|min:0|max:3650',
            'sortOrder'            => 'required|integer|min:0',
            'description'          => 'nullable|string|max:1000',
        ], [
            'selectedSectionId.exists'    => 'بخش انتخاب‌شده معتبر نیست.',
            'selectedSectionIds.*.exists' => 'یکی از بخش‌های انتخاب‌شده معتبر نیست.',
            'groupId.exists'              => 'دسته انتخاب‌شده معتبر نیست.',
            'name.required'               => 'وارد کردن عنوان خدمت الزامی است.',
            'slug.required'               => 'وارد کردن نامک الزامی است.',
            'slug.unique'                 => 'این نامک قبلاً ثبت شده است. لطفاً یک نامک یکتا وارد کنید.',
            'warrantyDays.min'            => 'مدت گارانتی نمی‌تواند منفی باشد.',
            'sortOrder.required'          => 'اولویت مرتب‌سازی الزامی است.',
        ]);

        $normalizedQuestions = $this->validateAndNormalizeQuestions();
        if ($normalizedQuestions === null) {
            $this->dispatch('scroll-to-questions');
            return null;
        }

        $resolvedSectionId = $normalizedSectionIds[0] ?? null;

        $normalizedToman = strtr((string) $this->baseLaborFeeToman, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        $cleanToman = (float) preg_replace('/[^0-9]/', '', $normalizedToman);
        $baseLaborFeeRials = $cleanToman * 10;

        $data = [
            'section_id'       => $resolvedSectionId ?: null,
            'group_id'         => $this->groupId ?: null,
            'name'             => $this->name,
            'slug'             => Str::slug($this->slug, '-', null),
            'icon'             => $this->icon ?: '🛠️',
            'base_labor_fee'   => $baseLaborFeeRials,
            'warranty_days'    => $this->warrantyDays,
            'sort_order'       => $this->sortOrder,
            'is_active'        => $this->isActive,
            'description'      => $this->description,
            'custom_questions' => !empty($normalizedQuestions) ? $normalizedQuestions : null,
        ];

        if ($this->categoryId) {
            $cat = Category::findOrFail($this->categoryId);
            $cat->update($data);
            $cat->sections()->sync($normalizedSectionIds);
            session()->flash('message', "خدمت «{$cat->name}» با موفقیت ویرایش شد.");
        } else {
            $newCat = Category::create($data);
            $newCat->sections()->sync($normalizedSectionIds);
            session()->flash('message', "خدمت جدید «{$newCat->name}» با موفقیت افزوده شد.");
        }

        return redirect()->route('user.fieldservice.categories.index', ['tab' => 'services']);
    }

    public function render()
    {
        return view('fieldservice::livewire.admin.category-form', [
            'sections'      => Section::orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get(),
            'modalGroups'   => ServiceGroup::with('section')->orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get(),
            'questionTypes' => Category::QUESTION_TYPES,
        ]);
    }
}
