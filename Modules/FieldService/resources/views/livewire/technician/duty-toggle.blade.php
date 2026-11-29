<div class="font-sans select-none">
    @if($status === 'pending_approval')
    <button type="button" wire:click="toggleOnline"
            class="relative flex items-center gap-2 px-3 py-1.5 rounded-full border border-amber-500/40 bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 transition-all shadow-xs"
            title="حساب شما در انتظار بررسی و تایید مدارک است">
        <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
        <span class="text-xs font-bold tracking-tight">در انتظار تایید</span>
    </button>
    @else
    <button type="button" wire:click="toggleOnline"
            class="relative flex items-center gap-2 px-3.5 py-1.5 rounded-full border transition-all duration-200 active:scale-95 shadow-xs {{ $isOnline ? 'bg-emerald-50 dark:bg-emerald-500/15 border-emerald-300 dark:border-emerald-500/35 text-emerald-700 dark:text-emerald-300' : 'bg-slate-100 dark:bg-slate-800/95 border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:text-slate-900 dark:hover:text-white' }}">
        <div class="relative flex items-center justify-center">
            @if($isOnline)
            <span class="absolute w-3 h-3 rounded-full bg-emerald-400/40 animate-ping"></span>
            @endif
            <span class="w-2.5 h-2.5 rounded-full {{ $isOnline ? 'bg-emerald-500 dark:bg-emerald-400' : 'bg-slate-400 dark:bg-slate-500' }}"></span>
        </div>

        <span class="text-xs font-bold tracking-tight">
            {{ $isOnline ? 'آنلاین' : 'آفلاین' }}
        </span>
    </button>
    @endif
</div>
