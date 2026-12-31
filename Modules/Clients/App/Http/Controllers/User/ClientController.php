<?php

namespace Modules\Clients\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Models\User;
use Exception;
use Illuminate\Http\Request;
use Modules\Accounting\App\Models\Document;
use Modules\Accounting\App\Models\SourceDocument;
use Modules\Accounting\App\Models\Transaction;
use Modules\Accounting\Entities\Cheque;
use Modules\Booking\Entities\Appointment;
use Modules\Booking\Entities\BookingSetting;
use Modules\Booking\Entities\BookingWaitlist;
use Modules\Clients\Entities\Client;
use Modules\Clients\Entities\ClientForm;
use Modules\Clients\Entities\ClientSetting;
use Modules\Clients\Entities\ClientStatus;
use Modules\Clients\App\Http\Requests\StoreClientRequest;
use Modules\Clients\App\Http\Requests\UpdateClientRequest;
use Modules\Services\App\Http\Models\Invoice;
use Modules\Services\App\Http\Models\Order;
use Modules\Services\App\Http\Models\Payment;
use Modules\Services\App\Http\Models\Status;
use Modules\Settings\Entities\Setting;
use Modules\Wallet\App\Models\Wallet;
use Modules\Wallet\App\Services\WalletService;
use Modules\Workflows\Entities\Workflow;

