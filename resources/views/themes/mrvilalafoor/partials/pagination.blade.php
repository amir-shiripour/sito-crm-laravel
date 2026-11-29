@if ($paginator->hasPages())
    @php
        $toPersian = fn ($val) => class_exists(\Morilog\Jalali\CalendarUtils::class)
            ? \Morilog\Jalali\CalendarUtils::convertNumbers((string) $val)
            : (string) $val;
    @endphp
    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="w-full flex flex-col sm:flex-row items-center justify-between gap-4 font-sans">
        {{-- Mobile Prev / Next --}}
        <div class="flex items-center justify-between w-full sm:hidden gap-3">
            @if ($paginator->onFirstPage())
                <span class="inline-flex items-center justify-center px-4 py-2 text-xs font-bold text-zinc-400 dark:text-zinc-600 bg-zinc-100/70 dark:bg-zinc-900 border border-[#ECECEE] dark:border-zinc-800 cursor-default rounded-xl">
                    {!! __('pagination.previous') !!}
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="inline-flex items-center justify-center px-4 py-2 text-xs font-bold text-zinc-700 dark:text-zinc-200 bg-white dark:bg-zinc-900 border border-[#ECECEE] dark:border-zinc-800 rounded-xl hover-border-theme-primary hover-text-theme-primary hover-bg-theme-light transition-colors shadow-2xs">
                    {!! __('pagination.previous') !!}
                </a>
            @endif

            <span class="text-xs font-bold text-zinc-500 dark:text-zinc-400">
                صفحه {{ $toPersian($paginator->currentPage()) }} از {{ $toPersian($paginator->lastPage()) }}
            </span>

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" class="inline-flex items-center justify-center px-4 py-2 text-xs font-bold text-zinc-700 dark:text-zinc-200 bg-white dark:bg-zinc-900 border border-[#ECECEE] dark:border-zinc-800 rounded-xl hover-border-theme-primary hover-text-theme-primary hover-bg-theme-light transition-colors shadow-2xs">
                    {!! __('pagination.next') !!}
                </a>
            @else
                <span class="inline-flex items-center justify-center px-4 py-2 text-xs font-bold text-zinc-400 dark:text-zinc-600 bg-zinc-100/70 dark:bg-zinc-900 border border-[#ECECEE] dark:border-zinc-800 cursor-default rounded-xl">
                    {!! __('pagination.next') !!}
                </span>
            @endif
        </div>

        {{-- Desktop Summary + Links --}}
        <div class="hidden sm:flex sm:flex-1 sm:items-center sm:justify-between gap-4">
            <div>
                <p class="text-xs sm:text-sm text-zinc-600 dark:text-zinc-400 leading-5 font-medium">
                    نمایش
                    @if ($paginator->firstItem())
                        <span class="font-black text-[#18181B] dark:text-zinc-100">{{ $toPersian($paginator->firstItem()) }}</span>
                        تا
                        <span class="font-black text-[#18181B] dark:text-zinc-100">{{ $toPersian($paginator->lastItem()) }}</span>
                    @else
                        {{ $toPersian($paginator->count()) }}
                    @endif
                    از
                    <span class="font-black text-[#18181B] dark:text-zinc-100">{{ $toPersian($paginator->total()) }}</span>
                    نتیجه
                </p>
            </div>

            <div>
                <span class="relative z-0 inline-flex items-center gap-1.5">
                    {{-- Previous Page Link --}}
                    @if ($paginator->onFirstPage())
                        <span aria-disabled="true" aria-label="{{ __('pagination.previous') }}">
                            <span class="inline-flex items-center justify-center w-9 h-9 text-sm font-bold text-zinc-300 dark:text-zinc-600 bg-zinc-50 dark:bg-zinc-900 border border-[#ECECEE] dark:border-zinc-800 cursor-default rounded-xl">
                                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd" />
                                </svg>
                            </span>
                        </span>
                    @else
                        <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="inline-flex items-center justify-center w-9 h-9 text-sm font-bold text-zinc-600 dark:text-zinc-300 bg-white dark:bg-zinc-900 border border-[#ECECEE] dark:border-zinc-800 rounded-xl hover-border-theme-primary hover-text-theme-primary hover-bg-theme-light transition-colors shadow-2xs" aria-label="{{ __('pagination.previous') }}">
                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd" />
                            </svg>
                        </a>
                    @endif

                    {{-- Pagination Elements --}}
                    @foreach ($elements as $element)
                        @if (is_string($element))
                            <span aria-disabled="true">
                                <span class="inline-flex items-center justify-center w-9 h-9 text-xs font-bold text-zinc-400 dark:text-zinc-500 cursor-default">{{ $element }}</span>
                            </span>
                        @endif

                        @if (is_array($element))
                            @foreach ($element as $page => $url)
                                @if ($page == $paginator->currentPage())
                                    <span aria-current="page">
                                        <span class="btn-theme-primary inline-flex items-center justify-center min-w-[2.25rem] h-9 px-3 text-xs font-black border rounded-xl cursor-default shadow-xs">
                                            {{ $toPersian($page) }}
                                        </span>
                                    </span>
                                @else
                                    <a href="{{ $url }}" class="inline-flex items-center justify-center min-w-[2.25rem] h-9 px-3 text-xs font-bold text-zinc-700 dark:text-zinc-300 bg-white dark:bg-zinc-900 border border-[#ECECEE] dark:border-zinc-800 rounded-xl hover-border-theme-primary hover-text-theme-primary hover-bg-theme-light transition-colors shadow-2xs" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">
                                        {{ $toPersian($page) }}
                                    </a>
                                @endif
                            @endforeach
                        @endif
                    @endforeach

                    {{-- Next Page Link --}}
                    @if ($paginator->hasMorePages())
                        <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="inline-flex items-center justify-center w-9 h-9 text-sm font-bold text-zinc-600 dark:text-zinc-300 bg-white dark:bg-zinc-900 border border-[#ECECEE] dark:border-zinc-800 rounded-xl hover-border-theme-primary hover-text-theme-primary hover-bg-theme-light transition-colors shadow-2xs" aria-label="{{ __('pagination.next') }}">
                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd" />
                            </svg>
                        </a>
                    @else
                        <span aria-disabled="true" aria-label="{{ __('pagination.next') }}">
                            <span class="inline-flex items-center justify-center w-9 h-9 text-sm font-bold text-zinc-300 dark:text-zinc-600 bg-zinc-50 dark:bg-zinc-900 border border-[#ECECEE] dark:border-zinc-800 cursor-default rounded-xl">
                                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd" />
                                </svg>
                            </span>
                        </span>
                    @endif
                </span>
            </div>
        </div>
    </nav>
@endif
