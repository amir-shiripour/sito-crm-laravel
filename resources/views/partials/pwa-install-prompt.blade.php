@php
    $__pwaPromptConfig = app(\App\Services\PwaAssetService::class)->getConfig();
@endphp

@if(!empty($__pwaPromptConfig['enabled']))
<div x-data="{
        showBanner: false,
        showIosModal: false,
        showUpdateBar: false,
        isUpdating: false,
        canNativeInstall: false,
        isIos: false,
        isIosSafari: false,
        isInApp: false,
        isStandalone: false,
        appName: @js($__pwaPromptConfig['short_name']),
        iconUrl: @js(route('pwa.icon', ['variant' => 'icon-192', 'v' => $__pwaPromptConfig['icon_version']])),
        init() {
            const pwa = window.__agPwa || {};
            this.isIos = !!pwa.isIos;
            this.isIosSafari = !!pwa.isIosSafari;
            this.isInApp = !!pwa.isInApp;
            this.isStandalone = !!pwa.isStandalone;
            this.canNativeInstall = !!pwa.deferredPrompt;
            this.showUpdateBar = !!pwa.waitingWorker;

            if (!this.isStandalone && pwa.promptEnabled && !this.isDismissedRecently()) {
                if (this.canNativeInstall || this.isIos) {
                    setTimeout(() => {
                        if (!this.isStandalone) this.showBanner = true;
                    }, 2200);
                }
            }

            window.addEventListener('pwa-prompt-ready', () => {
                this.canNativeInstall = true;
                if (!this.isStandalone && pwa.promptEnabled && !this.isDismissedRecently()) {
                    this.showBanner = true;
                }
            });

            window.addEventListener('pwa-installed', () => {
                this.isStandalone = true;
                this.showBanner = false;
                this.showIosModal = false;
            });

            window.addEventListener('pwa-update-available', () => {
                this.showUpdateBar = true;
            });

            window.addEventListener('open-pwa-install', () => {
                if (this.isStandalone) return;
                if (window.__agPwa && window.__agPwa.deferredPrompt) {
                    window.__agPwa.promptInstall();
                } else {
                    this.showIosModal = true;
                }
            });
        },
        isDismissedRecently() {
            try {
                const ts = Number(localStorage.getItem('ag_pwa_dismissed_at') || 0);
                return ts > 0 && (Date.now() - ts) < (7 * 24 * 60 * 60 * 1000);
            } catch (e) {
                return false;
            }
        },
        dismissBanner() {
            this.showBanner = false;
            try {
                localStorage.setItem('ag_pwa_dismissed_at', String(Date.now()));
            } catch (e) {}
        },
        async handleInstallClick() {
            if (window.__agPwa && window.__agPwa.deferredPrompt) {
                const accepted = await window.__agPwa.promptInstall();
                if (accepted) this.showBanner = false;
            } else {
                this.showBanner = false;
                this.showIosModal = true;
            }
        },
        async applyUpdate() {
            if (this.isUpdating) return;
            this.isUpdating = true;
            try {
                if (window.__agPwa && typeof window.__agPwa.applyUpdate === 'function') {
                    await window.__agPwa.applyUpdate();
                } else {
                    window.location.reload();
                }
            } catch (e) {
                window.location.reload();
            }
            setTimeout(() => {
                window.location.reload();
            }, 2000);
        }
     }"
     class="font-sans">

    {{-- نوار کوچک به‌روزرسانی نسخه جدید Service Worker --}}
    <div x-show="showUpdateBar" x-cloak
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 -translate-y-3"
         x-transition:enter-end="opacity-100 translate-y-0"
         style="top: calc(env(safe-area-inset-top, 0px) + 1rem);"
         class="fixed inset-x-3 sm:inset-x-auto sm:left-4 z-[70] flex justify-center sm:justify-start pointer-events-none">
        <div class="pointer-events-auto flex items-center gap-3 px-3.5 py-2.5 rounded-2xl bg-white/95 dark:bg-slate-900/95 backdrop-blur-md border border-indigo-200 dark:border-indigo-500/30 shadow-xl text-xs">
            <span class="text-slate-700 dark:text-slate-200 font-bold">نسخه جدید برنامه آماده است</span>
            <button type="button" @click="applyUpdate()" :disabled="isUpdating"
                    class="px-3 py-1 rounded-xl bg-indigo-600 hover:bg-indigo-500 disabled:opacity-60 disabled:cursor-wait text-white font-bold transition cursor-pointer">
                <span x-text="isUpdating ? 'در حال به‌روزرسانی...' : 'به‌روزرسانی'">به‌روزرسانی</span>
            </button>
        </div>
    </div>

    {{-- بنر پیشنهاد نصب وب‌اپلیکیشن (اندروید و آیفون) --}}
    <div x-show="showBanner && !isStandalone" x-cloak
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 translate-y-4"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 translate-y-4"
         class="fixed bottom-4 inset-x-3 sm:left-6 sm:right-auto sm:w-[370px] z-[60] pointer-events-none">
        <div class="pointer-events-auto rounded-2xl bg-white/95 dark:bg-slate-900/95 backdrop-blur-md border border-slate-200 dark:border-slate-800 shadow-2xl p-3 flex items-center justify-between gap-3">
            <div class="flex items-center gap-2.5 min-w-0">
                <div class="w-11 h-11 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 p-1 shrink-0 overflow-hidden">
                    <img :src="iconUrl" :alt="appName" class="w-full h-full object-contain rounded-lg">
                </div>
                <div class="min-w-0">
                    <div class="text-xs font-extrabold text-slate-900 dark:text-white truncate">
                        نصب اپلیکیشن <span x-text="appName"></span>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-1.5 shrink-0">
                <button type="button" @click="handleInstallClick()"
                        class="px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 active:scale-95 text-white text-xs font-bold transition cursor-pointer">
                    <span x-text="canNativeInstall ? 'نصب' : 'راهنما'"></span>
                </button>
                <button type="button" @click="dismissBanner()"
                        title="بستن"
                        class="w-8 h-8 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-500 dark:text-slate-300 flex items-center justify-center text-xs transition cursor-pointer">
                    ✕
                </button>
            </div>
        </div>
    </div>

    {{-- مودال راهنمای نصب در آیفون (iOS Safari) و سایر مرورگرها --}}
    <div x-show="showIosModal" x-cloak
         class="fixed inset-0 z-[80] flex items-end sm:items-center justify-center p-4 bg-slate-950/70 backdrop-blur-xs">
        <div @click.outside="showIosModal = false"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 translate-y-4 scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 scale-100"
             class="w-full max-w-md rounded-3xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-2xl p-5 sm:p-6 space-y-5">

            <div class="flex items-center justify-between gap-3 pb-3 border-b border-slate-100 dark:border-slate-800">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 p-1 overflow-hidden shrink-0">
                        <img :src="iconUrl" :alt="appName" class="w-full h-full object-contain rounded-lg">
                    </div>
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">
                            نصب وب‌اپلیکیشن <span x-text="appName"></span>
                        </h3>
                    </div>
                </div>
                <button type="button" @click="showIosModal = false"
                        class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-300 flex items-center justify-center text-xs cursor-pointer">
                    ✕
                </button>
            </div>

            <template x-if="isIos && isInApp">
                <div class="p-3.5 rounded-2xl bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-amber-800 dark:text-amber-300 text-xs leading-relaxed font-bold">
                    شما در مرورگر داخلی برنامه (تلگرام/اینستاگرام/واتساپ) هستید. لطفاً برای نصب در آیفون، ابتدا این صفحه را در مرورگر <strong>Safari</strong> باز کنید.
                </div>
            </template>

            <template x-if="isIos">
                <div class="space-y-3 text-xs text-slate-600 dark:text-slate-300">
                    <div class="flex items-center gap-3 p-3 rounded-2xl bg-slate-50 dark:bg-slate-950/70 border border-slate-200/80 dark:border-slate-800">
                        <span class="w-7 h-7 rounded-xl bg-indigo-600 text-white font-bold flex items-center justify-center shrink-0">۱</span>
                        <div class="flex-1 leading-relaxed">
                            در نوار پایین مرورگر <strong>Safari</strong> دکمه اشتراک‌گذاری
                            <span class="inline-flex items-center justify-center align-middle mx-1 px-1.5 py-0.5 rounded-lg bg-slate-200 dark:bg-slate-800 text-indigo-600 dark:text-indigo-400">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/>
                                    <polyline points="16 6 12 2 8 6"/>
                                    <line x1="12" y1="2" x2="12" y2="15"/>
                                </svg>
                            </span>
                            را لمس کنید.
                        </div>
                    </div>

                    <div class="flex items-center gap-3 p-3 rounded-2xl bg-slate-50 dark:bg-slate-950/70 border border-slate-200/80 dark:border-slate-800">
                        <span class="w-7 h-7 rounded-xl bg-indigo-600 text-white font-bold flex items-center justify-center shrink-0">۲</span>
                        <div class="flex-1 leading-relaxed">
                            صفحه را کمی به پایین بکشید و گزینه <strong class="text-slate-900 dark:text-white">Add to Home Screen</strong> را انتخاب کنید.
                        </div>
                    </div>

                    <div class="flex items-center gap-3 p-3 rounded-2xl bg-slate-50 dark:bg-slate-950/70 border border-slate-200/80 dark:border-slate-800">
                        <span class="w-7 h-7 rounded-xl bg-indigo-600 text-white font-bold flex items-center justify-center shrink-0">۳</span>
                        <div class="flex-1 leading-relaxed">
                            در مرحله آخر دکمه <strong class="text-slate-900 dark:text-white">Add</strong> در بالای صفحه را بزنید تا آیکون برنامه ساخته شود.
                        </div>
                    </div>
                </div>
            </template>

            <template x-if="!isIos">
                <div class="space-y-3 text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                    <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-950/70 border border-slate-200/80 dark:border-slate-800">
                        برای نصب در مرورگرهای <strong>Chrome / Edge</strong>، از منوی بالای مرورگر (سه نقطه) گزینه <strong class="text-slate-900 dark:text-white">Install app</strong> یا <strong class="text-slate-900 dark:text-white">Add to Home screen</strong> را انتخاب کنید.
                    </div>
                </div>
            </template>

            <button type="button" @click="showIosModal = false"
                    class="w-full h-11 rounded-2xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-xs transition cursor-pointer">
                متوجه شدم
            </button>
        </div>
    </div>
</div>
@endif
