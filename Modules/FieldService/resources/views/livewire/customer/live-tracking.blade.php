<div class="space-y-4 font-sans text-xs select-none" wire:poll.3s
     @if($order)
     x-init="
        $dispatch('start-radar-animation', { lat: {{ $order->lat ?: 36.5444 }}, lng: {{ $order->lng ?: 52.6780 }}, radiusKm: {{ $order->search_radius_km ?: 3 }} });
        @if($order->technician && $order->technician->lat && $order->technician->lng)
        $dispatch('technician-assigned', {
            lat: {{ $order->technician->lat }},
            lng: {{ $order->technician->lng }},
            name: '{{ addslashes($order->technician->full_name) }}',
            mobile: '{{ $order->technician->mobile }}',
            rating: '{{ $order->technician->rating_avg ?: "5.0" }}',
            avatarUrl: @js($order->technician->resolveAvatarUrl())
        });
        @endif

        if (window.Echo && {{ $order->id }}) {
            window.Echo.channel('orders.{{ $order->id }}')
                .listen('.ServiceOrderStatusChanged', (e) => {
                    $wire.call('$refresh');
                    if (e.technician && e.technician.lat && e.technician.lng) {
                        $dispatch('technician-assigned', {
                            lat: e.technician.lat,
                            lng: e.technician.lng,
                            name: e.technician.full_name,
                            mobile: e.technician.mobile,
                            rating: e.technician.rating_avg || '5.0',
                            avatarUrl: e.technician.avatar_url || null
                        });
                    }
                })
                .listen('.TechnicianLocationUpdated', (e) => {
                    $dispatch('technician-location-live-updated', e);
                });
        }
     "
     @endif>

    @if($order)
        @php
            $currentStatus = $order->status->value;
            $isSearching = in_array($currentStatus, ['searching', 'dispatched'], true);
        @endphp

        {{-- Minimal Drag Handle --}}
        <div @click="$dispatch('toggle-sheet')" class="flex justify-center -mt-1 pb-1 cursor-pointer">
            <span class="w-9 h-1 rounded-full bg-slate-200 dark:bg-slate-700"></span>
        </div>

        {{-- STATE 1: SEARCHING FOR TECHNICIAN (Ultra-compact, calm, single-focus) --}}
        @if($isSearching)
        <div class="space-y-4" role="status" aria-live="polite">
            <div class="space-y-1 text-right">
                <h2 class="text-base font-black text-slate-900 dark:text-white leading-snug">
                    در حال جستجوی تکنسین
                </h2>
                @if($order->category?->name)
                <p class="text-xs text-slate-600 dark:text-slate-300 truncate">
                    {{ $order->category->name }}
                </p>
                @endif
            </div>

            {{-- Sleek Indeterminate Linear Progress Bar --}}
            <div class="h-1 w-full rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden relative">
                <div class="search-progress-segment absolute inset-y-0 right-0 rounded-full bg-indigo-600 dark:bg-indigo-500"></div>
            </div>

            <button type="button" wire:click="openCancelModal"
                    class="w-full h-11 rounded-xl bg-slate-100 hover:bg-rose-50 dark:bg-slate-800 dark:hover:bg-rose-500/15 text-slate-700 hover:text-rose-600 dark:text-slate-200 dark:hover:text-rose-300 font-bold text-xs transition active:scale-[0.99]">
                انصراف
            </button>
        </div>
        @endif

        {{-- STATE 2: CANCELLED --}}
        @if($currentStatus === 'cancelled')
        <div class="space-y-3">
            <div class="text-sm font-bold text-rose-600 dark:text-rose-400">سفارش لغو شد</div>
            @if($order->cancellation_reason)
            <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">{{ $order->cancellation_reason }}</p>
            @endif
            <button type="button" wire:click="$dispatchTo('fieldservice::order-wizard', 'start-new-order')"
                    class="w-full h-11 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs transition active:scale-[0.99]">
                ثبت سفارش جدید
            </button>
        </div>
        @endif

        {{-- STATE 3: ASSIGNED TECHNICIAN --}}
        @if($order->technician && $currentStatus !== 'cancelled')
        @php
            $assignedTechAvatar = $order->technician->resolveAvatarUrl();
            $assignedDisplayAvatar = $assignedTechAvatar ?: \Modules\FieldService\App\Models\FieldServiceSetting::getAppLogoUrl();
        @endphp
        <div class="space-y-4">
            <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-full bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300 flex items-center justify-center shrink-0 overflow-hidden">
                    @if($assignedDisplayAvatar)
                        <img src="{{ $assignedDisplayAvatar }}" alt="{{ $order->technician->full_name }}" class="w-full h-full {{ $assignedTechAvatar ? 'object-cover' : 'object-contain p-1.5 bg-white dark:bg-slate-800' }}">
                    @else
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                    @endif
                </div>
                <div class="min-w-0 flex-1">
                    <div class="font-bold text-sm text-slate-900 dark:text-white truncate">{{ $order->technician->full_name }}</div>
                    <div class="text-xs text-slate-600 dark:text-slate-300 truncate mt-0.5">
                        <span x-show="!etaText">{{ $order->status->label() }}</span>
                        <span x-show="etaText" class="text-indigo-600 dark:text-indigo-300 font-medium" x-text="etaText"></span>
                    </div>
                </div>
                @if($order->technician->rating_avg)
                <span class="text-xs font-bold text-slate-700 dark:text-slate-200 shrink-0">
                    ★ {{ $order->technician->rating_avg }}
                </span>
                @endif
            </div>

            <div class="flex items-center gap-2.5">
                <a href="tel:{{ $order->technician->mobile }}"
                   class="flex-1 h-11 inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs transition active:scale-[0.99]">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>
                    </svg>
                    <span>تماس</span>
                </a>
                @if($order->canCustomerCancel())
                <button type="button" wire:click="openCancelModal"
                        class="h-11 px-4 rounded-xl bg-slate-100 hover:bg-rose-50 dark:bg-slate-800 dark:hover:bg-rose-500/15 text-slate-700 hover:text-rose-600 dark:text-slate-200 dark:hover:text-rose-300 font-bold text-xs transition active:scale-[0.98] shrink-0">
                    انصراف
                </button>
                @elseif(in_array($currentStatus, ['arrived', 'in_progress', 'invoice_pending'], true))
                <a href="tel:01132220000"
                   class="h-11 px-4 rounded-xl bg-slate-100 hover:bg-slate-200/80 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-bold text-xs inline-flex items-center justify-center transition shrink-0">
                    پشتیبانی
                </a>
                @endif
            </div>
        </div>
        @endif

        {{-- STATE 4: DIGITAL INVOICE --}}
        @if($order->invoice)
        <div class="pt-4 border-t border-slate-100 dark:border-slate-800/80 space-y-3">
            <div class="flex items-center justify-between">
                <span class="font-bold text-slate-900 dark:text-white text-xs sm:text-sm">فاکتور</span>
                <span class="text-[11px] font-bold {{ $order->invoice->payment_status->badgeClass() }} px-2.5 py-1 rounded-lg">
                    {{ $order->invoice->payment_status->label() }}
                </span>
            </div>

            <div class="space-y-2 text-xs">
                @foreach($order->invoice->items as $it)
                <div class="flex items-center justify-between text-slate-700 dark:text-slate-300">
                    <span>{{ $it->title }} ({{ $it->quantity }}x)</span>
                    <span class="font-bold text-slate-900 dark:text-white">{{ number_format($it->total_price / 10) }} تومان</span>
                </div>
                @endforeach

                <div class="flex items-center justify-between text-slate-600 dark:text-slate-300">
                    <span>ایاب و ذهاب</span>
                    <span class="font-bold text-slate-900 dark:text-white">{{ number_format($order->invoice->travel_fee / 10) }} تومان</span>
                </div>

                <div class="pt-3 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-between text-sm">
                    <span class="font-bold text-slate-900 dark:text-white">مبلغ کل</span>
                    <span class="font-black text-indigo-600 dark:text-indigo-300">{{ number_format($order->invoice->total_amount / 10) }} تومان</span>
                </div>
            </div>

            @if($order->invoice->payment_status->value === 'pending')
            <button type="button" wire:click="payAndApproveInvoice"
                    class="w-full h-11 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs sm:text-sm rounded-xl transition active:scale-[0.99]">
                پرداخت فاکتور
            </button>
            @elseif($order->invoice->payment_status->value === 'escrow_held')
            <button type="button" wire:click="confirmSatisfactionAndComplete"
                    class="w-full h-11 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs sm:text-sm rounded-xl transition active:scale-[0.99]">
                تأیید و تسویه
            </button>
            @elseif($order->invoice->payment_status->value === 'released' || $currentStatus === 'completed')
            <div class="pt-1 space-y-2.5 text-center">
                <div class="text-xs font-bold text-slate-900 dark:text-white">خدمت پایان یافت</div>
                <button type="button" wire:click="$dispatchTo('fieldservice::order-wizard', 'start-new-order')"
                        class="w-full h-11 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs transition active:scale-[0.99]">
                    ثبت سفارش جدید
                </button>
            </div>
            @endif
        </div>
        @endif
    @else
    <div class="py-6 text-center text-xs font-bold text-slate-700 dark:text-slate-200">سفارشی یافت نشد.</div>
    @endif

    {{-- Customer Cancellation Modal (Flat, Clean) --}}
    @if($showCancelModal && $order)
    <div class="fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4 font-sans select-none">
        <div class="w-full max-w-sm bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">انصراف از سفارش</h3>
                <button type="button" wire:click="closeCancelModal"
                        class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white transition">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>

            <div class="space-y-1.5 max-h-56 overflow-y-auto">
                @foreach($cancellationReasons as $reasonKey => $reasonLabel)
                <label class="flex items-center gap-3 px-3 py-2.5 rounded-xl transition cursor-pointer select-none text-xs {{ $cancelReason === $reasonKey ? 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 font-bold' : 'bg-slate-50 dark:bg-slate-800/70 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800' }}">
                    <input type="radio" wire:model.live="cancelReason" value="{{ $reasonKey }}" class="sr-only">
                    <span class="w-4 h-4 rounded-full border-2 flex items-center justify-center shrink-0 {{ $cancelReason === $reasonKey ? 'border-indigo-600 bg-indigo-600 dark:border-indigo-400 dark:bg-indigo-400' : 'border-slate-300 dark:border-slate-600' }}">
                        @if($cancelReason === $reasonKey)
                        <span class="w-1.5 h-1.5 rounded-full bg-white"></span>
                        @endif
                    </span>
                    <span class="leading-snug">{{ $reasonLabel }}</span>
                </label>
                @endforeach
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-300 mb-1.5">توضیحات (اختیاری)</label>
                <textarea wire:model="cancelNote" rows="2" placeholder="توضیح بیشتر..."
                          class="w-full px-3.5 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 text-xs text-slate-900 dark:text-white placeholder:text-slate-400 font-sans focus:outline-none focus:ring-2 focus:ring-indigo-500/40"></textarea>
            </div>

            <div class="flex items-center gap-2.5 pt-1">
                <button type="button" wire:click="confirmCustomerCancel"
                        class="flex-1 h-11 bg-rose-600 hover:bg-rose-700 active:scale-[0.99] text-white font-bold text-xs rounded-xl transition">
                    تأیید و لغو
                </button>
                <button type="button" wire:click="closeCancelModal"
                        class="h-11 px-4 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-bold text-xs rounded-xl transition">
                    بازگشت
                </button>
            </div>
        </div>
    </div>
    @endif
</div>
