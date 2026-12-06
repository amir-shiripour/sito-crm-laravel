@php
    $allCategories = \Modules\Properties\Entities\PropertyCategory::orderBy('name')->get();
    $selectedIds = collect($selectedCategoryIds ?? [])->map(fn($id) => (int)$id)->filter()->unique()->values()->all();
@endphp

<div x-data="{
        selected: @js($selectedIds),
        search: '',
        toggle(id) {
            id = Number(id);
            const idx = this.selected.indexOf(id);
            if (idx > -1) {
                this.selected.splice(idx, 1);
            } else {
                this.selected.push(id);
            }
        },
        isSelected(id) {
            return this.selected.includes(Number(id));
        }
     }"
     class="space-y-2.5 font-sans">
    <div class="flex items-center justify-between gap-2">
        <span class="text-[11px] text-slate-600 dark:text-slate-300">
            می‌توانید یک یا چند دسته‌بندی را همزمان انتخاب کنید
            (<span x-text="selected.length"></span> مورد انتخاب شده)
        </span>
        @if($allCategories->count() > 8)
            <input type="text"
                   x-model="search"
                   placeholder="جستجوی دسته‌بندی..."
                   class="w-44 rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 px-2.5 py-1 text-xs text-gray-800 dark:text-gray-200 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 font-sans">
        @endif
    </div>

    @if($allCategories->isEmpty())
        <div class="p-3 rounded-xl border border-dashed border-gray-200 dark:border-gray-700 text-xs text-slate-600 dark:text-slate-300">
            هنوز دسته‌بندی‌ای ثبت نشده است.
        </div>
    @else
        <div class="flex flex-wrap gap-2 p-3 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/50">
            @foreach($allCategories as $category)
                <label x-show="!search || '{{ mb_strtolower($category->name) }}'.includes(search.toLowerCase())"
                       @click.prevent="toggle({{ $category->id }})"
                       :class="isSelected({{ $category->id }})
                           ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs dark:bg-indigo-500/20 dark:text-indigo-300 dark:border-indigo-500/50'
                           : 'bg-white dark:bg-gray-800 text-slate-600 dark:text-slate-300 border-gray-200 dark:border-gray-700 hover:border-indigo-400 dark:hover:border-indigo-500/50'"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border text-xs font-bold cursor-pointer transition-all select-none">
                    <input type="checkbox"
                           name="category_ids[]"
                           value="{{ $category->id }}"
                           :checked="isSelected({{ $category->id }})"
                           class="sr-only">
                    <span class="w-2 h-2 rounded-full shrink-0" style="background-color: {{ $category->color ?: '#6366f1' }}"></span>
                    <span>{{ $category->name }}</span>
                    <svg x-show="isSelected({{ $category->id }})" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                </label>
            @endforeach
        </div>
    @endif
</div>
