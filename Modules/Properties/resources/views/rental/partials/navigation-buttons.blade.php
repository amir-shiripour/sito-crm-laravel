@php
    $navLinks = $navigationLinks ?? [];
    $navTitle = $title ?? 'مسیریابی با:';
    $navCompact = !empty($compact);
@endphp

@if(!empty($navLinks))
    <div class="space-y-2 font-sans {{ $navCompact ? 'pt-2.5 border-t border-gray-200/70 dark:border-gray-700/70' : 'pt-1' }}">
        @if(!empty($navTitle))
            <span class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 font-sans">
                {{ $navTitle }}
            </span>
        @endif

        <div class="grid grid-cols-2 {{ count($navLinks) >= 4 ? 'sm:grid-cols-4' : (count($navLinks) === 3 ? 'sm:grid-cols-3' : 'sm:grid-cols-2') }} gap-2">
            @foreach($navLinks as $link)
                @php
                    $colorClasses = match($link['key'] ?? '') {
                        'google_maps' => 'bg-emerald-50/80 hover:bg-emerald-100/90 text-emerald-800 border-emerald-200/80 dark:bg-emerald-950/35 dark:hover:bg-emerald-950/60 dark:text-emerald-200 dark:border-emerald-800/50',
                        'balad' => 'bg-sky-50/80 hover:bg-sky-100/90 text-sky-800 border-sky-200/80 dark:bg-sky-950/35 dark:hover:bg-sky-950/60 dark:text-sky-200 dark:border-sky-800/50',
                        'neshan' => 'bg-indigo-50/80 hover:bg-indigo-100/90 text-indigo-800 border-indigo-200/80 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 dark:text-indigo-200 dark:border-indigo-500/30',
                        'waze' => 'bg-cyan-50/80 hover:bg-cyan-100/90 text-cyan-800 border-cyan-200/80 dark:bg-cyan-950/35 dark:hover:bg-cyan-950/60 dark:text-cyan-200 dark:border-cyan-800/50',
                        default => 'bg-slate-50 hover:bg-slate-100 text-slate-800 border-slate-200 dark:bg-slate-800/70 dark:hover:bg-slate-800 dark:text-slate-200 dark:border-slate-700',
                    };
                    $dotClasses = match($link['key'] ?? '') {
                        'google_maps' => 'bg-emerald-500 text-white',
                        'balad' => 'bg-sky-500 text-white',
                        'neshan' => 'bg-indigo-600 text-white',
                        'waze' => 'bg-cyan-500 text-white',
                        default => 'bg-slate-500 text-white',
                    };
                @endphp
                <a href="{{ $link['url'] }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="group flex items-center justify-center gap-2 {{ $navCompact ? 'px-2.5 py-2' : 'px-3 py-2.5' }} rounded-xl border text-xs font-bold transition-all active:scale-[0.98] shadow-2xs font-sans {{ $colorClasses }}">
                    <span class="w-5 h-5 rounded-lg flex items-center justify-center shrink-0 {{ $dotClasses }}">
                        @switch($link['key'] ?? '')
                            @case('google_maps')
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-6.5-5.6-6.5-10.5a6.5 6.5 0 1113 0C18.5 15.4 12 21 12 21z" />
                                    <circle cx="12" cy="10.5" r="2.2" fill="currentColor" stroke="none" />
                                </svg>
                                @break
                            @case('balad')
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7" />
                                </svg>
                                @break
                            @case('neshan')
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3l7 16-7-4-7 4 7-16z" />
                                </svg>
                                @break
                            @case('waze')
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1M5 17a2 2 0 104 0m-4 0a2 2 0 114 0m6 0a2 2 0 104 0m-4 0a2 2 0 114 0" />
                                </svg>
                                @break
                            @default
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                </svg>
                        @endswitch
                    </span>
                    <span class="truncate">{{ $link['label'] }}</span>
                </a>
            @endforeach
        </div>
    </div>
@endif
