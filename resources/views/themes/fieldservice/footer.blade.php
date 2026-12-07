<footer class="bg-white dark:bg-slate-950 border-t border-slate-200/80 dark:border-slate-800 font-sans">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 py-4 flex flex-col sm:flex-row items-center justify-between gap-2 text-[11px] text-slate-500 dark:text-slate-400">
        <span>© {{ date('Y') }} {{ $appName }}</span>
        <span>{{ $footerText ?? 'تمام حقوق محفوظ است.' }}</span>
    </div>
</footer>