class ClientController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:clients.view')->only(['index', 'show']);
        $this->middleware('permission:clients.create')->only(['create', 'store']);
        $this->middleware('permission:clients.edit')->only(['edit', 'update']);
        $this->middleware('permission:clients.delete')->only(['destroy', 'restore', 'forceDelete']);
    }


    public function index(Request $request)
    {
        session(['clients_index_url' => $request->fullUrl()]);

        $user = auth()->user();
        $isTrash = $request->has('trashed') && $request->trashed == '1';

        $query = Client::visibleForUser($user)
            ->with(['creator', 'status', 'calls.user']);

        if ($isTrash) {
            $query->onlyTrashed();
        }

        $showVisionFeatures = class_exists(\Modules\Market\App\Support\VisionFeatureGate::class)
            && \Modules\Market\App\Support\VisionFeatureGate::isActive()
            && \Modules\Market\App\Support\VisionFeatureGate::hasCustomerSyncTables();
        $visionSetting = $showVisionFeatures ? \Modules\Market\App\Support\VisionFeatureGate::getActiveSetting() : null;

        if ($request->filled('search')) {
            $searchTerm = $request->input('search');
            $query->where(function ($q) use ($searchTerm, $showVisionFeatures, $visionSetting) {
                $q->where('full_name', 'like', "%{$searchTerm}%")
                    ->orWhere('username', 'like', "%{$searchTerm}%")
                    ->orWhere('email', 'like', "%{$searchTerm}%")
                    ->orWhere('phone', 'like', "%{$searchTerm}%")
                    ->orWhere('case_number', 'like', "%{$searchTerm}%")
                    ->orWhere('national_code', 'like', "%{$searchTerm}%");

                if ($showVisionFeatures && $visionSetting) {
                    $q->orWhere('vision_code', 'like', "%{$searchTerm}%");
                    $matchingIds = \Modules\Market\Entities\VisionClientProfile::where('vendor_id', $visionSetting->vendor_id)
                        ->where(function ($vq) use ($searchTerm) {
                            $vq->where('shop_name', 'like', "%{$searchTerm}%")
                                ->orWhere('buyer_code', 'like', "%{$searchTerm}%");
                        })
                        ->pluck('client_id')
                        ->all();
                    if (!empty($matchingIds)) {
                        $q->orWhereIn('id', $matchingIds);
                    }
                }
            });
        }

        if ($request->filled('created_by')) {
            $query->where('created_by', $request->input('created_by'));
        }

        if ($request->filled('status_id')) {
            $query->where('status_id', $request->input('status_id'));
        }

        if ($showVisionFeatures && $visionSetting) {
            if ($request->filled('vision_visitor')) {
                $visCode = (string) $request->input('vision_visitor');
                $visClientIds = \Modules\Market\Entities\VisionClientProfile::where('vendor_id', $visionSetting->vendor_id)
                    ->where(function ($vq) use ($visCode) {
                        $vq->where('primary_visitor_code', $visCode)
                            ->orWhereJsonContains('visitor_codes', $visCode);
                    })
                    ->pluck('client_id')
                    ->all();
                $query->whereIn('id', !empty($visClientIds) ? $visClientIds : [0]);
            }

            if ($request->filled('vision_route')) {
                $masirCode = (string) $request->input('vision_route');
                $routeClientIds = \Modules\Market\Entities\VisionClientProfile::where('vendor_id', $visionSetting->vendor_id)
                    ->where(function ($vq) use ($masirCode) {
                        $vq->where('primary_masir_code', $masirCode)
                            ->orWhereJsonContains('masir_codes', $masirCode);
                    })
                    ->pluck('client_id')
                    ->all();
                $query->whereIn('id', !empty($routeClientIds) ? $routeClientIds : [0]);
            }

            if ($request->filled('vision_status')) {
                $vStatus = (string) $request->input('vision_status');
                $profileBase = \Modules\Market\Entities\VisionClientProfile::where('vendor_id', $visionSetting->vendor_id);

                if ($vStatus === 'connected') {
                    $ids = $profileBase->pluck('client_id')->unique()->all();
                    $query->whereIn('id', !empty($ids) ? $ids : [0]);
                } elseif ($vStatus === 'unconnected') {
                    $ids = $profileBase->pluck('client_id')->unique()->all();
                    if (!empty($ids)) {
                        $query->whereNotIn('id', $ids);
                    }
                } elseif ($vStatus === 'returned_cheque') {
                    $ids = $profileBase->where(function ($q) {
                        $q->where('returned_cheque_count', '>', 0)
                            ->orWhere('returned_cheque_amount', '>', 0);
                    })->pluck('client_id')->unique()->all();
                    $query->whereIn('id', !empty($ids) ? $ids : [0]);
                } elseif ($vStatus === 'vip') {
                    $ids = $profileBase->where('class_name', 'like', '%VIP%')->pluck('client_id')->unique()->all();
                    $query->whereIn('id', !empty($ids) ? $ids : [0]);
                } elseif ($vStatus === 'multi_account') {
                    $ids = \Modules\Market\Entities\VisionClientProfile::where('vendor_id', $visionSetting->vendor_id)
                        ->select('client_id')
                        ->groupBy('client_id')
                        ->havingRaw('COUNT(*) > 1')
                        ->pluck('client_id')
                        ->all();
                    $query->whereIn('id', !empty($ids) ? $ids : [0]);
                }
            }
        }

        $sort = $request->input('sort', 'newest');
        switch ($sort) {
            case 'oldest':
                $query->orderBy('id', 'asc');
                break;
            case 'name_asc':
                $query->orderBy('full_name', 'asc');
                break;
            case 'name_desc':
                $query->orderBy('full_name', 'desc');
                break;
            case 'newest':
            default:
                $query->orderBy('id', 'desc');
                break;
        }

        $clients = $query->paginate(12)
            ->appends($request->query());

        $visionProfilesByClient = collect();
        $visionVisitorsList = collect();
        $visionVisitorsMap = collect();
        $visionRoutesList = collect();

        if ($showVisionFeatures && $visionSetting) {
            $pageClientIds = $clients->pluck('id')->all();
            if (!empty($pageClientIds)) {
                $visionProfilesByClient = \Modules\Market\Entities\VisionClientProfile::where('vendor_id', $visionSetting->vendor_id)
                    ->whereIn('client_id', $pageClientIds)
                    ->orderByDesc('is_primary')
                    ->orderBy('id')
                    ->get()
                    ->groupBy('client_id');
            }

            $visionVisitorsList = \Modules\Market\Entities\VisionVisitor::where('vendor_id', $visionSetting->vendor_id)
                ->with('crmUser')
                ->orderByRaw('CAST(visitor_code AS UNSIGNED) ASC')
                ->get();
            $visionVisitorsMap = $visionVisitorsList->keyBy('visitor_code');

            $visionRoutesList = \Modules\Market\Entities\VisionRoute::where('vendor_id', $visionSetting->vendor_id)
                ->orderBy('name')
                ->get()
                ->unique('masir_code')
                ->values();
        }

        $users = User::all();
        $statuses = ClientStatus::all();
        $isBookingQueueEnabled = $this->isBookingQueueEnabled();

        return view('clients::user.clients.index', compact(
            'clients',
            'users',
            'statuses',
            'isBookingQueueEnabled',
            'showVisionFeatures',
            'visionProfilesByClient',
            'visionVisitorsList',
            'visionVisitorsMap',
            'visionRoutesList'
        ));
    }

    public function create()
    {
        return view('clients::user.clients.create');
    }


    public function store(StoreClientRequest $request)
    {
        $data = $request->validate([
            'full_name' => 'required|string|max:255',
            'email' => 'nullable|email|unique:clients,email',
            'phone' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        $data['created_by'] = auth()->id();

        Client::create($data);

        return redirect()
            ->to(session('clients_index_url', route('user.clients.index')))
            ->with('success', 'Client created.');
    }


    protected function ensureVisible(Client $client): void
    {
        $user = auth()->user();

        if (!$client->isVisibleFor($user)) {
            abort(403, 'شما به این پرونده دسترسی ندارید.');
        }
    }

    public function show(Client $client)
    {
        $this->ensureVisible($client);

        $relations = ['creator', 'status'];

        $clientCallsModule = Module::where('slug', 'clientcalls')->first();
        if ($clientCallsModule && $clientCallsModule->installed && $clientCallsModule->active && \Schema::hasTable('client_calls')) {
            $relations[] = 'calls.user';
        }

        $followUpsModule = Module::where('slug', 'followups')->first();
        if ($followUpsModule && $followUpsModule->installed && $followUpsModule->active && \Schema::hasTable('tasks')) {
            $relations[] = 'followUps.assignee';
        }

        $client->load($relations);
        $keyFromSettings = ClientSetting::getValue('default_form_key');
        $activeForm = ClientForm::active($keyFromSettings);

        $clientOrders = collect([]);
        $clientOrderStats = ['count' => 0, 'active' => 0, 'total' => 0, 'renewal_total' => 0];
        $orderStatuses = collect([]);
        $clientInvoices = collect([]);
        $clientInvoiceStats = ['count' => 0, 'total' => 0, 'paid' => 0, 'due' => 0];

        if (class_exists(Order::class)) {
            try {
                if (class_exists(Status::class)) {
                    $orderStatuses = Status::where('type', 'order')->orderBy('sort_order')->get();
                }

                $ordersBaseQuery = Order::where('customer_id', $client->id);
                $activeStatusIds = Status::where('type', 'order')
                    ->where('name', 'LIKE', '%فعال%')
                    ->where('name', 'NOT LIKE', '%غیر%')
                    ->pluck('id');

                $clientOrderStats = [
                    'count' => (clone $ordersBaseQuery)->count(),
                    'active' => (clone $ordersBaseQuery)->whereIn('status_id', $activeStatusIds)->count(),
                    'total' => (int)(clone $ordersBaseQuery)->sum('total_amount'),
                    'renewal_total' => (int)(clone $ordersBaseQuery)->where('renewal_price', '>', 0)->sum('renewal_price'),
                ];

                $orderRelations = ['customer', 'status', 'service.category', 'invoice.payments'];
                if (Order::isDirectAdminActive()) {
                    $orderRelations[] = 'hostingAccount';
                }
                if (Order::isDomainManagerActive()) {
                    $orderRelations[] = 'domainRecord';
                }

                $clientOrders = (clone $ordersBaseQuery)
                    ->with($orderRelations)
                    ->orderByDesc('invoice_id')
                    ->orderBy('id', 'asc')
                    ->paginate(15, ['*'], 'orders_page')
                    ->withQueryString()
                    ->fragment('orders');
            } catch (Exception $e) {
                $clientOrders = collect([]);
                $clientOrderStats = ['count' => 0, 'active' => 0, 'total' => 0, 'renewal_total' => 0];
            }
        }

        $invoiceStatuses = collect([]);
        $invoiceHideCanceled = false;
        $invoiceSelectedStatusIds = [];
        $invoiceSearch = trim((string) request('invoice_search', ''));
        $invoiceSortBy = '';
        $invoiceSortDir = 'desc';

        if (class_exists(Invoice::class)) {
            try {
                $currentUser = request()->user();
                if ($currentUser) {
                    $hideCanceledPrefKey = "services_invoices_hide_canceled_user_{$currentUser->id}";
                    if (request()->has('hide_canceled')) {
                        $invoiceHideCanceled = request()->boolean('hide_canceled');
                        \Modules\Settings\Entities\Setting::updateOrCreate(
                            ['key' => $hideCanceledPrefKey],
                            ['value' => $invoiceHideCanceled ? '1' : '0']
                        );
                    } else {
                        $invoiceHideCanceled = \Modules\Settings\Entities\Setting::where('key', $hideCanceledPrefKey)->value('value') === '1';
                    }
                }

                $rawInvoiceStatusIds = request()->input('invoice_status_ids', request()->input('status_ids', []));
                if (!is_array($rawInvoiceStatusIds)) {
                    $rawInvoiceStatusIds = array_filter(explode(',', (string)$rawInvoiceStatusIds));
                }
                $invoiceSelectedStatusIds = array_values(array_unique(array_filter(
                    array_map('intval', $rawInvoiceStatusIds),
                    fn($id) => $id > 0
                )));

                $invoiceStatuses = Status::whereIn('type', ['invoice', 'payment'])->orderBy('sort_order')->get();

                $canceledStatusIds = Status::query()
                    ->where(function ($q) {
                        $q->where('name', 'LIKE', '%لغو%')
                            ->orWhereRaw('LOWER(name) LIKE ?', ['%cancel%']);
                    })
                    ->pluck('id');

                $mergedStatusIds = Status::query()
                    ->where(function ($q) {
                        $q->where('name', 'LIKE', '%ادغام%')
                            ->orWhereRaw('LOWER(name) LIKE ?', ['%merge%']);
                    })
                    ->pluck('id');

                $hiddenStatusIds = $canceledStatusIds->merge($mergedStatusIds)->unique()->values();

                $invoiceBaseQuery = Invoice::where('service_invoices.customer_id', $client->id)
                    ->whereNotNull('service_invoices.invoice_number')
                    ->when($invoiceSearch !== '', function ($sub) use ($invoiceSearch) {
                        $sub->where('service_invoices.invoice_number', 'like', "%{$invoiceSearch}%");
                    })
                    ->when(!empty($invoiceSelectedStatusIds), function ($sub) use ($invoiceSelectedStatusIds) {
                        $sub->whereIn('service_invoices.status_id', $invoiceSelectedStatusIds);
                    })
                    ->when($invoiceHideCanceled, function ($sub) use ($hiddenStatusIds) {
                        $sub->where(function ($inner) use ($hiddenStatusIds) {
                            $inner->whereNull('service_invoices.status_id');
                            if ($hiddenStatusIds->isNotEmpty()) {
                                $inner->orWhereNotIn('service_invoices.status_id', $hiddenStatusIds);
                            }
                        })->where(function ($metaQ) {
                            $metaQ->whereNull('service_invoices.meta')
                                ->orWhereNull('service_invoices.meta->was_merged_into')
                                ->orWhere('service_invoices.meta->was_merged_into', '')
                                ->orWhere('service_invoices.meta->was_merged_into', false);
                        });
                    });

                $statsQuery = (clone $invoiceBaseQuery);
                if ($mergedStatusIds->isNotEmpty()) {
                    $statsQuery->where(function ($sub) use ($mergedStatusIds) {
                        $sub->whereNull('service_invoices.status_id')
                            ->orWhereNotIn('service_invoices.status_id', $mergedStatusIds);
                    });
                }
                $statsInvoices = $statsQuery->with('status')->get(['service_invoices.id', 'service_invoices.total', 'service_invoices.paid_amount', 'service_invoices.status_id']);

                $clientInvoiceStats = [
                    'count' => $statsInvoices->count(),
                    'total' => (int)$statsInvoices->sum('total'),
                    'paid' => (int)$statsInvoices->reject(fn($inv) => $inv->isCanceled())->sum('paid_amount'),
                    'due' => (int)$statsInvoices->sum(fn($inv) => $inv->remainingAmount()),
                ];

                $allowedInvoiceSorts = ['invoice_number', 'total', 'payment_status', 'status', 'issue_date', 'due_date'];
                $rawInvSort = (string) request()->query('invoice_sort', '');
                $invoiceSortBy = in_array($rawInvSort, $allowedInvoiceSorts, true) ? $rawInvSort : '';
                $rawInvDir = strtolower((string) request()->query('invoice_dir', 'desc'));
                $invoiceSortDir = in_array($rawInvDir, ['asc', 'desc'], true) ? $rawInvDir : 'desc';

                $invoiceListQuery = (clone $invoiceBaseQuery)
                    ->select('service_invoices.*')
                    ->with(['customer', 'status', 'service', 'payments']);

                switch ($invoiceSortBy) {
                    case 'invoice_number':
                        $invoiceListQuery->orderBy('service_invoices.invoice_number', $invoiceSortDir)
                            ->orderBy('service_invoices.id', 'desc');
                        break;
                    case 'total':
                        $invoiceListQuery->orderBy('service_invoices.total', $invoiceSortDir)
                            ->orderBy('service_invoices.id', 'desc');
                        break;
                    case 'payment_status':
                        $whenParts = [];
                        if ($canceledStatusIds->isNotEmpty()) {
                            $ids = implode(',', $canceledStatusIds->map(fn($id) => (int)$id)->all());
                            $whenParts[] = "WHEN service_invoices.status_id IN ({$ids}) THEN 0";
                        }
                        if ($mergedStatusIds->isNotEmpty()) {
                            $ids = implode(',', $mergedStatusIds->map(fn($id) => (int)$id)->all());
                            $whenParts[] = "WHEN service_invoices.status_id IN ({$ids}) THEN 1";
                        }
                        $whenParts[] = "WHEN service_invoices.paid_amount <= 0 AND service_invoices.total > 0 THEN 2";
                        $whenParts[] = "WHEN service_invoices.paid_amount > 0 AND service_invoices.paid_amount < service_invoices.total THEN 3";
                        $caseSql = 'CASE ' . implode(' ', $whenParts) . ' ELSE 4 END';

                        $invoiceListQuery->orderByRaw("{$caseSql} {$invoiceSortDir}")
                            ->orderBy('service_invoices.paid_amount', $invoiceSortDir)
                            ->orderBy('service_invoices.id', 'desc');
                        break;
                    case 'status':
                        $invoiceListQuery->leftJoin('services_statuses as sort_inv_statuses', 'sort_inv_statuses.id', '=', 'service_invoices.status_id')
                            ->orderByRaw("COALESCE(sort_inv_statuses.name, '') {$invoiceSortDir}")
                            ->orderBy('service_invoices.id', 'desc');
                        break;
                    case 'issue_date':
                        $invoiceListQuery->orderBy('service_invoices.issue_date', $invoiceSortDir)
                            ->orderBy('service_invoices.id', 'desc');
                        break;
                    case 'due_date':
                        $invoiceListQuery->orderBy('service_invoices.due_date', $invoiceSortDir)
                            ->orderBy('service_invoices.id', 'desc');
                        break;
                    default:
                        $invoiceListQuery->orderBy('service_invoices.created_at', 'desc')
                            ->orderBy('service_invoices.id', 'desc');
                        break;
                }

                $clientInvoices = $invoiceListQuery
                    ->paginate(15, ['*'], 'invoices_page')
                    ->withQueryString()
                    ->fragment('invoices');
            } catch (Exception $e) {
                $clientInvoices = collect([]);
                $clientInvoiceStats = ['count' => 0, 'total' => 0, 'paid' => 0, 'due' => 0];
            }
        }

        // ── Workflows & Booking Module check ──────────────────────────────
        $bookingModule = Module::where('slug', 'booking')->first();
        $workflowsModule = Module::where('slug', 'workflows')->first();

        $isBookingActive = $bookingModule && $bookingModule->installed && $bookingModule->active;
        $isWorkflowsActive = $workflowsModule && $workflowsModule->installed && $workflowsModule->active;

        $availableWorkflows = collect([]);
        if ($isWorkflowsActive && class_exists(Workflow::class) && \Schema::hasTable('workflows')) {
            try {
                $availableWorkflows = Workflow::where('is_active', true)
                    ->whereHas('nodes')
                    ->where('key', 'not like', 'system_%')
                    ->where('key', 'not like', 'auto_%')
                    ->orderBy('name')
                    ->get();
            } catch (Exception $e) {
                $availableWorkflows = collect([]);
            }
        }

        // ── Accounting Module check ───────────────────────────────────
        $accountingModule = Module::where('slug', 'accounting')->first();
        $isAccountingActive = $accountingModule && $accountingModule->installed && $accountingModule->active;
        $accountingDocuments = collect([]);
        $clientAccountingStats = [
            'documents_count' => 0,
            'transactions_count' => 0,
            'total_turnover' => 0,
            'system_docs_count' => 0,
            'manual_docs_count' => 0,
        ];

        if ($isAccountingActive && class_exists(Document::class)) {
            try {
                $docIds = collect();

                // 1. Documents where documentable is Accounting\Invoice for this client
                if (class_exists(\Modules\Accounting\Entities\Invoice::class)) {
                    $accInvoicesIds = \Modules\Accounting\Entities\Invoice::where('client_id', $client->id)->pluck('id')->toArray();
                    if (!empty($accInvoicesIds)) {
                        $ids = Document::where('documentable_type', \Modules\Accounting\Entities\Invoice::class)
                            ->whereIn('documentable_id', $accInvoicesIds)
                            ->pluck('id')->toArray();
                        $docIds = $docIds->merge($ids);
                    }
                }

                // 2. Documents where documentable is Cheque for this client
                if (class_exists(Cheque::class) && \Schema::hasColumn('accounting_cheques', 'client_id')) {
                    $chequeIds = Cheque::where('client_id', $client->id)->pluck('id')->toArray();
                    if (!empty($chequeIds)) {
                        $ids = Document::where('documentable_type', Cheque::class)
                            ->whereIn('documentable_id', $chequeIds)
                            ->pluck('id')->toArray();
                        $docIds = $docIds->merge($ids);
                    }
                }

                // 3. Documents through SourceDocument -> Payment -> Services\Invoice
                if (class_exists(Payment::class) && class_exists(Invoice::class)) {
                    $paymentIds = Payment::whereHas('invoice', function ($q) use ($client) {
                        $q->where('customer_id', $client->id);
                    })->pluck('id')->toArray();

                    if (!empty($paymentIds)) {
                        $ids = SourceDocument::where('sourceable_type', Payment::class)
                            ->whereIn('sourceable_id', $paymentIds)
                            ->pluck('document_id')->toArray();
                        $docIds = $docIds->merge($ids);
                    }
                }

                // 4. Documents through SourceDocument -> Services\Invoice
                if (class_exists(Invoice::class)) {
                    $srvInvoicesIds = Invoice::where('customer_id', $client->id)->pluck('id')->toArray();

                    if (!empty($srvInvoicesIds)) {
                        $ids = SourceDocument::where('sourceable_type', Invoice::class)
                            ->whereIn('sourceable_id', $srvInvoicesIds)
                            ->pluck('document_id')->toArray();
                        $directIds = Document::where('documentable_type', Invoice::class)
                            ->whereIn('documentable_id', $srvInvoicesIds)
                            ->pluck('id')->toArray();
                        $docIds = $docIds->merge($directIds);
                    }
                }

                // 5. Documents through SourceDocument -> Services\Order
                if (class_exists(Order::class)) {
                    $srvOrderIds = Order::where('customer_id', $client->id)->pluck('id')->toArray();

                    if (!empty($srvOrderIds)) {
                        $ids = SourceDocument::where('sourceable_type', Order::class)
                            ->whereIn('sourceable_id', $srvOrderIds)
                            ->pluck('document_id')->toArray();
                        $docIds = $docIds->merge($ids);
                    }
                }

                // 6. Direct documents where documentable is Client
                $directClientDocIds = Document::where('documentable_type', $client->getMorphClass())
                    ->where('documentable_id', $client->id)
                    ->pluck('id')->toArray();
                $docIds = $docIds->merge($directClientDocIds);

                $uniqueDocIds = $docIds->unique()->filter()->values()->toArray();

                if (!empty($uniqueDocIds)) {
                    $clientAccountingStats['documents_count'] = count($uniqueDocIds);
                    if (class_exists(Transaction::class)) {
                        $clientAccountingStats['transactions_count'] = Transaction::whereIn('document_id', $uniqueDocIds)->count();
                        $clientAccountingStats['total_turnover'] = (int)Transaction::whereIn('document_id', $uniqueDocIds)->sum('debit');
                    }
                    $systemDocsCount = class_exists(SourceDocument::class)
                        ? SourceDocument::whereIn('document_id', $uniqueDocIds)->count()
                        : 0;
                    $clientAccountingStats['system_docs_count'] = $systemDocsCount;
                    $clientAccountingStats['manual_docs_count'] = max(0, count($uniqueDocIds) - $systemDocsCount);

                    $accountingDocuments = Document::with(['transactions', 'sourceDocument'])
                        ->whereIn('id', $uniqueDocIds)
                        ->latest('document_date')
                        ->latest('id')
                        ->paginate(15, ['*'], 'transactions_page')
                        ->withQueryString();
                }
            } catch (Exception $e) {
                \Log::error('Accounting documents error in ClientController: ' . $e->getMessage());
                // Keep it empty on error
            }
        }

        // ── Booking Waitlists check ──────────────────────────────────
        $isBookingQueueEnabled = $this->isBookingQueueEnabled();
        $clientWaitlists = collect([]);
        $currentUser = auth()->user();
        if ($isBookingQueueEnabled && class_exists(BookingWaitlist::class) && $currentUser && ($currentUser->hasRole(['super-admin', 'admin']) || $currentUser->can('booking.queue.access'))) {
            try {
                $waitlistQuery = BookingWaitlist::with(['service', 'provider'])
                    ->where('client_id', $client->id)
                    ->whereIn('status', [
                        BookingWaitlist::STATUS_WAITING,
                        BookingWaitlist::STATUS_NOTIFIED,
                        BookingWaitlist::STATUS_IN_PROGRESS
                    ]);

                if (class_exists(\Modules\Booking\Services\ClinicMonitoringService::class)) {
                    $monitoringService = app(\Modules\Booking\Services\ClinicMonitoringService::class);
                    if (!$monitoringService->canViewAllAppointments($currentUser) && $monitoringService->userIsProvider($currentUser)) {
                        $waitlistQuery->where(function ($q) use ($currentUser) {
                            $q->where('provider_user_id', $currentUser->id)
                              ->orWhere('created_by_user_id', $currentUser->id);
                        });
                    }
                }

                $clientWaitlists = $waitlistQuery
                    ->get()
                    ->sortBy(fn($item) => $item->queue_rank ?? $item->position ?? 0)
                    ->values();
            } catch (Exception $e) {
                $clientWaitlists = collect([]);
            }
        }

        // ── Booking Appointments check ──────────────────────────────
        $clientAppointments = collect([]);
        if ($isBookingActive && class_exists(Appointment::class)) {
            try {
                $clientAppointments = Appointment::with(['service', 'provider', 'payments'])
                    ->where('client_id', $client->id)
                    ->orderByDesc('start_at_utc')
                    ->get();
            } catch (Exception $e) {
                $clientAppointments = collect([]);
            }
        }

        // ── Booking Client Weekly Schedule check ───────────────────
        $isClientScheduleEnabled = $this->isBookingClientScheduleEnabled();
        $clientWeeklySchedule = null;
        if ($isClientScheduleEnabled) {
            try {
                $clientWeeklySchedule = \Modules\Booking\Entities\BookingClientSchedule::where('client_id', $client->id)->first();
            } catch (Exception $e) {
                $clientWeeklySchedule = null;
            }
        }

        // ── Wallet Module check ─────────────────────────────────────
        $walletModule = Module::where('slug', 'wallet')->first();
        $isWalletActive = ($walletModule && $walletModule->installed && $walletModule->active)
            || (\Nwidart\Modules\Facades\Module::has('Wallet') && \Nwidart\Modules\Facades\Module::isEnabled('Wallet'));

        $clientWallet = null;
        $clientWalletTransactions = collect([]);
        $clientWalletTransactionsCount = 0;

        if ($isWalletActive && class_exists(Wallet::class)) {
            try {
                if (class_exists(WalletService::class)) {
                    $clientWallet = app(WalletService::class)->getOrCreateWallet($client);
                } else {
                    $clientWallet = Wallet::where('holder_type', $client->getMorphClass())
                        ->where('holder_id', $client->id)
                        ->first();
                }

                if ($clientWallet) {
                    $clientWalletTransactions = $clientWallet->transactions()
                        ->latest()
                        ->limit(50)
                        ->get();
                    $clientWalletTransactionsCount = $clientWallet->transactions()->count();
                }
            } catch (Exception $e) {
                $clientWallet = null;
                $clientWalletTransactions = collect([]);
            }
        }

        // ── Booking Laboratory Orders check ─────────────────────────
        $clientLabOrders = collect([]);
        if ($isBookingActive && class_exists(\Modules\Booking\Entities\BookingLaboratoryOrder::class)) {
            try {
                $user = auth()->user();
                if ($user && ($user->hasRole('super-admin') || $user->can('booking.laboratory.access'))) {
                    $canViewAllLab = $user->hasRole('super-admin') || $user->can('booking.laboratory.view.all') || $user->can('booking.laboratory.manage');
                    $canViewOwnLab = $user->can('booking.laboratory.view.own');

                    $labQuery = $client->laboratoryOrders()->with(['stages', 'doctor']);
                    if (!$canViewAllLab && $canViewOwnLab) {
                        $labQuery->where(function ($q) use ($user) {
                            $q->where('doctor_id', $user->id)
                              ->orWhere('technician_id', $user->id)
                              ->orWhere('created_by_user_id', $user->id);
                        });
                    }
                    $clientLabOrders = $labQuery->get();
                }
            } catch (Exception $e) {
                $clientLabOrders = collect([]);
            }
        }

        // ── Properties Rental Bookings check ────────────────────────
        $propertiesModule = Module::where('slug', 'properties')->first();
        $isPropertiesActive = ($propertiesModule && $propertiesModule->installed && $propertiesModule->active)
            || (\Nwidart\Modules\Facades\Module::has('Properties') && \Nwidart\Modules\Facades\Module::isEnabled('Properties'));

        $clientRentalBookings = collect([]);
        $clientRentalStats = [
            'total_count' => 0,
            'active_count' => 0,
            'completed_count' => 0,
            'total_spent' => 0,
        ];

        if ($isPropertiesActive && class_exists(\Modules\Properties\Entities\PropertyRentalBooking::class) && \Schema::hasTable('property_rental_bookings')) {
            try {
                $rentalQuery = \Modules\Properties\Entities\PropertyRentalBooking::query()
                    ->where(function ($q) use ($client) {
                        $q->where('client_id', $client->id);
                        if (!empty($client->phone)) {
                            $cleanPhone = preg_replace('/[^0-9]/', '', $client->phone);
                            $q->orWhere('guest_phone', $client->phone);
                            if (strlen($cleanPhone) >= 10) {
                                $q->orWhere('guest_phone', 'LIKE', '%' . substr($cleanPhone, -10));
                            }
                        }
                    })
                    ->with(['property', 'host']);

                $clientRentalStats = [
                    'total_count' => (clone $rentalQuery)->count(),
                    'active_count' => (clone $rentalQuery)->whereIn('status', [
                        \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CONFIRMED,
                        \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CHECKED_IN,
                        \Modules\Properties\Entities\PropertyRentalBooking::STATUS_AWAITING_PAYMENT,
                        \Modules\Properties\Entities\PropertyRentalBooking::STATUS_PENDING_HOST,
                    ])->count(),
                    'completed_count' => (clone $rentalQuery)->where('status', \Modules\Properties\Entities\PropertyRentalBooking::STATUS_COMPLETED)->count(),
                    'total_spent' => (int) (clone $rentalQuery)->where('payment_status', \Modules\Properties\Entities\PropertyRentalBooking::PAYMENT_PAID)->sum('total_price'),
                ];

                $clientRentalBookings = (clone $rentalQuery)
                    ->orderByDesc('created_at')
                    ->get();
            } catch (Exception $e) {
                $clientRentalBookings = collect([]);
            }
        }

        $currency = class_exists(Setting::class)
            ? (Setting::where('key', 'currency')->value('value') ?? 'toman')
            : 'toman';

        return view('clients::user.clients.show', compact(
            'client', 'activeForm', 'clientOrders', 'clientOrderStats', 'orderStatuses', 'clientInvoices', 'clientInvoiceStats',
            'bookingModule', 'workflowsModule', 'availableWorkflows',
            'accountingModule', 'accountingDocuments', 'clientAccountingStats',
            'isBookingQueueEnabled', 'clientWaitlists',
            'clientAppointments', 'clientLabOrders', 'isClientScheduleEnabled', 'clientWeeklySchedule',
            'walletModule', 'clientWallet', 'clientWalletTransactions', 'clientWalletTransactionsCount',
            'propertiesModule', 'isPropertiesActive', 'clientRentalBookings', 'clientRentalStats',
            'currency',
            'invoiceStatuses', 'invoiceHideCanceled', 'invoiceSelectedStatusIds', 'invoiceSearch', 'invoiceSortBy', 'invoiceSortDir'
        ));
    }

    public function edit(Client $client)
    {
        $this->ensureVisible($client);

        return view('clients::user.clients.edit', compact('client'));
    }

    public function update(UpdateClientRequest $request, Client $client)
    {
        $this->ensureVisible($client);

        $data = $request->validate([
            'full_name' => 'required|string|max:255',
            'email' => "nullable|email|unique:clients,email,{$client->id}",
            'phone' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        $client->update($data);

        return redirect()
            ->to(session('clients_index_url', route('user.clients.index')))
            ->with('success', 'Client updated.');
    }

    public function destroy(Client $client)
    {
        $this->ensureVisible($client);

        $client->delete();

        return back()->with('success', 'مشتری با موفقیت به سطل زباله منتقل شد.');
    }

    public function restore($id)
    {
        $client = Client::onlyTrashed()->findOrFail($id);
        $this->ensureVisible($client);

        $client->restore();

        return redirect()->route('user.clients.index', ['trashed' => 1])->with('success', 'مشتری با موفقیت بازیابی شد.');
    }

    public function forceDelete($id)
    {
        $client = Client::onlyTrashed()->findOrFail($id);
        $this->ensureVisible($client);

        $client->forceDelete();

        return redirect()->route('user.clients.index', ['trashed' => 1])->with('success', 'مشتری برای همیشه حذف شد.');
    }

    public function bulkUpdate(Request $request)
    {
        $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'exists:clients,id'],
            'action' => ['required', 'string', 'in:status,delete'],
            'status_id' => ['required_if:action,status', 'nullable', 'integer', 'exists:client_statuses,id'],
        ]);

        $ids = $request->input('ids');
        $action = $request->input('action');
        $user = auth()->user();
        $clientsQuery = Client::visibleForUser($user)->whereIn('id', $ids);
        $clients = $clientsQuery->get();
        $count = 0;

        if ($action === 'status') {
            $statusId = $request->input('status_id');
            foreach ($clients as $client) {
                if ($user->can('clients.edit')) {
                    $client->update(['status_id' => $statusId]);
                    $count++;
                }
            }
            return redirect()->to(session('clients_index_url', route('user.clients.index')))->with('success', "وضعیت {$count} مشتری با موفقیت تغییر کرد.");
        } elseif ($action === 'delete') {
            if (!$user->can('clients.delete')) {
                abort(403);
            }
            foreach ($clients as $client) {
                $client->delete();
                $count++;
            }
            return redirect()->to(session('clients_index_url', route('user.clients.index')))->with('success', "تعداد {$count} مشتری با موفقیت به سطل زباله منتقل شد.");
        }

        return redirect()->to(session('clients_index_url', route('user.clients.index')));
    }

    public function quickStore(Request $request)
    {
        $data = $request->validate([
            'full_name' => 'required|string|max:255',
            'email' => 'nullable|email|unique:clients,email',
            'phone' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        $data['created_by'] = auth()->id();

        $client = Client::create($data);
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'message' => 'مشتری با موفقیت ایجاد شد.',
                'client' => $client->only(['id', 'full_name', 'email', 'phone']),
            ], 201);
        }

        return redirect()
            ->to(session('clients_index_url', route('user.clients.index')))
            ->with('success', 'Client created.');
    }

    public function search(Request $request)
    {
        $query = $request->get('q', '');
        $ids = $request->get('ids', '');
        $limit = min((int)$request->get('limit', 20), 50); // حداکثر 50 نتیجه

        $user = auth()->user();

        $clientsQuery = Client::query()->visibleForUser($user);

        if ($ids) {
            $idsArray = array_filter(array_map('intval', explode(',', $ids)));
            if (!empty($idsArray)) {
                $clientsQuery->whereIn('id', $idsArray);
            }
        } elseif ($query) {
            $clientsQuery->where(function ($subQuery) use ($query) {
                $subQuery->where('full_name', 'like', "%{$query}%")
                    ->orWhere('national_code', 'like', "%{$query}%")
                    ->orWhere('phone', 'like', "%{$query}%")
                    ->orWhere('case_number', 'like', "%{$query}%");
            });
        } else {
            return response()->json([
                'results' => [],
                'total' => 0,
            ]);
        }

        $clients = $clientsQuery
            ->select('id', 'full_name', 'national_code', 'phone', 'case_number')
            ->orderBy('full_name')
            ->limit($limit)
            ->get()
            ->map(function ($client) {
                $labelParts = [$client->full_name];
                if ($client->national_code) {
                    $labelParts[] = "کد ملی: {$client->national_code}";
                }
                if ($client->phone) {
                    $labelParts[] = "تلفن: {$client->phone}";
                }
                if ($client->case_number) {
                    $labelParts[] = "پرونده: {$client->case_number}";
                }

                return [
                    'id' => $client->id,
                    'value' => (string)$client->id,
                    'label' => implode(' | ', $labelParts),
                    'full_name' => $client->full_name,
                    'national_code' => $client->national_code,
                    'phone' => $client->phone,
                    'case_number' => $client->case_number,
                ];
            });

        return response()->json([
            'results' => $clients,
            'total' => $clients->count(),
        ]);
    }

    protected function isBookingQueueEnabled(): bool
    {
        $bookingModule = Module::where('slug', 'booking')->first();
        if (!$bookingModule || !$bookingModule->installed || !$bookingModule->active) {
            return false;
        }

        if (!class_exists(BookingWaitlist::class) || !class_exists(BookingSetting::class) || !BookingSetting::isQueueEnabled()) {
            return false;
        }

        $keyFromSettings = ClientSetting::getValue('default_form_key');
        $activeForm = ClientForm::active($keyFromSettings);
        if (!$activeForm || !isset($activeForm->schema['fields']) || !is_array($activeForm->schema['fields'])) {
            return false;
        }

        foreach ($activeForm->schema['fields'] as $f) {
            if (($f['id'] ?? '') === 'booking_waitlist') {
                return true;
            }
        }

        return false;
    }

    protected function isBookingClientScheduleEnabled(): bool
    {
        $bookingModule = Module::where('slug', 'booking')->first();
        if (!$bookingModule || !$bookingModule->installed || !$bookingModule->active) {
            return false;
        }

        if (!class_exists(\Modules\Booking\Entities\BookingClientSchedule::class) || !class_exists(BookingSetting::class)) {
            return false;
        }

        if (!BookingSetting::isClientScheduleEnabled()) {
            return false;
        }

        return \Schema::hasTable('booking_client_schedules');
    }

    public function storeCaseNote(Request $request, Client $client)
    {
        $user = auth()->user();
        if (!$user->can('clients.edit')) {
            return response()->json(['success' => false, 'message' => 'دسترسی غیرمجاز.'], 403);
        }

        $request->validate([
            'field_id' => 'required|string',
            'text' => 'required|string|max:5000',
        ]);

        $fieldId = $request->input('field_id');
        $rawText = trim($request->input('text'));

        $keyFromSettings = ClientSetting::getValue('default_form_key');
        $activeForm = ClientForm::active($keyFromSettings);
        $fieldDef = collect($activeForm?->schema['fields'] ?? [])->firstWhere('id', $fieldId);

        $recordTimestamp = $fieldDef['record_timestamp'] ?? true;
        $recordAuthor = $fieldDef['record_author'] ?? true;
        $sortOrder = $fieldDef['sort_order'] ?? 'desc';

        $now = \Carbon\Carbon::now();
        $jalaliStr = '';
        if ($recordTimestamp) {
            try {
                if (class_exists(\Morilog\Jalali\Jalalian::class)) {
                    $jalaliStr = \Morilog\Jalali\Jalalian::fromCarbon($now)->format('Y/m/d - H:i');
                } else {
                    $jalaliStr = $now->format('Y-m-d H:i');
                }
            } catch (\Throwable $e) {
                $jalaliStr = $now->format('Y-m-d H:i');
            }
        }

        $item = [
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'text' => $rawText,
            'created_at' => $now->toIso8601String(),
            'jalali_date' => $jalaliStr,
            'user_id' => $user->id,
            'user_name' => $recordAuthor ? ($user->name ?: $user->username ?: 'کاربر سیستم') : null,
        ];

        $meta = $client->meta ?? [];
        if (!is_array($meta)) {
            $meta = [];
        }
        $existing = $meta[$fieldId] ?? [];
        if (is_string($existing)) {
            $existing = json_decode($existing, true) ?: [];
        }
        if (!is_array($existing)) {
            $existing = [];
        }

        if ($sortOrder === 'asc') {
            $existing[] = $item;
        } else {
            array_unshift($existing, $item);
        }

        $meta[$fieldId] = $existing;
        $client->meta = $meta;
        $client->save();

        return response()->json([
            'success' => true,
            'message' => 'یادداشت جدید با موفقیت ثبت شد.',
            'item' => $item,
            'items' => $existing,
        ]);
    }

    public function deleteCaseNote(Request $request, Client $client, $itemId)
    {
        $user = auth()->user();
        if (!$user->can('clients.edit')) {
            return response()->json(['success' => false, 'message' => 'دسترسی غیرمجاز.'], 403);
        }

        $fieldId = $request->input('field_id');
        if (!$fieldId) {
            return response()->json(['success' => false, 'message' => 'شناسه فیلد نامعتبر است.'], 422);
        }

        $keyFromSettings = ClientSetting::getValue('default_form_key');
        $activeForm = ClientForm::active($keyFromSettings);
        $fieldDef = collect($activeForm?->schema['fields'] ?? [])->firstWhere('id', $fieldId);

        $allowDelete = $fieldDef['allow_delete'] ?? true;
        if (!$allowDelete) {
            return response()->json(['success' => false, 'message' => 'امکان حذف موارد برای این فیلد غیرفعال است.'], 403);
        }

        $meta = $client->meta ?? [];
        $existing = $meta[$fieldId] ?? [];
        if (is_string($existing)) {
            $existing = json_decode($existing, true) ?: [];
        }
        if (!is_array($existing)) {
            $existing = [];
        }

        $itemIndex = null;
        $targetItem = null;
        foreach ($existing as $idx => $it) {
            if (($it['id'] ?? '') === $itemId) {
                $itemIndex = $idx;
                $targetItem = $it;
                break;
            }
        }

        if ($itemIndex === null) {
            return response()->json(['success' => false, 'message' => 'مورد مورد نظر یافت نشد.'], 404);
        }

        $deletePermission = $fieldDef['delete_permission'] ?? 'author_and_admin';
        $isSuperAdmin = $user && ($user->hasRole('super-admin') || $user->can('manage-everything') || $user->can('clients.manage'));

        if ($deletePermission === 'admin_only' && !$isSuperAdmin) {
            return response()->json(['success' => false, 'message' => 'فقط مدیران ارشد سیستم مجاز به حذف این یادداشت هستند.'], 403);
        }

        if ($deletePermission === 'author_and_admin') {
            $isAuthor = isset($targetItem['user_id']) && (int)$targetItem['user_id'] === (int)$user->id;
            if (!$isAuthor && !$isSuperAdmin) {
                return response()->json(['success' => false, 'message' => 'شما فقط مجاز به حذف یادداشت‌های ثبت‌شده توسط خودتان هستید.'], 403);
            }
        }

        unset($existing[$itemIndex]);
        $existing = array_values($existing);
        $meta[$fieldId] = $existing;
        $client->meta = $meta;
        $client->save();

        return response()->json([
            'success' => true,
            'message' => 'مورد با موفقیت حذف شد.',
            'items' => $existing,
        ]);
    }
}
