{{-- تب تنظیمات وب‌اپلیکیشن (PWA) --}}
@php
    $pwaEnabled = ($settings['pwa_enabled'] ?? '0') === '1';
    $pwaPromptEnabled = ($settings['pwa_install_prompt_enabled'] ?? '1') !== '0';
    $currentStartUrl = $settings['pwa_start_url'] ?? ($pwaConfig['start_url'] ?? '/');
    $isCustomStart = $currentStartUrl === 'custom' || (!array_key_exists($currentStartUrl, $pwaStartUrlOptions ?? []) && $currentStartUrl !== '');
    $selectStartVal = $isCustomStart ? 'custom' : $currentStartUrl;
    $customStartVal = $settings['pwa_custom_start_url'] ?? ($isCustomStart && $currentStartUrl !== 'custom' ? $currentStartUrl : '/');
@endphp

<div x-show="activeTab === 'pwa'" style="display: none;"
     x-transition:enter="transition ease-out duration-300"
     x-transition:enter-start="opacity-0 translate-y-4"
     x-transition:enter-end="opacity-100 translate-y-0"
     x-data="{
         startMode: @js($selectStartVal),
         themeColor: @js($settings['pwa_theme_color'] ?? ($pwaConfig['theme_color'] ?? '#4f46e5')),
         bgColor: @js($settings['pwa_background_color'] ?? ($pwaConfig['background_color'] ?? '#0f172a')),
     }"
     class="space-y-8">

    {{-- کارت ۱: وضعیت و مسیر شروع وب‌اپلیکیشن --}}
    <div class="{{ $cardClass }}">
        <div class="{{ $headerClass }}">
            <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-900/30 flex items-center justify-center text-indigo-600 dark:text-indigo-400">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                </svg>
            </div>
            <div>
                <h2 class="text-base font-bold text-gray-900 dark:text-white">وب‌اپلیکیشن موبایل (PWA برای اندروید و آیفون)</h2>
                <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">مدیریت قابلیت نصب، صفحه ورود پیش‌فرض و ظاهر وب‌اپ بدون نیاز به نصب مجدد توسط کاربران</p>
            </div>
        </div>

        <div class="p-6 space-y-6">
            {{-- سوییچ‌های فعال‌سازی --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <label class="flex items-start justify-between gap-4 p-4 rounded-2xl border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/50 cursor-pointer">
                    <div>
                        <span class="block text-sm font-bold text-gray-900 dark:text-white">فعال‌سازی قابلیت WebApp (PWA)</span>
                        <span class="block text-xs text-slate-600 dark:text-slate-300 mt-1">فعال کردن مانیفست، سرویس‌ورکر و امکان نصب پنل روی گوشی</span>
                    </div>
                    <input type="checkbox" name="pwa_enabled" value="1" {{ $pwaEnabled ? 'checked' : '' }}
                           class="mt-1 w-5 h-5 rounded border-gray-300 dark:border-gray-600 text-indigo-600 focus:ring-indigo-500">
                </label>

                <label class="flex items-start justify-between gap-4 p-4 rounded-2xl border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/50 cursor-pointer">
                    <div>
                        <span class="block text-sm font-bold text-gray-900 dark:text-white">نمایش خودکار بنر نصب به کاربران موبایل</span>
                        <span class="block text-xs text-slate-600 dark:text-slate-300 mt-1">پیشنهاد نصب یک‌کلیکی در اندروید و راهنمای Safari در آیفون</span>
                    </div>
                    <input type="checkbox" name="pwa_install_prompt_enabled" value="1" {{ $pwaPromptEnabled ? 'checked' : '' }}
                           class="mt-1 w-5 h-5 rounded border-gray-300 dark:border-gray-600 text-indigo-600 focus:ring-indigo-500">
                </label>
            </div>

            {{-- انتخاب مسیر شروع اپلیکیشن --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-2">
                <div>
                    <label for="pwa_start_url" class="{{ $labelClass }}">پنل / صفحه شروع پیش‌فرض پس از باز کردن اپلیکیشن</label>
                    <div class="relative">
                        <select id="pwa_start_url" name="pwa_start_url" x-model="startMode" class="{{ $selectClass }} !pl-10">
                            @foreach(($pwaStartUrlOptions ?? []) as $urlVal => $urlLabel)
                                <option value="{{ $urlVal }}">{{ $urlLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <p class="text-[11px] text-slate-600 dark:text-slate-300 mt-2 leading-relaxed">
                        با تغییر این گزینه، مسیر ورود برای کاربرانی که قبلاً وب‌اپ را نصب کرده‌اند هم **بدون نیاز به نصب دوباره** بلافاصله تغییر می‌کند.
                    </p>
                </div>

                <div x-show="startMode === 'custom'" x-cloak>
                    <label for="pwa_custom_start_url" class="{{ $labelClass }}">آدرس مسیر دلخواه (نسبت به دامنه اصلی)</label>
                    <input type="text" id="pwa_custom_start_url" name="pwa_custom_start_url" dir="ltr"
                           value="{{ $customStartVal }}"
                           placeholder="/fieldservice/technician"
                           class="{{ $inputClass }} text-left">
                    <p class="text-[11px] text-slate-600 dark:text-slate-300 mt-2">
                        مسیر باید با <span dir="ltr" class="font-bold text-indigo-600 dark:text-indigo-400">/</span> شروع شود (مثال: <span dir="ltr">/fieldservice/technician</span>).
                    </p>
                </div>
            </div>
        </div>
    </div>

    {{-- کارت ۲: نام، رنگ و آیکون وب‌اپلیکیشن --}}
    <div class="{{ $cardClass }}">
        <div class="{{ $headerClass }}">
            <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-900/30 flex items-center justify-center text-indigo-600 dark:text-indigo-400">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01"/>
                </svg>
            </div>
            <div>
                <h2 class="text-base font-bold text-gray-900 dark:text-white">هویت بصری و آیکون WebApp</h2>
                <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">در صورت خالی بودن هر فیلد، به صورت خودکار از «عنوان سایت» و «لوگو» در تب اطلاعات پایه استفاده می‌شود.</p>
            </div>
        </div>

        <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label for="pwa_name" class="{{ $labelClass }}">نام کامل اپلیکیشن (اختیاری)</label>
                <input type="text" id="pwa_name" name="pwa_name"
                       value="{{ $settings['pwa_name'] ?? '' }}"
                       placeholder="پیش‌فرض از تنظیمات سایت: {{ $settings['app_name'] ?? config('app.name') }}"
                       class="{{ $inputClass }}">
            </div>

            <div>
                <label for="pwa_short_name" class="{{ $labelClass }}">نام کوتاه زیر آیکون گوشی (اختیاری)</label>
                <input type="text" id="pwa_short_name" name="pwa_short_name" maxlength="24"
                       value="{{ $settings['pwa_short_name'] ?? '' }}"
                       placeholder="حداکثر ۲۴ کاراکتر (پیش‌فرض: {{ $pwaConfig['short_name'] ?? '' }})"
                       class="{{ $inputClass }}">
            </div>

            <div class="md:col-span-2">
                <label for="pwa_description" class="{{ $labelClass }}">توضیحات اپلیکیشن (اختیاری)</label>
                <input type="text" id="pwa_description" name="pwa_description"
                       value="{{ $settings['pwa_description'] ?? '' }}"
                       placeholder="{{ $pwaConfig['description'] ?? '' }}"
                       class="{{ $inputClass }}">
            </div>

            <div>
                <label for="pwa_theme_color" class="{{ $labelClass }}">رنگ نوار وضعیت و تم برنامه (Theme Color)</label>
                <div class="flex items-center gap-3">
                    <input type="color" x-model="themeColor"
                           class="w-12 h-11 rounded-xl border border-gray-200 dark:border-gray-700 bg-transparent cursor-pointer p-1">
                    <input type="text" id="pwa_theme_color" name="pwa_theme_color" x-model="themeColor" dir="ltr"
                           pattern="^#[0-9a-fA-F]{6}$"
                           class="{{ $inputClass }} text-left">
                </div>
            </div>

            <div>
                <label for="pwa_background_color" class="{{ $labelClass }}">رنگ پس‌زمینه اسپلش‌اسکرین (Background Color)</label>
                <div class="flex items-center gap-3">
                    <input type="color" x-model="bgColor"
                           class="w-12 h-11 rounded-xl border border-gray-200 dark:border-gray-700 bg-transparent cursor-pointer p-1">
                    <input type="text" id="pwa_background_color" name="pwa_background_color" x-model="bgColor" dir="ltr"
                           pattern="^#[0-9a-fA-F]{6}$"
                           class="{{ $inputClass }} text-left">
                </div>
            </div>

            <div class="md:col-span-2 grid grid-cols-1 md:grid-cols-3 gap-6 items-center pt-2 border-t border-gray-100 dark:border-gray-700">
                <div class="md:col-span-2 space-y-3">
                    <label for="pwa_icon" class="{{ $labelClass }}">آیکون اختصاصی وب‌اپلیکیشن (اختیاری — پیشنهادی: PNG مربعی ۵۱۲×۵۱۲)</label>
                    <input type="file" id="pwa_icon" name="pwa_icon" accept="image/png,image/jpeg,image/webp,image/svg+xml"
                           class="block w-full text-xs text-slate-600 dark:text-slate-300 file:ml-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 dark:file:bg-indigo-500/15 dark:file:text-indigo-300 hover:file:bg-indigo-100 cursor-pointer">
                    @if(!empty($settings['pwa_icon']))
                        <label class="inline-flex items-center gap-2 text-xs text-rose-600 dark:text-rose-400 font-bold cursor-pointer">
                            <input type="checkbox" name="pwa_remove_icon" value="1" class="rounded border-gray-300 text-rose-600 focus:ring-rose-500">
                            <span>حذف آیکون اختصاصی و استفاده از لوگوی اصلی سامانه</span>
                        </label>
                    @endif
                    <p class="text-[11px] text-slate-600 dark:text-slate-300 leading-relaxed">
                        تغییر آیکون برای نصب‌های جدید فوراً اعمال می‌شود. در آیفون به دلیل محدودیت سیستم‌عامل iOS، برای دیدن آیکون جدید روی صفحه اصلی باید آیکون قبلی حذف و دوباره اضافه شود؛ در اندروید به‌صورت خودکار پس از مدتی به‌روزرسانی می‌شود.
                    </p>
                </div>

                <div class="flex items-center justify-start md:justify-end gap-4">
                    <div class="text-center space-y-1">
                        <div class="w-16 h-16 rounded-2xl border border-gray-200 dark:border-gray-700 bg-slate-100 dark:bg-slate-900 overflow-hidden p-1 mx-auto">
                            <img src="{{ route('pwa.icon', ['variant' => 'icon-192', 'v' => $pwaConfig['icon_version'] ?? '1']) }}"
                                 alt="Android Icon" class="w-full h-full object-contain rounded-xl">
                        </div>
                        <span class="block text-[10px] font-bold text-slate-600 dark:text-slate-300">اندروید</span>
                    </div>
                    <div class="text-center space-y-1">
                        <div class="w-16 h-16 rounded-2xl border border-gray-200 dark:border-gray-700 bg-slate-100 dark:bg-slate-900 overflow-hidden mx-auto">
                            <img src="{{ route('pwa.icon', ['variant' => 'apple-touch-icon', 'v' => $pwaConfig['icon_version'] ?? '1']) }}"
                                 alt="iOS Icon" class="w-full h-full object-cover">
                        </div>
                        <span class="block text-[10px] font-bold text-slate-600 dark:text-slate-300">آیفون (iOS)</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>
