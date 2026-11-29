@php
    $cpService = app(\Modules\Properties\Services\CancellationPolicyService::class);
    $modalPolicies = $allCancellationPolicies ?? $cpService->getPolicies();
    $modalCommonRules = $commonCancellationRules ?? $cpService->getCommonRules();
    $modalPropertyPolicyKey = $activePolicyKey ?? ($activeCancellationPolicy['key'] ?? $cpService->getDefaultPolicyKey());
@endphp

<div x-data="{
        open: false,
        activeTab: '{{ $modalPropertyPolicyKey }}',
        propertyPolicyKey: '{{ $modalPropertyPolicyKey }}',
        policies: @js($modalPolicies),
        commonRules: @js($modalCommonRules),
        get currentPolicy() {
            return this.policies[this.activeTab] || this.policies['moderate'] || Object.values(this.policies)[0];
        },
        openModal(key) {
            if (key && this.policies[key]) {
                this.activeTab = key;
            } else {
                this.activeTab = this.propertyPolicyKey;
            }
            this.open = true;
            document.body.style.overflow = 'hidden';
        },
        closeModal() {
            this.open = false;
            document.body.style.overflow = '';
        }
     }"
     @open-cancellation-policy-modal.window="openModal($event.detail?.key)"
     @keydown.escape.window="if (open) closeModal()"
     x-show="open"
     x-cloak
     class="fixed inset-0 z-[99999] flex items-center justify-center p-3 sm:p-6 bg-black/65 backdrop-blur-xs font-sans"
     style="display: none;">

    <div @click.outside="closeModal()"
         class="relative w-full max-w-3xl max-h-[90vh] flex flex-col bg-white dark:bg-zinc-900 rounded-2xl border border-[#ECECEE] dark:border-zinc-800 shadow-2xl overflow-hidden text-right">

        {{-- Header --}}
        <div class="flex items-center justify-between px-5 sm:px-6 py-4 border-b border-[#ECECEE] dark:border-zinc-800 shrink-0">
            <h3 class="text-sm sm:text-base font-black text-[#18181B] dark:text-zinc-100 mx-auto">
                سیاست‌های لغو رزرو
            </h3>
            <button type="button"
                    @click="closeModal()"
                    class="w-8 h-8 rounded-full bg-zinc-100 dark:bg-zinc-800 hover:bg-zinc-200 dark:hover:bg-zinc-700 text-zinc-600 dark:text-zinc-300 flex items-center justify-center text-sm font-bold transition-colors cursor-pointer">
                ✕
            </button>
        </div>

        {{-- Body --}}
        <div class="p-5 sm:p-7 overflow-y-auto space-y-6">

            {{-- Tabs (5 Policies) --}}
            <div class="flex items-center justify-center gap-4 sm:gap-7 overflow-x-auto no-scrollbar border-b border-[#ECECEE] dark:border-zinc-800 pb-0.5">
                <template x-for="(pol, pKey) in policies" :key="pKey">
                    <button type="button"
                            @click="activeTab = pKey"
                            class="relative pb-3 text-xs sm:text-sm font-bold whitespace-nowrap transition-colors cursor-pointer flex items-center gap-1.5"
                            :class="activeTab === pKey
                                ? 'text-[#18181B] dark:text-white'
                                : 'text-zinc-500 dark:text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200'">
                        <span x-text="pol.label"></span>
                        <span x-show="propertyPolicyKey === pKey"
                              class="text-[10px] px-1.5 py-0.5 rounded-md bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 font-bold">
                            اقامتگاه
                        </span>
                        <span x-show="activeTab === pKey"
                              class="absolute bottom-0 inset-x-0 h-[2.5px] rounded-full bg-[#18181B] dark:bg-white"></span>
                    </button>
                </template>
            </div>

            {{-- Active Policy Details --}}
            <template x-if="currentPolicy">
                <div class="space-y-5">
                    <template x-if="currentPolicy.description">
                        <p class="text-xs sm:text-sm font-black text-[#18181B] dark:text-zinc-100 leading-relaxed" x-text="currentPolicy.description"></p>
                    </template>

                    <div x-show="currentPolicy.tiers && currentPolicy.tiers.length > 0" class="space-y-4">
                        <div class="text-xs font-black text-[#18181B] dark:text-zinc-200">زمان لغو رزرو:</div>
                        <div class="relative space-y-5 pr-1">
                            <template x-for="(tier, tIdx) in currentPolicy.tiers" :key="tIdx">
                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 sm:gap-5 items-start">
                                    <div class="sm:col-span-4 flex items-start gap-2.5">
                                        <span class="w-2.5 h-2.5 rounded-full mt-1.5 shrink-0"
                                              :class="{
                                                  'bg-emerald-500': tier.color === 'emerald',
                                                  'bg-amber-500': tier.color === 'amber',
                                                  'bg-rose-500': tier.color === 'rose'
                                              }"></span>
                                        <div>
                                            <div class="text-xs font-black text-[#18181B] dark:text-zinc-100" x-text="tier.title"></div>
                                            <div class="text-[11px] text-zinc-500 dark:text-zinc-400 mt-0.5" x-text="tier.time"></div>
                                        </div>
                                    </div>
                                    <div class="sm:col-span-8 text-xs sm:text-[13px] text-zinc-700 dark:text-zinc-300 leading-relaxed" x-text="tier.text"></div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <template x-if="currentPolicy.note">
                        <div class="p-3.5 rounded-xl bg-rose-50/70 dark:bg-rose-950/30 border border-rose-200/70 dark:border-rose-800/40 text-xs text-rose-800 dark:text-rose-300 leading-relaxed flex items-start gap-2">
                            <span class="w-5 h-5 rounded-full bg-rose-500 text-white flex items-center justify-center text-[11px] font-black shrink-0 mt-0.5">!</span>
                            <div>
                                <strong class="font-black">نکته: </strong>
                                <span x-text="currentPolicy.note"></span>
                            </div>
                        </div>
                    </template>
                </div>
            </template>

            {{-- Common Rules --}}
            <div class="pt-5 border-t border-[#ECECEE] dark:border-zinc-800 space-y-3">
                <h4 class="text-xs sm:text-sm font-black text-[#18181B] dark:text-zinc-100">
                    موارد زیر در همه شرایط بصورت یکسان اعمال می‌گردد:
                </h4>
                <ul class="space-y-2.5 text-xs text-zinc-600 dark:text-zinc-300 leading-relaxed list-disc list-inside pr-1">
                    <template x-for="(rule, rIdx) in commonRules" :key="rIdx">
                        <li x-text="rule"></li>
                    </template>
                </ul>
            </div>

        </div>

    </div>
</div>
