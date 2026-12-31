@php
    use Modules\Clients\Entities\Client;
    use Modules\Tasks\Entities\Task;
    use Modules\Workflows\Entities\Workflow;
    use Morilog\Jalali\Jalalian;
    use Carbon\Carbon;
    use Modules\Services\App\Http\Models\Status;

    $title = 'نمایش ' . config('clients.labels.singular');

    /** @var Client $client */
    $statusObj   = optional($client->status);
    $statusLabel = $statusObj->label ?? 'بدون وضعیت';
    $statusKey   = $statusObj->key   ?? null;

    $statusBadgeClasses = match ($statusKey) {
        'new'        => 'bg-blue-50 text-blue-700 border-blue-100 dark:bg-blue-900/30 dark:text-blue-200 dark:border-blue-800',
        'active'     => 'bg-emerald-50 text-emerald-700 border-emerald-100 dark:bg-emerald-900/30 dark:text-emerald-200 dark:border-emerald-800',
        'pending'    => 'bg-amber-50 text-amber-700 border-amber-100 dark:bg-amber-900/30 dark:text-amber-200 dark:border-amber-800',
        'cancelled'  => 'bg-red-50 text-red-700 border-red-100 dark:bg-red-900/30 dark:text-red-200 dark:border-red-800',
        'blacklist'  => 'bg-gray-800 text-gray-100 border-gray-900 dark:bg-black dark:text-gray-100 dark:border-gray-900',
        default      => 'bg-gray-100 text-gray-600 border-gray-200 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600',
    };

    $clientCallsModule   = \App\Models\Module::where('slug', 'clientcalls')->first();
    $followUpsModule     = \App\Models\Module::where('slug', 'followups')->first();
    $bookingModule       = $bookingModule ?? \App\Models\Module::where('slug', 'booking')->first();
    $workflowsModule     = $workflowsModule ?? \App\Models\Module::where('slug', 'workflows')->first();
    $servicesModule      = \App\Models\Module::where('slug', 'services')->first();
    $walletModule        = $walletModule ?? \App\Models\Module::where('slug', 'wallet')->first();
    $propertiesModule    = $propertiesModule ?? \App\Models\Module::where('slug', 'properties')->first();
    $fieldServiceModule  = \App\Models\Module::where('slug', 'fieldservice')->first();

    $isDirectAdminActive = \Modules\Services\App\Http\Models\Order::isDirectAdminActive();
    $isDomainManagerActive = \Modules\Services\App\Http\Models\Order::isDomainManagerActive();

    $showServicesTab     = $servicesModule && $servicesModule->installed && $servicesModule->active;
    $showWalletTab       = ($walletModule && $walletModule->installed && $walletModule->active)
                        || (\Nwidart\Modules\Facades\Module::has('Wallet') && \Nwidart\Modules\Facades\Module::isEnabled('Wallet'));
    $showRentalTab       = (isset($isPropertiesActive) && $isPropertiesActive)
                        || ($propertiesModule && $propertiesModule->installed && $propertiesModule->active)
                        || (\Nwidart\Modules\Facades\Module::has('Properties') && \Nwidart\Modules\Facades\Module::isEnabled('Properties'));
    $showFieldServiceTab = ($fieldServiceModule && $fieldServiceModule->installed && $fieldServiceModule->active)
                        || (\Nwidart\Modules\Facades\Module::has('FieldService') && \Nwidart\Modules\Facades\Module::isEnabled('FieldService'));
    $showVisionTab       = class_exists(\Modules\Market\App\Support\VisionFeatureGate::class)
                        && \Modules\Market\App\Support\VisionFeatureGate::isActive();

    $clientBuildings = collect();
    $clientVendorPartner = null;
    if ($showFieldServiceTab && class_exists(\Modules\FieldService\App\Models\Building::class)) {
        $clientBuildings = \Modules\FieldService\App\Models\Building::with(['equipments', 'slaContracts'])->where('client_id', $client->id)->get();
        $clientVendorPartner = \Modules\FieldService\App\Models\VendorPartner::with('orders')->where('client_id', $client->id)->first();
    }

    $clientRentalBookings = $clientRentalBookings ?? collect([]);
    $clientRentalStats   = $clientRentalStats ?? ['total_count' => 0, 'active_count' => 0, 'completed_count' => 0, 'total_spent' => 0];

    $currency      = $currency ?? (class_exists(\Modules\Settings\Entities\Setting::class) ? (\Modules\Settings\Entities\Setting::where('key', 'currency')->value('value') ?? 'toman') : 'toman');
    $currencyLabel = $currency === 'rial' ? 'ریال' : 'تومان';

    $clientWallet        = $clientWallet ?? null;
    $clientWalletBalance = $clientWallet ? (float)$clientWallet->balance : 0;
    $walletCurrencyLabel = ($clientWallet && ($clientWallet->currency === 'rial' || $clientWallet->currency === 'IRR')) ? 'ریال' : $currencyLabel;

    $showWorkflowTab     = $workflowsModule && $workflowsModule->installed && $workflowsModule->active
                        && class_exists(Workflow::class)
                        && \Illuminate\Support\Facades\Schema::hasTable('workflows')
                        && isset($availableWorkflows)
                        && $availableWorkflows->isNotEmpty();

    $clientDomainsCount  = ($isDomainManagerActive && \Illuminate\Support\Facades\Schema::hasColumn('domain_records', 'client_id'))
                        ? \Modules\DomainManager\Entities\DomainRecord::where('client_id', $client->id)->count()
                        : 0;

    $clientAccountsCount = ($isDirectAdminActive && \Illuminate\Support\Facades\Schema::hasColumn('da_accounts', 'client_id'))
                        ? \Modules\DirectAdmin\Entities\DaAccount::where('client_id', $client->id)->count()
                        : 0;

    $hasDomains          = $clientDomainsCount > 0;
    $hasAccounts         = $clientAccountsCount > 0;

    $showDomainTab       = $isDomainManagerActive && $hasDomains;
    $showDirectAdminTab  = $isDirectAdminActive && $hasAccounts;

    $statusMap = [
        'planned' => ['label' => 'برنامه‌ریزی شده', 'class' => 'bg-blue-50 text-blue-700 border-blue-100 dark:bg-blue-900/40 dark:text-blue-200 dark:border-blue-700'],
        'done'    => ['label' => 'انجام شده', 'class' => 'bg-emerald-50 text-emerald-700 border-emerald-100 dark:bg-emerald-900/40 dark:text-emerald-200 dark:border-emerald-700'],
        'failed'  => ['label' => 'ناموفق', 'class' => 'bg-red-50 text-red-700 border-red-100 dark:bg-red-900/40 dark:text-red-200 dark:border-red-700'],
        'canceled'=> ['label' => 'لغو شده', 'class' => 'bg-gray-100 text-gray-600 border-gray-200 dark:bg-gray-700/60 dark:text-gray-200 dark:border-gray-600'],
    ];

    $faNum = function($str) {
        if (is_null($str)) return '';
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        return str_replace(range(0, 9), $persian, (string)$str);
    };

    $toJalali = function ($date) {
        if (!$date) return null;
        try {
            if ($date instanceof \Carbon\Carbon && $date->year < 1900) {
                return new Jalalian($date->year, $date->month, $date->day, $date->hour, $date->minute, $date->second);
            }
            if ($date instanceof \Carbon\Carbon) return Jalalian::fromCarbon($date);
            return Jalalian::fromDateTime($date);
        } catch (Exception $e) { return null; }
    };

    $billingCycleLabels = [
        'monthly'     => 'ماهانه',
        'quarterly'   => 'فصلی',
        'semi_annual' => 'شش ماهه',
        'annual'      => 'سالانه',
    ];

    $clientOrders = $clientOrders ?? collect([]);
    $clientInvoices = $clientInvoices ?? collect([]);

    $allStatuses = ($showServicesTab && class_exists(Status::class)) ? Status::whereIn('type', ['payment', 'invoice'])->get()->keyBy('name') : collect();
    $orderStatuses = $orderStatuses ?? (($showServicesTab && class_exists(Status::class)) ? Status::where('type', 'order')->orderBy('sort_order')->get() : collect([]));
    $clientOrderStats = $clientOrderStats ?? ['count' => 0, 'active' => 0, 'total' => 0, 'renewal_total' => 0];
    $clientInvoiceStats = $clientInvoiceStats ?? ['count' => 0, 'total' => 0, 'paid' => 0, 'due' => 0];
    $clientAccountingStats = $clientAccountingStats ?? ['documents_count' => 0, 'transactions_count' => 0, 'total_turnover' => 0, 'system_docs_count' => 0, 'manual_docs_count' => 0];
    $statCardClass = "rounded-3xl border p-5 flex items-center gap-5 overflow-hidden transition-all duration-300 hover:shadow-md";

    $schemaFieldsList    = isset($activeForm) && isset($activeForm->schema['fields']) ? $activeForm->schema['fields'] : [];
    $caseNotesFields     = collect($schemaFieldsList)->filter(function($f) {
        return ($f['type'] ?? '') === 'case_notes';
    });
    $showCaseNotesTab    = $caseNotesFields->isNotEmpty();
    $totalCaseNotesCount = 0;
    if ($showCaseNotesTab) {
        $totalCaseNotesCount = $caseNotesFields->sum(function($cnf) use ($client) {
            $raw = $client->meta[$cnf['id']] ?? [];
            if (is_string($raw)) {
                $raw = json_decode($raw, true) ?: [];
            }
            return is_array($raw) ? count($raw) : 0;
        });
    }
@endphp

@extends('layouts.user')
@section('title', $title)

