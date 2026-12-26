<div class="space-y-4 font-sans max-w-5xl mx-auto"
     x-data
     @scroll-to-questions.window="document.getElementById('questions')?.scrollIntoView({ behavior: 'smooth', block: 'start' })">

    {{-- Page Header --}}
    <div class="bg-white dark:bg-slate-800 p-4 sm:p-5 rounded-2xl border border-slate-200 dark:border-slate-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-100 dark:border-indigo-500/30 text-indigo-600 dark:text-indigo-300 flex items-center justify-center text-xl shrink-0">
                {{ $icon ?: '🛠️' }}
            </div>
            <div>
                <h1 class="text-base sm:text-lg font-black text-slate-900 dark:text-white">
                    {{ $categoryId ? "ویرایش خدمت فنی" : 'تعریف خدمت فنی جدید' }}
                </h1>
                <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">
                    مدیریت اطلاعات پایه، دسته‌بندی، تعرفه، گارانتی و سوالات اختصاصی مشتری
                </p>
            </div>
        </div>

        <a href="{{ route('user.fieldservice.categories.index', ['tab' => 'services']) }}"
           class="h-10 px-4 rounded-xl bg-slate-100 dark:bg-slate-700/70 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition inline-flex items-center justify-center gap-1.5 shrink-0">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
            <span>بازگشت به لیست خدمات</span>
        </a>
    </div>

    {{-- Form Body --}}
    <form wire:submit.prevent="save" class="space-y-4">

        {{-- Section 1: Identity, Group & Multi-Sections --}}
        <div class="bg-white dark:bg-slate-800 p-5 sm:p-6 rounded-2xl border border-slate-200 dark:border-slate-700 space-y-5">
            <div class="text-xs font-bold text-indigo-600 dark:text-indigo-300 border-b border-slate-100 dark:border-slate-700/60 pb-2.5">
                ۱. اطلاعات پایه، دسته و بخش‌های مرتبط
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-12 gap-4">
                <div class="sm:col-span-5">
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                        عنوان خدمت <span class="text-rose-500">*</span>
                    </label>
                    <input type="text" wire:model.live.debounce.300ms="name" placeholder="مثال: کولر گازی و اسپلیت"
                           class="w-full h-11 px-3.5 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs font-sans text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    @error('name') <span class="text-[11px] text-rose-600 dark:text-rose-400 mt-1 block">{{ $message }}</span> @enderror
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                        آیکون / اموجی
                    </label>
                    <input type="text" wire:model="icon" placeholder="❄️" maxlength="10"
                           class="w-full h-11 px-3.5 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-center text-base text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div class="sm:col-span-5">
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                        شناسه انگلیسی (Slug) <span class="text-rose-500">*</span>
                    </label>
                    <input type="text" wire:model="slug" placeholder="air-conditioner-split" dir="ltr"
                           class="w-full h-11 px-3.5 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs font-sans text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 text-left">
                    @error('slug') <span class="text-[11px] text-rose-600 dark:text-rose-400 mt-1 block">{{ $message }}</span> @enderror
                </div>
            </div>

            <div class="space-y-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                        دسته مرتبط (مرحله اول مشتری)
                    </label>
                    <select wire:model.live="groupId"
                            class="w-full h-11 px-3.5 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs font-sans text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                        <option value="">بدون دسته (نمایش در سایر خدمات)</option>
                        @foreach($modalGroups as $grp)
                            <option value="{{ $grp->id }}">{{ $grp->icon }} {{ $grp->name }}</option>
                        @endforeach
                    </select>
                    @error('groupId') <span class="text-[11px] text-rose-600 dark:text-rose-400 mt-1 block">{{ $message }}</span> @enderror
                </div>

                <div>
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1 mb-2">
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200">
                            بخش‌ها / تایپ‌های مرتبط (چندانتخابی)
                        </label>
                        <span class="text-[11px] text-slate-600 dark:text-slate-300">
                            در صورت انتخاب بیش از ۱ بخش، مشتری در مرحله انتخاب بین آن‌ها انتخاب می‌کند
                        </span>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2.5">
                        @forelse($sections as $sec)
                            @php $checked = in_array((string) $sec->id, array_map('strval', $selectedSectionIds), true); @endphp
                            <label class="flex items-center gap-2 p-3 rounded-xl border cursor-pointer transition select-none {{ $checked ? 'bg-indigo-50 dark:bg-indigo-500/15 border-indigo-500 dark:border-indigo-500/40 text-indigo-700 dark:text-indigo-300' : 'bg-slate-50 dark:bg-slate-900/60 border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:border-indigo-300 dark:hover:border-indigo-500/30' }}">
                                <input type="checkbox" wire:model.live="selectedSectionIds" value="{{ $sec->id }}"
                                       class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 border-slate-300 dark:border-slate-600 cursor-pointer">
                                <span class="text-sm shrink-0">{{ $sec->icon ?: '🧩' }}</span>
                                <span class="text-xs font-bold truncate">{{ $sec->name }}</span>
                            </label>
                        @empty
                            <div class="col-span-full text-xs text-slate-600 dark:text-slate-300 py-2">
                                هنوز هیچ بخشی تعریف نشده است.
                            </div>
                        @endforelse
                    </div>
                    @error('selectedSectionIds.*') <span class="text-[11px] text-rose-600 dark:text-rose-400 mt-1 block">{{ $message }}</span> @enderror
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                    توضیحات و شرح خدمات تخصصی
                </label>
                <textarea wire:model="description" rows="3" placeholder="دامنه خدمات، موارد شامل و نحوه انجام سرویس..."
                          class="w-full p-3.5 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs font-sans text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 leading-relaxed"></textarea>
                @error('description') <span class="text-[11px] text-rose-600 dark:text-rose-400 mt-1 block">{{ $message }}</span> @enderror
            </div>
        </div>

        {{-- Section 2: Pricing, Warranty & Status --}}
        <div class="bg-white dark:bg-slate-800 p-5 sm:p-6 rounded-2xl border border-slate-200 dark:border-slate-700 space-y-5">
            <div class="text-xs font-bold text-indigo-600 dark:text-indigo-300 border-b border-slate-100 dark:border-slate-700/60 pb-2.5">
                ۲. تعرفه پایه، گارانتی و وضعیت نمایش
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                        دستمزد پایه / کارشناسی (تومان)
                    </label>
                    <div class="relative">
                        <input type="text" wire:model="baseLaborFeeToman" placeholder="مثال: 450,000" dir="ltr"
                               class="w-full h-11 pl-14 pr-3.5 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 text-left font-sans">
                        <span class="absolute left-3.5 top-3 text-[11px] font-bold text-slate-600 dark:text-slate-300 pointer-events-none">تومان</span>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                        گارانتی (روز) <span class="text-rose-500">*</span>
                    </label>
                    <input type="number" wire:model="warrantyDays" min="0" max="3650"
                           class="w-full h-11 px-3.5 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 text-center font-sans">
                    @error('warrantyDays') <span class="text-[11px] text-rose-600 dark:text-rose-400 mt-1 block">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                        اولویت مرتب‌سازی در لیست‌ها
                    </label>
                    <input type="number" wire:model="sortOrder" min="0"
                           class="w-full h-11 px-3.5 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 text-center font-sans">
                    @error('sortOrder') <span class="text-[11px] text-rose-600 dark:text-rose-400 mt-1 block">{{ $message }}</span> @enderror
                </div>
            </div>

            <label class="inline-flex items-center gap-3 cursor-pointer p-3 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 select-none">
                <input type="checkbox" wire:model="isActive"
                       class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 border-slate-300 dark:border-slate-600 cursor-pointer">
                <span class="text-xs font-bold text-slate-800 dark:text-slate-200">این خدمت فعال باشد و در پورتال مشتری و ناوگان نمایش یابد</span>
            </label>
        </div>

        {{-- Section 3: Custom Service Questions Builder --}}
        <div id="questions" class="bg-white dark:bg-slate-800 p-5 sm:p-6 rounded-2xl border border-slate-200 dark:border-slate-700 space-y-5 scroll-mt-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 dark:border-slate-700/60 pb-3">
                <div>
                    <div class="text-xs font-bold text-indigo-600 dark:text-indigo-300 flex items-center gap-2">
                        <span>۳. سوالات اختصاصی خدمت</span>
                        <span class="px-2 py-0.5 rounded-full bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 text-[10px] font-bold font-sans">
                            {{ number_format(count($customQuestions)) }} سوال
                        </span>
                    </div>
                    <p class="text-[11px] text-slate-600 dark:text-slate-300 mt-1">
                        این سوالات در مرحله آخر ثبت سفارش مشتری، بالای بخش «شرح مشکل» نمایش داده می‌شوند و پاسخ آن‌ها برای تکنسین ارسال می‌گردد.
                    </p>
                </div>

                <button type="button" wire:click="addQuestion"
                        class="inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-600 dark:hover:bg-indigo-500 text-white text-xs font-bold transition shrink-0">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                    </svg>
                    <span>افزودن سوال جدید</span>
                </button>
            </div>

            @if(empty($customQuestions))
                <div class="py-10 px-4 text-center rounded-2xl border border-dashed border-slate-300 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-900/40 space-y-2">
                    <div class="text-sm font-bold text-slate-800 dark:text-slate-200">هنوز سوال اختصاصی برای این خدمت تعریف نشده است</div>
                    <p class="text-xs text-slate-600 dark:text-slate-300 max-w-md mx-auto">
                        می‌توانید سوالاتی مانند «کولر چند هزار است؟» یا «تلویزیون چند اینچ است؟» با نوع فیلد دلخواه اضافه کنید.
                    </p>
                </div>
            @else
                <div class="space-y-3.5">
                    @foreach($customQuestions as $idx => $question)
                        @php
                            $qType = (string) ($question['type'] ?? 'text');
                            $hasOptions = \Modules\FieldService\App\Models\Category::questionTypeHasOptions($qType);
                            $hasPlaceholder = in_array($qType, ['text', 'number', 'textarea'], true);
                        @endphp
                        <div wire:key="custom-q-{{ $question['id'] ?? $idx }}"
                             class="p-4 sm:p-5 rounded-2xl bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 space-y-3.5">
                            <div class="flex items-center justify-between gap-2 pb-2.5 border-b border-slate-200/70 dark:border-slate-700/70">
                                <span class="text-xs font-bold text-indigo-700 dark:text-indigo-300 font-sans">
                                    سوال {{ number_format($idx + 1) }}
                                </span>
                                <div class="flex items-center gap-1.5">
                                    <button type="button" wire:click="moveQuestionUp({{ $idx }})"
                                            @disabled($idx === 0)
                                            class="w-8 h-8 rounded-lg bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-300 disabled:opacity-40 transition flex items-center justify-center"
                                            title="انتقال به بالا">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m18 15-6-6-6 6"/></svg>
                                    </button>
                                    <button type="button" wire:click="moveQuestionDown({{ $idx }})"
                                            @disabled($idx === count($customQuestions) - 1)
                                            class="w-8 h-8 rounded-lg bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-300 disabled:opacity-40 transition flex items-center justify-center"
                                            title="انتقال به پایین">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m6 9 6 6 6-6"/></svg>
                                    </button>
                                    <button type="button" wire:click="removeQuestion({{ $idx }})"
                                            class="w-8 h-8 rounded-lg bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-300 hover:bg-rose-100 dark:hover:bg-rose-500/25 transition flex items-center justify-center"
                                            title="حذف سوال">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 6 6 18M6 6l12 12"/></svg>
                                    </button>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-3.5">
                                <div class="sm:col-span-7">
                                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                                        عنوان سوال <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" wire:model="customQuestions.{{ $idx }}.label"
                                           placeholder="مثلاً: کولر چند هزار است؟"
                                           class="w-full h-11 px-3.5 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs font-sans text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                    @error("customQuestions.{$idx}.label")
                                        <span class="text-[11px] text-rose-600 dark:text-rose-400 mt-1 block">{{ $message }}</span>
                                    @enderror
                                </div>

                                <div class="sm:col-span-5">
                                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                                        نوع فیلد
                                    </label>
                                    <select wire:model.live="customQuestions.{{ $idx }}.type"
                                            class="w-full h-11 px-3.5 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs font-sans text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                                        @foreach($questionTypes as $typeKey => $typeLabel)
                                            <option value="{{ $typeKey }}">{{ $typeLabel }}</option>
                                        @endforeach
                                    </select>
                                    @error("customQuestions.{$idx}.type")
                                        <span class="text-[11px] text-rose-600 dark:text-rose-400 mt-1 block">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>

                            @if($hasPlaceholder)
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                                        متن راهنما (Placeholder - اختیاری)
                                    </label>
                                    <input type="text" wire:model="customQuestions.{{ $idx }}.placeholder"
                                           placeholder="مثلاً: عدد اینچ یا مدل را وارد کنید..."
                                           class="w-full h-11 px-3.5 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs font-sans text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                </div>
                            @endif

                            @if($hasOptions)
                                <div wire:key="custom-q-opts-{{ $question['id'] ?? $idx }}-{{ $idx }}"
                                     x-data="{
                                         options: $wire.entangle('customQuestions.{{ $idx }}.options'),
                                         newOption: '',
                                         bulkOpen: false,
                                         bulkText: '',
                                         confirmClear: false,
                                         feedback: '',
                                         feedbackType: 'info',
                                         dragIndex: null,
                                         dragOverIndex: null,
                                         _fbTimer: null,
                                         init() {
                                             if (!Array.isArray(this.options)) {
                                                 this.options = [];
                                             }
                                         },
                                         norm(v) {
                                             return String(v || '').replace(/ي/g, 'ی').replace(/ك/g, 'ک').trim().toLowerCase();
                                         },
                                         showMsg(msg, type = 'info') {
                                             this.feedback = msg;
                                             this.feedbackType = type;
                                             clearTimeout(this._fbTimer);
                                             this._fbTimer = setTimeout(() => { this.feedback = ''; }, 2600);
                                         },
                                         hasDuplicate(val, ignoreIdx = -1) {
                                             const target = this.norm(val);
                                             if (!target) return false;
                                             return this.options.some((o, i) => i !== ignoreIdx && this.norm(o) === target);
                                         },
                                         addOption() {
                                             const val = String(this.newOption || '').trim();
                                             if (!val) {
                                                 this.$refs.addInput?.focus();
                                                 return;
                                             }
                                             if (this.hasDuplicate(val)) {
                                                 this.showMsg('این گزینه قبلاً اضافه شده است.', 'error');
                                                 this.$refs.addInput?.select();
                                                 return;
                                             }
                                             this.options = [...this.options, val];
                                             this.newOption = '';
                                             this.confirmClear = false;
                                             this.$nextTick(() => this.$refs.addInput?.focus());
                                         },
                                         removeOption(i) {
                                             this.options = this.options.filter((_, idx) => idx !== i);
                                             this.confirmClear = false;
                                         },
                                         moveOption(from, to) {
                                             if (to < 0 || to >= this.options.length || from === to) return;
                                             const next = [...this.options];
                                             const [moved] = next.splice(from, 1);
                                             next.splice(to, 0, moved);
                                             this.options = next;
                                         },
                                         onDragStart(i, e) {
                                             this.dragIndex = i;
                                             if (e?.dataTransfer) {
                                                 e.dataTransfer.effectAllowed = 'move';
                                                 e.dataTransfer.setData('text/plain', String(i));
                                             }
                                         },
                                         onDragOver(i) {
                                             if (this.dragIndex === null || this.dragIndex === i) return;
                                             this.dragOverIndex = i;
                                         },
                                         onDrop(i) {
                                             if (this.dragIndex !== null && this.dragIndex !== i) {
                                                 this.moveOption(this.dragIndex, i);
                                             }
                                             this.dragIndex = null;
                                             this.dragOverIndex = null;
                                         },
                                         onDragEnd() {
                                             this.dragIndex = null;
                                             this.dragOverIndex = null;
                                         },
                                         applyBulk() {
                                             const parts = String(this.bulkText || '')
                                                 .split(/[\r\n,،;؛]+/)
                                                 .map(s => s.trim())
                                                 .filter(Boolean);
                                             if (!parts.length) {
                                                 this.showMsg('متنی برای افزودن گروهی وارد نشده است.', 'error');
                                                 return;
                                             }
                                             const next = [...this.options];
                                             let added = 0;
                                             let skipped = 0;
                                             const seen = new Set(next.map(o => this.norm(o)));
                                             for (const item of parts) {
                                                 const key = this.norm(item);
                                                 if (seen.has(key)) {
                                                     skipped++;
                                                     continue;
                                                 }
                                                 seen.add(key);
                                                 next.push(item);
                                                 added++;
                                             }
                                             this.options = next;
                                             this.bulkText = '';
                                             this.bulkOpen = false;
                                             this.confirmClear = false;
                                             if (added > 0) {
                                                 this.showMsg(
                                                     skipped > 0
                                                         ? `${added} گزینه اضافه شد (${skipped} تکراری نادیده گرفته شد).`
                                                         : `${added} گزینه جدید اضافه شد.`,
                                                     'success'
                                                 );
                                             } else {
                                                 this.showMsg('همه گزینه‌های واردشده تکراری بودند.', 'error');
                                             }
                                         },
                                         clearAll() {
                                             if (!this.confirmClear) {
                                                 this.confirmClear = true;
                                                 return;
                                             }
                                             this.options = [];
                                             this.confirmClear = false;
                                             this.$nextTick(() => this.$refs.addInput?.focus());
                                         }
                                     }"
                                     class="p-4 rounded-2xl bg-white dark:bg-slate-800/80 border border-slate-200 dark:border-slate-700 space-y-3">

                                    {{-- Options Header & Tools --}}
                                    <div class="flex flex-wrap items-center justify-between gap-2 pb-2.5 border-b border-slate-100 dark:border-slate-700/70">
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs font-bold text-slate-800 dark:text-slate-100">
                                                گزینه‌ها <span class="text-rose-500">*</span>
                                            </span>
                                            <span class="px-2 py-0.5 rounded-full bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 text-[10px] font-bold font-sans"
                                                  x-text="(options?.length || 0).toLocaleString('fa-IR') + ' گزینه'"></span>
                                        </div>

                                        <div class="flex items-center gap-1.5">
                                            <button type="button"
                                                    @click="bulkOpen = !bulkOpen; confirmClear = false; if (bulkOpen) $nextTick(() => $refs.bulkArea?.focus())"
                                                    class="h-8 px-2.5 rounded-lg text-[11px] font-bold transition inline-flex items-center gap-1 border"
                                                    :class="bulkOpen ? 'bg-indigo-50 dark:bg-indigo-500/15 border-indigo-400 dark:border-indigo-500/40 text-indigo-700 dark:text-indigo-300' : 'bg-slate-50 dark:bg-slate-900/60 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:border-indigo-300 dark:hover:border-indigo-500/30'">
                                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg>
                                                <span>افزودن گروهی</span>
                                            </button>

                                            <template x-if="options && options.length > 0">
                                                <button type="button"
                                                        @click="clearAll()"
                                                        @click.outside="confirmClear = false"
                                                        class="h-8 px-2.5 rounded-lg text-[11px] font-bold transition inline-flex items-center gap-1 border"
                                                        :class="confirmClear ? 'bg-rose-600 border-rose-600 text-white' : 'bg-rose-50 dark:bg-rose-500/15 border-rose-200/70 dark:border-rose-500/30 text-rose-600 dark:text-rose-300 hover:bg-rose-100 dark:hover:bg-rose-500/25'">
                                                    <span x-text="confirmClear ? 'تایید حذف همه؟' : 'پاک کردن همه'"></span>
                                                </button>
                                            </template>
                                        </div>
                                    </div>

                                    {{-- Bulk Paste Panel --}}
                                    <div x-show="bulkOpen" x-cloak
                                         x-transition:enter="transition ease-out duration-150"
                                         x-transition:enter-start="opacity-0 -translate-y-1"
                                         x-transition:enter-end="opacity-100 translate-y-0"
                                         class="p-3 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-indigo-200/80 dark:border-indigo-500/30 space-y-2.5">
                                        <p class="text-[11px] text-slate-600 dark:text-slate-300 leading-relaxed">
                                            گزینه‌ها را در خطوط جدا یا با ویرگول (،) از هم جدا کرده و پیست کنید؛ موارد تکراری خودکار حذف می‌شوند.
                                        </p>
                                        <textarea x-ref="bulkArea" x-model="bulkText" rows="3"
                                                  placeholder="مثال: ۱۲ هزار، ۱۸ هزار، ۲۴ هزار، ۳۰ هزار"
                                                  class="w-full p-3 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs font-sans text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 leading-relaxed"></textarea>
                                        <div class="flex items-center justify-end gap-2">
                                            <button type="button" @click="bulkOpen = false; bulkText = ''"
                                                    class="h-8 px-3 rounded-lg bg-slate-200/70 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-[11px] font-bold transition">
                                                بستن
                                            </button>
                                            <button type="button" @click="applyBulk()"
                                                    class="h-8 px-3.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-600 dark:hover:bg-indigo-500 text-white text-[11px] font-bold transition">
                                                اضافه کردن به لیست
                                            </button>
                                        </div>
                                    </div>

                                    {{-- Draggable & Editable Options List --}}
                                    <template x-if="options && options.length > 0">
                                        <div class="space-y-1.5">
                                            <template x-for="(opt, oi) in options" :key="oi">
                                                <div draggable="true"
                                                     @dragstart="onDragStart(oi, $event)"
                                                     @dragover.prevent="onDragOver(oi)"
                                                     @dragleave="if (dragOverIndex === oi) dragOverIndex = null"
                                                     @drop.prevent="onDrop(oi)"
                                                     @dragend="onDragEnd()"
                                                     class="group flex items-center gap-2 p-1.5 rounded-xl border transition"
                                                     :class="{
                                                         'opacity-50 border-dashed border-indigo-400 dark:border-indigo-500/50 bg-indigo-50/40 dark:bg-indigo-500/10': dragIndex === oi,
                                                         'border-indigo-500 dark:border-indigo-400 bg-indigo-50/50 dark:bg-indigo-500/15': dragOverIndex === oi && dragIndex !== oi,
                                                         'border-slate-200/80 dark:border-slate-700/80 bg-slate-50/70 dark:bg-slate-900/50 hover:border-slate-300 dark:hover:border-slate-600': dragIndex !== oi && dragOverIndex !== oi
                                                     }">

                                                    {{-- Drag Handle --}}
                                                    <span class="w-6 h-8 flex items-center justify-center text-slate-400 dark:text-slate-400 cursor-grab active:cursor-grabbing shrink-0"
                                                          title="کشیدن برای تغییر ترتیب">
                                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor">
                                                            <circle cx="9" cy="6" r="1.5"/><circle cx="15" cy="6" r="1.5"/>
                                                            <circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/>
                                                            <circle cx="9" cy="18" r="1.5"/><circle cx="15" cy="18" r="1.5"/>
                                                        </svg>
                                                    </span>

                                                    {{-- Index Badge --}}
                                                    <span class="w-6 h-6 rounded-lg bg-slate-200/70 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-[11px] font-bold font-sans flex items-center justify-center shrink-0"
                                                          x-text="(oi + 1).toLocaleString('fa-IR')"></span>

                                                    {{-- Inline Editable Input --}}
                                                    <div class="flex-1 min-w-0 relative">
                                                        <input type="text"
                                                               x-model="options[oi]"
                                                               @keydown.enter.prevent="$refs.addInput?.focus()"
                                                               placeholder="متن گزینه..."
                                                               class="w-full h-9 px-3 rounded-lg bg-white dark:bg-slate-800 border text-xs font-sans text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40"
                                                               :class="hasDuplicate(options[oi], oi) ? 'border-amber-400 dark:border-amber-500/60' : 'border-transparent focus:border-indigo-400'">
                                                    </div>

                                                    {{-- Duplicate Warning Icon --}}
                                                    <span x-show="hasDuplicate(options[oi], oi)" x-cloak
                                                          class="px-2 py-0.5 rounded-md bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 text-[10px] font-bold shrink-0"
                                                          title="این گزینه تکراری است و هنگام ذخیره ادغام می‌شود">
                                                        تکراری
                                                    </span>

                                                    {{-- Reorder Up / Down --}}
                                                    <div class="flex items-center gap-1 shrink-0">
                                                        <button type="button" @click="moveOption(oi, oi - 1)" :disabled="oi === 0"
                                                                class="w-7 h-7 rounded-lg bg-white dark:bg-slate-800 border border-slate-200/80 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-300 disabled:opacity-30 transition flex items-center justify-center"
                                                                title="بالا">
                                                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m18 15-6-6-6 6"/></svg>
                                                        </button>
                                                        <button type="button" @click="moveOption(oi, oi + 1)" :disabled="oi === options.length - 1"
                                                                class="w-7 h-7 rounded-lg bg-white dark:bg-slate-800 border border-slate-200/80 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-300 disabled:opacity-30 transition flex items-center justify-center"
                                                                title="پایین">
                                                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m6 9 6 6 6-6"/></svg>
                                                        </button>
                                                    </div>

                                                    {{-- Delete Option --}}
                                                    <button type="button" @click="removeOption(oi)"
                                                            class="w-7 h-7 rounded-lg text-slate-500 dark:text-slate-300 hover:bg-rose-50 dark:hover:bg-rose-500/15 hover:text-rose-600 dark:hover:text-rose-300 transition flex items-center justify-center shrink-0"
                                                            title="حذف گزینه">
                                                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 6 6 18M6 6l12 12"/></svg>
                                                    </button>
                                                </div>
                                            </template>
                                        </div>
                                    </template>

                                    {{-- Empty State --}}
                                    <template x-if="!options || options.length === 0">
                                        <div class="py-5 px-3 rounded-xl border border-dashed border-slate-300 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-900/40 text-center text-[11px] text-slate-600 dark:text-slate-300">
                                            هنوز گزینه‌ای اضافه نشده است؛ از کادر پایین گزینه جدید بسازید یا از «افزودن گروهی» استفاده کنید.
                                        </div>
                                    </template>

                                    {{-- Quick Add Input Row --}}
                                    <div class="flex items-center gap-2 pt-1">
                                        <input x-ref="addInput" type="text" x-model="newOption"
                                               @keydown.enter.prevent="addOption()"
                                               placeholder="نام گزینه جدید را بنویسید و Enter بزنید... (مثلاً: ۱۲ هزار)"
                                               class="flex-1 h-10 px-3.5 rounded-xl bg-slate-50 dark:bg-slate-900/70 border border-slate-200 dark:border-slate-700 text-xs font-sans text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                        <button type="button" @click="addOption()"
                                                class="h-10 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-600 dark:hover:bg-indigo-500 text-white text-xs font-bold transition inline-flex items-center gap-1.5 shrink-0">
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                                            <span>افزودن</span>
                                        </button>
                                    </div>

                                    {{-- Feedback Message --}}
                                    <div x-show="feedback" x-cloak
                                         class="text-[11px] font-medium"
                                         :class="feedbackType === 'error' ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-700 dark:text-emerald-300'"
                                         x-text="feedback"></div>

                                    @error("customQuestions.{$idx}.options")
                                        <span class="text-[11px] text-rose-600 dark:text-rose-400 block">{{ $message }}</span>
                                    @enderror
                                </div>
                            @endif

                            <label class="inline-flex items-center gap-2 cursor-pointer select-none pt-0.5">
                                <input type="checkbox" wire:model="customQuestions.{{ $idx }}.required"
                                       class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 border-slate-300 dark:border-slate-600 cursor-pointer">
                                <span class="text-xs font-bold text-slate-800 dark:text-slate-200">پاسخ به این سوال الزامی باشد</span>
                            </label>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Action Bar --}}
        <div class="bg-white dark:bg-slate-800 p-4 rounded-2xl border border-slate-200 dark:border-slate-700 flex items-center justify-end gap-3">
            <a href="{{ route('user.fieldservice.categories.index', ['tab' => 'services']) }}"
               class="h-11 px-5 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-700/70 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition inline-flex items-center justify-center">
                انصراف
            </a>
            <button type="submit" wire:loading.attr="disabled"
                    class="h-11 px-6 rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-600 dark:hover:bg-indigo-500 disabled:opacity-75 text-white text-xs font-bold shadow-lg shadow-indigo-600/20 transition inline-flex items-center justify-center gap-2">
                <span wire:loading.remove wire:target="save">{{ $categoryId ? 'ذخیره تغییرات' : 'افزودن خدمت' }}</span>
                <span wire:loading.flex wire:target="save" class="items-center gap-2">
                    <svg class="animate-spin h-3.5 w-3.5 text-white shrink-0" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span>در حال ذخیره‌سازی...</span>
                </span>
            </button>
        </div>
    </form>
</div>