@section('content')
    <div class="mx-auto max-w-full" x-data="{
        activeTab: 'general',
        showWorkflowTab: {{ $showWorkflowTab ? 'true' : 'false' }},
        caseNotesCount: {{ $totalCaseNotesCount }},
        init() {
            const hash = window.location.hash.substring(1);
            const urlParams = new URLSearchParams(window.location.search);
            let defaultTab = 'general';
            if (urlParams.has('orders_page')) defaultTab = 'orders';
            else if (urlParams.has('invoices_page') || urlParams.has('invoice_search') || urlParams.has('invoice_status_ids[]') || urlParams.has('invoice_status_ids') || urlParams.has('invoice_sort') || urlParams.has('invoice_dir') || urlParams.has('hide_canceled')) defaultTab = 'invoices';
            else if (urlParams.has('domains_page')) defaultTab = 'domains';
            else if (urlParams.has('hosting_page') || urlParams.has('directadmin_page')) defaultTab = 'directadmin';
            else if (urlParams.has('transactions_page')) defaultTab = 'transactions';

            const validTabs = ['general','appointments','laboratory','orders','invoices','rental_bookings','domains','directadmin','transactions','wallet'];
            if ({{ $showCaseNotesTab ? 'true' : 'false' }}) validTabs.push('case_notes');
            if ({{ !empty($isClientScheduleEnabled) ? 'true' : 'false' }}) validTabs.push('schedule');
            if (this.showWorkflowTab) validTabs.push('workflows');
            if ({{ $showFieldServiceTab ? 'true' : 'false' }}) validTabs.push('fieldservice');
            if ({{ $showVisionTab ? 'true' : 'false' }}) validTabs.push('vision');
            if (validTabs.includes(hash)) {
                this.activeTab = hash;
            } else if (defaultTab !== 'general') {
                this.activeTab = defaultTab;
            }
        },
        setTab(tab) {
            this.activeTab = tab;
            history.replaceState(null, '', '#' + tab);
        }
    }" x-init="init()"
       x-on:case-note-added.window="caseNotesCount++"
       x-on:case-note-deleted.window="caseNotesCount = Math.max(0, caseNotesCount - 1)"
       x-cloak>
        <div
            class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden mb-6">
            <div
                class="relative bg-gray-50/50 dark:bg-gray-900/30 border-b border-gray-200 dark:border-gray-700 p-6 sm:p-8">
                <div class="flex flex-col-2 sm:flex-row items-start sm:items-center justify-between gap-4">
                    <div class="flex items-center gap-4">
                        @php
                            $profilePhotoVal = null;
                            $schemaFieldsList = isset($activeForm) && isset($activeForm->schema['fields']) ? $activeForm->schema['fields'] : [];
                            foreach ($schemaFieldsList as $sf) {
                                if (($sf['type'] ?? '') === 'profile-photo' && !empty($client->meta[$sf['id'] ?? ''])) {
                                    $profilePhotoVal = $client->meta[$sf['id']];
                                    if (is_array($profilePhotoVal)) $profilePhotoVal = $profilePhotoVal[0] ?? null;
                                    break;
                                }
                            }
                        @endphp
                        @if($profilePhotoVal && Storage::disk('public')->exists($profilePhotoVal))
                            <img src="{{ Storage::disk('public')->url($profilePhotoVal) }}" alt="{{ $client->full_name }}"
                                 class="h-16 w-16 shrink-0 rounded-full object-cover ring-4 ring-white dark:ring-gray-800 shadow-md">
                        @else
                            <div
                                class="flex h-16 w-16 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-indigo-600 dark:bg-indigo-900/50 dark:text-indigo-300 text-2xl font-bold ring-4 ring-white dark:ring-gray-800">
                                {{ mb_substr($client->full_name, 0, 1) }}
                            </div>
                        @endif
                        <div>
                            <h1 class="text-xl font-bold text-gray-900 dark:text-white">{{ $client->full_name }}</h1>
                            <div class="mt-1 flex flex-wrap items-center gap-2 text-xs sm:text-sm">
                                <div class="flex items-center gap-1 text-gray-500 dark:text-gray-400 font-mono">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                              d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                    </svg>
                                    <span>{{ $client->username }}</span>
                                </div>
                                <span
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full border text-xs font-medium {{ $statusBadgeClasses }}">
                                    <span class="w-1.5 h-1.5 rounded-full bg-current/40"></span>{{ $statusLabel }}
                                </span>

                                @if($showWalletTab)
                                    <button type="button"
                                            @click="setTab('wallet')"
                                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full border text-xs font-bold bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800/80 dark:hover:bg-emerald-900/50 transition-all cursor-pointer shadow-xs active:scale-95"
                                            title="مشاهده پرونده و تراکنش‌های کیف پول">
                                        <svg class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                                        </svg>
                                        <span>موجودی کیف پول:</span>
                                        <span class="font-black tabular-nums">{{ $faNum(number_format($clientWalletBalance)) }}</span>
                                        <span class="text-[10px]">{{ $walletCurrencyLabel }}</span>
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('user.clients.index') }}"
                           class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white border border-gray-200 text-sm font-medium text-gray-600 hover:bg-gray-50 hover:text-gray-800 transition-all dark:bg-gray-700 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-600">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                      d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                            </svg>
                            <span>بازگشت</span>
                        </a>
                        @can('clients.edit')
                            <a href="{{ route('user.clients.edit', $client) }}"
                               class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700 hover:shadow-lg hover:shadow-indigo-500/30 transition-all">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                          d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                </svg>
                                <span>ویرایش</span>
                            </a>
                            <a href="{{ route('user.clients.portal-login', $client) }}" target="_blank"
                               class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-emerald-600 text-white text-sm font-medium hover:bg-emerald-700 hover:shadow-lg hover:shadow-emerald-500/30 transition-all">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                          d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                </svg>
                                <span>ورود به پنل {{config('clients.labels.singular')}}</span>
                            </a>
                        @endcan
                        @if($clientCallsModule && $clientCallsModule->installed && $clientCallsModule->active)
                            @can('client-calls.view')
                                <a href="{{ route('user.clients.calls.index', $client) }}"
                                   class="inline-flex items-center gap-1 px-4 py-2 rounded-xl bg-sky-600 text-white text-sm font-medium hover:bg-sky-700 transition-all">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                              d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                                    </svg>
                                    <span>تماس‌ها</span>
                                </a>
                            @endcan
                        @endif
                        @if($followUpsModule && $followUpsModule->installed && $followUpsModule->active)
                            @can('followups.create')
                                <a href="{{ route('user.followups.create', ['related_type' => Task::RELATED_TYPE_CLIENT, 'related_id' => $client->id]) }}"
                                   class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-amber-500 text-white text-sm font-medium hover:bg-amber-600 transition-all">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                              d="M12 4v16m8-8H4"/>
                                    </svg>
                                    <span>پیگیری جدید</span>
                                </a>
                            @endcan
                        @endif
                        @if(isset($isBookingQueueEnabled) && $isBookingQueueEnabled)
                            <button type="button"
                                    @click="$dispatch('open-waitlist-modal', { clientId: {{ $client->id }} })"
                                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-amber-600 text-white text-sm font-medium hover:bg-amber-700 hover:shadow-lg hover:shadow-amber-600/30 transition-all cursor-pointer">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <span>قرار دادن در صف انتظار</span>
                            </button>
                        @endif
                    </div>
                </div>
            </div>
            <div
                class="flex flex-wrap gap-1.5 p-3 bg-gray-50/50 dark:bg-gray-900/30 border-b border-gray-200 dark:border-gray-700">
                {{-- Tab 1: General --}}
                <button @click="setTab('general')"
                        :class="activeTab === 'general' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-500/25' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/50'"
                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all duration-200 active:scale-95">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                    </svg>
                    اطلاعات عمومی
                </button>

                @if($showCaseNotesTab)
                    {{-- Tab: Case Notes (ثبت/یادداشت پرونده) --}}
                    @php
                        $tabCaseNotesTitle = $caseNotesFields->count() === 1 
                            ? ($caseNotesFields->first()['label'] ?? 'ثبت/یادداشت پرونده') 
                            : 'ثبت/یادداشت پرونده';
                    @endphp
                    <button @click="setTab('case_notes')"
                            :class="activeTab === 'case_notes' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-500/25' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/50'"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all duration-200 active:scale-95 font-sans">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
                        </svg>
                        <span>{{ $tabCaseNotesTitle }}</span>
                        <span
                            :class="activeTab === 'case_notes' ? 'bg-white/20 text-white' : 'bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300'"
                            class="inline-flex items-center justify-center min-w-5.5 h-5 px-1.5 rounded-full text-[10px] font-black font-sans"
                            x-text="caseNotesCount">
                            {{ $faNum($totalCaseNotesCount) }}
                        </span>
                    </button>
                @endif

                @if($bookingModule && $bookingModule->installed && $bookingModule->active)
                    {{-- Tab: Appointments (نوبت‌ها) --}}
                    <button @click="setTab('appointments')"
                            :class="activeTab === 'appointments' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-500/25' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/50'"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all duration-200 active:scale-95">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                        نوبت‌ها
                        <span
                            :class="activeTab === 'appointments' ? 'bg-white/20 text-white' : 'bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300'"
                            class="inline-flex items-center justify-center min-w-5.5 h-5 px-1.5 rounded-full text-[10px] font-black">
                            {{ isset($clientAppointments) ? $faNum($clientAppointments->count()) : '۰' }}
                        </span>
                    </button>

                    @if(!empty($isClientScheduleEnabled))
                    {{-- Tab: Weekly Schedule (برنامه زمانی هفتگی) --}}
                    <button @click="setTab('schedule')"
                            :class="activeTab === 'schedule' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-500/25' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/50'"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all duration-200 active:scale-95">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        برنامه زمانی هفتگی
                        @if(isset($clientWeeklySchedule) && $clientWeeklySchedule)
                            <span class="w-2 h-2 rounded-full bg-emerald-400 dark:bg-emerald-400" title="برنامه هفتگی تنظیم شده است"></span>
                        @else
                            <span class="w-1.5 h-1.5 rounded-full bg-gray-300 dark:bg-gray-600" title="تنظیم نشده"></span>
                        @endif
                    </button>
                    @endif

                    {{-- Tab: Laboratory Orders (سفارشات لابراتوار) --}}
                    @if(\Modules\Booking\Entities\BookingSetting::isLaboratoryEnabled() && auth()->user()?->can('booking.laboratory.access'))
                    <button @click="setTab('laboratory')"
                            :class="activeTab === 'laboratory' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-500/25' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/50'"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all duration-200 active:scale-95">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/>
                        </svg>
                        سفارشات لابراتوار
                        <span
                            :class="activeTab === 'laboratory' ? 'bg-white/20 text-white' : 'bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300'"
                            class="inline-flex items-center justify-center min-w-5.5 h-5 px-1.5 rounded-full text-[10px] font-black">
                            {{ isset($clientLabOrders) ? $faNum($clientLabOrders->count()) : '۰' }}
                        </span>
                    </button>
                    @endif
                @endif

                @if($showWorkflowTab)
                    {{-- Tab 2: Workflows (سفر کلاینت/بیمار) --}}
                    <button @click="setTab('workflows')"
                            :class="activeTab === 'workflows' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-500/25' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/50'"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all duration-200 active:scale-95">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M9 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                        </svg>
                        {{ 'سفر ' . config('clients.labels.singular') }}
                    </button>
                @endif

                @if($showServicesTab)
                {{-- Tab 2: Orders --}}
                <button @click="setTab('orders')"
                        :class="activeTab === 'orders' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-500/25' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/50'"
                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all duration-200 active:scale-95">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                    </svg>
                    سفارشات و سرویس‌ها
                    <span
                        :class="activeTab === 'orders' ? 'bg-white/20 text-white' : 'bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300'"
                        class="inline-flex items-center justify-center min-w-5.5 h-5 px-1.5 rounded-full text-[10px] font-black">
                    {{ $faNum($clientOrderStats['count'] ?? ($clientOrders instanceof \Illuminate\Pagination\AbstractPaginator ? $clientOrders->total() : $clientOrders->count())) }}
                </span>
                </button>

                {{-- Tab 3: Invoices --}}
                <button @click="setTab('invoices')"
                        :class="activeTab === 'invoices' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-500/25' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/50'"
                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all duration-200 active:scale-95">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                    فاکتورها
                    <span
                        :class="activeTab === 'invoices' ? 'bg-white/20 text-white' : 'bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300'"
                        class="inline-flex items-center justify-center min-w-5.5 h-5 px-1.5 rounded-full text-[10px] font-black">
                    {{ $faNum($clientInvoiceStats['count'] ?? ($clientInvoices instanceof \Illuminate\Pagination\AbstractPaginator ? $clientInvoices->total() : $clientInvoices->count())) }}
                    </span>
                </button>
                @endif

                @if($showRentalTab)
                    {{-- Tab: Rental Bookings (رزروهای اقامتگاهی) --}}
                    <button @click="setTab('rental_bookings')"
                            :class="activeTab === 'rental_bookings' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-500/25' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/50'"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all duration-200 active:scale-95">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                        </svg>
                        رزروهای اقامتگاهی
                        <span
                            :class="activeTab === 'rental_bookings' ? 'bg-white/20 text-white' : 'bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300'"
                            class="inline-flex items-center justify-center min-w-5.5 h-5 px-1.5 rounded-full text-[10px] font-black">
                            {{ $faNum($clientRentalStats['total_count'] ?? $clientRentalBookings->count()) }}
                        </span>
                    </button>
                @endif

                @if(isset($accountingModule) && $accountingModule && $accountingModule->installed && $accountingModule->active)
                    {{-- Tab: Accounting Transactions --}}
                    <button @click="setTab('transactions')"
                            :class="activeTab === 'transactions' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-500/25' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/50'"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all duration-200 active:scale-95">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        تراکنش‌های مالی
                        <span :class="activeTab === 'transactions' ? 'bg-white/20 text-white' : 'bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300'"
                              class="inline-flex items-center justify-center min-w-5.5 h-5 px-1.5 rounded-full text-[10px] font-black">
                            {{ isset($accountingDocuments) ? $faNum($accountingDocuments->count()) : '0' }}
                        </span>
                    </button>
                @endif

                @if($showDomainTab)
                    {{-- Tab: Domains --}}
                    <button @click="setTab('domains')"
                            :class="activeTab === 'domains' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-500/25' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/50'"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all duration-200 active:scale-95">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"/>
                        </svg>
                        دامنه‌ها
                        <span :class="activeTab === 'domains' ? 'bg-white/20 text-white' : 'bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300'"
                              class="inline-flex items-center justify-center min-w-5.5 h-5 px-1.5 rounded-full text-[10px] font-black">
                            {{ $faNum($clientDomainsCount) }}
                        </span>
                    </button>
                @endif

                @if($showDirectAdminTab)
                    {{-- Tab: DirectAdmin Hosting --}}
                    <button @click="setTab('directadmin')"
                            :class="activeTab === 'directadmin' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-500/25' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/50'"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all duration-200 active:scale-95">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2"/>
                        </svg>
                        هاستینگ
                        <span :class="activeTab === 'directadmin' ? 'bg-white/20 text-white' : 'bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300'"
                              class="inline-flex items-center justify-center min-w-5.5 h-5 px-1.5 rounded-full text-[10px] font-black">
                            {{ $faNum($clientAccountsCount) }}
                        </span>
                    </button>
                @endif

                @if($showWalletTab)
                    {{-- Tab: Wallet (کیف پول) --}}
                    <button @click="setTab('wallet')"
                            :class="activeTab === 'wallet' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-500/25' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/50'"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all duration-200 active:scale-95">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                        </svg>
                        کیف پول
                        <span :class="activeTab === 'wallet' ? 'bg-white/20 text-white' : 'bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300'"
                              class="inline-flex items-center justify-center min-w-5.5 h-5 px-1.5 rounded-full text-[10px] font-black">
                            {{ isset($clientWalletTransactionsCount) ? $faNum($clientWalletTransactionsCount) : '۰' }}
                        </span>
                    </button>
                @endif

                @if($showVisionTab)
                    {{-- Tab: Vision ERP --}}
                    <button @click="setTab('vision')"
                            :class="activeTab === 'vision' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-500/25' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/50'"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all duration-200 active:scale-95">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 9l3 3-3 3m5 0h3M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                        ویژن ERP
                    </button>
                @endif

                @if($showFieldServiceTab)
                    {{-- Tab: Field Service & B2B Passport --}}
                    <button @click="setTab('fieldservice')"
                            :class="activeTab === 'fieldservice' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-500/25' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/50'"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all duration-200 active:scale-95">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                        </svg>
                        خدمات فنی و ساختمان
                        @if($clientBuildings->count() > 0 || $clientVendorPartner)
                            <span :class="activeTab === 'fieldservice' ? 'bg-white/20 text-white' : 'bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300'"
                                  class="inline-flex items-center justify-center min-w-5.5 h-5 px-1.5 rounded-full text-[10px] font-black">
                                {{ $faNum($clientBuildings->count() + ($clientVendorPartner ? 1 : 0)) }}
                            </span>
                        @endif
                    </button>
                @endif
            </div>

            {{-- ================= General Tab (Complete) ================= --}}
            <div x-show="activeTab === 'general'" x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" class="p-6 sm:p-8">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

                    {{-- Left column --}}
                    <div class="lg:col-span-2 space-y-8">

                        {{-- Contact info --}}
                        <section>
                            <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
                                <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span> اطلاعات تماس
                            </h3>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div
                                    class="p-4 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-100 dark:border-gray-700/50">
                                    <div class="text-xs text-gray-500 dark:text-gray-400 mb-1">ایمیل</div>
                                    <div
                                        class="font-medium text-gray-900 dark:text-gray-200 dir-ltr break-all flex items-center gap-2">
                                        @if($client->email)
                                            <svg class="w-4 h-4 text-gray-400" fill="none" viewBox="0 0 24 24"
                                                 stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                      d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                                            </svg>
                                            {{ $client->email }}
                                        @else
                                            <span class="text-gray-400 italic">—</span>
                                        @endif
                                    </div>
                                </div>
                                <div
                                    class="p-4 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-100 dark:border-gray-700/50">
                                    <div class="text-xs text-gray-500 dark:text-gray-400 mb-1">تلفن تماس</div>
                                    <div
                                        class="font-medium text-gray-900 dark:text-gray-200 dir-ltr text-right flex items-center justify-end gap-2">
                                        @if($client->phone)
                                            {{ $client->phone }}
                                            <svg class="w-4 h-4 text-gray-400" fill="none" viewBox="0 0 24 24"
                                                 stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                      d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                                            </svg>
                                        @else
                                            <span class="text-gray-400 italic">—</span>
                                        @endif
                                    </div>
                                </div>
                                @if($client->national_code)
                                    <div
                                        class="p-4 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-100 dark:border-gray-700/50">
                                        <div class="text-xs text-gray-500 dark:text-gray-400 mb-1">کد ملی</div>
                                        <div
                                            class="font-medium text-gray-900 dark:text-gray-200 dir-ltr text-right flex items-center justify-end gap-2">
                                            {{ $client->national_code }}
                                            <svg class="w-4 h-4 text-gray-400" fill="none" viewBox="0 0 24 24"
                                                 stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                      d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0c0 .884-.5 2-2 2h4c-1.5 0-2-1.116-2-2z"/>
                                            </svg>
                                        </div>
                                    </div>
                                @endif
                                @if($client->case_number)
                                    <div
                                        class="p-4 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-100 dark:border-gray-700/50">
                                        <div class="text-xs text-gray-500 dark:text-gray-400 mb-1">شماره پرونده</div>
                                        <div
                                            class="font-medium text-gray-900 dark:text-gray-200 dir-ltr text-right flex items-center justify-end gap-2">
                                            {{ $client->case_number }}
                                            <svg class="w-4 h-4 text-gray-400" fill="none" viewBox="0 0 24 24"
                                                 stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                      d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                            </svg>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </section>

                        {{-- Active Waitlists for this client (Only if Booking Queue and Form Builder Field is enabled) --}}
                        @if(isset($isBookingQueueEnabled) && $isBookingQueueEnabled && isset($clientWaitlists) && $clientWaitlists->isNotEmpty() && auth()->user()?->can('booking.queue.access'))
                            <section>
                                <div class="flex items-center justify-between mb-4">
                                    <h3 class="text-sm font-semibold text-gray-900 dark:text-white flex items-center gap-2">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span> صف‌های انتظار فعال این {{ config('clients.labels.singular', 'مراجع') }}
                                    </h3>
                                    <span class="text-xs font-bold px-2.5 py-1 rounded-lg bg-amber-100 dark:bg-amber-900/50 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800">
                                        {{ $faNum($clientWaitlists->count()) }} صف فعال
                                    </span>
                                </div>
                                <div class="space-y-3">
                                    @foreach($clientWaitlists as $cw)
                                        @php
                                            $rank = $cw->queue_rank ?? $cw->position ?? 1;
                                            $prefDate = $cw->preferred_date ? $toJalali($cw->preferred_date) : null;
                                            $prefDateStr = $prefDate instanceof \Morilog\Jalali\Jalalian ? $prefDate->format('Y/m/d') : ($cw->preferred_date ? substr((string)$cw->preferred_date, 0, 10) : 'اولین وقت خالی');
                                        @endphp
                                        <div class="p-4 rounded-2xl bg-amber-50/60 dark:bg-amber-950/30 border border-amber-200/80 dark:border-amber-800/60 shadow-2xs space-y-3 hover:border-amber-300 dark:hover:border-amber-700 transition-colors">
                                            <div class="flex items-center justify-between flex-wrap gap-2">
                                                <div class="flex items-center gap-2">
                                                    @if($rank == 1)
                                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300 font-black text-xs border border-emerald-300 dark:border-emerald-700 shadow-2xs">
                                                            <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                                            ⚡ نفر اول در صف (نوبت بعدی)
                                                        </span>
                                                    @else
                                                        <span class="inline-flex items-center gap-1 px-3 py-1 rounded-xl bg-amber-100 dark:bg-amber-900/60 text-amber-900 dark:text-amber-200 font-black text-xs border border-amber-300 dark:border-amber-700">
                                                            موقعیت در صف: نفر {{ $faNum($rank) }}
                                                        </span>
                                                    @endif

                                                    <span class="text-xs font-bold px-2.5 py-1 rounded-lg {{ $cw->status === 'notified' ? 'bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-200' : ($cw->status === 'in_progress' ? 'bg-purple-100 text-purple-800 dark:bg-purple-900/50 dark:text-purple-200' : 'bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-gray-300') }}">
                                                        {{ $cw->status_label ?? 'در انتظار' }}
                                                    </span>
                                                </div>

                                                <div class="flex items-center gap-2">
                                                    @if(Route::has('user.booking.appointments.create') && (auth()->user()?->can('booking.appointments.create') || auth()->user()?->can('booking.appointments.manage')))
                                                        <a href="{{ route('user.booking.appointments.create', ['waitlist_id' => $cw->id, 'client_id' => $client->id]) }}"
                                                           class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition shadow-xs">
                                                            <span>ثبت نوبت ↵</span>
                                                        </a>
                                                    @endif
                                                    @if(Route::has('user.booking.waitlist.index') && auth()->user()?->can('booking.queue.access'))
                                                        <a href="{{ route('user.booking.waitlist.index') }}"
                                                           class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-300 text-xs font-medium hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                                            <span>مشاهده در لیست صف</span>
                                                        </a>
                                                    @endif
                                                </div>
                                            </div>

                                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs text-gray-700 dark:text-gray-300 pt-2.5 border-t border-amber-200/50 dark:border-amber-800/40">
                                                <div class="flex items-center gap-1.5">
                                                    <span class="text-gray-500 dark:text-gray-400">🛎️ سرویس:</span>
                                                    <span class="font-bold text-gray-900 dark:text-gray-100">{{ $cw->service?->name ?? 'صف عمومی' }}</span>
                                                </div>
                                                <div class="flex items-center gap-1.5">
                                                    <span class="text-gray-500 dark:text-gray-400">👤 {{ config('booking.labels.provider', 'ارائه‌دهنده') }}:</span>
                                                    <span class="font-bold text-gray-900 dark:text-gray-100">{{ $cw->provider?->name ?? 'عمومی / هر ارائه‌دهنده' }}</span>
                                                </div>
                                                <div class="flex items-center gap-1.5">
                                                    <span class="text-gray-500 dark:text-gray-400">📅 تاریخ درخواستی:</span>
                                                    <span class="font-bold text-gray-900 dark:text-gray-100 dir-ltr text-right">{{ $faNum($prefDateStr) }}</span>
                                                </div>
                                            </div>

                                            @if($cw->notes)
                                                <div class="text-xs text-gray-600 dark:text-gray-400 bg-white/70 dark:bg-gray-900/40 p-2.5 rounded-xl border border-amber-100 dark:border-amber-900/30">
                                                    <span class="font-bold text-gray-700 dark:text-gray-300">📝 یادداشت:</span> {{ $cw->notes }}
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </section>
                        @endif

                        {{-- Notes --}}
                        @if($client->notes)
                            <section>
                                <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-3 flex items-center gap-2">
                                    <span class="w-1.5 h-1.5 rounded-full bg-yellow-500"></span> یادداشت‌ها
                                </h3>
                                <div
                                    class="p-4 rounded-xl bg-yellow-50 border border-yellow-100 text-yellow-900 dark:bg-yellow-900/20 dark:border-yellow-900/30 dark:text-yellow-200 text-sm leading-relaxed whitespace-pre-wrap">
                                    {{ $client->notes }}
                                </div>
                            </section>
                        @endif

                        {{-- Quick calls --}}
                        @if($clientCallsModule && $clientCallsModule->installed && $clientCallsModule->active)
                            @can('client-calls.view')
                                @if($client->calls->count())
                                    <div x-data="{ open: true }"
                                         class="bg-gray-50 dark:bg-gray-900/30 rounded-xl border border-gray-100 dark:border-gray-700/50 p-5 space-y-4">
                                        <h3 class="text-sm font-semibold cursor-pointer text-gray-900 dark:text-white mb-0 flex items-center gap-2"
                                            @click="open = !open">
                                            <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span> تاریخچه سریع
                                            تماس‌ها
                                        </h3>
                                        <div x-show="open" x-collapse class="space-y-3 mt-4">
                                            @foreach($client->calls->sortByDesc('call_date')->take(3) as $call)
                                                @php
                                                    $statusKey  = $call->status ?? 'unknown';
                                                    $statusInfo = $statusMap[$statusKey] ?? ['label' => 'نامشخص', 'class' => 'bg-gray-100 text-gray-600 border-gray-200 dark:bg-gray-700/60 dark:text-gray-200 dark:border-gray-600'];
                                                    $dateText   = $call->call_date ? Jalalian::fromCarbon($call->call_date)->format('Y/m/d') : '—';
                                                    $timeText   = $call->call_time ? \Carbon\Carbon::parse($call->call_time)->format('H:i') : '—';
                                                @endphp
                                                <div
                                                    class="p-4 rounded-xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700/50">
                                                    <div class="flex items-center justify-between mb-2">
                                                        <span
                                                            class="inline-flex items-center px-3 py-1 rounded-full border text-xs {{ $statusInfo['class'] }}">{{ $statusInfo['label'] }}</span>
                                                        <span class="text-sm text-gray-500 dark:text-gray-400 dir-ltr">{{ $dateText }} - {{ $timeText }}</span>
                                                    </div>
                                                    @if($call->reason)
                                                        <div class="text-sm text-gray-700 dark:text-gray-300"><span
                                                                class="font-semibold">علت:</span> {{ $call->reason }}
                                                        </div>
                                                    @endif
                                                    @if($call->result)
                                                        <div
                                                            class="text-sm text-gray-500 dark:text-gray-400 mt-2 line-clamp-2">
                                                            <span
                                                                class="font-semibold">نتیجه:</span> {{ $call->result }}
                                                        </div>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            @endcan
                        @endif

                        {{-- Quick follow-ups --}}
                        @if($followUpsModule && $followUpsModule->installed && $followUpsModule->active)
                            @can('followups.view')
                                @php
                                    $followUpsQuick      = $client->followUps->take(3);
                                    $taskStatusOptions   = Task::statusOptions();
                                    $taskPriorityOptions = Task::priorityOptions();
                                @endphp
                                @if($followUpsQuick->count())
                                    <div x-data="{ openFU: true }"
                                         class="bg-gray-50 dark:bg-gray-900/30 rounded-xl border border-gray-100 dark:border-gray-700/50 p-5 space-y-4">
                                        <div class="flex items-center justify-between cursor-pointer mb-0"
                                             @click="openFU = !openFU">
                                            <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-0 flex items-center gap-2">
                                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span> تاریخچه سریع
                                                پیگیری‌ها
                                            </h3>
                                            <span class="text-xs text-gray-500 dark:text-gray-400">{{ $followUpsQuick->count() }} مورد اخیر</span>
                                        </div>
                                        <div x-show="openFU" x-collapse class="space-y-3 mt-4">
                                            @foreach($followUpsQuick as $fu)
                                                @php
                                                    $statusLabel   = $taskStatusOptions[$fu->status] ?? $fu->status;
                                                    $priorityLabel = $taskPriorityOptions[$fu->priority] ?? $fu->priority;
                                                    $dueText       = $fu->due_at ? Jalalian::fromCarbon($fu->due_at)->format('Y/m/d') : '—';
                                                @endphp
                                                <div
                                                    class="p-4 rounded-xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700/50">
                                                    <div class="flex items-start justify-between gap-3 mb-2">
                                                        <div class="flex flex-wrap items-center gap-1.5">
                                                            <span
                                                                class="inline-flex items-center px-3 py-1 rounded-full border text-xs {{ $fu->status === Task::STATUS_DONE ? 'bg-emerald-50 text-emerald-700 border-emerald-100 dark:bg-emerald-900/40 dark:text-emerald-200 dark:border-emerald-700' : 'bg-amber-50 text-amber-700 border-amber-100 dark:bg-amber-900/40 dark:text-amber-200 dark:border-amber-700' }}">{{ $statusLabel }}</span>
                                                            <span
                                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full border text-[11px] @if($fu->priority === Task::PRIORITY_HIGH || $fu->priority === Task::PRIORITY_CRITICAL) bg-red-50 text-red-700 border-red-100 dark:bg-red-900/40 dark:text-red-200 dark:border-red-700 @elseif($fu->priority === Task::PRIORITY_MEDIUM) bg-amber-50 text-amber-700 border-amber-100 dark:bg-amber-900/40 dark:text-amber-200 dark:border-amber-700 @else bg-gray-100 text-gray-600 border-gray-200 dark:bg-gray-700/60 dark:text-gray-200 dark:border-gray-600 @endif">{{ $priorityLabel }}</span>
                                                        </div>
                                                        <div
                                                            class="text-xs text-gray-500 dark:text-gray-400 text-left dir-ltr">{{ $dueText }}</div>
                                                    </div>
                                                    <div
                                                        class="text-sm font-medium text-gray-900 dark:text-gray-100 truncate">{{ $fu->title }}</div>
                                                    @if($fu->description)
                                                        <div
                                                            class="mt-1 text-sm text-gray-600 dark:text-gray-300 line-clamp-2">{{ $fu->description }}</div>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            @endcan
                        @endif
                    </div>

                    {{-- Right column: Custom fields --}}
                    <div
                        class="lg:col-span-1 border-t lg:border-t-0 lg:border-r border-gray-100 dark:border-gray-700 lg:pr-8 pt-8 lg:pt-0">
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> اطلاعات تکمیلی
                        </h3>
                        @php
                            $schemaFields     = isset($activeForm) && isset($activeForm->schema['fields']) ? $activeForm->schema['fields'] : [];
                            $systemFieldIds   = ['full_name','phone','email','national_code','case_number','notes','status_id','password'];
                            $customMetaFields = collect($schemaFields)->filter(function($f) use ($client, $systemFieldIds) {
                                $fid = $f['id'] ?? null;
                                if (!$fid || in_array($fid, $systemFieldIds, true)) return false;
                                if (($f['type'] ?? '') === 'case_notes') return false;
                                return isset($client->meta[$fid]) && $client->meta[$fid] !== '' && $client->meta[$fid] !== [];
                            });
                            $caseNotesFields  = collect($schemaFields)->filter(function($f) {
                                return ($f['type'] ?? '') === 'case_notes';
                            });
                        @endphp
                        @if($customMetaFields->isNotEmpty())
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                @foreach($customMetaFields as $fieldDef)
                                    @php
                                        $k = $fieldDef['id']; $v = $client->meta[$k];
                                        $fieldLabel = $fieldDef['label'] ?? $k;
                                        $fieldType  = $fieldDef['type'] ?? 'text';
                                        $options    = [];
                                        $optsJson   = $fieldDef['options_json'] ?? '';
                                        if (is_string($optsJson) && trim($optsJson) !== '') {
                                            $decodedOpts = json_decode($optsJson, true);
                                            if (is_array($decodedOpts)) { $options = $decodedOpts; }
                                            else {
                                                $lines = array_filter(array_map('trim', explode("\n", $optsJson)));
                                                foreach ($lines as $line) {
                                                    if (str_contains($line, ':')) { [$okey, $oval] = array_map('trim', explode(':', $line, 2)); $options[$okey] = $oval; }
                                                    else { $options[$line] = $line; }
                                                }
                                            }
                                        }
                                        $getDisplayVal = function($val) use ($options) {
                                            $valStr = (string)$val;
                                            if (isset($options[$valStr])) return $options[$valStr];
                                            $flipped = array_flip($options);
                                            if (isset($flipped[$valStr])) return $valStr;
                                            return $val;
                                        };
                                    @endphp
                                    <div
                                        class="p-3 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-100 dark:border-gray-700/50">
                                        <div
                                            class="text-xs text-gray-500 dark:text-gray-400 mb-1">{{ $fieldLabel }}</div>
                                        <div class="text-sm font-medium text-gray-900 dark:text-gray-200 break-words">
                                            @if($fieldType === 'file' || $fieldType === 'profile-photo')
                                                @php
                                                    $files = [];
                                                    if (is_array($v)) { $files = $v; } else {
                                                        $decoded = json_decode($v, true);
                                                        if (is_array($decoded)) { $files = $decoded; } elseif (!empty($v)) { $files = [$v]; }
                                                    }
                                                @endphp
                                                @if(empty($files))
                                                    <span class="text-gray-400">—</span>
                                                @else
                                                    <div class="flex flex-wrap gap-2 mt-1">
                                                        @foreach($files as $file)
                                                            @php
                                                                $fileUrl  = Storage::disk('public')->url($file);
                                                                $fileName = basename($file);
                                                                $isImg    = in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), ['jpg','jpeg','png','gif','webp','svg']);
                                                            @endphp
                                                            <a href="{{ $fileUrl }}" target="_blank"
                                                               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white border border-gray-200 text-xs font-medium text-gray-700 hover:text-indigo-600 hover:border-indigo-300 transition-colors dark:bg-gray-800 dark:border-gray-600 dark:text-gray-300 dark:hover:text-indigo-400 shadow-sm">
                                                                @if($isImg)
                                                                    <svg class="w-4 h-4 text-emerald-500" fill="none"
                                                                         viewBox="0 0 24 24" stroke="currentColor">
                                                                        <path stroke-linecap="round"
                                                                              stroke-linejoin="round" stroke-width="2"
                                                                              d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                                                    </svg>
                                                                @else
                                                                    <svg class="w-4 h-4 text-indigo-500" fill="none"
                                                                         viewBox="0 0 24 24" stroke="currentColor">
                                                                        <path stroke-linecap="round"
                                                                              stroke-linejoin="round" stroke-width="2"
                                                                              d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                                                    </svg>
                                                                @endif
                                                                <span
                                                                    class="truncate max-w-[150px] dir-ltr text-left">{{ $fileName }}</span>
                                                            </a>
                                                        @endforeach
                                                    </div>
                                                @endif
                                            @elseif($fieldType === 'date')
                                                @php
                                                    $displayDate = (string)$v;
                                                    if (is_string($v) && trim($v) !== '') {
                                                        $vTrim = trim($v);
                                                        if (preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})/', $vTrim, $m)) {
                                                            $y = (int)$m[1];
                                                            $mo = (int)$m[2];
                                                            $d = (int)$m[3];
                                                            if ($y >= 1900) {
                                                                try {
                                                                    if (class_exists(\Morilog\Jalali\CalendarUtils::class)) {
                                                                        [$jy, $jm, $jd] = \Morilog\Jalali\CalendarUtils::toJalali($y, $mo, $d);
                                                                        $displayDate = sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
                                                                    }
                                                                } catch (\Throwable $e) {
                                                                    $displayDate = $vTrim;
                                                                }
                                                            } else {
                                                                $displayDate = sprintf('%04d/%02d/%02d', $y, $mo, $d);
                                                            }
                                                        }
                                                    }
                                                @endphp
                                                <div class="inline-flex items-center gap-1.5 dir-ltr text-right">
                                                    <svg class="w-4 h-4 text-indigo-500 dark:text-indigo-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                                    </svg>
                                                    <span>{{ $displayDate }}</span>
                                                </div>
                                            @elseif($fieldType === 'select-province-city' && is_string($v))
                                                @php $decoded = json_decode($v, true); @endphp
                                                {{ is_array($decoded) ? ($decoded['province'] ?? '') . ' - ' . ($decoded['city'] ?? '') : $v }}
                                            @elseif($fieldType === 'select-user-by-role')
                                                @php
                                                    $userIds = [];
                                                    if (is_array($v)) {
                                                        $userIds = $v;
                                                    } elseif (is_string($v) && str_starts_with(trim($v), '[') && str_ends_with(trim($v), ']')) {
                                                        $decoded = json_decode($v, true);
                                                        $userIds = is_array($decoded) ? $decoded : [$v];
                                                    } elseif (!empty($v)) {
                                                        $userIds = [$v];
                                                    }
                                                    $userIds = array_filter((array)$userIds);
                                                    $userNames = !empty($userIds)
                                                        ? \App\Models\User::whereIn('id', $userIds)->pluck('name')->toArray()
                                                        : [];
                                                @endphp
                                                @if(!empty($userNames))
                                                    @if(count($userNames) === 1)
                                                        {{ $userNames[0] }}
                                                    @else
                                                        <div class="flex flex-wrap gap-1 mt-1">
                                                            @foreach($userNames as $uName)
                                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-white border border-gray-200 text-gray-700 dark:bg-gray-800 dark:border-gray-600 dark:text-gray-300">{{ $uName }}</span>
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                @else
                                                    {{ $getDisplayVal($v) ?: '—' }}
                                                @endif
                                            @elseif(is_array($v))
                                                <div class="flex flex-wrap gap-1 mt-1">
                                                    @foreach($v as $item)
                                                        <span
                                                            class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-white border border-gray-200 text-gray-700 dark:bg-gray-800 dark:border-gray-600 dark:text-gray-300">{{ is_string($item) ? $getDisplayVal($item) : json_encode($item) }}</span>
                                                    @endforeach
                                                </div>
                                            @elseif(is_bool($v))
                                                <span
                                                    class="{{ $v ? 'text-emerald-600' : 'text-red-600' }}">{{ $v ? 'بله' : 'خیر' }}</span>
                                            @else
                                                @if(is_string($v) && str_starts_with($v, '[') && str_ends_with($v, ']'))
                                                    @php $decodedArr = json_decode($v, true); @endphp
                                                    @if(is_array($decodedArr))
                                                        <div class="flex flex-wrap gap-1 mt-1">
                                                            @foreach($decodedArr as $item)
                                                                <span
                                                                    class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-white border border-gray-200 text-gray-700 dark:bg-gray-800 dark:border-gray-600 dark:text-gray-300">{{ $getDisplayVal($item) }}</span>
                                                            @endforeach
                                                        </div>
                                                    @else
                                                        {{ $getDisplayVal($v) ?: '—' }}
                                                    @endif
                                                @else
                                                    {{ $getDisplayVal($v) ?: '—' }}
                                                @endif
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div
                                class="text-center py-6 text-sm text-gray-400 dark:text-gray-500 bg-gray-50 dark:bg-gray-900/30 rounded-xl">
                                اطلاعات اضافی ثبت نشده است.
                            </div>
                        @endif

                    </div>
                </div>
            </div>

            @if($showCaseNotesTab)
                {{-- ================= Case Notes Tab (ثبت/یادداشت پرونده) ================= --}}
                <div x-show="activeTab === 'case_notes'" x-cloak x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" class="p-6 sm:p-8 space-y-6">
                    @foreach($caseNotesFields as $cnf)
                        @php
                            $cnFid = $cnf['id'];
                            $cnLabel = $cnf['label'] ?? 'ثبت/یادداشت پرونده';
                            $cnPlaceholder = $cnf['placeholder'] ?? 'متن مورد یا یادداشت پرونده را وارد کنید...';
                            $cnRaw = $client->meta[$cnFid] ?? [];
                            if (is_string($cnRaw)) {
                                $cnRaw = json_decode($cnRaw, true) ?: [];
                            }
                            if (!is_array($cnRaw)) {
                                $cnRaw = [];
                            }
                            $cnAllowDelete = $cnf['allow_delete'] ?? true;
                            $cnDeletePermission = $cnf['delete_permission'] ?? 'author_and_admin';
                            $cnRecordTimestamp = $cnf['record_timestamp'] ?? true;
                            $cnRecordAuthor = $cnf['record_author'] ?? true;
                            $cnSortOrder = $cnf['sort_order'] ?? 'desc';
                            $canUserEdit = auth()->user()->can('clients.edit');
                            $currUserId = auth()->id();
                            $isSuperAdmin = auth()->user() && (auth()->user()->hasRole('super-admin') || auth()->user()->can('manage-everything') || auth()->user()->can('clients.manage'));
                        @endphp

                        <div class="space-y-6" x-data="caseNotesManager_{{ str_replace('-', '_', $cnFid) }}()">
                            
                            {{-- هدر بخش یادداشت پرونده --}}
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-5 border-b border-gray-100 dark:border-gray-700/60">
                                <div>
                                    <h3 class="text-base sm:text-lg font-bold text-gray-900 dark:text-white flex items-center gap-2.5 font-sans">
                                        <span class="w-2.5 h-2.5 rounded-full bg-indigo-500 ring-4 ring-indigo-500/20"></span>
                                        <span>{{ $cnLabel }}</span>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-sans font-bold bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300 border border-indigo-100 dark:border-indigo-900/50"
                                              x-text="items.length + ' یادداشت ثبت‌شده'">
                                            {{ count($cnRaw) }} یادداشت ثبت‌شده
                                        </span>
                                    </h3>
                                    <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-1 font-sans">
                                        ثبت تاریخچه وقایع، دستورات بالینی و یادداشت‌های پرونده با ثبت خودکار زمان و کارشناس ثبت‌کننده
                                    </p>
                                </div>
                            </div>

                            {{-- فرم ثبت سریع یادداشت جدید --}}
                            @if($canUserEdit)
                                <div class="bg-gray-50/70 dark:bg-gray-900/40 rounded-2xl border border-gray-200 dark:border-gray-700/80 p-4 sm:p-5 shadow-2xs focus-within:border-indigo-500 focus-within:ring-2 focus-within:ring-indigo-500/20 transition-all">
                                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-2 font-sans">
                                        ثبت یادداشت یا رخداد جدید:
                                    </label>
                                    <textarea
                                        x-model="newText"
                                        @keydown.enter="handleEnter($event)"
                                        rows="3"
                                        placeholder="{{ $cnPlaceholder }}"
                                        class="w-full bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-3.5 text-sm text-gray-900 dark:text-gray-100 placeholder-gray-400 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 resize-y min-h-[80px] outline-none font-sans leading-relaxed transition-all shadow-inner"></textarea>

                                    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 pt-3 mt-1">
                                        <div class="flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400 font-sans">
                                            <svg class="w-4 h-4 text-indigo-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                            </svg>
                                            <span>کلید <kbd class="px-1.5 py-0.5 text-[11px] font-sans font-semibold text-gray-800 bg-gray-200 dark:bg-gray-700 dark:text-gray-200 rounded border border-gray-300 dark:border-gray-600">Enter</kbd> برای ثبت سریع، <kbd class="px-1.5 py-0.5 text-[11px] font-sans font-semibold text-gray-800 bg-gray-200 dark:bg-gray-700 dark:text-gray-200 rounded border border-gray-300 dark:border-gray-600">Shift + Enter</kbd> برای خط جدید</span>
                                        </div>

                                        <button
                                            type="button"
                                            @click="submitNote()"
                                            :disabled="isSubmitting || !newText.trim()"
                                            class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-bold shadow-sm shadow-indigo-600/30 transition-all active:scale-95 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer font-sans self-end sm:self-auto">
                                            <svg x-show="!isSubmitting" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                                            </svg>
                                            <svg x-show="isSubmitting" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                            </svg>
                                            <span x-text="isSubmitting ? 'در حال ثبت...' : 'ثبت یادداشت در پرونده'">ثبت یادداشت در پرونده</span>
                                        </button>
                                    </div>
                                </div>
                            @endif

                            {{-- لیست یادداشت‌های پرونده --}}
                            <div class="space-y-3">
                                <template x-for="(item, idx) in items" :key="item.id || idx">
                                    <div class="group relative p-4 sm:p-5 rounded-2xl bg-white dark:bg-gray-800/80 border border-gray-200 dark:border-gray-700/80 hover:border-indigo-300 dark:hover:border-indigo-600/50 transition-all shadow-2xs hover:shadow-sm">
                                        <div class="flex items-start justify-between gap-4">
                                            <div class="flex-1 space-y-2.5">
                                                {{-- اطلاعات فراداده یادداشت: تاریخ و کاربر --}}
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <template x-if="recordTimestamp && item.jalali_date">
                                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-sans font-medium bg-indigo-50 text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-300 border border-indigo-100/80 dark:border-indigo-800/40">
                                                            <svg class="w-3.5 h-3.5 text-indigo-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                            </svg>
                                                            <span x-text="item.jalali_date"></span>
                                                        </span>
                                                    </template>

                                                    <template x-if="recordAuthor && item.user_name">
                                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-sans font-medium bg-gray-100 text-gray-700 dark:bg-gray-700/60 dark:text-gray-300">
                                                            <svg class="w-3.5 h-3.5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                                            </svg>
                                                            <span x-text="item.user_name"></span>
                                                        </span>
                                                    </template>
                                                </div>

                                                {{-- متن یادداشت --}}
                                                <p class="text-sm sm:text-base text-gray-800 dark:text-gray-200 whitespace-pre-wrap leading-relaxed font-sans select-text pt-1"
                                                   x-text="item.text"></p>
                                            </div>

                                            {{-- دکمه حذف --}}
                                            <template x-if="canDeleteItem(item)">
                                                <button
                                                    type="button"
                                                    @click="deleteNote(item.id)"
                                                    class="opacity-60 group-hover:opacity-100 text-gray-400 hover:text-red-500 p-1.5 rounded-xl hover:bg-rose-50 dark:hover:bg-rose-950/40 transition-all cursor-pointer"
                                                    title="حذف این مورد">
                                                    <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                    </svg>
                                                </button>
                                            </template>
                                        </div>
                                    </div>
                                </template>

                                <template x-if="items.length === 0">
                                    <div class="py-12 px-4 rounded-2xl border-2 border-dashed border-gray-200 dark:border-gray-700/80 text-center bg-gray-50/50 dark:bg-gray-900/20">
                                        <div class="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-400 mb-3">
                                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                            </svg>
                                        </div>
                                        <h4 class="text-sm font-bold text-gray-900 dark:text-gray-100 font-sans">
                                            هنوز یادداشتی برای این پرونده ثبت نشده است
                                        </h4>
                                        <p class="text-xs text-gray-400 dark:text-gray-500 font-sans mt-1">
                                            از کادر بالا می‌توانید اولین یادداشت، شرح حال یا دستور این پرونده را ثبت فرمایید.
                                        </p>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <script>
                            function caseNotesManager_{{ str_replace('-', '_', $cnFid) }}() {
                                return {
                                    fieldId: '{{ $cnFid }}',
                                    newText: '',
                                    isSubmitting: false,
                                    items: @json($cnRaw),
                                    recordTimestamp: {{ $cnRecordTimestamp ? 'true' : 'false' }},
                                    recordAuthor: {{ $cnRecordAuthor ? 'true' : 'false' }},
                                    allowDelete: {{ $cnAllowDelete ? 'true' : 'false' }},
                                    deletePermission: '{{ $cnDeletePermission }}',
                                    sortOrder: '{{ $cnSortOrder }}',
                                    currentUserId: {{ $currUserId ?? 'null' }},
                                    isSuperAdmin: {{ $isSuperAdmin ? 'true' : 'false' }},

                                    canDeleteItem(item) {
                                        if (!this.allowDelete) return false;
                                        if (this.deletePermission === 'all' || this.isSuperAdmin) return true;
                                        if (this.deletePermission === 'author_and_admin') {
                                            return item.user_id && this.currentUserId && Number(item.user_id) === Number(this.currentUserId);
                                        }
                                        return false;
                                    },

                                    handleEnter(e) {
                                        if (!e.shiftKey) {
                                            e.preventDefault();
                                            this.submitNote();
                                        }
                                    },

                                    async submitNote() {
                                        const text = this.newText.trim();
                                        if (!text || this.isSubmitting) return;

                                        this.isSubmitting = true;
                                        try {
                                            const res = await fetch('{{ route('user.clients.case-notes.store', $client->id) }}', {
                                                method: 'POST',
                                                headers: {
                                                    'Content-Type': 'application/json',
                                                    'Accept': 'application/json',
                                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                                                    'X-Requested-With': 'XMLHttpRequest'
                                                },
                                                body: JSON.stringify({
                                                    field_id: this.fieldId,
                                                    text: text
                                                })
                                            });

                                            const data = await res.json();
                                            if (res.ok && data.success) {
                                                if (data.item) {
                                                    if (this.sortOrder === 'asc') {
                                                        this.items.push(data.item);
                                                    } else {
                                                        this.items.unshift(data.item);
                                                    }
                                                } else if (data.items) {
                                                    this.items = data.items;
                                                }
                                                this.newText = '';
                                                window.dispatchEvent(new CustomEvent('case-note-added'));
                                                if (window.dispatchEvent) {
                                                    window.dispatchEvent(new CustomEvent('notify', {
                                                        detail: { type: 'success', text: data.message || 'یادداشت ثبت شد.' }
                                                    }));
                                                }
                                            } else {
                                                alert(data.message || 'خطا در ثبت یادداشت.');
                                            }
                                        } catch (err) {
                                            alert('خطای ارتباط با سرور.');
                                        } finally {
                                            this.isSubmitting = false;
                                        }
                                    },

                                    async deleteNote(itemId) {
                                        if (!confirm('آیا از حذف این مورد اطمینان دارید؟')) return;

                                        try {
                                            const url = '{{ url('user/clients/' . $client->id . '/case-notes') }}/' + encodeURIComponent(itemId);
                                            const res = await fetch(url, {
                                                method: 'DELETE',
                                                headers: {
                                                    'Content-Type': 'application/json',
                                                    'Accept': 'application/json',
                                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                                                    'X-Requested-With': 'XMLHttpRequest'
                                                },
                                                body: JSON.stringify({ field_id: this.fieldId })
                                            });

                                            const data = await res.json();
                                            if (res.ok && data.success) {
                                                this.items = this.items.filter(it => it.id !== itemId);
                                                window.dispatchEvent(new CustomEvent('case-note-deleted'));
                                                if (window.dispatchEvent) {
                                                    window.dispatchEvent(new CustomEvent('notify', {
                                                        detail: { type: 'success', text: data.message || 'مورد حذف شد.' }
                                                    }));
                                                }
                                            } else {
                                                alert(data.message || 'خطا در حذف مورد.');
                                            }
                                        } catch (err) {
                                            alert('خطای ارتباط با سرور.');
                                        }
                                    }
                                };
                            }
                        </script>
                    @endforeach
                </div>
            @endif

            @if($bookingModule && $bookingModule->installed && $bookingModule->active)
                {{-- ================= Appointments Tab (نوبت‌ها) ================= --}}
                <div x-show="activeTab === 'appointments'" x-cloak x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" class="p-6 sm:p-8">
                    @include('booking::partials.client-appointments-tab', [
                        'client' => $client,
                        'clientAppointments' => $clientAppointments ?? collect([]),
                        'faNum' => $faNum
                    ])
                </div>

                {{-- ================= Laboratory Tab (سفارشات لابراتوار) ================= --}}
                @if(\Modules\Booking\Entities\BookingSetting::isLaboratoryEnabled() && auth()->user()?->can('booking.laboratory.access'))
                <div x-show="activeTab === 'laboratory'" x-cloak x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" class="p-6 sm:p-8">
                    @include('booking::partials.client-laboratory-tab', [
                        'client' => $client,
                        'clientLabOrders' => $clientLabOrders ?? collect([]),
                        'faNum' => $faNum
                    ])
                </div>
                @endif

                @if(!empty($isClientScheduleEnabled))
                {{-- ================= Weekly Schedule Tab (برنامه زمانی هفتگی) ================= --}}
                <div x-show="activeTab === 'schedule'" x-cloak x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" class="p-6 sm:p-8">
                    @include('booking::partials.client-schedule-tab', [
                        'client' => $client,
                        'clientWeeklySchedule' => $clientWeeklySchedule ?? null,
                        'faNum' => $faNum
                    ])
                </div>
                @endif
            @endif

            @if($showWorkflowTab)
            {{-- ================= Workflows Tab (سفر بیمار/کلاینت) ================= --}}
            <div x-show="activeTab === 'workflows'" x-cloak x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" class="p-6 sm:p-8">
                <script>
                    function clientWorkflowApp(clientId, availableWorkflows) {
                        return {
                            clientId: clientId,
                            availableWorkflows: availableWorkflows,
                            instances: [],
                            loading: true,
                            actionLoading: false,
                            selectedWorkflowId: '',
                            showHistory: {},

                            async init() {
                                await this.fetchInstances();
                            },

                            async fetchInstances() {
                                this.loading = true;
                                try {
                                    const res = await fetch(`/user/workflows/instances?related_type=CLIENT&related_id=${this.clientId}`);
                                    if (res.ok) {
                                        const data = await res.json();
                                        if (data.success) {
                                            this.instances = data.instances;
                                        }
                                    }
                                } catch(e) {
                                    console.error(e);
                                } finally {
                                    this.loading = false;
                                }
                            },

                            async startWorkflow() {
                                if (!this.selectedWorkflowId) return;
                                this.actionLoading = true;
                                try {
                                    const res = await fetch('/user/workflows/instances/start', {
                                        method: 'POST',
                                        headers: {
                                            'Content-Type': 'application/json',
                                            'Accept': 'application/json',
                                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                                            'X-Requested-With': 'XMLHttpRequest'
                                        },
                                        body: JSON.stringify({
                                            workflow_id: this.selectedWorkflowId,
                                            related_type: 'CLIENT',
                                            related_id: this.clientId
                                        })
                                    });
                                    const data = await res.json();
                                    if (res.ok && data.success) {
                                        this.selectedWorkflowId = '';
                                        await this.fetchInstances();
                                    }
                                } catch(e) {
                                    console.error(e);
                                } finally {
                                    this.actionLoading = false;
                                }
                            },

                            async advance(id) {
                                this.actionLoading = true;
                                try {
                                    const res = await fetch(`/user/workflows/instances/${id}/advance`, {
                                        method: 'POST',
                                        headers: {
                                            'Content-Type': 'application/json',
                                            'Accept': 'application/json',
                                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                                            'X-Requested-With': 'XMLHttpRequest'
                                        }
                                    });
                                    const data = await res.json();
                                    if (res.ok && data.success) {
                                        await this.fetchInstances();
                                    }
                                } catch(e) {
                                    console.error(e);
                                } finally {
                                    this.actionLoading = false;
                                }
                            },

                            async advanceWithChoice(id, varName, value) {
                                this.actionLoading = true;
                                try {
                                    const payload = {};
                                    payload[varName] = value;
                                    const res = await fetch(`/user/workflows/instances/${id}/advance`, {
                                        method: 'POST',
                                        headers: {
                                            'Content-Type': 'application/json',
                                            'Accept': 'application/json',
                                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                                            'X-Requested-With': 'XMLHttpRequest'
                                        },
                                        body: JSON.stringify(payload)
                                    });
                                    const data = await res.json();
                                    if (res.ok && data.success) {
                                        await this.fetchInstances();
                                    }
                                } catch(e) {
                                    console.error(e);
                                } finally {
                                    this.actionLoading = false;
                                }
                            },

                            async goBack(id) {
                                if (!confirm('آیا از بازگشت به مرحله قبل اطمینان دارید؟')) return;
                                this.actionLoading = true;
                                try {
                                    const res = await fetch(`/user/workflows/instances/${id}/go-back`, {
                                        method: 'POST',
                                        headers: {
                                            'Content-Type': 'application/json',
                                            'Accept': 'application/json',
                                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                                            'X-Requested-With': 'XMLHttpRequest'
                                        }
                                    });
                                    const data = await res.json();
                                    if (res.ok && data.success) {
                                        await this.fetchInstances();
                                    }
                                } catch(e) {
                                    console.error(e);
                                } finally {
                                    this.actionLoading = false;
                                }
                            },

                            async cancel(id) {
                                if (!confirm('آیا از لغو این گردش‌کار اطمینان دارید؟')) return;
                                this.actionLoading = true;
                                try {
                                    const res = await fetch(`/user/workflows/instances/${id}/cancel`, {
                                        method: 'POST',
                                        headers: {
                                            'Content-Type': 'application/json',
                                            'Accept': 'application/json',
                                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                                            'X-Requested-With': 'XMLHttpRequest'
                                        }
                                    });
                                    const data = await res.json();
                                    if (res.ok && data.success) {
                                        await this.fetchInstances();
                                    }
                                } catch(e) {
                                    console.error(e);
                                } finally {
                                    this.actionLoading = false;
                                }
                            },

                            async restart(id) {
                                if (!confirm('آیا از شروع مجدد این گردش‌کار اطمینان دارید؟')) return;
                                this.actionLoading = true;
                                try {
                                    const res = await fetch(`/user/workflows/instances/${id}/restart`, {
                                        method: 'POST',
                                        headers: {
                                            'Content-Type': 'application/json',
                                            'Accept': 'application/json',
                                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                                            'X-Requested-With': 'XMLHttpRequest'
                                        }
                                    });
                                    const data = await res.json();
                                    if (res.ok && data.success) {
                                        await this.fetchInstances();
                                    }
                                } catch(e) {
                                    console.error(e);
                                } finally {
                                    this.actionLoading = false;
                                }
                            },

                            async toggleTaskStatus(taskId) {
                                this.actionLoading = true;
                                try {
                                    const res = await fetch(`/user/workflows/tasks/${taskId}/toggle`, {
                                        method: 'POST',
                                        headers: {
                                            'Content-Type': 'application/json',
                                            'Accept': 'application/json',
                                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                                            'X-Requested-With': 'XMLHttpRequest'
                                        }
                                    });
                                    const data = await res.json();
                                    if (res.ok && data.success) {
                                        await this.fetchInstances();
                                    }
                                } catch(e) {
                                    console.error(e);
                                } finally {
                                    this.actionLoading = false;
                                }
                            },

                            toggleHistory(id) {
                                this.showHistory[id] = !this.showHistory[id];
                            },

                            getStatusLabel(status) {
                                if (status === 'ACTIVE') return 'در حال اجرا';
                                if (status === 'COMPLETED') return 'تکمیل شده';
                                if (status === 'CANCELED') return 'لغو شده';
                                return status;
                            },

                            getNodeTypeLabel(type) {
                                if (type === 'START') return 'شروع';
                                if (type === 'END') return 'پایان';
                                if (type === 'ACTION') return 'اقدام / وظیفه';
                                if (type === 'CONDITION') return 'بررسی شرط';
                                if (type === 'SUB_WORKFLOW') return 'زیر فرآیند';
                                return type;
                            },

                            getConditionVar(inst) {
                                const expr = inst.current_node_expression || '';
                                if (expr.includes('=')) {
                                    return expr.split('=')[0].trim();
                                }
                                return 'condition_result';
                            },

                            getNodeName(inst, nodeId) {
                                const node = (inst.nodes || []).find(n => String(n.id) === String(nodeId));
                                if (node) return node.name;
                                const currentNode = inst.currentNode;
                                if (currentNode && String(currentNode.id) === String(nodeId)) {
                                    return currentNode.name;
                                }
                                return 'شناسه ' + nodeId;
                            },

                            getConditionOptions(inst) {
                                const currentNode = inst.currentNode;
                                if (!currentNode || currentNode.type !== 'CONDITION') return [];
                                const edges = (inst.edges || []).filter(e => String(e.source_node_id) === String(currentNode.id));
                                if (edges.length === 0) {
                                    return [
                                        { label: 'بله / تایید', value: 1 },
                                        { label: 'خیر / رد', value: 0 }
                                    ];
                                }
                                return edges.map(e => {
                                    const label = e.condition || 'انتخاب';
                                    let value = 1;
                                    const norm = label.trim().toLowerCase();
                                    if (norm === 'خیر' || norm === 'no' || norm === 'false' || norm === '0' || norm === 'رد') {
                                        value = 0;
                                    }
                                    return { label: label, value: value };
                                });
                            },

                            isCurrentNodeAutoAdvance(inst) {
                                const currentNode = (inst.nodes || []).find(n => String(n.id) === String(inst.current_node_id));
                                if (currentNode && currentNode.config) {
                                    const nodeAuto = currentNode.config.auto_advance !== false && currentNode.config.auto_advance !== 'false' && currentNode.config.auto_advance !== 0 && currentNode.config.auto_advance !== '0';
                                    if (!nodeAuto) return false;
                                }
                                const currentTasks = (inst.tasks || []).filter(t => String(t.workflow_node_id) === String(inst.current_node_id));
                                if (currentTasks.some(t => t.auto_advance === false || t.auto_advance === 'false' || t.auto_advance === 0 || t.auto_advance === '0')) {
                                    return false;
                                }
                                return true;
                            },

                            hasPendingTasks(inst) {
                                const currentTasks = (inst.tasks || []).filter(t => String(t.workflow_node_id) === String(inst.current_node_id));
                                return currentTasks.some(t => t.status !== 'DONE');
                            },

                            getStepperPath(inst) {
                                const path = [];
                                const visitedIds = new Set();

                                const chronologicalLogs = [...(inst.logs || [])].reverse();
                                chronologicalLogs.forEach(log => {
                                    if (log.to_node_id && log.to_node_id !== inst.current_node_id && !visitedIds.has(log.to_node_id)) {
                                        const node = (inst.nodes || []).find(n => String(n.id) === String(log.to_node_id));
                                        if (node && node.type !== 'START' && node.type !== 'END') {
                                            path.push({
                                                id: node.id,
                                                name: node.name,
                                                type: node.type,
                                                status: 'completed',
                                                date: this.formatDate(log.run_at),
                                                user: log.user_name
                                            });
                                            visitedIds.add(node.id);
                                        }
                                    }
                                });

                                if (inst.current_node_id) {
                                    const currNode = (inst.nodes || []).find(n => String(n.id) === String(inst.current_node_id));
                                    if (currNode && currNode.type !== 'START' && currNode.type !== 'END') {
                                        path.push({
                                            id: currNode.id,
                                            name: currNode.name,
                                            type: currNode.type,
                                            status: 'active'
                                        });
                                        visitedIds.add(currNode.id);
                                    }
                                }

                                if (inst.current_node_id && inst.status === 'ACTIVE') {
                                    const nextEdges = (inst.edges || []).filter(e => String(e.source_node_id) === String(inst.current_node_id));
                                    nextEdges.forEach(edge => {
                                        const targetNode = (inst.nodes || []).find(n => String(n.id) === String(edge.target_node_id));
                                        if (targetNode && !visitedIds.has(targetNode.id)) {
                                            path.push({
                                                id: targetNode.id,
                                                name: targetNode.name,
                                                type: targetNode.type,
                                                status: 'next',
                                                condition: edge.condition
                                            });
                                        }
                                    });
                                }

                                return path;
                            },

                            formatDate(isoString) {
                                if (!isoString) return '—';
                                try {
                                    const d = new Date(isoString);
                                    return d.toLocaleDateString('fa-IR') + ' ' + d.toLocaleTimeString('fa-IR', { hour: '2-digit', minute: '2-digit' });
                                } catch(e) {
                                    return isoString;
                                }
                            }
                        };
                    }
                </script>

                <div x-data="clientWorkflowApp({{ $client->id }}, @js($availableWorkflows))" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm p-6 space-y-6">
                    <div class="flex items-center justify-between border-b border-gray-100 dark:border-gray-700 pb-4">
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-white flex items-center gap-2">
                            <svg class="w-5 h-5 text-indigo-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                            </svg>
                            {{ 'وضعیت و مسیر گردش‌کارها (' . 'سفر ' . config('clients.labels.singular') . ')' }}
                        </h3>
                        <span class="text-xs text-gray-400 dark:text-gray-500" x-text="instances.length + ' فرآیند متصل'"></span>
                    </div>

                    <!-- شروع گردش‌کار جدید -->
                    <div class="p-4 rounded-xl bg-indigo-50/50 dark:bg-indigo-900/10 border border-indigo-100/50 dark:border-indigo-900/30 flex flex-col sm:flex-row gap-3 items-end sm:items-center justify-between">
                        <div class="w-full sm:w-auto flex-1">
                            <div class="text-xs font-bold text-indigo-600 dark:text-indigo-400 mb-1">راه‌اندازی گردش‌کار جدید برای این {{ config('clients.labels.singular') }}:</div>
                            <select x-model="selectedWorkflowId" class="w-full sm:w-64 rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs px-3 py-2 text-gray-700 dark:text-gray-300 focus:outline-none">
                                <option value="">— انتخاب گردش‌کار —</option>
                                <template x-for="wf in availableWorkflows" :key="wf.id">
                                    <option :value="wf.id" x-text="wf.name"></option>
                                </template>
                            </select>
                        </div>
                        <button @click="startWorkflow()" :disabled="!selectedWorkflowId || actionLoading" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white disabled:opacity-50 rounded-xl text-xs font-black transition-all flex items-center gap-1.5 shrink-0">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                            </svg>
                            شروع فرآیند
                        </button>
                    </div>

                    <!-- لیست فرآیندهای بیمار/کلاینت -->
                    <div class="space-y-4">
                        <template x-if="loading">
                            <div class="flex flex-col items-center justify-center py-8 gap-3">
                                <svg class="animate-spin h-6 w-6 text-indigo-500" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <span class="text-xs text-gray-400 dark:text-gray-500">در حال دریافت وضعیت فرآیندها...</span>
                            </div>
                        </template>

                        <template x-if="!loading && instances.length === 0">
                            <div class="text-center py-8 text-sm text-gray-400 dark:text-gray-500 bg-gray-50 dark:bg-gray-900/30 rounded-xl">
                                هیچ گردش‌کاری برای این {{ config('clients.labels.singular') }} شروع نشده است.
                            </div>
                        </template>

                        <template x-if="!loading && instances.length > 0">
                            <div class="space-y-6">
                                <template x-for="inst in instances" :key="inst.id">
                                    <div class="border border-gray-200 dark:border-gray-700/60 rounded-2xl overflow-hidden bg-white dark:bg-gray-800 shadow-sm">
                                        <!-- هدر فرآیند -->
                                        <div class="p-4 bg-gray-50 dark:bg-gray-950/40 flex items-center justify-between border-b border-gray-100 dark:border-gray-700/50">
                                            <div>
                                                <span class="text-xs font-extrabold text-gray-800 dark:text-gray-200" x-text="inst.workflow_name"></span>
                                                <span class="mr-2 inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold tracking-wider"
                                                      :class="{
                                                          'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-400': inst.status === 'ACTIVE',
                                                          'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400': inst.status === 'COMPLETED',
                                                          'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-400': inst.status === 'CANCELED'
                                                      }" x-text="getStatusLabel(inst.status)"></span>
                                            </div>
                                            <div class="flex items-center gap-2">
                                                <button @click="toggleHistory(inst.id)" class="text-xs text-gray-500 hover:text-indigo-600 flex items-center gap-1 dark:text-gray-400 font-bold">
                                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                    </svg>
                                                    <span>تاریخچه مراحل</span>
                                                </button>
                                            </div>
                                        </div>

                                        <!-- بدنه فرآیند -->
                                        <div class="p-5 space-y-5">
                                            <!-- بصری‌سازی مسیر فرآیند (Visual Stepper) -->
                                            <div class="relative w-full overflow-x-auto py-2 px-1 scrollbar-thin" x-show="inst.status === 'ACTIVE'">
                                                <div class="flex items-center min-w-[600px] justify-between relative py-2">
                                                    <!-- خط زمینه هادی -->
                                                    <div class="absolute top-1/2 left-0 right-0 h-0.5 bg-gray-200 dark:bg-gray-700 -translate-y-1/2 z-0"></div>

                                                    <template x-for="(step, sIdx) in getStepperPath(inst)" :key="step.id">
                                                        <div class="flex flex-col items-center relative z-10 px-3 bg-white dark:bg-gray-800">
                                                            <!-- دایره نماد وضعیت -->
                                                            <div class="w-8 h-8 rounded-full flex items-center justify-center text-xs font-black transition-all duration-300 border-2"
                                                                 :class="{
                                                                     'bg-emerald-50 border-emerald-500 text-emerald-600 dark:bg-emerald-950/30 dark:border-emerald-500': step.status === 'completed',
                                                                     'bg-indigo-600 border-indigo-600 text-white shadow-sm shadow-indigo-100 dark:shadow-none animate-pulse': step.status === 'active',
                                                                     'bg-white border-gray-300 text-gray-400 dark:bg-gray-800 dark:border-gray-600': step.status === 'next'
                                                                 }">
                                                                <template x-if="step.status === 'completed'">
                                                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                                    </svg>
                                                                </template>
                                                                <template x-if="step.status === 'active'">
                                                                    <span class="w-2.5 h-2.5 rounded-full bg-white"></span>
                                                                </template>
                                                                <template x-if="step.status === 'next'">
                                                                    <span x-text="sIdx + 1"></span>
                                                                </template>
                                                            </div>

                                                            <!-- عنوان گام -->
                                                            <span class="text-[10px] font-extrabold mt-2 text-center max-w-[120px]"
                                                                  :class="{
                                                                      'text-emerald-600 dark:text-emerald-400': step.status === 'completed',
                                                                      'text-indigo-600 dark:text-indigo-400 font-black': step.status === 'active',
                                                                      'text-gray-500 dark:text-gray-400': step.status === 'next'
                                                                  }" x-text="step.name"></span>

                                                            <!-- اطلاعات تاریخ تکمیل -->
                                                            <template x-if="step.status === 'completed'">
                                                                <span class="text-[8px] text-gray-400 dark:text-gray-500 mt-0.5" x-text="step.date"></span>
                                                            </template>
                                                            <!-- برچسب شرط -->
                                                            <template x-if="step.status === 'next' && step.condition">
                                                                <span class="text-[8px] px-1 bg-gray-100 dark:bg-gray-700 text-gray-500 rounded mt-0.5" x-text="'شرط: ' + step.condition"></span>
                                                            </template>
                                                        </div>
                                                    </template>
                                                </div>
                                            </div>

                                            <!-- گام جاری: اطلاعات تفصیلی و کارهای مربوطه -->
                                            <div class="space-y-4">
                                                <!-- ۱. گام شرطی (CONDITION) -->
                                                <template x-if="inst.status === 'ACTIVE' && inst.current_node_type === 'CONDITION'">
                                                    <div class="p-4 bg-amber-50/50 dark:bg-amber-950/10 border border-amber-100 dark:border-amber-900/30 rounded-2xl space-y-4">
                                                        <div class="flex items-center gap-2">
                                                            <div class="w-8 h-8 rounded-full bg-amber-100 dark:bg-amber-950 flex items-center justify-center text-amber-600 dark:text-amber-400">
                                                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                                </svg>
                                                            </div>
                                                            <div>
                                                                <div class="text-[10px] font-bold text-gray-500 dark:text-gray-400">بررسی و تصمیم‌گیری شرط</div>
                                                                <div class="text-xs font-black text-gray-800 dark:text-gray-100" x-text="'شرط جاری: ' + inst.current_node_name"></div>
                                                            </div>
                                                        </div>

                                                        <p class="text-xs text-gray-600 dark:text-gray-300 leading-relaxed">
                                                            مسیر فرآیند در انتظار پاسخ شما به این شرط است. لطفاً یکی از گزینه‌های معتبر زیر را انتخاب کنید تا فرآیند طبق مسیر متناظر هدایت شود:
                                                        </p>

                                                        <div class="flex flex-wrap gap-2 pt-1">
                                                            <template x-for="opt in getConditionOptions(inst)" :key="opt.label">
                                                                <button @click="advanceWithChoice(inst.id, getConditionVar(inst), opt.value)"
                                                                        :disabled="actionLoading"
                                                                        class="px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-1.5 border shadow-sm"
                                                                        :class="opt.value === 1
                                                                            ? 'bg-emerald-600 hover:bg-emerald-700 border-emerald-600 text-white shadow-emerald-100 dark:shadow-none'
                                                                            : 'bg-rose-600 hover:bg-rose-700 border-rose-600 text-white shadow-rose-100 dark:shadow-none'">
                                                                    <span x-text="opt.label"></span>
                                                                </button>
                                                            </template>
                                                        </div>

                                                        <!-- نمایش شرط فنی به صورت جمع‌شونده -->
                                                        <div x-data="{ open: false }" class="border-t border-gray-100 dark:border-gray-800/80 pt-2.5">
                                                            <button @click="open = !open" class="text-[10px] text-gray-400 hover:text-gray-500 dark:hover:text-gray-300 flex items-center gap-1">
                                                                <svg class="w-3.5 h-3.5 transition-transform" :class="open ? 'rotate-90' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                                                </svg>
                                                                مشاهده جزئیات فنی شرط
                                                            </button>
                                                            <div x-show="open" x-collapse class="mt-2 text-[10px] bg-white dark:bg-gray-800 p-2.5 rounded-lg font-mono text-gray-500 dark:text-gray-400 border dark:border-gray-700">
                                                                Expression: <span x-text="inst.current_node_expression"></span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </template>

                                                <!-- ۲. گام اقدام (ACTION یا START) -->
                                                <template x-if="inst.status === 'ACTIVE' && inst.current_node_type !== 'CONDITION'">
                                                    <div class="bg-indigo-50/30 dark:bg-indigo-950/5 border border-indigo-100/50 dark:border-indigo-900/30 rounded-2xl p-4 space-y-4">
                                                        <div class="flex items-center justify-between border-b border-indigo-100/40 dark:border-indigo-900/20 pb-3">
                                                            <div class="flex items-center gap-2">
                                                                <div class="w-8 h-8 rounded-full bg-indigo-50 dark:bg-indigo-900/30 flex items-center justify-center text-indigo-600 dark:text-indigo-400">
                                                                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2H9a2 2 0 00-2 2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                                                    </svg>
                                                                </div>
                                                                <div>
                                                                    <div class="text-[10px] font-bold text-gray-500 dark:text-gray-400">اقدام جاری فرآیند</div>
                                                                    <div class="text-xs font-black text-gray-850 dark:text-gray-150" x-text="inst.current_node_name"></div>
                                                                </div>
                                                            </div>
                                                            <span class="text-[10px] px-2.5 py-0.5 rounded bg-indigo-50 text-indigo-600 dark:bg-indigo-900/40 dark:text-indigo-400 font-bold" x-text="getNodeTypeLabel(inst.current_node_type)"></span>
                                                        </div>

                                                        <!-- لیست وظایف مربوط به این گام -->
                                                        <div class="space-y-3">
                                                            <div class="text-[11px] font-bold text-gray-500 dark:text-gray-400 flex items-center gap-1">
                                                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                                </svg>
                                                                وظایف و کارهای مورد نیاز این مرحله:
                                                            </div>

                                                            <!-- اگر فاقد تسک باشد -->
                                                            <template x-if="inst.tasks.filter(t => String(t.workflow_node_id) === String(inst.current_node_id)).length === 0">
                                                                <div class="text-xs text-gray-400 dark:text-gray-500 italic p-3 bg-gray-50 dark:bg-gray-900/20 rounded-xl border dark:border-gray-800">
                                                                    این گام فاقد کار دستی است. جهت هدایت به مرحله بعد، روی دکمه «تایید و رفتن به گام بعد» کلیک کنید.
                                                                </div>
                                                            </template>

                                                            <!-- لیست تسک‌های جاری با امکان کلیک و چک‌باکس مستقیم -->
                                                            <template x-if="inst.tasks.filter(t => String(t.workflow_node_id) === String(inst.current_node_id)).length > 0">
                                                                <div class="grid grid-cols-1 gap-2">
                                                                    <template x-for="task in inst.tasks.filter(t => String(t.workflow_node_id) === String(inst.current_node_id))" :key="task.id">
                                                                        <div class="flex items-center justify-between p-3 bg-white dark:bg-gray-800/80 border border-gray-100 dark:border-gray-700/60 rounded-xl hover:shadow-sm transition-all duration-200">
                                                                            <div class="flex items-center gap-3">
                                                                                <input type="checkbox"
                                                                                       :checked="task.status === 'DONE'"
                                                                                       @change="toggleTaskStatus(task.id)"
                                                                                       :disabled="actionLoading"
                                                                                       class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500 cursor-pointer disabled:opacity-50">
                                                                                <span :class="task.status === 'DONE' ? 'line-through text-gray-400 dark:text-gray-500 font-normal' : 'text-gray-700 dark:text-gray-200 font-semibold'" class="text-xs" x-text="task.title"></span>
                                                                            </div>
                                                                            <div class="flex items-center gap-2">
                                                                                <span class="text-[10px] px-2 py-0.5 rounded bg-gray-50 dark:bg-gray-700 text-gray-500 dark:text-gray-300 font-medium" x-text="task.assignee_name"></span>
                                                                                <span class="text-[9px] font-extrabold"
                                                                                      :class="task.status === 'DONE' ? 'text-emerald-500' : 'text-amber-500'"
                                                                                      x-text="task.status === 'DONE' ? 'انجام شد' : 'در صف انجام'"></span>
                                                                            </div>
                                                                        </div>
                                                                    </template>
                                                                </div>
                                                            </template>
                                                        </div>
                                                    </div>
                                                </template>
                                            </div>

                                            <!-- عملیات کنترل و ناوبری فرآیند -->
                                            <div class="flex flex-wrap gap-2 pt-3 border-t border-gray-100 dark:border-gray-800/80">
                                                <!-- دکمه هدایت دستی به گام بعد -->
                                                <template x-if="inst.status === 'ACTIVE' && inst.current_node_type !== 'CONDITION' && !isCurrentNodeAutoAdvance(inst)">
                                                    <button @click="advance(inst.id)" :disabled="actionLoading"
                                                            class="px-4 py-2 rounded-xl text-xs font-black transition-all flex items-center gap-1.5 shadow-sm"
                                                            :class="hasPendingTasks(inst)
                                                                ? 'bg-white border border-amber-300 text-amber-700 hover:bg-amber-50 dark:bg-amber-950/20 dark:border-amber-900 dark:text-amber-400 dark:hover:bg-amber-900/30'
                                                                : 'bg-indigo-600 hover:bg-indigo-700 text-white shadow-indigo-150 dark:shadow-none'">
                                                        <template x-if="hasPendingTasks(inst)">
                                                            <svg class="w-4 h-4 text-amber-500 animate-bounce" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                                            </svg>
                                                        </template>
                                                        <span x-text="hasPendingTasks(inst) ? 'تایید و عبور (با وجود کارهای ناقص)' : 'تایید و رفتن به گام بعد'"></span>
                                                    </button>
                                                </template>

                                                <template x-if="inst.status === 'ACTIVE'">
                                                    <button @click="goBack(inst.id)" :disabled="actionLoading" class="px-3 py-2 bg-white border border-gray-250 text-gray-700 hover:bg-gray-50 rounded-xl text-xs font-bold transition-all dark:bg-gray-800 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-700">
                                                        بازگشت به گام قبلی
                                                    </button>
                                                </template>

                                                <template x-if="inst.status === 'ACTIVE'">
                                                    <button @click="cancel(inst.id)" :disabled="actionLoading" class="px-3 py-2 bg-red-50 text-red-700 hover:bg-red-100 border border-red-100 dark:bg-red-950/20 dark:text-red-400 dark:border-red-900/30 rounded-xl text-xs font-bold transition-all mr-auto">
                                                        لغو این گردش‌کار
                                                    </button>
                                                </template>

                                                <template x-if="inst.status !== 'ACTIVE'">
                                                    <button @click="restart(inst.id)" :disabled="actionLoading" class="px-3 py-2 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border border-indigo-100 dark:bg-indigo-950/20 dark:text-indigo-400 dark:border-indigo-900/30 rounded-xl text-xs font-black transition-all">
                                                        شروع مجدد فرآیند درمان
                                                    </button>
                                                </template>
                                            </div>

                                            <!-- تاریخچه مراحل طی شده به صورت خط زمانی مدرن -->
                                            <div x-show="showHistory[inst.id]" x-collapse class="p-4 bg-gray-50 dark:bg-gray-900/40 rounded-2xl border border-gray-100 dark:border-gray-800/80 mt-4 space-y-3">
                                                <div class="text-xs font-bold text-gray-500 dark:text-gray-400 pb-2 border-b border-gray-150 dark:border-gray-800/80 flex items-center gap-1.5">
                                                    <svg class="w-4 h-4 text-indigo-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                    </svg>
                                                    تاریخچه مراحل طی شده:
                                                </div>
                                                <div class="space-y-4 relative pr-4 border-r-2 border-indigo-100 dark:border-indigo-900/40 mr-1 mt-2">
                                                    <template x-for="log in inst.logs" :key="log.id">
                                                        <div class="relative">
                                                            <!-- دایره خط زمانی -->
                                                            <div class="absolute -right-[22px] top-1 w-3.5 h-3.5 rounded-full bg-white dark:bg-gray-800 border-2 border-indigo-500 flex items-center justify-center z-10">
                                                                <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                                                            </div>
                                                            <div class="text-xs font-bold text-gray-800 dark:text-gray-200">
                                                                انتقال به گام: <span class="text-indigo-650 dark:text-indigo-400 font-extrabold" x-text="log.to_node_id ? getNodeName(inst, log.to_node_id) : 'پایان'"></span>
                                                                <template x-if="log.from_node_id">
                                                                    <span class="text-[10px] text-gray-400 font-normal" x-text="' (از ' + getNodeName(inst, log.from_node_id) + ')'"></span>
                                                                </template>
                                                            </div>
                                                            <div class="text-[10px] text-gray-400 dark:text-gray-500 mt-1 flex items-center gap-3">
                                                                <span class="flex items-center gap-1">
                                                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                                                    </svg>
                                                                    <span class="font-semibold text-gray-600 dark:text-gray-400" x-text="log.user_name || 'سیستم'"></span>
                                                                </span>
                                                                <span>•</span>
                                                                <span class="flex items-center gap-1">
                                                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                                                    </svg>
                                                                    <span x-text="formatDate(log.run_at)"></span>
                                                                </span>
                                                            </div>
                                                        </div>
                                                    </template>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
            @endif

            @if($showServicesTab)
            {{-- ================= Orders & Services tab ================= --}}
            <div x-show="activeTab === 'orders'" x-cloak x-data="{ orderSearch: '', orderStatus: '' }" x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" class="p-6 sm:p-8">

                {{-- Orders Summary Strip --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                    <div class="{{ $statCardClass }} bg-white dark:bg-gray-800/60 border-gray-100 dark:border-gray-700/50 shadow-sm backdrop-blur-xl">
                        <span class="flex items-center justify-center w-12 h-12 rounded-xl bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 shrink-0">
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                            </svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <span class="text-xs font-bold text-gray-400 uppercase tracking-wide block mb-1 truncate">تعداد کل سفارشات</span>
                            <div class="flex flex-wrap items-baseline gap-1">
                                <span class="text-xl xl:text-2xl font-black text-gray-900 dark:text-white tabular-nums">{{ $faNum(number_format($clientOrderStats['count'])) }}</span>
                                <span class="text-[11px] font-medium text-gray-400 ms-1">سفارش</span>
                            </div>
                        </div>
                    </div>
                    <div class="{{ $statCardClass }} bg-emerald-50/60 dark:bg-emerald-500/5 border-emerald-100 dark:border-emerald-500/20 shadow-sm">
                        <span class="flex items-center justify-center w-12 h-12 rounded-xl bg-emerald-100 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 shrink-0">
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <span class="text-xs font-bold text-emerald-600 dark:text-emerald-400 uppercase tracking-wide block mb-1 truncate">سرویس‌های فعال</span>
                            <div class="flex flex-wrap items-baseline gap-1">
                                <span class="text-xl xl:text-2xl font-black text-emerald-700 dark:text-emerald-400 tabular-nums">{{ $faNum(number_format($clientOrderStats['active'])) }}</span>
                                <span class="text-[11px] font-medium text-emerald-500/80 ms-1">سرویس</span>
                            </div>
                        </div>
                    </div>
                    <div class="{{ $statCardClass }} bg-white dark:bg-gray-800/60 border-gray-100 dark:border-gray-700/50 shadow-sm backdrop-blur-xl">
                        <span class="flex items-center justify-center w-12 h-12 rounded-xl bg-gray-100 dark:bg-gray-700/50 text-gray-500 dark:text-gray-400 shrink-0">
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                            </svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <span class="text-xs font-bold text-gray-400 uppercase tracking-wide block mb-1 truncate">ارزش کل سفارشات</span>
                            <div class="flex flex-wrap items-baseline gap-1">
                                <span class="text-xl xl:text-2xl font-black text-gray-900 dark:text-white tabular-nums">{{ $faNum(number_format($clientOrderStats['total'])) }}</span>
                                <span class="text-[11px] font-medium text-gray-400 ms-1">{{ $currencyLabel }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="{{ $statCardClass }} bg-amber-50/60 dark:bg-amber-500/5 border-amber-100 dark:border-amber-500/20 shadow-sm">
                        <span class="flex items-center justify-center w-12 h-12 rounded-xl bg-amber-100 dark:bg-amber-500/20 text-amber-600 dark:text-amber-400 shrink-0">
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                            </svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <span class="text-xs font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wide block mb-1 truncate">تمدیدهای دوره‌ای</span>
                            <div class="flex flex-wrap items-baseline gap-1">
                                <span class="text-xl xl:text-2xl font-black text-amber-700 dark:text-amber-400 tabular-nums">{{ $faNum(number_format($clientOrderStats['renewal_total'])) }}</span>
                                <span class="text-[11px] font-medium text-amber-500/80 ms-1">{{ $currencyLabel }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Filter Bar --}}
                <div class="bg-white dark:bg-gray-800/60 p-4 rounded-2xl border border-gray-100 dark:border-gray-700/50 shadow-sm mb-6 backdrop-blur-xl">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="relative">
                            <div class="absolute inset-y-0 start-0 ps-4 flex items-center pointer-events-none">
                                <svg class="w-5 h-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                            </div>
                            <input type="text" x-model="orderSearch" placeholder="جستجوی نام سرویس، شماره سفارش یا فاکتور..." class="w-full rounded-xl border-gray-200 bg-gray-50 dark:bg-gray-900/50 dark:border-gray-700 ps-11 pe-4 py-3 text-sm focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-500 transition-all dark:text-white">
                        </div>
                        <select x-model="orderStatus" class="w-full rounded-xl border-gray-200 bg-gray-50 dark:bg-gray-900/50 dark:border-gray-700 px-4 py-3 text-sm focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-500 transition-all dark:text-white cursor-pointer">
                            <option value="">همه وضعیت‌ها</option>
                            @foreach(($orderStatuses ?? []) as $st)
                                <option value="{{ $st->name }}">{{ $st->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                @if($clientOrders->isNotEmpty())
                    <div
                        class="bg-white dark:bg-gray-800/60 rounded-3xl border border-gray-100 dark:border-gray-700/50 shadow-sm overflow-hidden backdrop-blur-xl">
                        <div class="overflow-x-auto">
                            <table
                                class="min-w-full text-base text-start divide-y divide-gray-100 dark:divide-gray-700/50">
                                <thead class="bg-gray-50/80 dark:bg-gray-900/40">
                                <tr>
                                    <th class="px-6 py-5 font-bold text-gray-500 dark:text-gray-400 text-xs uppercase tracking-wider text-start">
                                        سرویس
                                    </th>
                                    <th class="px-6 py-5 font-bold text-gray-500 dark:text-gray-400 text-xs uppercase tracking-wider text-center">
                                        شماره فاکتور
                                    </th>
                                    <th class="px-6 py-5 font-bold text-gray-500 dark:text-gray-400 text-xs uppercase tracking-wider text-center">
                                        دوره و مبلغ تمدید
                                    </th>
                                    <th class="px-6 py-5 font-bold text-gray-500 dark:text-gray-400 text-xs uppercase tracking-wider text-center">
                                        مبلغ نهایی سرویس (فاکتور)
                                    </th>
                                    <th class="px-6 py-5 font-bold text-gray-500 dark:text-gray-400 text-xs uppercase tracking-wider text-center">
                                        تاریخ صدور
                                    </th>
                                    <th class="px-6 py-5 font-bold text-gray-500 dark:text-gray-400 text-xs uppercase tracking-wider text-center">
                                        تاریخ تمدید
                                    </th>
                                    <th class="px-6 py-5 font-bold text-gray-500 dark:text-gray-400 text-xs uppercase tracking-wider text-center">
                                        وضعیت
                                    </th>
                                    <th class="px-6 py-5 font-bold text-gray-500 dark:text-gray-400 text-xs uppercase tracking-wider text-end">
                                        جزئیات
                                    </th>
                                </tr>
                                </thead>

                                <tbody class="divide-y divide-gray-50 dark:divide-gray-700/40">
                                @foreach($clientOrders as $order)
                                    @php
                                        $invoice    = $order->invoice;
                                        $issueDate  = $invoice ? $invoice->issue_date : $order->issue_date;

                                        $statusColor = $order->status?->color ?? '#6b7280';
                                        $statusName  = $order->status?->name ?? 'نامشخص';

                                        $renewalDate = $order->renewal_date ? Carbon::parse($order->renewal_date) : null;
                                        if (!$renewalDate && $order->billing_cycle && $issueDate) {
                                            $renewalDate = clone Carbon::parse($issueDate);
                                            switch ($order->billing_cycle) {
                                                case 'monthly':     $renewalDate->addMonth(); break;
                                                case 'quarterly':   $renewalDate->addMonths(3); break;
                                                case 'semi_annual': $renewalDate->addMonths(6); break;
                                                case 'annual':      $renewalDate->addYear(); break;
                                            }
                                        }

                                        $invoiceItem = null;
                                        if ($invoice) {
                                            if ($order->service_id) {
                                                $invoiceItem = $invoice->items->where('service_id', $order->service_id)->first();
                                            } else {
                                                $invoiceItem = $invoice->items->where('custom_service_name', $order->notes)->first()
                                                    ?? $invoice->items->where('description', $order->notes)->first();
                                            }
                                        }

                                        // مبلغ نهایی سرویس (فاکتور) بعد اعمال مالیات و تخفیف
                                        if ($invoice) {
                                            if ($invoice->items->count() === 1) {
                                                $finalServicePrice = $invoice->total;
                                            } elseif ($invoiceItem) {
                                                $rowBaseWithTax = $invoiceItem->total + ($invoiceItem->tax_amount ?? 0);
                                                if (($invoice->tax_percent ?? 0) > 0 && ($invoiceItem->tax_amount ?? 0) == 0) {
                                                    $rowBaseWithTax += $rowBaseWithTax * ($invoice->tax_percent / 100);
                                                }
                                                if (($invoice->extra_discount_value ?? 0) > 0 && $invoice->subtotal > 0) {
                                                    $extraDiscShare = $invoice->extra_discount_value * ($rowBaseWithTax / $invoice->subtotal);
                                                    $rowBaseWithTax = max(0, $rowBaseWithTax - $extraDiscShare);
                                                }
                                                $finalServicePrice = (int) round($rowBaseWithTax);
                                            } else {
                                                $finalServicePrice = $invoice->total;
                                            }
                                        } else {
                                            $finalServicePrice = $order->total_amount ?? 0;
                                        }

                                        // مبلغ تمدید - خودکار/دستی
                                        $isRenewalManual = ($order->renewal_price_type ?? 'auto') === 'manual';
                                        $calculatedRenewalPrice = $isRenewalManual
                                            ? ($order->renewal_price ?? 0)
                                            : (($order->service && $order->billing_cycle && isset($order->service->renewal_prices[$order->billing_cycle]))
                                                ? $order->service->renewal_prices[$order->billing_cycle]
                                                : ($order->renewal_price ?? 0));

                                        $catSlug = $order->service?->category?->slug;
                                        $isHostingOrder = $showDirectAdminTab && (($catSlug === 'hosting') || !empty($order->hostingAccount));
                                        $isDomainOrder = $showDomainTab && (($catSlug === 'domain') || !empty($order->domainRecord));

                                        $searchableText = strtolower(($order->service?->name ?? $order->notes ?? 'سرویس') . ' ' . $order->order_number . ' ' . ($order->invoice?->invoice_number ?? '') . ' ' . $statusName . ' ' . ($isHostingOrder ? (($order->hostingAccount?->username ?? '') . ' ' . ($order->hostingAccount?->domain ?? '')) : '') . ' ' . ($isDomainOrder ? ($order->domainRecord?->domain_name ?? '') : ''));
                                    @endphp

                                    <tr class="group bg-white dark:bg-gray-800 hover:bg-indigo-50/50 dark:hover:bg-indigo-500/10 transition-colors duration-300"
                                        data-search="{{ $searchableText }}" data-status="{{ $statusName }}"
                                        x-show="(!orderSearch || $el.dataset.search.includes(orderSearch.toLowerCase())) && (!orderStatus || $el.dataset.status === orderStatus)">

                                        {{-- سرویس --}}
                                        <td class="px-6 py-4 align-middle">
                                            <div class="flex items-center gap-3">
                                                <div
                                                    class="flex-shrink-0 w-11 h-11 rounded-2xl {{ $isHostingOrder ? 'bg-sky-100 dark:bg-sky-500/20 text-sky-600 dark:text-sky-400 border border-sky-200 dark:border-sky-500/30' : ($isDomainOrder ? 'bg-indigo-100 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-500/30' : 'bg-indigo-100 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-500/30') }} flex items-center justify-center font-black text-base">
                                                    @if($isHostingOrder)
                                                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2"/>
                                                        </svg>
                                                    @elseif($isDomainOrder)
                                                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"/>
                                                        </svg>
                                                    @else
                                                        {{ mb_substr($order->service?->name ?? 'د', 0, 1) }}
                                                    @endif
                                                </div>
                                                <div class="min-w-0">
                                                    <div class="flex items-center gap-2 flex-wrap">
                                                        <span class="font-black text-gray-900 dark:text-white text-base truncate">
                                                            {{ $order->service?->name ?? $order->notes ?? 'ردیف دستی' }}
                                                        </span>
                                                        @if($isHostingOrder)
                                                            <span class="px-2 py-0.5 rounded-md text-[10px] font-black bg-sky-50 text-sky-700 dark:bg-sky-500/10 dark:text-sky-300 border border-sky-200/60 dark:border-sky-500/20 shrink-0">
                                                                هاستینگ
                                                            </span>
                                                        @elseif($isDomainOrder)
                                                            <span class="px-2 py-0.5 rounded-md text-[10px] font-black bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300 border border-indigo-200/60 dark:border-indigo-500/20 shrink-0">
                                                                دامنه
                                                            </span>
                                                        @endif
                                                    </div>

                                                    @if($showDirectAdminTab && $order->hostingAccount)
                                                        <div class="mt-1 flex items-center gap-1.5 text-xs font-bold text-sky-600 dark:text-sky-400">
                                                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2"/>
                                                            </svg>
                                                            @if(Route::has('user.directadmin.accounts.show'))
                                                                <a href="{{ route('user.directadmin.accounts.show', $order->hostingAccount->username) }}" class="hover:underline dir-ltr truncate max-w-[180px]">
                                                                    {{ $order->hostingAccount->username }} ({{ $order->hostingAccount->domain }})
                                                                </a>
                                                            @else
                                                                <span class="dir-ltr truncate max-w-[180px]">
                                                                    {{ $order->hostingAccount->username }} ({{ $order->hostingAccount->domain }})
                                                                </span>
                                                            @endif
                                                        </div>
                                                    @elseif($showDomainTab && $order->domainRecord)
                                                        <div class="mt-1 flex items-center gap-1.5 text-xs font-bold text-indigo-600 dark:text-indigo-400">
                                                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"/>
                                                            </svg>
                                                            @if(Route::has('user.domainmanager.domains.show'))
                                                                <a href="{{ route('user.domainmanager.domains.show', $order->domainRecord->domain_name) }}" class="hover:underline dir-ltr truncate max-w-[180px]">
                                                                    {{ $order->domainRecord->domain_name }}
                                                                </a>
                                                            @else
                                                                <span class="dir-ltr truncate max-w-[180px]">
                                                                    {{ $order->domainRecord->domain_name }}
                                                                </span>
                                                            @endif
                                                        </div>
                                                    @endif

                                                    <div class="text-xs font-bold text-gray-400 mt-1 uppercase tabular-nums dir-ltr text-right">{{ $order->order_number }}</div>
                                                </div>
                                            </div>
                                        </td>

                                        {{-- شماره فاکتور --}}
                                        <td class="px-6 py-4 text-center align-middle">
                                            @if($invoice)
                                                <a href="{{ route('services.invoices.show', ['invoice' => $invoice, 'from' => 'client_orders']) }}" onclick="event.stopPropagation()" class="inline-flex items-center gap-1.5 bg-gray-100 hover:bg-indigo-100 dark:bg-gray-700/50 dark:hover:bg-indigo-500/20 text-sm font-bold text-gray-600 hover:text-indigo-700 dark:text-gray-300 dark:hover:text-indigo-300 px-3 py-1.5 rounded-md tabular-nums transition-colors">
                                                    <svg class="w-4 h-4 text-gray-400 hover:text-indigo-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                                    {{ $faNum($invoice->invoice_number) }}
                                                </a>
                                            @else
                                                <span class="text-sm font-bold text-gray-400">بدون فاکتور</span>
                                            @endif
                                        </td>

                                        {{-- دوره و مبلغ تمدید --}}
                                        <td class="px-6 py-4 align-middle text-center">
                                            @if($order->billing_cycle && $calculatedRenewalPrice > 0)
                                                <div>
                                                    <span class="font-black text-slate-800 dark:text-slate-200 text-sm tabular-nums">{{ $faNum(number_format($calculatedRenewalPrice)) }}</span>
                                                    <span class="text-xs text-gray-500">{{ $currencyLabel }}</span>
                                                </div>
                                                <span class="inline-block mt-1.5 text-xs font-black text-indigo-700 dark:text-indigo-300 bg-indigo-100 dark:bg-indigo-500/20 px-2.5 py-1 rounded-md">
                                                    {{ $billingCycleLabels[$order->billing_cycle] ?? 'نامشخص' }}
                                                </span>
                                                <div class="text-[10px] {{ $isRenewalManual ? 'text-amber-500' : 'text-indigo-500' }} mt-1 cursor-help">
                                                    {{ $isRenewalManual ? '(دستی)' : '(خودکار)' }}
                                                </div>
                                            @else
                                                <span class="text-xs font-bold text-gray-400 bg-gray-100 dark:bg-gray-800 px-2 py-1 rounded-md">بدون تمدید</span>
                                            @endif
                                        </td>

                                        {{-- مبلغ نهایی سرویس (فاکتور) --}}
                                        <td class="px-6 py-4 text-center align-middle">
                                            <div class="font-black text-gray-900 dark:text-gray-100 text-base tabular-nums">{{ $faNum(number_format($finalServicePrice)) }}</div>
                                            <div class="text-[10px] font-bold text-gray-400 mt-0.5">{{ $currencyLabel }}</div>
                                        </td>

                                        {{-- تاریخ صدور --}}
                                        <td class="px-6 py-4 text-center align-middle">
                                            <span class="font-bold text-gray-700 dark:text-gray-300 text-sm tabular-nums dir-ltr block">
                                                {{ $issueDate ? $faNum($toJalali($issueDate)->format('Y/m/d')) : '—' }}
                                            </span>
                                        </td>

                                        {{-- تاریخ تمدید --}}
                                        <td class="px-6 py-4 align-middle text-center">
                                            @if($renewalDate)
                                                <div
                                                    class="font-black text-gray-700 dark:text-gray-300 text-sm tabular-nums dir-ltr whitespace-nowrap">
                                                    {{ $faNum($toJalali($renewalDate)->format('Y/m/d')) }}
                                                </div>
                                            @else
                                                <span class="text-sm text-gray-400 font-bold">—</span>
                                            @endif
                                        </td>

                                        {{-- وضعیت --}}
                                        <td class="px-6 py-4 align-middle text-center">
                                            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-black border"
                                                  style="background: {{ $statusColor }}15; color: {{ $statusColor }}; border-color: {{ $statusColor }}40">
                                                <span class="w-2 h-2 rounded-full animate-pulse" style="background: {{ $statusColor }}"></span>
                                                {{ $statusName }}
                                            </span>
                                        </td>

                                        {{-- جزئیات --}}
                                        <td class="px-6 py-4 align-middle text-end">
                                            <a href="{{ route('services.orders.show', ['order' => $order, 'from' => 'client']) }}"
                                               class="inline-flex items-center justify-center w-10 h-10 rounded-xl bg-white border border-gray-200 text-gray-500 hover:text-indigo-600 hover:border-indigo-400 hover:bg-indigo-50 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-400 dark:hover:text-indigo-400 dark:hover:bg-indigo-500/20 transition-all shadow-sm active:scale-95"
                                               title="جزئیات سفارش">
                                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>

                        {{-- Pagination Footer --}}
                        @if($clientOrders instanceof \Illuminate\Pagination\AbstractPaginator && $clientOrders->total() > 0)
                            <div class="px-6 py-4 border-t border-gray-100 dark:border-gray-700/50 bg-gray-50/50 dark:bg-gray-900/20 flex flex-col sm:flex-row items-center justify-between gap-4">
                                <div class="flex flex-wrap items-center gap-3 text-xs text-gray-500 dark:text-gray-400">
                                    <span>
                                        نمایش
                                        <strong class="text-gray-800 dark:text-gray-200">{{ $faNum($clientOrders->firstItem() ?? 0) }}</strong>
                                        تا
                                        <strong class="text-gray-800 dark:text-gray-200">{{ $faNum($clientOrders->lastItem() ?? 0) }}</strong>
                                        از
                                        <strong class="text-gray-800 dark:text-gray-200">{{ $faNum($clientOrders->total()) }}</strong>
                                        سفارش
                                    </span>
                                </div>

                                @if($clientOrders->hasPages())
                                    <div>
                                        {{ $clientOrders->withQueryString()->fragment('orders')->links('clients::partials.pagination') }}
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>
                @else
                    <div class="flex flex-col items-center justify-center py-20 text-center">
                        <span class="flex items-center justify-center w-16 h-16 rounded-2xl bg-gray-100 dark:bg-gray-800 text-gray-400 mb-4">
                            <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        </span>
                        <h3 class="text-base font-bold text-gray-900 dark:text-white mb-1">سفارشی ثبت نشده</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400">این {{ config('clients.labels.singular') }}
                            هنوز هیچ سفارش یا سرویس فعالی ندارد.</p>
                    </div>
                @endif
            </div>
            @endif

            @if($showServicesTab)
            {{-- ================= Invoices Tab ================= --}}
            @php
                $invHideCanceled = (bool)($invoiceHideCanceled ?? false);
                $invSelectedStatusIds = array_values(array_map('intval', $invoiceSelectedStatusIds ?? []));
                $invStatusCollection = $invoiceStatuses ?? collect([]);
                $invStatusOptions = $invStatusCollection->map(fn($st) => [
                    'id' => (int)$st->id,
                    'name' => $st->name,
                    'color' => $st->color ?: '#6b7280',
                ])->values()->all();
                $invSearchValue = $invoiceSearch ?? '';
                $invSortBy = $invoiceSortBy ?? '';
                $invSortDir = $invoiceSortDir ?? 'desc';
                $invPageIds = $clientInvoices instanceof \Illuminate\Pagination\AbstractPaginator
                    ? $clientInvoices->getCollection()->pluck('id')->map(fn($id) => (int)$id)->values()->all()
                    : collect($clientInvoices)->pluck('id')->map(fn($id) => (int)$id)->values()->all();

                $invMergeableIds = [];
                foreach ($clientInvoices as $invCheck) {
                    $invRem = $invCheck->remainingAmount();
                    $invCanc = $invCheck->isCanceled();
                    $invMerg = $invCheck->isMerged();
                    if ($invCheck->invoice_number && !$invCanc && !$invMerg && $invRem > 0 && empty($invCheck->meta['is_merged_invoice'])) {
                        $invMergeableIds[] = (int)$invCheck->id;
                    }
                }

                $invSortUrl = function (string $column, string $defaultDir = 'asc') use ($client, $invSortBy, $invSortDir) {
                    $nextDir = ($invSortBy === $column)
                        ? ($invSortDir === 'asc' ? 'desc' : 'asc')
                        : $defaultDir;

                    $params = request()->except(['invoices_page', 'invoice_sort', 'invoice_dir']);
                    $params['invoice_sort'] = $column;
                    $params['invoice_dir'] = $nextDir;

                    return route('user.clients.show', array_merge(['client' => $client->id], $params)) . '#invoices';
                };

                $invHasActiveFilters = request()->hasAny(['invoice_search', 'invoice_status_ids', 'status_ids', 'invoice_sort', 'invoice_dir']);
                $invResetParams = request()->except(['invoices_page', 'invoice_search', 'invoice_status_ids', 'status_ids', 'invoice_sort', 'invoice_dir']);
                $invResetUrl = route('user.clients.show', array_merge(['client' => $client->id], $invResetParams)) . '#invoices';
                $invRenderSortIcon = function (string $column) use ($invSortBy, $invSortDir) {
                    if ($invSortBy !== $column) {
                        return '<svg class="w-3.5 h-3.5 text-slate-400 dark:text-slate-400 opacity-60 group-hover/sort:opacity-100 transition-opacity shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 9l4-4 4 4m0 6l-4 4-4-4"/></svg>';
                    }
                    if ($invSortDir === 'asc') {
                        return '<svg class="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7"/></svg>';
                    }
                    return '<svg class="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>';
                };
            @endphp
            <script>
                function clientInvoiceBulkManager(pageIds, mergeableIds, bulkUrl, bulkCancelUrl, mergeBaseUrl, customerId) {
                    return {
                        pageIds: Array.isArray(pageIds) ? pageIds : [],
                        mergeableIds: Array.isArray(mergeableIds) ? mergeableIds : [],
                        selectedInvoices: [],
                        downloading: false,
                        downloadMode: null,
                        canceling: false,
                        errorMessage: '',
                        successMessage: '',
                        toFaNum(val) {
                            const fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
                            return String(val).replace(/\d/g, d => fa[d]);
                        },
                        get allSelected() {
                            return this.pageIds.length > 0 && this.pageIds.every(id => this.selectedInvoices.includes(id));
                        },
                        get someSelected() {
                            return this.selectedInvoices.length > 0 && !this.allSelected;
                        },
                        get selectedMergeableIds() {
                            return this.selectedInvoices.filter(id => this.mergeableIds.includes(Number(id)));
                        },
                        toggleAll(checked) {
                            this.errorMessage = '';
                            if (checked) {
                                this.selectedInvoices = [...new Set([...this.selectedInvoices, ...this.pageIds])];
                            } else {
                                this.selectedInvoices = this.selectedInvoices.filter(id => !this.pageIds.includes(id));
                            }
                        },
                        toggleOne(id, checked) {
                            this.errorMessage = '';
                            id = Number(id);
                            if (checked) {
                                if (!this.selectedInvoices.includes(id)) this.selectedInvoices.push(id);
                            } else {
                                this.selectedInvoices = this.selectedInvoices.filter(item => item !== id);
                            }
                        },
                        clearSelection() {
                            this.selectedInvoices = [];
                            this.errorMessage = '';
                        },
                        submitMerge() {
                            if (this.selectedMergeableIds.length < 2) return;
                            window.location.href = mergeBaseUrl + '&customer_id=' + customerId + '&merge_invoices=' + this.selectedMergeableIds.join(',');
                        },
                        async downloadBulk(mode) {
                            if (this.selectedInvoices.length === 0 || this.downloading || this.canceling) return;
                            this.downloading = true;
                            this.downloadMode = mode;
                            this.errorMessage = '';
                            this.successMessage = '';
                            try {
                                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                                const response = await fetch(bulkUrl, {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/pdf, application/zip, application/json',
                                        'X-CSRF-TOKEN': csrf,
                                    },
                                    body: JSON.stringify({
                                        ids: this.selectedInvoices,
                                        mode: mode,
                                    }),
                                });

                                if (!response.ok) {
                                    let msg = 'خطا در تولید فایل. لطفاً دوباره تلاش کنید.';
                                    try {
                                        const data = await response.json();
                                        if (data.message) msg = data.message;
                                    } catch (e) {}
                                    this.errorMessage = msg;
                                    return;
                                }

                                const disposition = response.headers.get('Content-Disposition') || '';
                                const utf8Match = disposition.match(/filename\*=UTF-8''([^;]+)/i);
                                const asciiMatch = disposition.match(/filename="?([^";]+)"?/i);
                                const fallbackName = mode === 'zip' ? 'invoices.zip' : 'invoices.pdf';
                                const filename = utf8Match
                                    ? decodeURIComponent(utf8Match[1].trim())
                                    : (asciiMatch ? asciiMatch[1].trim() : fallbackName);

                                const blob = await response.blob();
                                const url = window.URL.createObjectURL(blob);
                                const a = document.createElement('a');
                                a.href = url;
                                a.download = filename;
                                document.body.appendChild(a);
                                a.click();
                                a.remove();
                                window.URL.revokeObjectURL(url);
                            } catch (err) {
                                this.errorMessage = 'ارتباط با سرور برقرار نشد. لطفاً دوباره تلاش کنید.';
                            } finally {
                                this.downloading = false;
                                this.downloadMode = null;
                            }
                        },
                        async bulkCancel() {
                            if (this.selectedInvoices.length === 0 || this.downloading || this.canceling) return;
                            const countFa = this.toFaNum(this.selectedInvoices.length);
                            if (!confirm(`آیا از تغییر وضعیت ${countFa} فاکتور انتخاب‌شده به «لغو شده» اطمینان دارید؟ پرداخت‌های مرتبط با آن‌ها نیز لغو خواهند شد.`)) {
                                return;
                            }
                            this.canceling = true;
                            this.errorMessage = '';
                            this.successMessage = '';
                            try {
                                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                                const response = await fetch(bulkCancelUrl, {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/json',
                                        'X-CSRF-TOKEN': csrf,
                                    },
                                    body: JSON.stringify({ ids: this.selectedInvoices }),
                                });
                                const data = await response.json().catch(() => ({}));
                                if (!response.ok) {
                                    this.errorMessage = data.message || 'خطا در لغو گروهی فاکتورها.';
                                    return;
                                }
                                this.successMessage = data.message || 'فاکتورهای انتخاب‌شده با موفقیت لغو شدند.';
                                setTimeout(() => window.location.reload(), 600);
                            } catch (err) {
                                this.errorMessage = 'ارتباط با سرور برقرار نشد. لطفاً دوباره تلاش کنید.';
                            } finally {
                                this.canceling = false;
                            }
                        }
                    };
                }
            </script>
            <div x-show="activeTab === 'invoices'" x-cloak
                 x-data="clientInvoiceBulkManager(@js($invPageIds), @js($invMergeableIds), @js(Route::has('services.invoices.bulk-pdf') ? route('services.invoices.bulk-pdf') : '#'), @js(Route::has('services.invoices.bulk-cancel') ? route('services.invoices.bulk-cancel') : '#'), @js(Route::has('services.invoices.create') ? route('services.invoices.create', ['type' => 'invoice']) : '#'), @js($client->id))"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" class="p-6 sm:p-8">

                {{-- Invoices Summary Strip --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                    <div class="{{ $statCardClass }} bg-white dark:bg-gray-800/60 border-gray-100 dark:border-gray-700/50 shadow-sm backdrop-blur-xl">
                        <span class="flex items-center justify-center w-12 h-12 rounded-xl bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 shrink-0">
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <span class="text-xs font-bold text-gray-400 uppercase tracking-wide block mb-1 truncate">تعداد فاکتور</span>
                            <div class="flex flex-wrap items-baseline gap-1">
                                <span class="text-xl xl:text-2xl font-black text-gray-900 dark:text-white tabular-nums">{{ $faNum(number_format($clientInvoiceStats['count'])) }}</span>
                                <span class="text-[11px] font-medium text-gray-400 ms-1">فاکتور</span>
                            </div>
                        </div>
                    </div>
                    <div class="{{ $statCardClass }} bg-white dark:bg-gray-800/60 border-gray-100 dark:border-gray-700/50 shadow-sm backdrop-blur-xl">
                        <span class="flex items-center justify-center w-12 h-12 rounded-xl bg-gray-100 dark:bg-gray-700/50 text-gray-500 dark:text-gray-400 shrink-0">
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                            </svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <span class="text-xs font-bold text-gray-400 uppercase tracking-wide block mb-1 truncate">جمع کل مبالغ</span>
                            <div class="flex flex-wrap items-baseline gap-1">
                                <span class="text-xl xl:text-2xl font-black text-gray-900 dark:text-white tabular-nums">{{ $faNum(number_format($clientInvoiceStats['total'])) }}</span>
                                <span class="text-[11px] font-medium text-gray-400 ms-1">{{ $currencyLabel }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="{{ $statCardClass }} bg-emerald-50/60 dark:bg-emerald-500/5 border-emerald-100 dark:border-emerald-500/20 shadow-sm">
                        <span class="flex items-center justify-center w-12 h-12 rounded-xl bg-emerald-100 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 shrink-0">
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                            </svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <span class="text-xs font-bold text-emerald-600 dark:text-emerald-400 uppercase tracking-wide block mb-1 truncate">پرداخت‌شده</span>
                            <div class="flex flex-wrap items-baseline gap-1">
                                <span class="text-xl xl:text-2xl font-black text-emerald-700 dark:text-emerald-400 tabular-nums">{{ $faNum(number_format($clientInvoiceStats['paid'])) }}</span>
                                <span class="text-[11px] font-medium text-emerald-500/80 ms-1">{{ $currencyLabel }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="{{ $statCardClass }} bg-amber-50/60 dark:bg-amber-500/5 border-amber-100 dark:border-amber-500/20 shadow-sm">
                        <span class="flex items-center justify-center w-12 h-12 rounded-xl bg-amber-100 dark:bg-amber-500/20 text-amber-600 dark:text-amber-400 shrink-0">
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <span class="text-xs font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wide block mb-1 truncate">مانده دریافتی</span>
                            <div class="flex flex-wrap items-baseline gap-1">
                                <span class="text-xl xl:text-2xl font-black text-amber-700 dark:text-amber-400 tabular-nums">{{ $faNum(number_format($clientInvoiceStats['due'])) }}</span>
                                <span class="text-[11px] font-medium text-amber-500/80 ms-1">{{ $currencyLabel }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Filter Bar --}}
                <form method="GET"
                      action="{{ route('user.clients.show', $client->id) }}#invoices"
                      class="relative z-20 bg-white dark:bg-gray-800/60 p-4 rounded-2xl border border-gray-100 dark:border-gray-700/50 shadow-sm mb-6 backdrop-blur-xl">
                    @foreach(request()->except(['invoices_page', 'invoice_search', 'invoice_status_ids', 'status_ids', 'hide_canceled', 'invoice_sort', 'invoice_dir']) as $pKey => $pVal)
                        @if(is_array($pVal))
                            @foreach($pVal as $subVal)
                                <input type="hidden" name="{{ $pKey }}[]" value="{{ $subVal }}">
                            @endforeach
                        @else
                            <input type="hidden" name="{{ $pKey }}" value="{{ $pVal }}">
                        @endif
                    @endforeach
                    @if($invSortBy !== '')
                        <input type="hidden" name="invoice_sort" value="{{ $invSortBy }}">
                        <input type="hidden" name="invoice_dir" value="{{ $invSortDir }}">
                    @endif
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-3.5 items-center">
                        <div class="relative md:col-span-4">
                            <div class="absolute inset-y-0 start-0 ps-4 flex items-center pointer-events-none">
                                <svg class="w-5 h-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                            </div>
                            <input type="text" name="invoice_search" value="{{ $invSearchValue }}" placeholder="جستجوی شماره فاکتور..." class="w-full rounded-xl border-gray-200 bg-gray-50 dark:bg-gray-900/50 dark:border-gray-700 ps-11 pe-4 py-3 text-sm focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-500 transition-all dark:text-white">
                        </div>

                        <div class="md:col-span-3 relative"
                             x-data="{
                                 open: false,
                                 search: '',
                                 options: @js($invStatusOptions),
                                 selected: @js($invSelectedStatusIds),
                                 get filtered() {
                                     const q = this.search.trim().toLowerCase();
                                     if (!q) return this.options;
                                     return this.options.filter(o => o.name.toLowerCase().includes(q));
                                 },
                                 toggle(id) {
                                     id = Number(id);
                                     if (this.selected.includes(id)) {
                                         this.selected = this.selected.filter(i => i !== id);
                                     } else {
                                         this.selected.push(id);
                                     }
                                 },
                                 selectAll() {
                                     this.selected = this.options.map(o => Number(o.id));
                                 },
                                 clear() {
                                     this.selected = [];
                                 },
                                 buttonLabel() {
                                     if (this.selected.length === 0) return 'همه وضعیت‌ها';
                                     if (this.selected.length === 1) {
                                         const found = this.options.find(o => Number(o.id) === Number(this.selected[0]));
                                         return found ? found.name : '۱ وضعیت انتخاب شده';
                                     }
                                     const fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
                                     return String(this.selected.length).replace(/\d/g, d => fa[d]) + ' وضعیت انتخاب شده';
                                 }
                             }"
                             @click.outside="open = false">
                            <template x-for="id in selected" :key="id">
                                <input type="hidden" name="invoice_status_ids[]" :value="id">
                            </template>
                            <button type="button"
                                    @click="open = !open"
                                    class="w-full flex items-center justify-between gap-2 rounded-xl border px-4 py-3 text-sm transition-all cursor-pointer text-start"
                                    :class="open || selected.length > 0
                                        ? 'border-indigo-400 bg-indigo-50/70 text-indigo-700 dark:bg-indigo-500/15 dark:border-indigo-500/40 dark:text-indigo-200 ring-2 ring-indigo-500/10'
                                        : 'border-gray-200 bg-gray-50 text-slate-600 dark:bg-gray-900/50 dark:border-gray-700 dark:text-slate-300'">
                                <span class="truncate font-bold flex items-center gap-2">
                                    <template x-if="selected.length === 1">
                                        <span class="w-2.5 h-2.5 rounded-full shrink-0"
                                              :style="'background:' + (options.find(o => Number(o.id) === Number(selected[0]))?.color || '#6366f1')"></span>
                                    </template>
                                    <span x-text="buttonLabel()"></span>
                                </span>
                                <svg class="w-4 h-4 shrink-0 transition-transform duration-200" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </button>

                            <div x-show="open"
                                 x-cloak
                                 x-transition.opacity.duration.150ms
                                 class="absolute z-50 mt-2 w-full min-w-[230px] rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-xl overflow-hidden">
                                <div class="p-2.5 border-b border-gray-100 dark:border-gray-800 space-y-2">
                                    <input type="text"
                                           x-model="search"
                                           placeholder="جستجوی وضعیت..."
                                           class="w-full rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 px-3 py-2 text-xs text-gray-800 dark:text-gray-100 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                                    <div class="flex items-center justify-between text-[11px] font-bold px-1">
                                        <button type="button" @click="selectAll()" class="text-indigo-600 dark:text-indigo-300 hover:underline">انتخاب همه</button>
                                        <button type="button" @click="clear()" class="text-rose-600 dark:text-rose-400 hover:underline">پاک کردن</button>
                                    </div>
                                </div>
                                <ul class="max-h-56 overflow-y-auto p-1.5 space-y-0.5">
                                    <template x-for="opt in filtered" :key="opt.id">
                                        <li>
                                            <button type="button"
                                                    @click="toggle(opt.id)"
                                                    class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-xl text-xs font-bold transition-colors text-start"
                                                    :class="selected.includes(Number(opt.id))
                                                        ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-200'
                                                        : 'text-slate-600 dark:text-slate-300 hover:bg-gray-50 dark:hover:bg-gray-800'">
                                                <span class="flex items-center gap-2 min-w-0">
                                                    <span class="w-2.5 h-2.5 rounded-full shrink-0" :style="'background:' + opt.color"></span>
                                                    <span class="truncate" x-text="opt.name"></span>
                                                </span>
                                                <span class="w-4 h-4 rounded border flex items-center justify-center shrink-0 transition-colors"
                                                      :class="selected.includes(Number(opt.id))
                                                          ? 'bg-indigo-600 border-indigo-600 text-white'
                                                          : 'border-gray-300 dark:border-gray-600'">
                                                    <svg x-show="selected.includes(Number(opt.id))" class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                                    </svg>
                                                </span>
                                            </button>
                                        </li>
                                    </template>
                                    <li x-show="filtered.length === 0" class="px-3 py-3 text-center text-xs text-slate-600 dark:text-slate-300">
                                        وضعیتی یافت نشد
                                    </li>
                                </ul>
                                <div class="p-2 border-t border-gray-100 dark:border-gray-800 bg-gray-50/70 dark:bg-gray-900/60">
                                    <button type="submit"
                                            class="w-full py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-colors">
                                        اعمال وضعیت‌ها
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="md:col-span-3">
                            <input type="hidden" name="hide_canceled" value="0">
                            <label
                                class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl border cursor-pointer select-none transition-all duration-200 {{ $invHideCanceled ? 'bg-indigo-50 border-indigo-200 text-indigo-700 dark:bg-indigo-500/15 dark:border-indigo-500/30 dark:text-indigo-300' : 'bg-gray-50 border-gray-200 text-slate-600 dark:bg-gray-900/50 dark:border-gray-700 dark:text-slate-300 hover:border-indigo-300 dark:hover:border-indigo-500/40' }}">
                                <span class="text-xs font-bold flex items-center gap-1.5 whitespace-nowrap">
                                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                              d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                                    </svg>
                                    مخفی کردن لغو و ادغام شده‌ها
                                </span>
                                <input type="checkbox" name="hide_canceled" value="1"
                                       class="sr-only peer"
                                       @checked($invHideCanceled)
                                       onchange="this.form.submit()">
                                <span class="relative w-9 h-5 bg-gray-300 dark:bg-gray-700 rounded-full shrink-0 transition-colors peer-checked:bg-indigo-600 dark:peer-checked:bg-indigo-500 after:content-[''] after:absolute after:top-0.5 after:start-0.5 after:w-4 after:h-4 after:rounded-full after:bg-white after:transition-transform peer-checked:after:translate-x-4 rtl:peer-checked:after:-translate-x-4"></span>
                            </label>
                        </div>

                        <div class="md:col-span-2 flex gap-2">
                            <button type="submit"
                                    class="flex-1 px-4 py-3 rounded-xl bg-indigo-50 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border dark:border-indigo-500/30 text-xs font-bold hover:bg-indigo-100 dark:hover:bg-indigo-500/25 transition-colors flex items-center justify-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                                </svg>
                                فیلتر
                            </button>
                            @if($invHasActiveFilters)
                                <a href="{{ $invResetUrl }}" title="پاک کردن فیلترها"
                                   class="px-3.5 py-3 rounded-xl bg-red-50 dark:bg-red-500/10 text-red-600 dark:text-red-400 text-xs font-bold hover:bg-red-100 dark:hover:bg-red-500/20 transition-colors flex items-center justify-center">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                    </svg>
                                </a>
                            @endif
                        </div>
                    </div>
                </form>

                {{-- Bulk Action Bar --}}
                <div x-show="selectedInvoices.length > 0"
                     x-cloak
                     x-transition.opacity.duration.200ms
                     class="rounded-2xl border border-indigo-200 dark:border-indigo-500/30 bg-indigo-50/90 dark:bg-indigo-500/15 px-5 py-3.5 shadow-sm backdrop-blur-xl mb-6 space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-3 text-sm text-indigo-900 dark:text-indigo-200">
                            <span class="inline-flex items-center justify-center min-w-[28px] h-7 px-2 rounded-lg bg-indigo-600 text-white font-black text-xs tabular-nums"
                                  x-text="toFaNum(selectedInvoices.length)"></span>
                            <span class="font-bold">فاکتور انتخاب شده است</span>
                            <button type="button"
                                    @click="clearSelection()"
                                    :disabled="downloading"
                                    class="text-xs font-bold text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-300 underline-offset-4 hover:underline disabled:opacity-50 transition-colors">
                                لغو انتخاب
                            </button>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button"
                                    @click="submitMerge()"
                                    :disabled="selectedMergeableIds.length < 2 || downloading"
                                    :class="selectedMergeableIds.length < 2 ? 'bg-gray-200 text-gray-500 cursor-not-allowed dark:bg-gray-700/60 dark:text-slate-400' : 'bg-indigo-600 text-white hover:bg-indigo-700 shadow-sm'"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold transition-all active:scale-95">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                                ادغام فاکتورها
                                <span x-show="selectedMergeableIds.length > 0" class="px-1.5 py-0.5 rounded-md bg-indigo-500/30 text-[10px] tabular-nums" x-text="toFaNum(selectedMergeableIds.length)"></span>
                            </button>

                            <button type="button"
                                    @click="downloadBulk('merged')"
                                    :disabled="downloading"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white text-xs font-bold shadow-sm transition-all active:scale-95">
                                <template x-if="downloading && downloadMode === 'merged'">
                                    <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                    </svg>
                                </template>
                                <template x-if="!(downloading && downloadMode === 'merged')">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                    </svg>
                                </template>
                                <span x-text="downloading && downloadMode === 'merged' ? 'در حال تولید PDF...' : 'دانلود PDF یکپارچه'"></span>
                            </button>

                            <button type="button"
                                    @click="downloadBulk('zip')"
                                    :disabled="downloading || canceling"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-100 hover:bg-indigo-200/80 dark:bg-indigo-500/20 dark:hover:bg-indigo-500/30 text-indigo-700 dark:text-indigo-200 border border-indigo-200 dark:border-indigo-500/30 disabled:opacity-60 text-xs font-bold transition-all active:scale-95">
                                <template x-if="downloading && downloadMode === 'zip'">
                                    <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                    </svg>
                                </template>
                                <template x-if="!(downloading && downloadMode === 'zip')">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/>
                                    </svg>
                                </template>
                                <span x-text="downloading && downloadMode === 'zip' ? 'در حال ساخت ZIP...' : 'دانلود جداگانه (ZIP)'"></span>
                            </button>

                            @can('services.invoices.cancel')
                                <div class="h-5 w-px bg-indigo-200 dark:bg-indigo-500/30 hidden sm:block"></div>
                                <button type="button"
                                        @click="bulkCancel()"
                                        :disabled="downloading || canceling"
                                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 dark:bg-rose-500/15 dark:hover:bg-rose-500/25 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30 disabled:opacity-60 text-xs font-bold transition-all active:scale-95">
                                    <template x-if="canceling">
                                        <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                        </svg>
                                    </template>
                                    <template x-if="!canceling">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/>
                                        </svg>
                                    </template>
                                    <span x-text="canceling ? 'در حال لغو...' : 'تغییر وضعیت به لغو شده'"></span>
                                </button>
                            @endcan
                        </div>
                    </div>

                    <div x-show="successMessage"
                         x-cloak
                         class="text-xs font-bold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/30 rounded-xl px-3.5 py-2"
                         x-text="successMessage"></div>

                    <div x-show="errorMessage"
                         x-cloak
                         class="text-xs font-bold text-rose-700 dark:text-rose-300 bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/30 rounded-xl px-3.5 py-2"
                         x-text="errorMessage"></div>
                </div>

                @if($clientInvoices->isNotEmpty())
                    <div class="bg-white dark:bg-gray-800/60 rounded-3xl border border-gray-100 dark:border-gray-700/50 shadow-sm overflow-hidden backdrop-blur-xl">
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-sm text-start divide-y divide-gray-100 dark:divide-gray-700/50">
                                <thead class="bg-gray-50/80 dark:bg-gray-900/40">
                                <tr>
                                    <th class="px-4 py-5 w-12 text-center">
                                        <input type="checkbox"
                                               aria-label="انتخاب همه فاکتورهای این صفحه"
                                               :checked="allSelected"
                                               x-effect="$el.indeterminate = someSelected"
                                               @change="toggleAll($event.target.checked)"
                                               class="w-4 h-4 rounded border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-indigo-600 focus:ring-indigo-500/30 cursor-pointer">
                                    </th>
                                    <th class="px-6 py-5 font-bold text-slate-600 dark:text-slate-300 text-xs uppercase tracking-wider text-start">
                                        <a href="{{ $invSortUrl('invoice_number', 'asc') }}"
                                           class="group/sort inline-flex items-center gap-1.5 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors {{ $invSortBy === 'invoice_number' ? 'text-indigo-600 dark:text-indigo-400' : '' }}">
                                            شماره فاکتور
                                            {!! $invRenderSortIcon('invoice_number') !!}
                                        </a>
                                    </th>
                                    <th class="px-6 py-5 font-bold text-slate-600 dark:text-slate-300 text-xs uppercase tracking-wider text-center">
                                        <a href="{{ $invSortUrl('total', 'desc') }}"
                                           class="group/sort inline-flex items-center justify-center gap-1.5 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors {{ $invSortBy === 'total' ? 'text-indigo-600 dark:text-indigo-400' : '' }}">
                                            مبلغ کل
                                            {!! $invRenderSortIcon('total') !!}
                                        </a>
                                    </th>
                                    <th class="px-6 py-5 font-bold text-slate-600 dark:text-slate-300 text-xs uppercase tracking-wider text-center">
                                        <a href="{{ $invSortUrl('payment_status', 'asc') }}"
                                           class="group/sort inline-flex items-center justify-center gap-1.5 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors {{ $invSortBy === 'payment_status' ? 'text-indigo-600 dark:text-indigo-400' : '' }}">
                                            وضعیت پرداخت
                                            {!! $invRenderSortIcon('payment_status') !!}
                                        </a>
                                    </th>
                                    <th class="px-6 py-5 font-bold text-slate-600 dark:text-slate-300 text-xs uppercase tracking-wider text-center">
                                        <a href="{{ $invSortUrl('issue_date', 'desc') }}"
                                           class="group/sort inline-flex items-center justify-center gap-1.5 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors {{ $invSortBy === 'issue_date' ? 'text-indigo-600 dark:text-indigo-400' : '' }}">
                                            تاریخ صدور
                                            {!! $invRenderSortIcon('issue_date') !!}
                                        </a>
                                    </th>
                                    <th class="px-6 py-5 font-bold text-slate-600 dark:text-slate-300 text-xs uppercase tracking-wider text-center">
                                        <a href="{{ $invSortUrl('due_date', 'desc') }}"
                                           class="group/sort inline-flex items-center justify-center gap-1.5 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors {{ $invSortBy === 'due_date' ? 'text-indigo-600 dark:text-indigo-400' : '' }}">
                                            تاریخ سررسید
                                            {!! $invRenderSortIcon('due_date') !!}
                                        </a>
                                    </th>
                                    <th class="px-6 py-5 font-bold text-slate-600 dark:text-slate-300 text-xs uppercase tracking-wider text-center">
                                        <a href="{{ $invSortUrl('status', 'asc') }}"
                                           class="group/sort inline-flex items-center justify-center gap-1.5 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors {{ $invSortBy === 'status' ? 'text-indigo-600 dark:text-indigo-400' : '' }}">
                                            وضعیت فاکتور
                                            {!! $invRenderSortIcon('status') !!}
                                        </a>
                                    </th>
                                    <th class="px-6 py-5 font-bold text-slate-600 dark:text-slate-300 text-xs uppercase tracking-wider text-end">عملیات</th>
                                </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-50 dark:divide-gray-700/40">
                                @foreach($clientInvoices as $invoice)
                                    @php
                                        $remaining   = $invoice->remainingAmount();
                                        $isCanceled  = $invoice->isCanceled();
                                        $isMerged    = $invoice->isMerged();

                                        if ($isMerged) {
                                            $statusName = $invoice->status?->name ?? 'ادغام شده';
                                        } elseif ($remaining <= 0 && !$isCanceled) {
                                            $statusName  = 'پرداخت شده';
                                        } else {
                                            $hasOverduePayment = false;
                                            if (!$isCanceled) {
                                                foreach ($invoice->payments as $payment) {
                                                    if ($invoice->due_date && $payment->paid_at) {
                                                        $pObj = $toJalali($payment->paid_at);
                                                        $dObj = $toJalali($invoice->due_date);
                                                        $pStr = $pObj instanceof \Morilog\Jalali\Jalalian ? $pObj->format('Y-m-d') : substr((string)$pObj, 0, 10);
                                                        $dStr = $dObj instanceof \Morilog\Jalali\Jalalian ? $dObj->format('Y-m-d') : substr((string)$dObj, 0, 10);
                                                        if ($pStr > $dStr) {
                                                            $hasOverduePayment = true;
                                                            break;
                                                        }
                                                    }
                                                }
                                            }
                                            $statusName = $hasOverduePayment ? 'معوقه' : ($invoice->status?->name  ?? '—');
                                        }
                                        $statusColor = $invoice->status?->color ?? ($allStatuses[$statusName]->color ?? '#6b7280');
                                    @endphp
                                    <tr class="group hover:bg-gray-50 dark:hover:bg-gray-700/20 transition-colors duration-200"
                                        :class="selectedInvoices.includes({{ (int)$invoice->id }}) ? 'bg-indigo-50/50 dark:bg-indigo-500/10' : ''">
                                        <td class="px-4 py-4 text-center">
                                            <input type="checkbox"
                                                   aria-label="انتخاب فاکتور {{ $faNum($invoice->invoice_number) }}"
                                                   :checked="selectedInvoices.includes({{ (int)$invoice->id }})"
                                                   @change="toggleOne({{ (int)$invoice->id }}, $event.target.checked)"
                                                   class="w-4 h-4 rounded border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-indigo-600 focus:ring-indigo-500/30 cursor-pointer">
                                        </td>
                                        <td class="px-6 py-4">
                                            <a href="{{ route('services.invoices.show', ['invoice' => $invoice, 'from' => 'client']) }}" class="font-bold text-indigo-600 dark:text-indigo-400 text-base tabular-nums hover:underline">
                                                {{ $faNum($invoice->invoice_number) }}
                                            </a>
                                            @if(!empty($invoice->meta['is_merged_invoice']))
                                                <span class="block mt-1 w-max inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-purple-50 text-purple-600 border border-purple-100 dark:bg-purple-500/10 dark:text-purple-400 dark:border-purple-500/20">حاصل ادغام</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 text-center">
                                            <span class="font-black text-gray-900 dark:text-gray-100 text-base tabular-nums">{{ $faNum(number_format($invoice->total)) }}</span>
                                            <span class="text-[11px] font-medium text-gray-400 block">{{ $currencyLabel }}</span>
                                        </td>
                                        <td class="px-6 py-4 text-center">
                                            @if($isCanceled)
                                                <span class="font-black text-rose-500 dark:text-rose-400 text-base tabular-nums">لغو شده</span>
                                            @elseif($isMerged)
                                                <span class="font-black text-purple-600 dark:text-purple-400 text-base tabular-nums">ادغام شده</span>
                                                <span class="block text-[11px] font-bold text-purple-500 mt-1">مبلغ به فاکتور جدید منتقل شد</span>
                                            @elseif($remaining <= 0)
                                                <span class="font-black text-emerald-600 dark:text-emerald-400 text-base tabular-nums">{{ $faNum(number_format($invoice->paid_amount)) }} <span class="text-[11px] font-medium">{{ $currencyLabel }}</span></span>
                                                <span class="block text-[11px] font-bold text-emerald-500 mt-1">تسویه کامل</span>
                                            @elseif($invoice->paid_amount > 0)
                                                <span class="font-bold text-blue-600 dark:text-blue-400 text-base tabular-nums">پرداختی: {{ $faNum(number_format($invoice->paid_amount)) }} <span class="text-[11px] font-medium">{{ $currencyLabel }}</span></span>
                                                <span class="block text-[11px] font-bold text-amber-600 dark:text-amber-400 mt-1 tabular-nums">مانده: {{ $faNum(number_format($remaining)) }} <span class="text-[11px] font-medium">{{ $currencyLabel }}</span></span>
                                            @else
                                                <span class="font-black text-gray-400 dark:text-gray-500 text-base tabular-nums">۰</span>
                                                <span class="block text-[11px] font-bold text-gray-400 mt-1">پرداخت نشده</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 text-center text-sm font-medium text-gray-500 dark:text-gray-400 dir-ltr whitespace-nowrap tabular-nums">
                                            {{ $faNum($toJalali($invoice->issue_date)->format('Y/m/d')) }}
                                        </td>
                                        <td class="px-6 py-4 text-center text-sm font-medium text-gray-500 dark:text-gray-400 dir-ltr whitespace-nowrap tabular-nums">
                                            {{ $invoice->due_date ? $faNum($toJalali($invoice->due_date)->format('Y/m/d')) : '—' }}
                                        </td>
                                        <td class="px-6 py-4 text-center">
                                            <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-bold border" style="background: {{ $statusColor }}1a; color: {{ $statusColor }}; border-color: {{ $statusColor }}33">
                                                <span class="w-2 h-2 rounded-full" style="background: {{ $statusColor }}"></span>
                                                {{ $statusName }}
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="flex items-center justify-end gap-2 opacity-100 sm:opacity-40 group-hover:opacity-100 transition-opacity duration-200">
                                                @if($remaining > 0 && !$isCanceled)
                                                    <a href="{{ route('services.invoices.payment', $invoice) }}" class="p-2.5 rounded-xl text-gray-400 hover:text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-500/10 transition-all hover:scale-110" title="ثبت پرداخت">
                                                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                                    </a>
                                                @endif
                                                <a href="{{ route('services.invoices.show', ['invoice' => $invoice, 'from' => 'client']) }}" class="p-2.5 rounded-xl text-gray-400 hover:text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-500/10 transition-all hover:scale-110" title="مشاهده">
                                                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                </a>
                                                <a href="{{ route('services.invoices.print', $invoice) }}" class="p-2.5 rounded-xl text-gray-400 hover:text-sky-600 hover:bg-sky-50 dark:hover:bg-sky-500/10 transition-all hover:scale-110" title="دانلود PDF">
                                                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                                                    </svg>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>

                        {{-- Pagination Footer --}}
                        @if($clientInvoices instanceof \Illuminate\Pagination\AbstractPaginator && $clientInvoices->total() > 0)
                            <div class="px-6 py-4 border-t border-gray-100 dark:border-gray-700/50 bg-gray-50/50 dark:bg-gray-900/20 flex flex-col sm:flex-row items-center justify-between gap-4">
                                <div class="flex flex-wrap items-center gap-3 text-xs text-gray-500 dark:text-gray-400">
                                    <span>
                                        نمایش
                                        <strong class="text-gray-800 dark:text-gray-200">{{ $faNum($clientInvoices->firstItem() ?? 0) }}</strong>
                                        تا
                                        <strong class="text-gray-800 dark:text-gray-200">{{ $faNum($clientInvoices->lastItem() ?? 0) }}</strong>
                                        از
                                        <strong class="text-gray-800 dark:text-gray-200">{{ $faNum($clientInvoices->total()) }}</strong>
                                        فاکتور
                                    </span>
                                </div>

                                @if($clientInvoices->hasPages())
                                    <div>
                                        {{ $clientInvoices->withQueryString()->fragment('invoices')->links('clients::partials.pagination') }}
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>
                @else
                    <div class="flex flex-col items-center justify-center py-20 text-center">
                        <span class="flex items-center justify-center w-16 h-16 rounded-2xl bg-gray-100 dark:bg-gray-800 text-gray-400 mb-4">
                            <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        </span>
                        <h3 class="text-base font-bold text-gray-900 dark:text-white mb-1">فاکتوری ثبت نشده</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400">این مشتری هنوز هیچ فاکتوری ندارد.</p>
                    </div>
                @endif
            </div>
            @endif

            @if($showDomainTab && view()->exists('domainmanager::partials.client-domains-tab'))
                {{-- ================= Domains Tab (DomainManager Module) ================= --}}
                <div x-show="activeTab === 'domains'" x-cloak
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('domainmanager::partials.client-domains-tab', ['client' => $client])
                </div>
            @endif

            @if($showDirectAdminTab && view()->exists('directadmin::partials.client-hosting-tab'))
                {{-- ================= Hosting Tab (DirectAdmin Module) ================= --}}
                <div x-show="activeTab === 'directadmin'" x-cloak
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('directadmin::partials.client-hosting-tab', ['client' => $client])
                </div>
            @endif
            @if(isset($accountingModule) && $accountingModule && $accountingModule->installed && $accountingModule->active)
                {{-- ================= Accounting Transactions Tab ================= --}}
                <div x-show="activeTab === 'transactions'" x-cloak
                     x-data="{ docSearch: '', docSource: '' }"
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" class="p-6 sm:p-8">

                    {{-- Accounting Transactions Summary Strip --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                        <div class="{{ $statCardClass }} bg-white dark:bg-gray-800/60 border-gray-100 dark:border-gray-700/50 shadow-sm backdrop-blur-xl">
                            <span class="flex items-center justify-center w-12 h-12 rounded-xl bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 shrink-0">
                                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <span class="text-xs font-bold text-gray-400 uppercase tracking-wide block mb-1 truncate">تعداد اسناد مالی</span>
                                <div class="flex flex-wrap items-baseline gap-1">
                                    <span class="text-xl xl:text-2xl font-black text-gray-900 dark:text-white tabular-nums">{{ $faNum(number_format($clientAccountingStats['documents_count'])) }}</span>
                                    <span class="text-[11px] font-medium text-gray-400 ms-1">سند</span>
                                </div>
                            </div>
                        </div>
                        <div class="{{ $statCardClass }} bg-white dark:bg-gray-800/60 border-gray-100 dark:border-gray-700/50 shadow-sm backdrop-blur-xl">
                            <span class="flex items-center justify-center w-12 h-12 rounded-xl bg-gray-100 dark:bg-gray-700/50 text-gray-500 dark:text-gray-400 shrink-0">
                                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <span class="text-xs font-bold text-gray-400 uppercase tracking-wide block mb-1 truncate">حجم گردش مالی</span>
                                <div class="flex flex-wrap items-baseline gap-1">
                                    <span class="text-xl xl:text-2xl font-black text-gray-900 dark:text-white tabular-nums">{{ $faNum(number_format($clientAccountingStats['total_turnover'])) }}</span>
                                    <span class="text-[11px] font-medium text-gray-400 ms-1">{{ \Modules\Accounting\App\Services\CurrencyService::getBaseCurrency() }}</span>
                                </div>
                            </div>
                        </div>
                        <div class="{{ $statCardClass }} bg-emerald-50/60 dark:bg-emerald-500/5 border-emerald-100 dark:border-emerald-500/20 shadow-sm">
                            <span class="flex items-center justify-center w-12 h-12 rounded-xl bg-emerald-100 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 shrink-0">
                                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                </svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <span class="text-xs font-bold text-emerald-600 dark:text-emerald-400 uppercase tracking-wide block mb-1 truncate">اسناد خودکار و متصل</span>
                                <div class="flex flex-wrap items-baseline gap-1">
                                    <span class="text-xl xl:text-2xl font-black text-emerald-700 dark:text-emerald-400 tabular-nums">{{ $faNum(number_format($clientAccountingStats['system_docs_count'])) }}</span>
                                    <span class="text-[11px] font-medium text-emerald-500/80 ms-1">سند</span>
                                </div>
                            </div>
                        </div>
                        <div class="{{ $statCardClass }} bg-amber-50/60 dark:bg-amber-500/5 border-amber-100 dark:border-amber-500/20 shadow-sm">
                            <span class="flex items-center justify-center w-12 h-12 rounded-xl bg-amber-100 dark:bg-amber-500/20 text-amber-600 dark:text-amber-400 shrink-0">
                                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                </svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <span class="text-xs font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wide block mb-1 truncate">اسناد دستی و متفرقه</span>
                                <div class="flex flex-wrap items-baseline gap-1">
                                    <span class="text-xl xl:text-2xl font-black text-amber-700 dark:text-amber-400 tabular-nums">{{ $faNum(number_format($clientAccountingStats['manual_docs_count'])) }}</span>
                                    <span class="text-[11px] font-medium text-amber-500/80 ms-1">سند</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Transactions Filter Bar --}}
                    <div class="bg-white dark:bg-gray-800/60 p-4 rounded-2xl border border-gray-100 dark:border-gray-700/50 shadow-sm mb-6 backdrop-blur-xl">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="relative">
                                <div class="absolute inset-y-0 start-0 ps-4 flex items-center pointer-events-none">
                                    <svg class="w-5 h-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                </div>
                                <input type="text" x-model="docSearch" placeholder="جستجوی شماره سند، شرح یا کد مرجع..." class="w-full rounded-xl border-gray-200 bg-gray-50 dark:bg-gray-900/50 dark:border-gray-700 ps-11 pe-4 py-3 text-sm focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-500 transition-all dark:text-white">
                            </div>
                            <select x-model="docSource" class="w-full rounded-xl border-gray-200 bg-gray-50 dark:bg-gray-900/50 dark:border-gray-700 px-4 py-3 text-sm focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-500 transition-all dark:text-white cursor-pointer">
                                <option value="">همه مبدأها</option>
                                <option value="services">فاکتور سرویس و خدمات</option>
                                <option value="booking">نوبت‌دهی</option>
                                <option value="market">فروشگاه</option>
                                <option value="manual">ثبت دستی / متفرقه</option>
                            </select>
                        </div>
                    </div>

                    @if(isset($accountingDocuments) && $accountingDocuments->count() > 0)
                        {{-- Table --}}
                        <div class="bg-white dark:bg-gray-800/60 rounded-3xl border border-gray-100 dark:border-gray-700/50 shadow-sm overflow-hidden backdrop-blur-xl">
                            <div class="overflow-x-auto">
                                <table class="min-w-full text-sm text-start divide-y divide-gray-100 dark:divide-gray-700/50">
                                    <thead class="bg-gray-50/80 dark:bg-gray-900/40">
                                    <tr>
                                        <th class="px-6 py-5 font-bold text-gray-500 dark:text-gray-400 text-xs uppercase tracking-wider text-start">شماره سند</th>
                                        <th class="px-6 py-5 font-bold text-gray-500 dark:text-gray-400 text-xs uppercase tracking-wider text-start">شرح سند</th>
                                        <th class="px-6 py-5 font-bold text-gray-500 dark:text-gray-400 text-xs uppercase tracking-wider text-center">مبلغ (جمع کل)</th>
                                        <th class="px-6 py-5 font-bold text-gray-500 dark:text-gray-400 text-xs uppercase tracking-wider text-center">سیستم مبدأ</th>
                                        <th class="px-6 py-5 font-bold text-gray-500 dark:text-gray-400 text-xs uppercase tracking-wider text-center">تاریخ ثبت</th>
                                        <th class="px-6 py-5 font-bold text-gray-500 dark:text-gray-400 text-xs uppercase tracking-wider text-end">عملیات</th>
                                    </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-50 dark:divide-gray-700/40">
                                    @foreach($accountingDocuments as $document)
                                        @php
                                            $moduleKey = $document->sourceDocument?->module ?? 'manual';
                                            $snapshot = $document->sourceDocument?->snapshot_data ?? [];
                                            $refNum = $snapshot['invoice_number'] ?? $snapshot['order_id'] ?? $snapshot['appointment_id'] ?? '';
                                            $searchableText = strtolower($document->document_number . ' ' . $document->description . ' ' . $refNum);
                                        @endphp
                                        <tr data-search="{{ $searchableText }}"
                                            data-source="{{ $moduleKey }}"
                                            x-show="(!docSearch || $el.dataset.search.includes(docSearch.toLowerCase())) && (!docSource || $el.dataset.source === docSource)"
                                            class="group hover:bg-gray-50 dark:hover:bg-gray-700/20 transition-colors duration-200">
                                            <td class="px-6 py-4">
                                                <a href="{{ route('admin.accounting.documents.show', $document->id) }}" class="font-bold text-indigo-600 dark:text-indigo-400 text-base tabular-nums hover:underline block">
                                                    {{ $faNum($document->document_number) }}
                                                </a>
                                            </td>
                                            <td class="px-6 py-4 max-w-sm">
                                                <div class="font-bold text-gray-900 dark:text-white text-sm truncate" title="{{ $document->description }}">
                                                    {{ $document->description }}
                                                </div>
                                            </td>
                                            <td class="px-6 py-4 text-center">
                                                <span class="font-black text-gray-900 dark:text-gray-100 text-base tabular-nums">{{ $faNum(number_format($document->transactions->sum('debit'))) }}</span>
                                                <span class="text-[11px] font-medium text-gray-400 block">{{ \Modules\Accounting\App\Services\CurrencyService::getBaseCurrency() }}</span>
                                            </td>
                                            <td class="px-6 py-4 text-center">
                                                @if($document->sourceDocument)
                                                    @php
                                                        $moduleName = 'نامشخص';
                                                        $moduleColor = '#6b7280'; // gray

                                                        if ($document->sourceDocument->module === 'services') {
                                                            $moduleName = 'فاکتور سرویس و خدمات';
                                                            $moduleColor = '#10b981'; // emerald
                                                        } elseif ($document->sourceDocument->module === 'booking') {
                                                            $moduleName = 'نوبت‌دهی';
                                                            $moduleColor = '#a855f7'; // purple
                                                        } elseif ($document->sourceDocument->module === 'market') {
                                                            $moduleName = 'فروشگاه';
                                                            $moduleColor = '#f59e0b'; // amber
                                                        }
                                                    @endphp
                                                    <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-bold border"
                                                          style="background: {{ $moduleColor }}1a; color: {{ $moduleColor }}; border-color: {{ $moduleColor }}33">
                                                        <span class="w-2 h-2 rounded-full" style="background: {{ $moduleColor }}"></span>
                                                        {{ $moduleName }}
                                                    </span>
                                                    @php
                                                        $snapshot = $document->sourceDocument->snapshot_data;
                                                        $refNum = $snapshot['invoice_number'] ?? $snapshot['order_id'] ?? $snapshot['appointment_id'] ?? null;
                                                    @endphp
                                                    @if($refNum)
                                                        <span class="block text-[11px] font-bold text-gray-500 mt-1">مرجع: {{ $faNum($refNum) }}</span>
                                                    @endif
                                                @else
                                                    <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-bold border bg-gray-50 text-gray-600 border-gray-200 dark:bg-gray-800 dark:text-gray-400 dark:border-gray-700">
                                                        <span class="w-2 h-2 rounded-full bg-gray-400"></span>
                                                        ثبت دستی / متفرقه
                                                    </span>
                                                @endif
                                            </td>
                                            <td class="px-6 py-4 text-center text-sm font-medium text-gray-500 dark:text-gray-400 dir-ltr whitespace-nowrap tabular-nums">
                                                {{ $document->document_date ? $faNum(\Morilog\Jalali\Jalalian::fromCarbon(\Carbon\Carbon::parse($document->document_date))->format('Y/m/d')) : '-' }}
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="flex items-center justify-end gap-2 opacity-100 sm:opacity-40 group-hover:opacity-100 transition-opacity duration-200">
                                                    <a href="{{ route('admin.accounting.documents.show', $document->id) }}"
                                                       class="p-2.5 rounded-xl text-gray-400 hover:text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-500/10 transition-all hover:scale-110"
                                                       title="مشاهده جزئیات کامل">
                                                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                                        </svg>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @else
                        <div class="flex flex-col items-center justify-center py-20 text-center">
                            <span class="flex items-center justify-center w-16 h-16 rounded-2xl bg-gray-100 dark:bg-gray-800 text-gray-400 mb-4">
                                <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                            </span>
                            <h3 class="text-base font-bold text-gray-900 dark:text-white mb-1">هیچ تراکنش مالی یافت نشد</h3>
                            <p class="text-sm text-gray-500 dark:text-gray-400">برای این مشتری هنوز هیچ تراکنشی در سیستم حسابداری ثبت نشده است.</p>
                        </div>
                    @endif
                </div>
            @endif

            @if($showRentalTab)
                {{-- ================= Rental Bookings Tab (Modules/Properties) ================= --}}
                <div x-show="activeTab === 'rental_bookings'" x-cloak
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" class="p-6 sm:p-8">

                    {{-- آمار و خلاصه وضعیت رزروها --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
                        <div class="bg-indigo-50/60 dark:bg-indigo-950/20 border border-indigo-100 dark:border-indigo-900/40 rounded-2xl p-5 flex items-center justify-between">
                            <div>
                                <span class="text-xs font-bold text-gray-500 dark:text-gray-400 block mb-1">کل رزروهای اقامتگاهی</span>
                                <span class="text-2xl font-black text-indigo-700 dark:text-indigo-400">{{ $faNum($clientRentalStats['total_count'] ?? 0) }}</span>
                            </div>
                            <div class="w-12 h-12 rounded-xl bg-indigo-600/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                            </div>
                        </div>

                        <div class="bg-amber-50/60 dark:bg-amber-950/20 border border-amber-100 dark:border-amber-900/40 rounded-2xl p-5 flex items-center justify-between">
                            <div>
                                <span class="text-xs font-bold text-gray-500 dark:text-gray-400 block mb-1">رزروهای فعال و جاری</span>
                                <span class="text-2xl font-black text-amber-700 dark:text-amber-400">{{ $faNum($clientRentalStats['active_count'] ?? 0) }}</span>
                            </div>
                            <div class="w-12 h-12 rounded-xl bg-amber-600/10 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                        </div>

                        <div class="bg-emerald-50/60 dark:bg-emerald-950/20 border border-emerald-100 dark:border-emerald-900/40 rounded-2xl p-5 flex items-center justify-between">
                            <div>
                                <span class="text-xs font-bold text-gray-500 dark:text-gray-400 block mb-1">اقامت‌های تکمیل‌شده</span>
                                <span class="text-2xl font-black text-emerald-700 dark:text-emerald-400">{{ $faNum($clientRentalStats['completed_count'] ?? 0) }}</span>
                            </div>
                            <div class="w-12 h-12 rounded-xl bg-emerald-600/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                        </div>

                        <div class="bg-blue-50/60 dark:bg-blue-950/20 border border-blue-100 dark:border-blue-900/40 rounded-2xl p-5 flex items-center justify-between">
                            <div>
                                <span class="text-xs font-bold text-gray-500 dark:text-gray-400 block mb-1">مجموع پرداخت‌های قطعی</span>
                                <span class="text-lg font-black text-blue-700 dark:text-blue-400">
                                    {{ $faNum(number_format($clientRentalStats['total_spent'] ?? 0)) }}
                                    <span class="text-xs font-normal text-gray-500">{{ $currencyLabel }}</span>
                                </span>
                            </div>
                            <div class="w-12 h-12 rounded-xl bg-blue-600/10 text-blue-600 dark:text-blue-400 flex items-center justify-center">
                                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                            </div>
                        </div>
                    </div>

                    {{-- جدول رزروها --}}
                    @if(isset($clientRentalBookings) && $clientRentalBookings->isNotEmpty())
                        <div class="border border-gray-200 dark:border-gray-700 rounded-2xl overflow-hidden bg-white dark:bg-gray-800 shadow-sm">
                            <div class="overflow-x-auto">
                                <table class="w-full text-right text-xs">
                                    <thead class="bg-gray-50 dark:bg-gray-900/50 border-b border-gray-200 dark:border-gray-700 text-gray-500 dark:text-gray-400 font-bold">
                                        <tr>
                                            <th class="px-5 py-4">کد رزرو</th>
                                            <th class="px-5 py-4">اقامتگاه</th>
                                            <th class="px-5 py-4">میزبان</th>
                                            <th class="px-5 py-4 text-center">تاریخ ورود / خروج</th>
                                            <th class="px-5 py-4 text-center">تعداد نفرات</th>
                                            <th class="px-5 py-4 text-center">مبلغ کل</th>
                                            <th class="px-5 py-4 text-center">وضعیت رزرو</th>
                                            <th class="px-5 py-4 text-center">وضعیت مالی</th>
                                            <th class="px-5 py-4 text-left">عملیات</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 font-sans">
                                        @foreach($clientRentalBookings as $rental)
                                            <tr class="hover:bg-gray-50/70 dark:hover:bg-gray-700/30 transition-colors">
                                                <td class="px-5 py-4 font-black text-indigo-600 dark:text-indigo-400">
                                                    {{ $rental->booking_code }}
                                                </td>
                                                <td class="px-5 py-4">
                                                    <div class="flex items-center gap-3">
                                                        @if($rental->property?->featured_image)
                                                            <img src="{{ Storage::disk('public')->url($rental->property->featured_image) }}" alt="" class="w-10 h-10 rounded-lg object-cover border border-gray-200 dark:border-gray-700 shrink-0">
                                                        @else
                                                            <div class="w-10 h-10 rounded-lg bg-gray-100 dark:bg-gray-700 flex items-center justify-center text-gray-400 shrink-0">
                                                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5"/></svg>
                                                            </div>
                                                        @endif
                                                        <div>
                                                            <span class="font-bold text-gray-900 dark:text-white block">{{ $rental->property?->title ?? 'اقامتگاه نامشخص' }}</span>
                                                            <span class="text-[11px] text-gray-400">{{ $rental->property?->city }} {{ $rental->property?->neighborhood ? ' - ' . $rental->property->neighborhood : '' }}</span>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="px-5 py-4 text-gray-600 dark:text-gray-300">
                                                    {{ $rental->host?->display_name ?? 'مدیریت' }}
                                                    @if($rental->host?->phone)
                                                        <span class="block text-[11px] text-gray-400">{{ $faNum($rental->host->phone) }}</span>
                                                    @endif
                                                </td>
                                                <td class="px-5 py-4 text-center">
                                                    <div class="font-bold text-gray-900 dark:text-white">{{ $faNum($rental->check_in) }} تا {{ $faNum($rental->check_out) }}</div>
                                                    <span class="text-[11px] text-gray-400 block">{{ $faNum($rental->nights_count) }} شب اقامت</span>
                                                </td>
                                                <td class="px-5 py-4 text-center font-bold text-gray-700 dark:text-gray-300">
                                                    {{ $faNum($rental->guests_count) }} نفر
                                                </td>
                                                <td class="px-5 py-4 text-center">
                                                    <span class="font-black text-gray-900 dark:text-white block">{{ $faNum(number_format($rental->total_price)) }}</span>
                                                    <span class="text-[10px] text-gray-400">{{ $rental->currency === 'IRR' ? 'ریال' : 'تومان' }}</span>
                                                </td>
                                                <td class="px-5 py-4 text-center">
                                                    @php $sBadge = $rental->status_badge; @endphp
                                                    <span class="inline-flex px-2.5 py-1 rounded-full text-[11px] font-bold {{ $sBadge['class'] ?? 'bg-gray-100 text-gray-700' }}">
                                                        {{ $sBadge['label'] ?? $rental->status }}
                                                    </span>
                                                </td>
                                                <td class="px-5 py-4 text-center">
                                                    @php $pBadge = $rental->payment_status_badge; @endphp
                                                    <span class="inline-flex px-2.5 py-1 rounded-full text-[11px] font-bold {{ $pBadge['class'] ?? 'bg-gray-100 text-gray-700' }}">
                                                        {{ $pBadge['label'] ?? $rental->payment_status }}
                                                    </span>
                                                </td>
                                                <td class="px-5 py-4 text-left">
                                                    <div class="flex items-center justify-end gap-1.5">
                                                        <a href="{{ route('client.rental-bookings.print', $rental->id) }}" target="_blank"
                                                           class="p-2 rounded-xl text-gray-400 hover:text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-900/30 transition-colors"
                                                           title="چاپ سند رزرو اقامتگاه">
                                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                                        </a>
                                                        <a href="{{ route('client.rental-bookings.show', $rental->id) }}" target="_blank"
                                                           class="p-2 rounded-xl text-gray-400 hover:text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-900/30 transition-colors"
                                                           title="مشاهده در پورتال مهمان">
                                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @else
                        <div class="flex flex-col items-center justify-center py-20 text-center">
                            <span class="flex items-center justify-center w-16 h-16 rounded-2xl bg-indigo-50 dark:bg-indigo-900/30 text-indigo-500 mb-4">
                                <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                            </span>
                            <h3 class="text-base font-bold text-gray-900 dark:text-white mb-1">هیچ رزرو اقامتگاهی یافت نشد</h3>
                            <p class="text-sm text-gray-500 dark:text-gray-400">تاکنون رزروی برای این کلاینت ثبت نشده است.</p>
                        </div>
                    @endif

                </div>
            @endif

            @if($showWalletTab)
                {{-- ================= Wallet Tab (Wallet Module) ================= --}}
                <div x-show="activeTab === 'wallet'" x-cloak
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('wallet::partials.client-wallet-tab', [
                        'client' => $client,
                        'wallet' => $clientWallet ?? null,
                        'transactions' => $clientWalletTransactions ?? collect([]),
                        'currencyLabel' => $walletCurrencyLabel ?? 'تومان'
                    ])
                </div>
            @endif

            @if($showFieldServiceTab)
                {{-- ================= Field Service B2B Tab ================= --}}
                <div x-show="activeTab === 'fieldservice'" x-cloak
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('fieldservice::partials.client-fieldservice-tab', [
                        'client' => $client,
                        'clientBuildings' => $clientBuildings,
                        'clientVendorPartner' => $clientVendorPartner,
                    ])
                </div>
            @endif

            @if($showVisionTab)
                {{-- ================= Vision ERP Tab (Market Module + Vision Active) ================= --}}
                <div x-show="activeTab === 'vision'" x-cloak
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @livewire('market::client.vision-profile-panel', ['clientId' => $client->id], key('vision-profile-' . $client->id))
                </div>
            @endif
        </div>
    </div>

    @if(isset($isBookingQueueEnabled) && $isBookingQueueEnabled)
        @livewire('booking.user.booking-waitlist-modal')
    @endif
@endsection
