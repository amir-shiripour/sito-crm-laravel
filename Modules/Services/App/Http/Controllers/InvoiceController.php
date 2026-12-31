<?php

namespace Modules\Services\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Accounting\App\Models\AccountingSetting;
use Modules\Accounting\App\Services\AccountingEngine;
use Modules\Accounting\App\Services\ChequeService;
use Modules\Accounting\Entities\Cheque;
use Modules\Clients\Entities\Client;
use Modules\Market\App\Models\MarketOrderStatus;
use Modules\Market\App\Services\StockService;
use Modules\Market\App\Services\WarehouseStockService;
use Modules\Market\Entities\MarketAttribute;
use Modules\Market\Entities\MarketSetting;
use Modules\Market\Entities\MasterProduct;
use Modules\Market\Entities\WarehouseStock;
use Modules\Services\App\Http\Models\Service;
use Modules\Services\App\Http\Models\Invoice;
use Modules\Services\App\Http\Models\Payment;
use Modules\Services\App\Http\Models\ServicePackage;
use Modules\Services\App\Http\Models\Status;
use Modules\Services\App\Http\Requests\StoreInvoiceRequest;
use Modules\Settings\Entities\Setting;
use Modules\Wallet\App\Enums\TransactionType;
use Modules\Wallet\App\Models\Wallet;
use Modules\Wallet\App\Services\WalletService;
use Nwidart\Modules\Facades\Module;
use Spatie\Browsershot\Browsershot;
use Morilog\Jalali\Jalalian;
use Modules\Services\App\Http\Models\Order;
use Carbon\Carbon;
use Modules\Workflows\Services\WorkflowEngine;
use Modules\Market\App\Models\Order as MarketOrder;
use Modules\Market\App\Models\OrderItem as MarketOrderItem;
use Modules\Market\Entities\VendorProduct;
use Throwable;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Invoice::class);

        $user = $request->user();
        $canViewAll = $user->can('services.invoices.view.all');

        // ── Persistent per-user preference for hiding canceled & merged invoices ──
        $hideCanceledPrefKey = "services_invoices_hide_canceled_user_{$user->id}";
        if ($request->has('hide_canceled')) {
            $hideCanceled = $request->boolean('hide_canceled');
            Setting::updateOrCreate(
                ['key' => $hideCanceledPrefKey],
                ['value' => $hideCanceled ? '1' : '0']
            );
        } else {
            $hideCanceled = Setting::where('key', $hideCanceledPrefKey)->value('value') === '1';
        }

        // ── Multi-select status IDs (supports status_ids[] and legacy status_id) ──
        $rawStatusIds = $request->input('status_ids', []);
        if (!is_array($rawStatusIds)) {
            $rawStatusIds = array_filter(explode(',', (string)$rawStatusIds));
        }
        if (empty($rawStatusIds) && $request->filled('status_id')) {
            $rawStatusIds = [$request->input('status_id')];
        }
        $selectedStatusIds = array_values(array_unique(array_filter(
            array_map('intval', $rawStatusIds),
            fn($id) => $id > 0
        )));

        // ── Status ID groups for canceled & merged invoices ──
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

        // ── Shared filter closure (used by both list query and totals query) ──
        $applyFilters = function ($q) use ($request, $user, $canViewAll, $hideCanceled, $hiddenStatusIds, $selectedStatusIds) {
            $q->whereNotNull('service_invoices.invoice_number')
                ->when(!$canViewAll, fn($sub) => $sub->where('service_invoices.created_by', $user->id))
                ->when($request->search, function ($sub, $s) {
                    $sub->where(function ($inner) use ($s) {
                        $inner->where('service_invoices.invoice_number', 'like', "%{$s}%")
                            ->orWhere('service_invoices.client_name', 'like', "%{$s}%")
                            ->orWhereHas('customer', fn($c) => $c->where('full_name', 'like', "%{$s}%"));
                    });
                })
                ->when(!empty($selectedStatusIds), fn($sub) => $sub->whereIn('service_invoices.status_id', $selectedStatusIds))
                ->when($request->payment_mode, fn($sub, $v) => $sub->where('service_invoices.payment_mode', $v))
                ->when($request->customer_id, fn($sub, $v) => $sub->where('service_invoices.customer_id', $v))
                ->when($request->date_from, fn($sub, $v) => $sub->whereDate('service_invoices.issue_date', '>=', $v))
                ->when($request->date_to, fn($sub, $v) => $sub->whereDate('service_invoices.issue_date', '<=', $v))
                ->when($hideCanceled, function ($sub) use ($hiddenStatusIds) {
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
        };

        // ── Whitelisted column sorting ──
        $allowedSorts = [
            'invoice_number',
            'customer',
            'total',
            'payment_status',
            'status',
            'issue_date',
            'due_date',
        ];
        $rawSort = (string)$request->query('sort', '');
        $sortBy = in_array($rawSort, $allowedSorts, true) ? $rawSort : '';
        $rawDir = strtolower((string)$request->query('dir', 'desc'));
        $sortDir = in_array($rawDir, ['asc', 'desc'], true) ? $rawDir : 'desc';

        $query = Invoice::with('customer', 'status', 'service')
            ->select('service_invoices.*');
        $applyFilters($query);

        switch ($sortBy) {
            case 'invoice_number':
                $query->orderBy('service_invoices.invoice_number', $sortDir)
                    ->orderBy('service_invoices.id', 'desc');
                break;

            case 'customer':
                $query->leftJoin('clients as sort_clients', 'sort_clients.id', '=', 'service_invoices.customer_id')
                    ->orderByRaw("COALESCE(NULLIF(sort_clients.full_name, ''), service_invoices.client_name, '') {$sortDir}")
                    ->orderBy('service_invoices.id', 'desc');
                break;

            case 'total':
                $query->orderBy('service_invoices.total', $sortDir)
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

                $query->orderByRaw("{$caseSql} {$sortDir}")
                    ->orderBy('service_invoices.paid_amount', $sortDir)
                    ->orderBy('service_invoices.id', 'desc');
                break;

            case 'status':
                $query->leftJoin('services_statuses as sort_statuses', 'sort_statuses.id', '=', 'service_invoices.status_id')
                    ->orderByRaw("COALESCE(sort_statuses.name, '') {$sortDir}")
                    ->orderBy('service_invoices.id', 'desc');
                break;

            case 'issue_date':
                $query->orderBy('service_invoices.issue_date', $sortDir)
                    ->orderBy('service_invoices.id', 'desc');
                break;

            case 'due_date':
                $query->orderBy('service_invoices.due_date', $sortDir)
                    ->orderBy('service_invoices.id', 'desc');
                break;

            default:
                $query->orderBy('service_invoices.created_at', 'desc')
                    ->orderBy('service_invoices.id', 'desc');
                break;
        }

        $invoices = $query->paginate(20)->withQueryString();

        $invoices->each(function ($invoice) {
            $invoice->updatePaymentStatus(true);
            $invoice->load('status');
        });

        // ── Real totals across ALL matching invoices (not just current page) ──
        $totalsQuery = Invoice::query();
        $applyFilters($totalsQuery);

        // Exclude merged invoices (their amounts moved to the new invoice), same logic as the page-level cards
        if ($mergedStatusIds->isNotEmpty()) {
            $totalsQuery->where(function ($sub) use ($mergedStatusIds) {
                $sub->whereNull('service_invoices.status_id')
                    ->orWhereNotIn('service_invoices.status_id', $mergedStatusIds);
            });
        }

        $totalsInvoices = (clone $totalsQuery)->with('status')->get(['service_invoices.id', 'service_invoices.total', 'service_invoices.paid_amount', 'service_invoices.status_id']);

        $grandCount = $totalsInvoices->count();
        $grandTotal = (int)$totalsInvoices->sum('total');
        $grandPaid = (int)$totalsInvoices->reject(fn($inv) => $inv->isCanceled())->sum('paid_amount');
        $grandDue = (int)$totalsInvoices->sum(fn($inv) => $inv->remainingAmount());

        $statuses = Status::whereIn('type', ['invoice', 'payment'])->orderBy('sort_order')->get();

        $customers = Client::orderBy('full_name')->get();
        $currency = Setting::where('key', 'currency')->value('value') ?? 'toman';
        $showFreeForZero = (bool)(Setting::where('key', 'services_show_free_for_zero_invoices')->value('value') ?? false);

        return view('services::invoices.index', compact(
            'invoices', 'statuses', 'customers', 'currency',
            'grandCount', 'grandTotal', 'grandPaid', 'grandDue',
            'showFreeForZero', 'hideCanceled', 'sortBy', 'sortDir',
            'selectedStatusIds'
        ));
    }

    public function proformas(Request $request)
    {
        $this->authorize('viewAny', Invoice::class);

        $user = $request->user();
        $canViewAll = $user->can('services.invoices.view.all');

        $query = Invoice::with('customer', 'status', 'service')
            ->whereNull('invoice_number')
            ->when(!$canViewAll, fn($q) => $q->where('created_by', $user->id))
            ->when(
                $request->search,
                fn($q, $s) => $q
                    ->where('proforma_invoice_number', 'like', "%$s%")
                    ->orWhere('client_name', 'like', "%$s%")
            )
            ->when($request->customer_id, fn($q, $v) => $q->where('customer_id', $v))
            ->latest();

        $proformas = $query->paginate(20)->withQueryString();

        $customers = Client::orderBy('full_name')->get();
        $currency = Setting::where('key', 'currency')->value('value') ?? 'toman';

        return view('services::proformas.index', compact('proformas', 'customers', 'currency'));
    }


    public function createInvoice(Request $request)
    {
        return $this->buildCreateView('invoice');
    }


    public function createProforma(Request $request)
    {
        return $this->buildCreateView('proforma');
    }

    public function getCustomerDebts(Request $request, Client $client)
    {
        $excludeIds = [];
        foreach (['exclude_invoice_id', 'exclude_ids', 'merge_invoices'] as $param) {
            if ($request->filled($param)) {
                $val = $request->query($param);
                if (is_array($val)) {
                    $excludeIds = array_merge($excludeIds, $val);
                } else {
                    $excludeIds = array_merge($excludeIds, explode(',', (string)$val));
                }
            }
        }
        $excludeIds = array_values(array_filter(array_map('trim', $excludeIds)));

        $query = Invoice::where('customer_id', $client->id)
            ->whereNotNull('invoice_number')
            ->when(!empty($excludeIds), fn($q) => $q->whereNotIn('id', $excludeIds))
            ->with(['payments', 'status']);

        $mergedStatusIds = Status::query()
            ->where(function ($q) {
                $q->where('name', 'LIKE', '%ادغام%')
                    ->orWhereRaw('LOWER(name) LIKE ?', ['%merge%']);
            })
            ->pluck('id');

        if ($mergedStatusIds->isNotEmpty()) {
            $query->where(function ($sub) use ($mergedStatusIds) {
                $sub->whereNull('status_id')
                    ->orWhereNotIn('status_id', $mergedStatusIds);
            });
        }

        $invoices = $query->latest()->get();

        // Build safety set of invoice IDs already referenced inside active (non-canceled, non-unmerged) merged invoices
        $alreadyClaimedIds = [];
        $allMergedParents = Invoice::where('customer_id', $client->id)
            ->whereNotNull('invoice_number')
            ->with('status')
            ->get();

        foreach ($allMergedParents as $parentInv) {
            if ($parentInv->isCanceled()) {
                continue;
            }
            $pMeta = is_array($parentInv->meta) ? $parentInv->meta : (json_decode($parentInv->meta ?? '', true) ?? []);
            if (!empty($pMeta['was_unmerged']) || empty($pMeta['merged_from_invoice_ids']) || !is_array($pMeta['merged_from_invoice_ids'])) {
                continue;
            }
            // Only treat as claimed when the parent invoice is actually in merge mode (not plain debt reference) or marked is_merged_invoice
            if (!empty($pMeta['is_merged_invoice'])) {
                foreach ($pMeta['merged_from_invoice_ids'] as $cid) {
                    $alreadyClaimedIds[(int)$cid] = true;
                }
            }
        }

        $unpaidInvoices = $invoices->filter(function ($inv) use ($excludeIds, $alreadyClaimedIds) {
            // Note: merged parent invoices (is_merged_invoice = true, no was_merged_into) ARE valid debts and stay visible.
            // Only source invoices that were already merged into another active invoice are hidden.
            return !in_array((string)$inv->id, $excludeIds, true)
                && !in_array($inv->id, $excludeIds, true)
                && !isset($alreadyClaimedIds[(int)$inv->id])
                && !$inv->isCanceled()
                && !$inv->isMerged()
                && $inv->remainingAmount() > 0;
        })->values();

        $totalDebt = (int)$unpaidInvoices->sum(fn($inv) => $inv->remainingAmount());
        $invoiceIds = $unpaidInvoices->pluck('id')->toArray();
        $invoiceNumbers = $unpaidInvoices->map(fn($inv) => $inv->invoice_number ?: (string)$inv->id)->toArray();

        $toJalali = function ($date) {
            if (!$date) return '';
            try {
                if (class_exists(Jalalian::class)) {
                    return Jalalian::fromDateTime($date)->format('Y/m/d');
                }
            } catch (\Throwable $e) {}
            return substr((string)$date, 0, 10);
        };

        return response()->json([
            'has_debt' => $totalDebt > 0,
            'total_debt' => $totalDebt,
            'total_debt_formatted' => number_format($totalDebt),
            'invoices_count' => $unpaidInvoices->count(),
            'invoice_ids' => $invoiceIds,
            'invoice_ids_string' => implode(',', $invoiceIds),
            'invoice_numbers' => $invoiceNumbers,
            'invoice_numbers_string' => implode(' ، ', $invoiceNumbers),
            'invoices' => $unpaidInvoices->map(function ($inv) use ($toJalali) {
                return [
                    'id' => $inv->id,
                    'invoice_number' => $inv->invoice_number,
                    'url' => route('services.invoices.show', $inv),
                    'total' => (int)$inv->total,
                    'total_formatted' => number_format((int)$inv->total),
                    'paid_amount' => (int)$inv->calculatePaidAmount(),
                    'paid_amount_formatted' => number_format((int)$inv->calculatePaidAmount()),
                    'remaining' => (int)$inv->remainingAmount(),
                    'remaining_formatted' => number_format((int)$inv->remainingAmount()),
                    'issue_date' => $inv->issue_date ? (string)$inv->issue_date : null,
                    'issue_date_jalali' => $toJalali($inv->issue_date),
                ];
            }),
        ]);
    }

    private function isMarketModuleEnabled(): bool
    {
        return Module::has('Market')
            && Module::isEnabled('Market')
            && class_exists(MarketOrder::class)
            && Schema::hasTable('market_orders');
    }


    private function parseNumber($val): float
    {
        if (is_array($val)) return 0.0;
        if (empty($val) && $val !== '0' && $val !== 0) return 0.0;
        if (is_numeric($val)) return floatval($val);

        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $arabic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        $val = str_replace($persian, $english, (string)$val);
        $val = str_replace($arabic, $english, $val);
        $clean = preg_replace('/[^\d.]/', '', $val);

        return floatval($clean);
    }

    private function getMarketAttributesForInvoice()
    {
        if ($this->isMarketModuleEnabled() && class_exists(MarketAttribute::class) && Schema::hasTable('market_attributes')) {
            try {
                return MarketAttribute::with('values')->orderBy('name')->get();
            } catch (Throwable $e) {
                Log::error('[InvoiceController] Error loading market attributes: ' . $e->getMessage());
            }
        }
        return collect();
    }

    private function buildCreateView(string $type)
    {
        $this->authorize('create', Invoice::class);

        $settings = Setting::pluck('value', 'key')->toArray();
        $currency = $settings['currency'] ?? $settings['payment_currency'] ?? 'toman';
        $defaultTaxRate = $settings['services_default_tax_rate'] ?? 9;
        $taxMode = $settings['services_tax_mode'] ?? 'invoice';
        $taxApplyCustomFields = !empty($settings['services_tax_apply_custom_fields']);

        $invoiceStatuses = Status::whereIn('type', ['invoice', 'payment'])->orderBy('sort_order')->get();

        $proformaAuto = !empty($settings['services_proforma_invoice_auto']);
        $proformaInvoiceNumber = '';
        if ($proformaAuto) {
            $proformaInvoiceNumber = Invoice::generateProformaNumber();
        }

        $invoiceAuto = !empty($settings['services_invoice_auto_numbering']) || !empty($settings['services_invoice_auto']);
        $invoiceNumber = '';
        if ($invoiceAuto) {
            $invoiceNumber = Invoice::generateNumber();
        }

        $services = Service::active()->with('customFields')->orderBy('name')->get();
        $products = $this->getProductsForInvoice();

        $mergedItems = [];
        $mergedFromIds = '';
        if (request()->has('merge_invoices')) {
            $ids = array_filter(explode(',', request('merge_invoices')));
            $mergedFromIds = implode(',', $ids);
            $invoices = Invoice::with('items')->whereIn('id', $ids)->get();
            foreach ($invoices as $inv) {
                foreach ($inv->items as $item) {
                    $service = $services->firstWhere('id', $item->service_id);
                    $meta = is_array($item->meta) ? $item->meta : (json_decode($item->meta, true) ?? []);

                    $isProduct = !empty($meta['product_id']) || (isset($meta['type']) && $meta['type'] === 'product');
                    $mode = $item->service_id ? 'service' : ($isProduct ? 'product' : 'manual');

                    $packageGroupId = $meta['_packageGroupId'] ?? $meta['package_group_id'] ?? null;
                    $packageTitle = $meta['_packageTitle'] ?? $meta['package_title'] ?? null;

                    if (!$packageGroupId && !empty($meta['package_id'])) {
                        $pkg = ServicePackage::find($meta['package_id']);
                        $packageGroupId = 'pkg_' . $inv->id . '_' . $meta['package_id'];
                        $packageTitle = $pkg ? $pkg->name : 'پکیج خدمات';
                    }

                    if (!$packageGroupId) {
                        $packageGroupId = 'merged_inv_' . $inv->id;
                        $packageTitle = 'اقلام فاکتور شماره ' . ($inv->invoice_number ?? $inv->id);
                    }

                    $stock = null;
                    if ($isProduct && !empty($products)) {
                        $prodMatch = collect($products)->first(function ($p) use ($meta) {
                            if (!empty($meta['product_variant_id'])) {
                                return (string)($p['variant_id'] ?? '') === (string)$meta['product_variant_id'];
                            }
                            if (!empty($meta['product_id'])) {
                                return (string)($p['master_id'] ?? $p['id'] ?? '') === (string)$meta['product_id'];
                            }
                            return false;
                        });
                        if ($prodMatch) {
                            $stock = isset($prodMatch['stock']) ? (int)$prodMatch['stock'] : null;
                        }
                    }

                    $customFieldsArray = [];
                    $serviceRawArray = null;
                    if ($service) {
                        $serviceRawArray = $service->toArray();
                        $customFieldsArray = $service->customFields
                            ->filter(function ($f) {
                                return $f->show_in_invoice === true || $f->show_in_invoice === 1 || $f->show_in_invoice === '1' || $f->show_in_invoice === null;
                            })
                            ->values()
                            ->map(function ($f) {
                                if (is_string($f->options)) {
                                    try {
                                        $f->options = json_decode($f->options, true);
                                    } catch (Exception $e) {
                                        $f->options = [];
                                    }
                                }
                                if (!is_array($f->options)) $f->options = [];
                                return $f;
                            })
                            ->toArray();
                    }

                    $mergedCustomFieldValues = (function () use ($customFieldsArray, $meta) {
                        $vals = $meta['custom_fields'] ?? [];
                        $qtys = $meta['custom_fields_quantities'] ?? [];
                        foreach ($customFieldsArray as $cf) {
                            $id = $cf['id'];
                            $type = $cf['type'] ?? '';
                            if ($type === 'number') {
                                $v = isset($vals[$id]) ? (float)str_replace(['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'], ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], (string)$vals[$id]) : 0;
                                $q = isset($qtys[$id]) ? (float)str_replace(['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'], ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], (string)$qtys[$id]) : 0;
                                if ($v > 0) $vals[$id] = $v;
                                elseif ($q > 0) $vals[$id] = $q;
                            } elseif ($type === 'checkbox') {
                                $v = $vals[$id] ?? null;
                                $vals[$id] = ($v === true || $v === 1 || $v === '1' || $v === 'true' || $v === 'on');
                            }
                        }
                        return $vals;
                    })();

                    $mergedCustomFieldQuantities = (function () use ($customFieldsArray, $meta) {
                        $vals = $meta['custom_fields'] ?? [];
                        $qtys = $meta['custom_fields_quantities'] ?? [];
                        foreach ($customFieldsArray as $cf) {
                            if (($cf['type'] ?? '') === 'number') {
                                $id = $cf['id'];
                                $v = isset($vals[$id]) ? (float)str_replace(['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'], ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], (string)$vals[$id]) : 0;
                                $q = isset($qtys[$id]) ? (float)str_replace(['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'], ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], (string)$qtys[$id]) : 0;
                                if ($q > 0) $qtys[$id] = $q;
                                elseif ($v > 0) $qtys[$id] = $v;
                            }
                        }
                        return $qtys;
                    })();

                    $mergedItems[] = [
                        'id' => uniqid('', true) . rand(1000, 9999),
                        'mode' => $mode,
                        'service_id' => $item->service_id ? (string)$item->service_id : '',
                        'product_id' => isset($meta['product_id']) ? (string)$meta['product_id'] : '',
                        'product_variant_id' => isset($meta['product_variant_id']) ? (string)$meta['product_variant_id'] : '',
                        'stock' => $stock,
                        'service_raw' => $serviceRawArray,
                        'custom_service_name' => $service ? $service->name : ($item->custom_service_name ?: $item->description ?? ''),
                        '_showServiceDropdown' => false,
                        '_showProductDropdown' => false,
                        '_selectedGroup' => '',
                        'description' => $item->description,
                        'unit' => $item->unit ?? 'عدد',
                        'quantity' => (float)$item->quantity,
                        'unit_price' => (float)$item->unit_price,
                        'discount' => min(max(0, (float)$item->discount), max(0, (float)$item->quantity * (float)$item->unit_price)),
                        'billing_period' => $meta['billing_period'] ?? null,
                        '_priceUnlocked' => false,
                        'service_custom_fields' => $customFieldsArray,
                        'custom_field_values' => $mergedCustomFieldValues,
                        '_showCustomFields' => false,
                        'custom_field_quantities' => $mergedCustomFieldQuantities,
                        'custom_field_custom_prices' => $meta['custom_fields_prices'] ?? [],
                        'custom_field_custom_discounts' => (function() use ($meta) {
                            $prices = $meta['custom_fields_prices'] ?? [];
                            $qtys = $meta['custom_fields_quantities'] ?? [];
                            $discs = $meta['custom_fields_discounts'] ?? [];
                            if (!is_array($discs)) return [];
                            foreach ($discs as $k => $v) {
                                if (is_array($v)) {
                                    foreach ($v as $subK => $subV) {
                                        $p = isset($prices[$k][$subK]) ? (float)$prices[$k][$subK] : (float)($prices[$k] ?? 0);
                                        $q = isset($qtys[$k][$subK]) ? (float)$qtys[$k][$subK] : (float)($qtys[$k] ?? 1);
                                        if ($q <= 0) $q = 1;
                                        $rowGross = $p * $q;
                                        if ((float)$subV > $rowGross && $rowGross > 0) {
                                            $discs[$k][$subK] = $rowGross;
                                        }
                                    }
                                } else {
                                    $p = isset($prices[$k]) ? (float)(is_array($prices[$k]) ? 0 : $prices[$k]) : 0;
                                    $q = isset($qtys[$k]) ? (float)(is_array($qtys[$k]) ? 1 : $qtys[$k]) : 1;
                                    if ($q <= 0) $q = 1;
                                    $rowGross = $p * $q;
                                    if ((float)$v > $rowGross && $rowGross > 0) {
                                        $discs[$k] = $rowGross;
                                    }
                                }
                            }
                            return $discs;
                        })(),
                        'custom_field_tax_percents' => $meta['custom_fields_taxes'] ?? [],
                        'tax_percent' => $item->tax_percent > 0 ? (float)$item->tax_percent : ($defaultTaxRate ?? 9),
                        '_taxUnlocked' => false,
                        '_isMerged' => true,
                        '_packageGroupId' => $packageGroupId,
                        '_packageTitle' => $packageTitle,
                        '_baseQuantity' => (float)($meta['_baseQuantity'] ?? $item->quantity ?? 1),
                        '_baseCustomFieldQuantities' => $meta['_baseCustomFieldQuantities'] ?? ($meta['custom_fields_quantities'] ?? []),
                        '_baseCustomFieldValues' => $meta['_baseCustomFieldValues'] ?? ($meta['custom_fields'] ?? []),
                        'source_order_id' => $meta['source_order_id'] ?? ($inv->meta['source_order_id'] ?? null),
                        'is_renewal_item' => !empty($meta['is_renewal_item']) || !empty($inv->meta['is_renewal']),
                        'original_invoice_id' => $inv->id,
                        'original_item_id' => $item->id,
                    ];
                }
            }
        }

        return view('services::invoices.create', [
            'type' => $type,
            'services' => Service::active()->with('customFields')->orderBy('name')->get(),
            'products' => $this->getProductsForInvoice(),
            'marketAttributes' => $this->getMarketAttributesForInvoice(),
            'customers' => Client::orderBy('full_name')->get(),
            'currency' => $currency,
            'settings' => $settings,
            'invoiceStatuses' => $invoiceStatuses,
            'proformaAuto' => $proformaAuto,
            'proformaInvoiceNumber' => $proformaInvoiceNumber,
            'invoiceAuto' => $invoiceAuto,
            'invoiceNumber' => $invoiceNumber,
            'defaultTaxRate' => $defaultTaxRate,
            'taxMode' => $taxMode,
            'taxApplyCustomFields' => $taxApplyCustomFields,
            'servicesRoundingMode' => $settings['services_rounding_mode'] ?? 'none',
            'servicesRoundingFactor' => (int)($settings['services_rounding_factor'] ?? 1000),
            'marketModuleEnabled' => $this->isMarketModuleEnabled(),
            'mergedItems' => $mergedItems,
            'mergedFromIds' => $mergedFromIds,
            'mergedInvoiceIds' => !empty($mergedFromIds) ? array_values(array_filter(array_map('intval', explode(',', $mergedFromIds)))) : [],
            'packages' => ServicePackage::where('status', 'active')
                ->with('items.service.customFields')->get(),
        ]);
    }

    public function store(StoreInvoiceRequest $request)
    {
        $userId = $request->user()?->id ?? 'guest';
        $lock = Cache::lock("services_invoice_store_user_{$userId}", 10);

        if (!$lock->get()) {
            return back()->withInput()
                ->with('error', 'درخواست ثبت فاکتور شما در حال پردازش است. لطفاً چند لحظه صبر کنید و از کلیک مجدد خودداری فرمایید.');
        }

        try {
            $data = $request->validated();
            $isProforma = $data['invoice_type'] === 'proforma';

        $settings = Setting::pluck('value', 'key')->toArray();
        $taxMode = $settings['services_tax_mode'] ?? 'invoice';
        $taxApplyCustomFields = !empty($settings['services_tax_apply_custom_fields']);

        [$preparedItems, $subtotal, $totalDiscount, $itemsTotal, $itemsTaxTotal] = $this->buildItems($data['items'], $taxMode, $taxApplyCustomFields);
        $totalTax = $this->applyInvoiceTax($subtotal, $data['tax_percent'] ?? 0, $taxMode, $itemsTaxTotal);
        $extraDiscount = $this->computeExtraDiscount($data, $subtotal, $totalTax, $totalDiscount);
        $totalDiscount += $extraDiscount;
        $grandTotal = max(0, $subtotal + $totalTax - $totalDiscount);

        if ($taxMode === 'item') {
            $data['tax_percent'] = 0;
        }

        $data['issue_date'] = $this->parseJalaliToGregorian($data['issue_date'] ?? null) ?? now();
        $data['due_date'] = $this->parseJalaliToGregorian($data['due_date'] ?? null);
        if (isset($data['installment_start_date'])) {
            $data['installment_start_date'] = $this->parseJalaliToGregorian($data['installment_start_date']);
        }

        [$roundedGrandTotal, $roundingMeta] = $this->applyRounding($grandTotal, $settings);
        $currency = $settings['currency'] ?? $settings['payment_currency'] ?? 'toman';

        $packageTitles = collect($preparedItems)->pluck('meta._packageTitle')->filter()->unique()->values()->all();
        if (!empty($packageTitles)) {
            $data['meta'] = is_array($data['meta'] ?? null) ? $data['meta'] : [];
            $data['meta']['packages'] = $packageTitles;
        }

        $invoiceData = $this->buildInvoiceData(
            $data, $request->user()->id,
            $subtotal, $totalDiscount, $totalTax, $roundedGrandTotal,
            $isProforma, $roundingMeta, $currency
        );

        $invoice = null;

        DB::transaction(function () use (&$invoice, $invoiceData, $preparedItems, $data, $grandTotal, $isProforma, $request) {
            $invoice = Invoice::create($invoiceData);
            $invoice->items()->createMany($preparedItems);

            $debtIds = [];
            if ($request->filled('debt_from_invoice_ids')) {
                $debtIds = array_filter(explode(',', $request->debt_from_invoice_ids));
            } elseif ($request->filled('merged_from_invoice_ids')) {
                $debtIds = array_filter(explode(',', $request->merged_from_invoice_ids));
            }
            foreach ($preparedItems as $pItem) {
                if (!empty($pItem['meta']['debt_invoice_ids'])) {
                    $itemDebtIds = explode(',', (string)$pItem['meta']['debt_invoice_ids']);
                    $debtIds = array_merge($debtIds, $itemDebtIds);
                }
            }
            $debtIds = array_values(array_filter(array_unique($debtIds)));

            if (!empty($debtIds) && !$isProforma) {
                $sourceInvoiceIds = array_values(array_unique($debtIds));
                $sourceInvoices = Invoice::with('status')
                    ->whereIn('id', $sourceInvoiceIds)
                    ->get()
                    ->filter(fn($sInv) => !$sInv->isCanceled() && !$sInv->isMerged())
                    ->values();
                $sourceInvoiceIds = $sourceInvoices->pluck('id')->map(fn($id) => (int)$id)->all();
            } else {
                $sourceInvoiceIds = [];
                $sourceInvoices = collect();
            }

            if ($sourceInvoices->isNotEmpty() && !$isProforma) {
                $mergedOrderIdsByInvoice = [];
                $movedPaymentIdsByInvoice = [];
                $movedMarketOrderIdsByInvoice = [];
                $previousStatusIdsByInvoice = [];
                $allMergedOrderIds = [];
                $hasMarketSourceCol = $this->isMarketModuleEnabled()
                    && Schema::hasTable('market_orders')
                    && Schema::hasColumn('market_orders', 'source_invoice_id');

                foreach ($sourceInvoices as $sourceInv) {
                    $previousStatusIdsByInvoice[$sourceInv->id] = $sourceInv->status_id;
                    $movedPaymentIdsByInvoice[$sourceInv->id] = Payment::where('invoice_id', $sourceInv->id)->pluck('id')->map(fn($id) => (int)$id)->all();
                    if ($hasMarketSourceCol) {
                        $movedMarketOrderIdsByInvoice[$sourceInv->id] = MarketOrder::where('source_invoice_id', $sourceInv->id)->pluck('id')->map(fn($id) => (int)$id)->all();
                    }
                    $invOrderIds = Order::where('invoice_id', $sourceInv->id)->pluck('id')->all();
                    $sMeta = is_array($sourceInv->meta) ? $sourceInv->meta : (json_decode($sourceInv->meta, true) ?? []);
                    if (!empty($sMeta['source_order_id'])) {
                        $invOrderIds[] = (int)$sMeta['source_order_id'];
                    }
                    if (!empty($sMeta['merged_order_ids']) && is_array($sMeta['merged_order_ids'])) {
                        $invOrderIds = array_merge($invOrderIds, $sMeta['merged_order_ids']);
                    }
                    $invOrderIds = array_values(array_unique(array_filter(array_map('intval', $invOrderIds))));
                    $mergedOrderIdsByInvoice[$sourceInv->id] = $invOrderIds;
                    $allMergedOrderIds = array_merge($allMergedOrderIds, $invOrderIds);
                }
                $allMergedOrderIds = array_values(array_unique(array_filter($allMergedOrderIds)));

                // Transfer payments and orders only if it's merge mode
                $isMergeMode = $request->has('merge_invoices') || $request->filled('merged_from_invoice_ids');
                if ($isMergeMode) {
                    Payment::whereIn('invoice_id', $sourceInvoiceIds)
                        ->update(['invoice_id' => $invoice->id]);

                    Order::whereIn('invoice_id', $sourceInvoiceIds)
                        ->update(['invoice_id' => $invoice->id]);

                    if ($hasMarketSourceCol) {
                        MarketOrder::whereIn('source_invoice_id', $sourceInvoiceIds)
                            ->update(['source_invoice_id' => $invoice->id]);
                    }
                }

                // Mark old invoices as merged (store exact undo snapshot for unmerge)
                $mergedStatus = $this->resolveMergedStatus();
                foreach ($sourceInvoices as $sourceInv) {
                    $meta = is_array($sourceInv->meta) ? $sourceInv->meta : (json_decode($sourceInv->meta, true) ?? []);
                    if (isset($meta['is_merged_invoice'])) unset($meta['is_merged_invoice']);
                    $meta['previous_status_id'] = $previousStatusIdsByInvoice[$sourceInv->id] ?? $sourceInv->status_id;
                    $meta['was_merged_into'] = $invoice->id;
                    $meta['merged_order_ids'] = $mergedOrderIdsByInvoice[$sourceInv->id] ?? [];
                    $meta['moved_payment_ids'] = $isMergeMode ? ($movedPaymentIdsByInvoice[$sourceInv->id] ?? []) : [];
                    if ($hasMarketSourceCol && $isMergeMode) {
                        $meta['moved_market_order_ids'] = $movedMarketOrderIdsByInvoice[$sourceInv->id] ?? [];
                    }
                    $sourceInv->update([
                        'status_id' => $mergedStatus?->id ?? $sourceInv->status_id,
                        'meta' => $meta,
                    ]);
                }

                // Update new invoice meta
                $newMeta = is_array($invoice->meta) ? $invoice->meta : (json_decode($invoice->meta, true) ?? []);
                $newMeta['is_merged_invoice'] = true;
                $newMeta['merged_from_invoice_ids'] = $sourceInvoiceIds;
                $newMeta['merged_order_ids'] = $allMergedOrderIds;
                $newMeta['merged_order_ids_by_invoice'] = $mergedOrderIdsByInvoice;
                $newMeta['moved_payment_ids_by_invoice'] = $isMergeMode ? $movedPaymentIdsByInvoice : [];
                if ($hasMarketSourceCol && $isMergeMode) {
                    $newMeta['moved_market_order_ids_by_invoice'] = $movedMarketOrderIdsByInvoice;
                }
                $newMeta['auto_merged'] = false;
                $invoice->update(['meta' => $newMeta]);
            }

            $invoice->updatePaymentStatus(false);

            if (!$isProforma) {
                $this->syncOrdersForInvoice($invoice, $preparedItems);
            }
        });

        $invoice->save();

        if (!$isProforma && Module::has('Accounting') && Module::isEnabled('Accounting')) {
            try {
                app(AccountingEngine::class)->recordFromServiceInvoice($invoice);
            } catch (Throwable $e) {
                Log::error('[AccountingEngine] Error recording service invoice on store: ' . $e->getMessage());
            }
        }

        if (!$isProforma) {
            $this->triggerInvoiceCreatedWorkflows($invoice, ['is_proforma' => false]);
        }

        $message = $isProforma ? 'پیش فاکتور با موفقیت صادر شد.' : 'فاکتور با موفقیت صادر شد.';

        return redirect()
            ->route('services.invoices.show', $invoice)
            ->with('success', $message);
        } finally {
            optional($lock)->release();
        }
    }

    public function show(Invoice $invoice)
    {
        $this->authorize('view', $invoice);

        $invoice->updatePaymentStatus(true);
        $invoice->load('status');

        $invoice->load('items.service.customFields', 'customer', 'status', 'activities.user');

        $settings = Setting::pluck('value', 'key')->toArray();
        $currency = $settings['currency'] ?? 'toman';
        $activePaymentMethods = $this->activePaymentMethods($settings);
        $zarinpalActive = !empty($settings['zarinpal_active']);
        $zibalActive = !empty($settings['zibal_active']);
        $behpardakhtActive = !empty($settings['behpardakht_active']);
        $defaultGateway = $settings['default_gateway'] ?? 'zarinpal';

        $invoiceStatuses = Status::whereIn('type', ['invoice', 'payment'])->orderBy('sort_order')->get();
        $paymentStatuses = Status::where('type', 'payment')->orderBy('sort_order')->get();

        $canPay = $invoice->status && $invoice->status->allowsPayment();

        return view('services::invoices.show', compact(
            'invoice', 'currency', 'settings',
            'activePaymentMethods',
            'zarinpalActive', 'zibalActive', 'behpardakhtActive',
            'defaultGateway', 'invoiceStatuses', 'paymentStatuses',
            'canPay'
        ));
    }

    public function edit(Invoice $invoice)
    {
        $this->authorize('update', $invoice);

        if (!$invoice->isEditable()) {
            return redirect()->route('services.invoices.show', $invoice)
                ->with('error', 'این فاکتور غیرقابل ویرایش است (پرداخت‌شده، لغو شده یا قفل شده).');
        }

        $invoice->load('items.service.customFields');

        $settings = Setting::pluck('value', 'key')->toArray();
        $inst = $this->installmentSettings($settings);

        $invoiceStatuses = Status::whereIn('type', ['invoice', 'payment'])->orderBy('sort_order')->get();
        $paymentStatuses = Status::where('type', 'payment')->orderBy('sort_order')->get();
        $isProforma = !$invoice->invoice_number;

        return view('services::invoices.edit', [
            'invoice' => $invoice,
            'isProforma' => $isProforma,
            'services' => Service::active()->with('customFields')->orderBy('name')->get(),
            'products' => $this->getProductsForInvoice(),
            'marketAttributes' => $this->getMarketAttributesForInvoice(),
            'customers' => Client::orderBy('full_name')->get(),
            'currency' => $settings['currency'] ?? $settings['payment_currency'] ?? 'toman',
            'settings' => $settings,
            'installmentTypes' => $inst['types'],
            'installmentDueDays' => $inst['dueDays'],
            'roundingMode' => $inst['mode'],
            'roundingFactor' => $inst['factor'],
            'invoiceStatuses' => $invoiceStatuses,
            'paymentStatuses' => $paymentStatuses,
            'defaultTaxRate' => $settings['services_default_tax_rate'] ?? 9,
            'taxMode' => $settings['services_tax_mode'] ?? 'invoice',
            'taxApplyCustomFields' => !empty($settings['services_tax_apply_custom_fields']),
            'servicesRoundingMode' => $settings['services_rounding_mode'] ?? 'none',
            'servicesRoundingFactor' => (int)($settings['services_rounding_factor'] ?? 1000),
            'marketModuleEnabled' => $this->isMarketModuleEnabled(),
            'packages' => ServicePackage::where('status', 'active')
                ->with('items.service.customFields')->get(),
        ]);
    }

    public function update(StoreInvoiceRequest $request, Invoice $invoice)
    {
        if (!$invoice->isEditable()) {
            return redirect()->route('services.invoices.show', $invoice)
                ->with('error', 'این فاکتور غیرقابل ویرایش است (پرداخت‌شده، لغو شده یا قفل شده).');
        }

        $data = $request->validated();

        $settings = Setting::pluck('value', 'key')->toArray();
        $taxMode = $settings['services_tax_mode'] ?? 'invoice';
        $taxApplyCustomFields = !empty($settings['services_tax_apply_custom_fields']);

        [$preparedItems, $subtotal, $totalDiscount, $itemsTotal, $itemsTaxTotal] = $this->buildItems($data['items'], $taxMode, $taxApplyCustomFields);
        $totalTax = $this->applyInvoiceTax($subtotal, $data['tax_percent'] ?? 0, $taxMode, $itemsTaxTotal);
        $extraDiscount = $this->computeExtraDiscount($data, $subtotal, $totalTax, $totalDiscount);
        $totalDiscount += $extraDiscount;
        $grandTotal = max(0, $subtotal + $totalTax - $totalDiscount);

        if ($taxMode === 'item') {
            $data['tax_percent'] = 0;
        }

        $data['issue_date'] = $this->parseJalaliToGregorian($data['issue_date'] ?? null) ?? $invoice->issue_date;
        $data['due_date'] = $this->parseJalaliToGregorian($data['due_date'] ?? null) ?? $invoice->due_date;

        [$roundedGrandTotal, $roundingMeta] = $this->applyRounding($grandTotal, $settings);

        $existingMeta = is_array($invoice->meta) ? $invoice->meta : (json_decode($invoice->meta, true) ?? []);
        if (!empty($roundingMeta)) {
            $existingMeta['rounding'] = $roundingMeta;
        }
        if (isset($data['client_selected_fields']) && is_array($data['client_selected_fields'])) {
            $cleanedSelectedFields = [];
            foreach ($data['client_selected_fields'] as $fid => $vals) {
                if (is_array($vals)) {
                    $cleanedSelectedFields[$fid] = array_values(array_filter(array_map('trim', $vals)));
                } elseif (is_string($vals) && trim($vals) !== '') {
                    $cleanedSelectedFields[$fid] = trim($vals);
                } elseif (is_numeric($vals)) {
                    $cleanedSelectedFields[$fid] = $vals;
                }
            }
            $existingMeta['client_selected_fields'] = $cleanedSelectedFields;
        }

        if (isset($data['extra_discount_type'])) {
            $existingMeta['extra_discount_type'] = in_array($data['extra_discount_type'], ['amount', 'percent'], true) ? $data['extra_discount_type'] : 'amount';
        }
        if (isset($data['extra_discount_value'])) {
            $existingMeta['extra_discount_value'] = (float)($data['extra_discount_value'] ?? 0);
        }

        $packageTitles = collect($preparedItems)->pluck('meta._packageTitle')->filter()->unique()->values()->all();
        if (!empty($packageTitles)) {
            $existingMeta['packages'] = $packageTitles;
        } else {
            unset($existingMeta['packages']);
        }

        $statusId = $invoice->status_id;
        if (!$invoice->proforma_invoice_number && (int)round($roundedGrandTotal) <= 0) {
            $paidStatus = Status::where('name', 'پرداخت شده')->first()
                ?? Status::where('name', 'LIKE', '%پرداخت شده%')->first();
            if ($paidStatus) {
                $statusId = $paidStatus->id;
            }
        }

        $invoiceData = [
            'status_id' => $statusId,
            'currency' => $data['currency'] ?? ($settings['currency'] ?? $invoice->currency ?? 'toman'),
            'proforma_invoice_number' => $data['proforma_invoice_number'] ?? $invoice->proforma_invoice_number,
            'customer_id' => $data['customer_id'] ?? null,
            'client_name' => $data['client_name'],
            'client_phone' => $data['client_phone'] ?? null,
            'client_email' => $data['client_email'] ?? null,
            'issue_date' => $data['issue_date'] ?? $invoice->issue_date,
            'due_date' => $data['due_date'] ?? $invoice->due_date,
            'subtotal' => (int)round($subtotal),
            'discount_amount' => $totalDiscount,
            'tax_percent' => (float)($data['tax_percent'] ?? 0),
            'tax_amount' => (int)round($totalTax),
            'total' => (int)round($roundedGrandTotal),
            'notes' => $data['notes'] ?? null,
            'meta' => $existingMeta,
            'payment_mode' => $data['payment_mode'] ?? $invoice->payment_mode,
            'payment_method' => $data['payment_method'] ?? $invoice->payment_method,
            'payment_gateway' => $data['gateway'] ?? $invoice->payment_gateway,
            'installment_down_payment' => $data['installment_down_payment'] ?? $invoice->installment_down_payment,
            'installment_steps' => $data['installment_steps'] ?? $invoice->installment_steps,
            'installment_interest_rate' => $data['installment_interest_rate'] ?? $invoice->installment_interest_rate,
            'installment_option_id' => $data['installment_option_id'] ?? $invoice->installment_option_id,
            'installment_option_title' => $data['installment_option_title'] ?? $invoice->installment_option_title,
            'installment_start_date' => $data['installment_start_date'] ?? $invoice->installment_start_date,
            'installment_schedule' => isset($data['installment_schedule'])
                ? json_decode($data['installment_schedule'], true)
                : $invoice->installment_schedule,
        ];

        DB::transaction(function () use ($invoice, $invoiceData, $preparedItems, $data, $request) {
            $invoice->update($invoiceData);
            $invoice->items()->delete();
            $invoice->items()->createMany($preparedItems);

            $debtIds = [];
            if ($request->filled('debt_from_invoice_ids')) {
                $debtIds = array_filter(explode(',', $request->debt_from_invoice_ids));
            } elseif ($request->filled('merged_from_invoice_ids')) {
                $debtIds = array_filter(explode(',', $request->merged_from_invoice_ids));
            }
            foreach ($preparedItems as $pItem) {
                if (!empty($pItem['meta']['debt_invoice_ids'])) {
                    $itemDebtIds = explode(',', (string)$pItem['meta']['debt_invoice_ids']);
                    $debtIds = array_merge($debtIds, $itemDebtIds);
                }
            }
            $debtIds = array_values(array_filter(array_unique(array_map('intval', $debtIds))));

            $currentMeta = is_array($invoice->meta) ? $invoice->meta : (json_decode($invoice->meta, true) ?? []);
            $previousMergedIds = $currentMeta['merged_from_invoice_ids'] ?? [];
            if (!is_array($previousMergedIds)) {
                $previousMergedIds = [];
            }
            $previousMergedIds = array_values(array_filter(array_unique(array_map('intval', $previousMergedIds))));

            // 1. Unmerge invoices that were previously merged but are now removed
            $removedInvoiceIds = array_values(array_diff($previousMergedIds, $debtIds));
            if (!empty($removedInvoiceIds)) {
                $pendingPaymentStatus = $this->resolvePendingPaymentStatus();
                $paidStatus = Status::where('name', 'پرداخت شده')->first()
                    ?? Status::where('name', 'LIKE', '%پرداخت شده%')->first();

                $removedInvoices = Invoice::whereIn('id', $removedInvoiceIds)->get();
                foreach ($removedInvoices as $rInv) {
                    $rMeta = is_array($rInv->meta) ? $rInv->meta : (json_decode($rInv->meta, true) ?? []);
                    if (isset($rMeta['was_merged_into']) && (int)$rMeta['was_merged_into'] === (int)$invoice->id) {
                        unset($rMeta['was_merged_into']);
                    }
                    if (!empty($rMeta['merged_order_ids']) && is_array($rMeta['merged_order_ids'])) {
                        Order::whereIn('id', $rMeta['merged_order_ids'])->update(['invoice_id' => $rInv->id]);
                    }

                    $targetStatusId = $this->resolveRestoredInvoiceStatusId($rInv, $rMeta, $pendingPaymentStatus, $paidStatus);
                    unset($rMeta['previous_status_id'], $rMeta['moved_payment_ids'], $rMeta['moved_market_order_ids']);

                    $rInv->update([
                        'status_id' => $targetStatusId,
                        'meta' => $rMeta,
                    ]);
                    $rInv->updatePaymentStatus(true);
                }
            }

            // 2. Process active merged invoices
            if (!empty($debtIds) && $invoice->invoice_number) {
                $sourceInvoices = Invoice::with('status')
                    ->whereIn('id', $debtIds)
                    ->get()
                    ->filter(function ($sInv) use ($previousMergedIds, $invoice) {
                        if ((int)$sInv->id === (int)$invoice->id) {
                            return false;
                        }
                        if ($sInv->isCanceled()) {
                            return false;
                        }
                        if ($sInv->isMerged() && !in_array((int)$sInv->id, $previousMergedIds, true)) {
                            return false;
                        }
                        return true;
                    })
                    ->values();
                $sourceInvoiceIds = $sourceInvoices->pluck('id')->map(fn($id) => (int)$id)->all();

                $mergedOrderIdsByInvoice = [];
                $allMergedOrderIds = [];

                foreach ($sourceInvoices as $sourceInv) {
                    $invOrderIds = Order::where('invoice_id', $sourceInv->id)->pluck('id')->all();
                    $sMeta = is_array($sourceInv->meta) ? $sourceInv->meta : (json_decode($sourceInv->meta, true) ?? []);
                    if (!empty($sMeta['source_order_id'])) {
                        $invOrderIds[] = (int)$sMeta['source_order_id'];
                    }
                    if (!empty($sMeta['merged_order_ids']) && is_array($sMeta['merged_order_ids'])) {
                        $invOrderIds = array_merge($invOrderIds, $sMeta['merged_order_ids']);
                    }
                    $invOrderIds = array_values(array_unique(array_filter(array_map('intval', $invOrderIds))));
                    $mergedOrderIdsByInvoice[$sourceInv->id] = $invOrderIds;
                    $allMergedOrderIds = array_merge($allMergedOrderIds, $invOrderIds);
                }
                $allMergedOrderIds = array_values(array_unique(array_filter($allMergedOrderIds)));

                $mergedStatus = $this->resolveMergedStatus();
                foreach ($sourceInvoices as $sourceInv) {
                    $meta = is_array($sourceInv->meta) ? $sourceInv->meta : (json_decode($sourceInv->meta, true) ?? []);
                    if (isset($meta['is_merged_invoice'])) unset($meta['is_merged_invoice']);
                    if (empty($meta['previous_status_id']) && !in_array((int)$sourceInv->id, $previousMergedIds, true)) {
                        $meta['previous_status_id'] = $sourceInv->status_id;
                    }
                    $meta['was_merged_into'] = $invoice->id;
                    $meta['merged_order_ids'] = $mergedOrderIdsByInvoice[$sourceInv->id] ?? [];
                    $sourceInv->update([
                        'status_id' => $mergedStatus?->id ?? $sourceInv->status_id,
                        'meta' => $meta,
                    ]);
                }

                $currentMeta['is_merged_invoice'] = !empty($sourceInvoiceIds);
                $currentMeta['merged_from_invoice_ids'] = $sourceInvoiceIds;
                $currentMeta['merged_order_ids'] = $allMergedOrderIds;
                $invoice->update(['meta' => $currentMeta]);
            } else {
                $currentMeta['is_merged_invoice'] = false;
                $currentMeta['merged_from_invoice_ids'] = [];
                unset($currentMeta['merged_order_ids']);
                $invoice->update(['meta' => $currentMeta]);
            }

            if ($invoiceData['payment_mode'] === 'installment') {
                $this->syncInstallmentStatus($invoice);
            } else {
                $invoice->updatePaymentStatus(false);
            }

            if ($invoice->invoice_number) {
                $this->syncOrdersForInvoice($invoice, $preparedItems);
            }
        });

        $invoice->save();

        return redirect()
            ->route('services.invoices.show', $invoice)
            ->with('success', 'فاکتور ویرایش شد.');
    }

    public function createPayment(Invoice $invoice)
    {
        $this->authorize('pay', $invoice);

        if ($invoice->isMerged()) {
            return redirect()->route('services.invoices.show', $invoice)->with('error', 'امکان ثبت پرداخت برای فاکتور ادغام شده وجود ندارد.');
        }

        $invoice->load('items.service', 'customer', 'status');
        $settings = Setting::pluck('value', 'key')->toArray();
        $servicesCurrency = strtolower($invoice->currency ?? $settings['currency'] ?? 'toman');
        $paymentCurrency = strtolower($settings['payment_currency'] ?? 'toman');

        $conversionFactor = 1.0;
        if (in_array($servicesCurrency, ['rial', 'irr', 'ریال']) && in_array($paymentCurrency, ['toman', 'tmn', 'تومان'])) {
            $conversionFactor = 0.1;
        } elseif (in_array($servicesCurrency, ['toman', 'tmn', 'تومان']) && in_array($paymentCurrency, ['rial', 'irr', 'ریال'])) {
            $conversionFactor = 10.0;
        }

        $customerCheques = [];
        if (Module::has('Accounting') && Module::isEnabled('Accounting')) {
            if ($invoice->customer_id) {
                $customerCheques = Cheque::where('client_id', $invoice->customer_id)
                    ->where('type', 'receivable')
                    ->where('status', 'pending')
                    ->get()
                    ->filter(function ($cheque) {
                        $hasRelatedInvoice = !empty($cheque->related_invoice_id);
                        $hasAttachedInvoices = $cheque->attachedInvoices()->exists();
                        $hasAttachedDocuments = $cheque->attachedDocuments()->exists();
                        $hasExpenseDocuments = $cheque->expenseDocuments()->exists();

                        $hasServicePayment = false;
                        if (Module::has('Services') && Module::isEnabled('Services') && $cheque->created_at) {
                            $hasServicePayment = Payment::where('method', 'cheque-' . $cheque->id)
                                ->where('status', '!=', 'canceled')
                                ->where('created_at', '>=', $cheque->created_at->subMinutes(5))
                                ->exists();
                        }

                        return !$hasRelatedInvoice && !$hasAttachedInvoices && !$hasAttachedDocuments && !$hasExpenseDocuments && !$hasServicePayment;
                    })
                    ->values()
                    ->map(function ($cheque) use ($conversionFactor) {
                        $cheque->due_date_jalali = Jalalian::fromCarbon($cheque->due_date)->format('Y/m/d');
                        $cheque->display_amount = $cheque->amount * $conversionFactor;
                        return $cheque;
                    });
            }
        }

        $customerWallet = null;
        if (Module::has('Wallet') && Module::isEnabled('Wallet')) {
            if ($invoice->customer_id) {
                $clientClass = (new Client())->getMorphClass();
                $customerWallet = Wallet::where('holder_type', $clientClass)
                    ->where('holder_id', $invoice->customer_id)
                    ->first();

                if (!$customerWallet && $invoice->customer) {
                    $customerWallet = Wallet::where('holder_type', get_class($invoice->customer))
                        ->where('holder_id', $invoice->customer->id)
                        ->first();
                }
            }
        }

        return view('services::invoices.payment', [
            'invoice' => $invoice,
            'currency' => $paymentCurrency,
            'settings' => $settings,
            'customerCheques' => $customerCheques,
            'customerWallet' => $customerWallet,
            'conversionFactor' => $conversionFactor,
        ]);
    }

    public function storePayment(Request $request, Invoice $invoice)
    {
        $this->authorize('pay', $invoice);

        if ($invoice->isMerged()) {
            return redirect()->route('services.invoices.show', $invoice)->with('error', 'امکان ثبت پرداخت برای فاکتور ادغام شده وجود ندارد.');
        }

        $lock = Cache::lock("services_invoice_payment_{$invoice->id}", 10);
        if (!$lock->get()) {
            return back()->with('error', 'درخواست ثبت پرداختی برای این فاکتور در حال پردازش است. لطفاً چند لحظه صبر کنید.');
        }

        try {
            $invoice->refresh();

        $settings = Setting::pluck('value', 'key')->toArray();
        $servicesCurrency = strtolower($invoice->currency ?? $settings['currency'] ?? 'toman');
        $paymentCurrency = strtolower($settings['payment_currency'] ?? 'toman');

        $conversionFactor = 1.0;
        if (in_array($servicesCurrency, ['rial', 'irr', 'ریال']) && in_array($paymentCurrency, ['toman', 'tmn', 'تومان'])) {
            $conversionFactor = 0.1;
        } elseif (in_array($servicesCurrency, ['toman', 'tmn', 'تومان']) && in_array($paymentCurrency, ['rial', 'irr', 'ریال'])) {
            $conversionFactor = 10.0;
        }

        $paymentCurrencyLabel = in_array($paymentCurrency, ['rial', 'irr', 'ریال']) ? 'ریال' : 'تومان';

        $useWallet = $request->boolean('use_wallet');
        $chequeIds = array_filter(array_map('intval', (array)$request->input('cheque_ids', [])));

        $rawPaymentItems = (array)$request->input('payment_items', []);
        $paymentItems = [];

        foreach ($rawPaymentItems as $item) {
            if (is_array($item) && !empty($item['method'])) {
                $submittedAmt = (float)str_replace(',', '', (string)($item['amount'] ?? 0));
                if ($submittedAmt > 0) {
                    $amtInServicesCurrency = (int)round($submittedAmt / $conversionFactor);
                    if ($amtInServicesCurrency > 0) {
                        $paymentItems[] = [
                            'method' => $item['method'],
                            'amount' => $amtInServicesCurrency,
                            'transaction_id' => $item['transaction_id'] ?? null,
                            'gateway' => $item['gateway'] ?? null,
                        ];
                    }
                }
            }
        }

        $singleMethod = $request->input('payment_method');
        $singleAmount = (float)str_replace(',', '', $request->input('amount', '0'));
        if (empty($paymentItems) && !empty($singleMethod) && $singleMethod !== 'wallet' && !str_starts_with($singleMethod, 'cheque-') && $singleAmount > 0) {
            $amtInServicesCurrency = (int)round($singleAmount / $conversionFactor);
            if ($amtInServicesCurrency > 0) {
                $paymentItems[] = [
                    'method' => $singleMethod,
                    'amount' => $amtInServicesCurrency,
                    'transaction_id' => $request->input('transaction_id'),
                    'gateway' => $request->input('gateway'),
                ];
            }
        }

        if (!empty($singleMethod) && str_starts_with($singleMethod, 'cheque-')) {
            $cId = (int)str_replace('cheque-', '', $singleMethod);
            if ($cId && !in_array($cId, $chequeIds)) {
                $chequeIds[] = $cId;
            }
        }

        $hasCheques = !empty($chequeIds);
        $hasMethodPayments = !empty($paymentItems);

        if (!$useWallet && !$hasCheques && !$hasMethodPayments) {
            return back()->withInput()->with('error', 'لطفاً حداقل یک روش پرداخت (کیف پول، چک، یا پرداخت نقدی/آنلاین) را انتخاب فرمایید.');
        }

        $currentDue = $invoice->total - $invoice->calculatePaidAmount();
        if ($currentDue <= 0) {
            return back()->with('error', 'این فاکتور قبلاً به طور کامل تسویه شده است.');
        }

        // Calculate total amount requested across all methods in this form submission
        $reqWalletAmt = 0;
        if ($useWallet) {
            if ($request->filled('wallet_amount')) {
                $rawWalletAmt = (float)str_replace(',', '', $request->input('wallet_amount'));
                $reqWalletAmt = (int)round($rawWalletAmt / $conversionFactor);
            } else {
                $reqWalletAmt = (int)$currentDue;
            }
        }

        $chequesTotal = 0;
        if (!empty($chequeIds) && Module::has('Accounting') && Module::isEnabled('Accounting')) {
            $chequesTotal = (int)Cheque::whereIn('id', $chequeIds)
                ->where('type', 'receivable')
                ->where('status', 'pending')
                ->sum('amount');
        }

        $directTotal = 0;
        foreach ($paymentItems as $item) {
            $directTotal += (int)($item['amount'] ?? 0);
        }

        $totalSubmittedInRequest = $reqWalletAmt + $chequesTotal + $directTotal;

        if ($totalSubmittedInRequest > ($currentDue + 10)) {
            $submittedDisplay = (int)round($totalSubmittedInRequest * $conversionFactor);
            $dueDisplay = (int)round($currentDue * $conversionFactor);
            return back()->withInput()->with('error', 'مجموع پرداختی‌های انتخاب شده در این فرم (' . number_format($submittedDisplay) . ' ' . $paymentCurrencyLabel . ') بیشتر از مانده بدهی فاکتور (' . number_format($dueDisplay) . ' ' . $paymentCurrencyLabel . ') است.');
        }

        $checkSetting = true;
        if (Module::has('Accounting') && Module::isEnabled('Accounting')) {
            $checkSetting = AccountingSetting::get('general.check_cheque_due_dates', true);
        }

        $lastPayment = null;

        try {
            DB::transaction(function () use ($invoice, $request, $paymentItems, &$lastPayment, $checkSetting, $useWallet, $chequeIds) {
                $paidAt = now();
                if ($request->filled('paid_at')) {
                    try {
                        $paidAt = Jalalian::fromFormat('Y/m/d', $request->paid_at)->toCarbon();
                    } catch (Exception $e) {
                    }
                }

                $dueAmount = $invoice->total - $invoice->calculatePaidAmount();

                // 1. Process Wallet Payment if requested
                if ($useWallet && $dueAmount > 0) {
                    $customerWallet = null;
                    if (Module::has('Wallet') && Module::isEnabled('Wallet')) {
                        if ($invoice->customer_id) {
                            $clientClass = (new Client())->getMorphClass();
                            $customerWallet = Wallet::where('holder_type', $clientClass)
                                ->where('holder_id', $invoice->customer_id)
                                ->first();

                            if (!$customerWallet && $invoice->customer) {
                                $customerWallet = Wallet::where('holder_type', get_class($invoice->customer))
                                    ->where('holder_id', $invoice->customer->id)
                                    ->first();
                            }
                        }
                    }

                    if (!$customerWallet || (float)$customerWallet->balance <= 0) {
                        throw new Exception('کیف پول مشتری یافت نشد یا موجودی کافی ندارد.');
                    }

                    $walletBalance = (float)$customerWallet->balance;
                    $reqWalletAmt = $request->filled('wallet_amount')
                        ? (int)str_replace(',', '', $request->input('wallet_amount'))
                        : (int)$dueAmount;

                    if ($reqWalletAmt <= 0) {
                        $reqWalletAmt = (int)$dueAmount;
                    }

                    $walletAmountToUse = min($reqWalletAmt, $walletBalance, $dueAmount);

                    if ($walletAmountToUse > 0) {
                        $walletHolder = $customerWallet->holder ?? $invoice->customer;
                        if ($walletHolder) {
                            app(WalletService::class)->withdraw(
                                holder: $walletHolder,
                                amount: $walletAmountToUse,
                                type: TransactionType::PAYMENT,
                                payable: $invoice,
                                description: 'پرداخت فاکتور خدمات #' . $invoice->invoice_number,
                                meta: ['invoice_id' => $invoice->id]
                            );

                            $walletPayment = $invoice->payments()->create([
                                'user_id' => $request->user()->id,
                                'amount' => $walletAmountToUse,
                                'method' => 'wallet',
                                'gateway' => null,
                                'paid_at' => $paidAt,
                                'transaction_id' => 'WALLET-' . time(),
                                'notes' => 'پرداخت از کیف پول مشتری برای فاکتور #' . $invoice->invoice_number,
                                'status' => 'paid',
                            ]);

                            $lastPayment = $walletPayment;

                            if (Module::has('Accounting') && Module::isEnabled('Accounting')) {
                                $engine = app(AccountingEngine::class);
                                $engine->recordServicePayment($walletPayment);
                            }
                        }
                    }
                }

                $remainingDue = $invoice->total - $invoice->calculatePaidAmount();

                if (!empty($chequeIds) && $remainingDue > 0) {
                    if (Module::has('Accounting') && Module::isEnabled('Accounting')) {
                        $cheques = Cheque::whereIn('id', $chequeIds)
                            ->where('type', 'receivable')
                            ->where('status', 'pending')
                            ->get();

                        foreach ($cheques as $cheque) {
                            if ($remainingDue <= 0) break;

                            $chequeStatus = $checkSetting ? 'pending' : 'paid';
                            $chequeAmountToPay = min($cheque->amount, $remainingDue);
                            $chequePaidAt = $cheque->due_date ? \Carbon\Carbon::parse($cheque->due_date) : $paidAt;

                            $chequePayment = $invoice->payments()->create([
                                'user_id' => $request->user()->id,
                                'amount' => $chequeAmountToPay,
                                'method' => 'cheque-' . $cheque->id,
                                'gateway' => null,
                                'paid_at' => $chequePaidAt,
                                'transaction_id' => $cheque->cheque_number,
                                'notes' => 'پرداخت با چک صیادی #' . $cheque->cheque_number . ' برای فاکتور #' . $invoice->invoice_number,
                                'status' => $chequeStatus,
                            ]);

                            $lastPayment = $chequePayment;

                            app(ChequeService::class)->attachToInvoice($cheque, $invoice->id);

                            $remainingDue -= $chequeAmountToPay;
                        }
                    }
                }

                // 3. Process Direct/Manual Payment Items

                foreach ($paymentItems as $item) {
                    if ($remainingDue <= 0) break;

                    $method = $item['method'] ?? null;
                    $itemAmt = (int)($item['amount'] ?? 0);

                    if (empty($method) || $itemAmt <= 0 || $method === 'wallet' || str_starts_with($method, 'cheque-')) {
                        continue;
                    }

                    $amountToPay = min($itemAmt, $remainingDue);

                    $payment = $invoice->payments()->create([
                        'user_id' => $request->user()->id,
                        'amount' => $amountToPay,
                        'method' => $method,
                        'gateway' => $item['gateway'] ?? null,
                        'paid_at' => $paidAt,
                        'transaction_id' => $item['transaction_id'] ?? null,
                        'notes' => 'پرداخت برای فاکتور #' . $invoice->invoice_number,
                        'status' => 'paid',
                    ]);

                    $lastPayment = $payment;

                    if (Module::has('Accounting') && Module::isEnabled('Accounting')) {
                        $engine = app(AccountingEngine::class);
                        $engine->recordServicePayment($payment);
                    }

                    $remainingDue -= $amountToPay;
                }

                // 4. Update Invoice Payment Status
                $invoice->paid_amount = $invoice->calculatePaidAmount();

                $StatusModel = Status::class;
                if ($invoice->isPaid()) {
                    $status = $StatusModel::where('name', 'پرداخت شده')->where('type', 'payment')->first();
                } elseif ($invoice->isOverdue()) {
                    $status = $StatusModel::where('name', 'معوقه')->where('type', 'payment')->first();
                } else {
                    $status = $StatusModel::where('name', 'در انتظار پرداخت')->where('type', 'payment')->first();
                }

                if ($status) {
                    $invoice->status_id = $status->id;
                }

                if ($invoice->isPaid() && Module::has('Accounting') && Module::isEnabled('Accounting')) {
                    try {
                        app(AccountingEngine::class)->recordFromServiceInvoice($invoice);
                    } catch (Throwable $e) {
                        Log::error('[AccountingEngine] Error recording service invoice on payment: ' . $e->getMessage());
                    }
                }

                $invoice->save();
                $this->syncOrdersForInvoice($invoice);
            });
        } catch (Exception $e) {
            return back()->withInput()->with('error', 'خطا در ثبت پرداخت: ' . $e->getMessage());
        }

        if (class_exists(WorkflowEngine::class) && $lastPayment) {
            try {
                $eventKey = $invoice->isPaid() ? 'invoice_paid' : 'invoice_unpaid';
                app(WorkflowEngine::class)->start($eventKey, 'INVOICE', $invoice->id, [
                    'amount' => $lastPayment->amount,
                    'is_paid' => $invoice->isPaid(),
                    'is_overdue' => $invoice->isOverdue(),
                    'remaining' => $invoice->remainingAmount(),
                ]);

                app(WorkflowEngine::class)->start('payment_created', 'PAYMENT', $lastPayment->id, [
                    'status' => $lastPayment->status,
                    'amount' => $lastPayment->amount,
                    'method' => $lastPayment->method,
                    'gateway' => $lastPayment->gateway,
                    'invoice_id' => $invoice->id,
                    'transaction_id' => $lastPayment->transaction_id,
                ]);
            } catch (Throwable $e) {
                Log::error('[Workflows] Error starting workflow: ' . $e->getMessage());
            }
        }

        return redirect()
            ->route('services.invoices.show', $invoice)
            ->with('success', 'پرداخت با موفقیت ثبت شد.');
        } finally {
            optional($lock)->release();
        }
    }

    public function approvePayment(Request $request, Invoice $invoice, Payment $payment)
    {
        $this->authorize('pay', $invoice);

        if ($payment->invoice_id !== $invoice->id) {
            return back()->with('error', 'این پرداخت متعلق به این فاکتور نیست.');
        }

        if ($payment->status === 'paid') {
            return back()->with('info', 'این پرداخت قبلاً تایید شده است.');
        }

        $lock = Cache::lock("services_invoice_approve_payment_{$payment->id}", 10);
        if (!$lock->get()) {
            return back()->with('error', 'عملیات تایید پرداخت در حال پردازش است. لطفاً چند لحظه صبر کنید.');
        }

        try {
            DB::transaction(function () use ($invoice, $payment, $request) {
                $payment->update([
                    'status' => 'paid',
                    'user_id' => $request->user()?->id ?? $payment->user_id,
                    'paid_at' => $payment->paid_at ?: now(),
                ]);

                $invoice->paid_amount = $invoice->calculatePaidAmount();

                $StatusModel = Status::class;
                if ($invoice->isPaid()) {
                    $status = $StatusModel::where('name', 'پرداخت شده')->where('type', 'payment')->first()
                        ?? $StatusModel::where('name', 'LIKE', '%پرداخت شده%')->first();
                    if (!$invoice->paid_at) {
                        $invoice->paid_at = now();
                    }
                } elseif ($invoice->isOverdue()) {
                    $status = $StatusModel::where('name', 'معوقه')->where('type', 'payment')->first();
                } else {
                    $status = $StatusModel::where('name', 'در انتظار پرداخت')->where('type', 'payment')->first();
                }

                if ($status) {
                    $invoice->status_id = $status->id;
                }

                if ($invoice->isPaid() && Module::has('Accounting') && Module::isEnabled('Accounting')) {
                    try {
                        app(AccountingEngine::class)->recordFromServiceInvoice($invoice);
                    } catch (Throwable $e) {
                        Log::error('[AccountingEngine] Error recording service invoice on payment approval: ' . $e->getMessage());
                    }
                }

                if (Module::has('Accounting') && Module::isEnabled('Accounting')) {
                    try {
                        $engine = app(AccountingEngine::class);
                        $engine->recordServicePayment($payment);
                    } catch (Throwable $e) {
                        Log::error('[AccountingEngine] Error recording service payment on approval: ' . $e->getMessage());
                    }
                }

                $invoice->save();
                $this->syncOrdersForInvoice($invoice);
            });
        } catch (Exception $e) {
            return back()->with('error', 'خطا در تایید پرداخت: ' . $e->getMessage());
        } finally {
            optional($lock)->release();
        }

        if (class_exists(WorkflowEngine::class)) {
            try {
                $eventKey = $invoice->isPaid() ? 'invoice_paid' : 'payment_received';
                app(WorkflowEngine::class)->start($eventKey, 'INVOICE', $invoice->id, [
                    'amount' => $payment->amount,
                    'is_paid' => $invoice->isPaid(),
                    'is_overdue' => $invoice->isOverdue(),
                    'remaining' => $invoice->remainingAmount(),
                ]);

                app(WorkflowEngine::class)->start('payment_status_changed', 'PAYMENT', $payment->id, [
                    'status' => 'paid',
                    'previous_status' => 'pending',
                    'amount' => $payment->amount,
                    'method' => $payment->method,
                    'gateway' => $payment->gateway,
                    'invoice_id' => $invoice->id,
                    'transaction_id' => $payment->transaction_id,
                ]);
            } catch (Throwable $e) {
                Log::error('[Workflows] Error starting workflow on approvePayment: ' . $e->getMessage());
            }
        }

        return redirect()
            ->route('services.invoices.show', $invoice)
            ->with('success', 'پرداخت و فیش واریزی با موفقیت تایید شد و وضعیت فاکتور به‌روزرسانی گردید.');
    }

    public function rejectPayment(Request $request, Invoice $invoice, Payment $payment)
    {
        $this->authorize('cancelPayment', $invoice);

        if ($payment->invoice_id !== $invoice->id) {
            return back()->with('error', 'این پرداخت متعلق به این فاکتور نیست.');
        }

        if ($payment->status === 'canceled') {
            return back()->with('error', 'این پرداخت قبلاً رد / لغو شده است.');
        }

        try {
            DB::transaction(function () use ($invoice, $payment) {
                $wasPaid = ($payment->status === 'paid');
                $payment->refundWalletPayment('رد پرداخت / فیش واریزی');
                $payment->update(['status' => 'canceled']);

                $invoice->paid_amount = $invoice->calculatePaidAmount();

                $StatusModel = Status::class;
                if ($invoice->isPaid()) {
                    $status = $StatusModel::where('name', 'پرداخت شده')->where('type', 'payment')->first();
                } elseif ($invoice->isOverdue()) {
                    $status = $StatusModel::where('name', 'معوقه')->where('type', 'payment')->first();
                } else {
                    $status = $StatusModel::where('name', 'در انتظار پرداخت')->where('type', 'payment')->first();
                }

                if ($status) {
                    $invoice->status_id = $status->id;
                }
                $invoice->save();
                $this->syncOrdersForInvoice($invoice);

                if ($wasPaid && Module::has('Accounting') && Module::isEnabled('Accounting')) {
                    $engine = app(AccountingEngine::class);
                    $engine->cancelServicePayment($payment);
                }
            });
        } catch (Exception $e) {
            return back()->with('error', 'خطا در رد پرداخت: ' . $e->getMessage());
        }

        if (class_exists(WorkflowEngine::class)) {
            try {
                app(WorkflowEngine::class)->start('payment_status_changed', 'PAYMENT', $payment->id, [
                    'status' => 'canceled',
                    'previous_status' => 'pending',
                    'amount' => $payment->amount,
                    'method' => $payment->method,
                    'gateway' => $payment->gateway,
                    'invoice_id' => $invoice->id,
                    'transaction_id' => $payment->transaction_id,
                ]);
            } catch (Throwable $e) {
                Log::error('[Workflows] Error starting workflow on rejectPayment: ' . $e->getMessage());
            }
        }

        return redirect()
            ->route('services.invoices.show', $invoice)
            ->with('success', 'فیش / پرداخت با موفقیت رد شد.');
    }

    public function cancelPayment(Request $request, Invoice $invoice, Payment $payment)
    {
        $this->authorize('cancelPayment', $invoice);

        if ($payment->invoice_id !== $invoice->id) {
            return back()->with('error', 'این پرداخت متعلق به این فاکتور نیست.');
        }

        if ($payment->status === 'canceled') {
            return back()->with('error', 'این پرداخت قبلاً لغو شده است.');
        }

        $prevPaymentStatus = $payment->status;

        try {
            DB::transaction(function () use ($invoice, $payment) {
                $payment->refundWalletPayment('لغو پرداخت');
                $payment->update(['status' => 'canceled']);

                $invoice->paid_amount = $invoice->calculatePaidAmount();

                $StatusModel = Status::class;
                if ($invoice->isPaid()) {
                    $status = $StatusModel::where('name', 'پرداخت شده')->where('type', 'payment')->first();
                } elseif ($invoice->isOverdue()) {
                    $status = $StatusModel::where('name', 'معوقه')->where('type', 'payment')->first();
                } else {
                    $status = $StatusModel::where('name', 'در انتظار پرداخت')->where('type', 'payment')->first();
                }

                if ($status) {
                    $invoice->status_id = $status->id;
                }
                $invoice->save();
                $this->syncOrdersForInvoice($invoice);

                if (Module::has('Accounting') && Module::isEnabled('Accounting')) {
                    $engine = app(AccountingEngine::class);
                    $engine->cancelServicePayment($payment);
                }
            });
        } catch (Exception $e) {
            return back()->with('error', 'خطا در لغو پرداخت: ' . $e->getMessage());
        }

        if (class_exists(WorkflowEngine::class)) {
            try {
                $eventKey = $invoice->isPaid() ? 'invoice_paid' : 'invoice_unpaid';
                app(WorkflowEngine::class)->start($eventKey, 'INVOICE', $invoice->id, [
                    'amount' => $payment->amount,
                    'is_paid' => $invoice->isPaid(),
                    'is_overdue' => $invoice->isOverdue(),
                    'remaining' => $invoice->remainingAmount(),
                ]);

                app(WorkflowEngine::class)->start('payment_status_changed', 'PAYMENT', $payment->id, [
                    'status' => 'canceled',
                    'previous_status' => $prevPaymentStatus,
                    'amount' => $payment->amount,
                    'method' => $payment->method,
                    'gateway' => $payment->gateway,
                    'invoice_id' => $invoice->id,
                    'transaction_id' => $payment->transaction_id,
                ]);

                app(WorkflowEngine::class)->start('payment_cancelled', 'PAYMENT', $payment->id, [
                    'status' => 'canceled',
                    'amount' => $payment->amount,
                    'method' => $payment->method,
                    'invoice_id' => $invoice->id,
                ]);
            } catch (Throwable $e) {
                Log::error('[Workflows] Error starting workflow: ' . $e->getMessage());
            }
        }

        return back()->with('success', 'پرداخت با موفقیت لغو شد.');
    }

    private function syncInstallmentStatus(Invoice $invoice)
    {
        $schedule = $invoice->installment_schedule;
        $allPaid = true;
        $paidAmount = 0;

        $paidStatus = Status::where('type', 'payment')->where('name', 'paid')->first();

        if (is_array($schedule)) {
            foreach ($schedule as $inst) {
                if (isset($inst['status_id']) && $paidStatus && $inst['status_id'] == $paidStatus->id) {
                    $paidAmount += $inst['amount'] ?? 0;
                } else {
                    $allPaid = false;
                }
            }
        }

        $invoice->paid_amount = $paidAmount;
        $invoice->updatePaymentStatus(false);
    }

    public function updateStatus(Request $request, Invoice $invoice)
    {
        $this->authorize('update', $invoice);

        $request->validate(['status_id' => 'required|exists:services_statuses,id']);

        $status = Status::find($request->status_id);

        if (!$status) {
            return back()->with('error', 'وضعیت نامعتبر است.');
        }

        if (!empty($status->allowed_roles) && !$request->user()->hasAnyRole($status->allowed_roles)) {
            return back()->with('error', 'شما اجازه تغییر به این وضعیت را ندارید.');
        }

        $invoice->status_id = $status->id;
        $convertedNow = false;

        if ($status->convertsToInvoice() && !$invoice->invoice_number) {
            $settings = Setting::pluck('value', 'key')->toArray();
            $invoiceAuto = !empty($settings['services_invoice_auto_numbering']) || !empty($settings['services_invoice_auto']);
            $invoiceNumber = $invoiceAuto ? Invoice::generateNumber() : null;

            if (!$invoiceNumber) {
                return back()->with('error', 'شماره‌گذاری خودکار فاکتور فعال نیست. لطفاً از طریق صفحه فاکتور اقدام به تبدیل نمایید.');
            }

            $invoice->invoice_number = $invoiceNumber;
            $invoice->converted_at = now();
            $invoice->status_id = $this->resolveInitialStatusId(false, (float)$invoice->total, $invoice->isPaid()) ?? $status->id;
            $convertedNow = true;
            $this->syncOrdersForInvoice($invoice);
        }

        $invoice->save();
        $this->syncOrdersForInvoice($invoice);

        if ($invoice->invoice_number && Module::has('Accounting') && Module::isEnabled('Accounting')) {
            try {
                if (mb_strpos($status->name, 'لغو') !== false || mb_strpos($status->name, 'باطل') !== false) {
                    $engine = app(AccountingEngine::class);
                    foreach ($invoice->payments as $payment) {
                        if ($payment->status !== 'canceled') {
                            $payment->refundWalletPayment('تغییر وضعیت فاکتور به ' . $status->name);
                            $payment->update(['status' => 'canceled']);
                            $engine->cancelServicePayment($payment);
                        }
                    }
                    $engine->cancelServiceInvoice($invoice);
                } else {
                    app(AccountingEngine::class)->recordFromServiceInvoice($invoice);
                }
            } catch (Throwable $e) {
                Log::error('[AccountingEngine] Error recording service invoice on updateStatus: ' . $e->getMessage());
            }
        }

        if (class_exists(WorkflowEngine::class)) {
            try {
                app(WorkflowEngine::class)->start('invoice_status_changed', 'INVOICE', $invoice->id, [
                    'new_status_id' => $status->id,
                    'new_status_name' => $status->name,
                ]);
            } catch (Throwable $e) {
                Log::error('[Workflows] Error starting invoice_status_changed workflow: ' . $e->getMessage());
            }
        }

        if ($convertedNow) {
            $this->triggerInvoiceCreatedWorkflows($invoice, ['converted_from_proforma' => true]);
        }

        return back()->with('success', 'وضعیت فاکتور به‌روز شد.');
    }

    public function cancel(Invoice $invoice)
    {
        $this->authorize('cancel', $invoice);

        $cancelledStatus = $this->resolveCanceledStatus();
        if (!$cancelledStatus) {
            return back()->with('error', 'وضعیت "لغو شده" در بخش پرداخت تعریف نشده است. لطفاً ابتدا آن را بسازید.');
        }

        if (!empty($cancelledStatus->allowed_roles) && !auth()->user()->hasAnyRole($cancelledStatus->allowed_roles)) {
            return back()->with('error', 'شما اجازه لغو این فاکتور را ندارید.');
        }

        $this->performCancelInvoice($invoice, $cancelledStatus);

        return back()->with('success', 'فاکتور با موفقیت لغو شد و تمام پرداخت‌های آن نیز لغو گردید.');
    }

    public function bulkCancel(Request $request)
    {
        $this->authorize('viewAny', Invoice::class);

        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:100',
            'ids.*' => 'required|integer|distinct|exists:service_invoices,id',
        ], [
            'ids.required' => 'لطفاً حداقل یک فاکتور را انتخاب کنید.',
            'ids.min' => 'لطفاً حداقل یک فاکتور را انتخاب کنید.',
            'ids.max' => 'در هر بار حداکثر ۱۰۰ فاکتور قابل لغو است.',
        ]);

        $cancelledStatus = $this->resolveCanceledStatus();
        if (!$cancelledStatus) {
            return response()->json([
                'message' => 'وضعیت "لغو شده" در بخش پرداخت تعریف نشده است. لطفاً ابتدا آن را بسازید.',
            ], 422);
        }

        if (!empty($cancelledStatus->allowed_roles) && !$request->user()->hasAnyRole($cancelledStatus->allowed_roles)) {
            return response()->json([
                'message' => 'شما اجازه تغییر به وضعیت لغو شده را ندارید.',
            ], 403);
        }

        $ids = array_values(array_map('intval', $validated['ids']));
        $invoices = Invoice::with(['payments', 'status'])->whereIn('id', $ids)->get();

        foreach ($invoices as $invoice) {
            $this->authorize('cancel', $invoice);
        }

        $canceledCount = 0;
        $skippedAlreadyCanceled = 0;
        $skippedMerged = 0;

        foreach ($invoices as $invoice) {
            if ($invoice->isCanceled()) {
                $skippedAlreadyCanceled++;
                continue;
            }
            if ($invoice->isMerged()) {
                $skippedMerged++;
                continue;
            }

            $this->performCancelInvoice($invoice, $cancelledStatus);
            $canceledCount++;
        }

        $parts = [];
        if ($canceledCount > 0) {
            $parts[] = "{$canceledCount} فاکتور با موفقیت به وضعیت لغو شده تغییر یافت.";
        }
        if ($skippedAlreadyCanceled > 0) {
            $parts[] = "{$skippedAlreadyCanceled} فاکتور قبلاً لغو شده بود.";
        }
        if ($skippedMerged > 0) {
            $parts[] = "{$skippedMerged} فاکتور ادغام‌شده قابل لغو مستقیم نیست.";
        }

        return response()->json([
            'message' => implode(' ', $parts) ?: 'فاکتور قابل لغوی انتخاب نشده بود.',
            'canceled_count' => $canceledCount,
            'skipped_canceled_count' => $skippedAlreadyCanceled,
            'skipped_merged_count' => $skippedMerged,
        ]);
    }

    private function resolveCanceledStatus(): ?Status
    {
        return Status::where('type', 'payment')
            ->where('name', 'لغو شده')
            ->first()
            ?? Status::where('type', 'payment')
                ->where('name', 'LIKE', '%لغو%')
                ->first();
    }

    private function performCancelInvoice(Invoice $invoice, Status $cancelledStatus): void
    {
        DB::transaction(function () use ($invoice, $cancelledStatus) {
            $invoice->status_id = $cancelledStatus->id;

            // Refund any wallet payments before updating status to canceled
            foreach ($invoice->payments as $payment) {
                if ($payment->status !== 'canceled') {
                    $payment->refundWalletPayment('لغو فاکتور');
                }
            }

            if (Module::has('Accounting') && Module::isEnabled('Accounting')) {
                try {
                    $engine = app(AccountingEngine::class);
                    foreach ($invoice->payments as $payment) {
                        if ($payment->status !== 'canceled') {
                            $engine->cancelServicePayment($payment);
                        }
                    }
                    $engine->cancelServiceInvoice($invoice);
                } catch (Throwable $e) {
                    Log::error('[AccountingEngine] Error cancelling service invoice in Accounting: ' . $e->getMessage());
                }
            }

            $invoice->payments()->update(['status' => 'canceled']);
            $invoice->paid_amount = 0;
            $invoice->save();
            $this->syncOrdersForInvoice($invoice);

            $invMeta = is_array($invoice->meta) ? $invoice->meta : (json_decode($invoice->meta, true) ?? []);
            if (!empty($invMeta['merged_from_invoice_ids']) && is_array($invMeta['merged_from_invoice_ids'])) {
                $mergedFromIds = array_values(array_filter(array_unique(array_map('intval', $invMeta['merged_from_invoice_ids']))));
                $pendingPaymentStatus = $this->resolvePendingPaymentStatus();
                $paidStatus = Status::where('name', 'پرداخت شده')->first()
                    ?? Status::where('name', 'LIKE', '%پرداخت شده%')->first();

                $mergedInvoices = Invoice::whereIn('id', $mergedFromIds)->get();
                foreach ($mergedInvoices as $mInv) {
                    $mMeta = is_array($mInv->meta) ? $mInv->meta : (json_decode($mInv->meta, true) ?? []);
                    if (isset($mMeta['was_merged_into']) && (int)$mMeta['was_merged_into'] === (int)$invoice->id) {
                        unset($mMeta['was_merged_into']);
                    }
                    if (!empty($mMeta['merged_order_ids']) && is_array($mMeta['merged_order_ids'])) {
                        Order::whereIn('id', $mMeta['merged_order_ids'])->update(['invoice_id' => $mInv->id]);
                    }

                    $targetStatusId = $this->resolveRestoredInvoiceStatusId($mInv, $mMeta, $pendingPaymentStatus, $paidStatus);
                    unset($mMeta['previous_status_id'], $mMeta['moved_payment_ids'], $mMeta['moved_market_order_ids']);

                    $mInv->update([
                        'status_id' => $targetStatusId,
                        'meta' => $mMeta,
                    ]);
                    $mInv->updatePaymentStatus(true);
                }
            }
        });

        if (class_exists(WorkflowEngine::class)) {
            try {
                $invoice->refresh();
                app(WorkflowEngine::class)->start('invoice_cancelled', 'INVOICE', $invoice->id, [
                    'cancelled_status_id' => $cancelledStatus->id,
                    'cancelled_status_name' => $cancelledStatus->name,
                ]);
            } catch (Throwable $e) {
                Log::error('[Workflows] Error starting invoice_cancelled workflow: ' . $e->getMessage());
            }
        }
    }

    public function unmerge(Request $request, Invoice $invoice)
    {
        $this->authorize('cancel', $invoice);

        try {
            $restored = app(\Modules\Services\App\Services\InvoiceMergeService::class)
                ->unmergeInvoice($invoice, $request->user()?->id);

            $numbers = collect($restored)
                ->map(fn($inv) => $inv->invoice_number ?: (string)$inv->id)
                ->implode('، ');

            return redirect()
                ->route('services.invoices.show', $invoice)
                ->with('success', "ادغام این فاکتور با موفقیت لغو شد و فاکتورهای مبدا ({$numbers}) به حالت قبل بازگردانده شدند.");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function destroy(Invoice $invoice)
    {
        $this->authorize('delete', $invoice);

        if ($invoice->invoice_number) {
            return redirect()
                ->back()
                ->with('error', 'فاکتور نهایی قابل حذف نیست. در صورت نیاز، وضعیت آن را به "لغو شده" تغییر دهید.');
        }

        $this->removeMarketOrderIfExists($invoice);
        $invoice->delete();

        return redirect()
            ->route('services.invoices.index')
            ->with('success', 'پیش فاکتور با موفقیت حذف شد.');
    }

    public function printView(Request $request, Invoice $invoice)
    {
        if (!$request->hasValidSignature()) {
            abort(401, 'لینک نامعتبر یا منقضی شده است.');
        }

        $invoice->load('items.service.customFields', 'customer', 'status', 'payments');

        $settings = Setting::pluck('value', 'key')->toArray();
        $currency = $settings['currency'] ?? 'toman';
        $sellerInfo = $this->sellerInfo();
        [$siteName, $appLogo] = $this->siteBrand($settings, $sellerInfo);
        $paymentStatuses = Status::where('type', 'payment')->orderBy('sort_order')->get();
        $printMode = $settings['services_print_mode'] ?? 'standard';
        $viewName = $printMode === 'official' ? 'services::invoices.print_official' : 'services::invoices.print';
        $taxMode = $settings['services_tax_mode'] ?? 'invoice';

        return view($viewName, compact('invoice', 'currency', 'sellerInfo', 'paymentStatuses', 'siteName', 'appLogo', 'taxMode', 'settings'));
    }

    public function downloadPdf(Invoice $invoice)
    {
        $this->authorize('view', $invoice);

        set_time_limit(300);
        @ini_set('memory_limit', '512M');
        $invoice->load('items.service.customFields', 'customer', 'status', 'payments');

        $settings = Setting::pluck('value', 'key')->toArray();
        $currency = $settings['currency'] ?? 'toman';
        $sellerInfo = $this->sellerInfo();
        [$siteName, $appLogo] = $this->siteBrand($settings, $sellerInfo);
        $paymentStatuses = Status::where('type', 'payment')->orderBy('sort_order')->get();
        $printMode = $settings['services_print_mode'] ?? 'standard';
        $viewName = $printMode === 'official' ? 'services::invoices.print_official' : 'services::invoices.print';
        $taxMode = $settings['services_tax_mode'] ?? 'invoice';

        $html = view($viewName, compact('invoice', 'currency', 'sellerInfo', 'paymentStatuses', 'siteName', 'appLogo', 'taxMode', 'settings'))->render();
        $pdf = $this->renderPdfFromHtml($html);

        $filename = $this->buildInvoicePdfFilename($invoice);
        $fallbackNumber = $this->sanitizePdfFilename($invoice->invoice_number ?: $invoice->proforma_invoice_number ?: (string)$invoice->id);
        $asciiFallback = 'invoice-' . (preg_replace('/[^A-Za-z0-9_-]+/', '-', $fallbackNumber) ?: (string)$invoice->id) . '.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $this->buildContentDispositionHeader('inline', $filename, $asciiFallback),
        ]);
    }

    public function bulkDownloadPdf(Request $request)
    {
        $this->authorize('viewAny', Invoice::class);

        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:50',
            'ids.*' => 'required|integer|distinct|exists:service_invoices,id',
            'mode' => 'nullable|in:merged,zip',
        ], [
            'ids.required' => 'لطفاً حداقل یک فاکتور را انتخاب کنید.',
            'ids.min' => 'لطفاً حداقل یک فاکتور را انتخاب کنید.',
            'ids.max' => 'در هر بار حداکثر ۵۰ فاکتور قابل دانلود است.',
        ]);

        $ids = array_values(array_map('intval', $validated['ids']));
        $mode = $validated['mode'] ?? 'merged';

        $invoicesById = Invoice::with('items.service.customFields', 'customer', 'status', 'payments')
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $invoices = collect($ids)
            ->map(fn($id) => $invoicesById->get($id))
            ->filter()
            ->values();

        if ($invoices->isEmpty()) {
            return response()->json(['message' => 'هیچ فاکتور معتبری یافت نشد.'], 404);
        }

        foreach ($invoices as $invoice) {
            $this->authorize('view', $invoice);
        }

        set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $settings = Setting::pluck('value', 'key')->toArray();
        $currency = $settings['currency'] ?? 'toman';
        $sellerInfo = $this->sellerInfo();
        [$siteName, $appLogo] = $this->siteBrand($settings, $sellerInfo);
        $paymentStatuses = Status::where('type', 'payment')->orderBy('sort_order')->get();
        $printMode = $settings['services_print_mode'] ?? 'standard';
        $viewName = $printMode === 'official' ? 'services::invoices.print_official' : 'services::invoices.print';
        $taxMode = $settings['services_tax_mode'] ?? 'invoice';
        $dateSuffix = now()->format('Y-m-d');

        if ($mode === 'zip') {
            $zipPath = tempnam(sys_get_temp_dir(), 'invoices_zip_');
            if ($zipPath === false) {
                return response()->json(['message' => 'خطا در ایجاد فایل موقت فشرده.'], 500);
            }

            $zip = new \ZipArchive();
            if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                @unlink($zipPath);
                return response()->json(['message' => 'خطا در آماده‌سازی فایل ZIP.'], 500);
            }

            $usedNames = [];
            try {
                foreach ($invoices as $invoice) {
                    $html = view($viewName, compact('invoice', 'currency', 'sellerInfo', 'paymentStatuses', 'siteName', 'appLogo', 'taxMode', 'settings'))->render();
                    $pdfBytes = $this->renderPdfFromHtml($html);

                    $baseName = $this->buildInvoicePdfBaseName($invoice);
                    $entryName = $baseName . '.pdf';
                    if (isset($usedNames[$entryName])) {
                        $entryName = $baseName . ' (' . $invoice->id . ').pdf';
                    }
                    $usedNames[$entryName] = true;

                    $zip->addFromString($entryName, $pdfBytes);
                }
            } catch (Throwable $e) {
                $zip->close();
                @unlink($zipPath);
                Log::error('[InvoiceController@bulkDownloadPdf] ZIP generation failed: ' . $e->getMessage());
                return response()->json(['message' => 'خطا در تولید فایل‌های PDF.'], 500);
            }

            $zip->close();

            $zipUtf8Name = $this->buildBulkPdfFilename($invoices, $dateSuffix, 'zip');
            $zipAsciiFallback = "invoices-{$dateSuffix}.zip";

            return response()->download($zipPath, $zipAsciiFallback, [
                'Content-Type' => 'application/zip',
                'Content-Disposition' => $this->buildContentDispositionHeader('attachment', $zipUtf8Name, $zipAsciiFallback),
            ])->deleteFileAfterSend(true);
        }

        // Merged PDF mode: combine all rendered invoice bodies with page breaks in a single Browsershot pass
        $headHtml = '';
        $bodyParts = [];

        foreach ($invoices as $invoice) {
            $rendered = view($viewName, compact('invoice', 'currency', 'sellerInfo', 'paymentStatuses', 'siteName', 'appLogo', 'taxMode', 'settings'))->render();

            if ($headHtml === '' && preg_match('/<head\b[^>]*>(.*?)<\/head>/si', $rendered, $headMatch)) {
                $headHtml = $headMatch[1];
            }

            if (preg_match('/<body\b[^>]*>(.*?)<\/body>/si', $rendered, $bodyMatch)) {
                $bodyParts[] = '<div class="bulk-invoice-page">' . $bodyMatch[1] . '</div>';
            } else {
                $bodyParts[] = '<div class="bulk-invoice-page">' . $rendered . '</div>';
            }
        }

        $extraStyle = <<<'CSS'
<style>
    .print-fab,
    .no-print {
        display: none !important;
    }
    .bulk-invoice-page {
        page-break-after: always;
        break-after: page;
    }
    .bulk-invoice-page:last-child {
        page-break-after: auto;
        break-after: auto;
    }
    @media print {
        body {
            background: #fff !important;
        }
        .bulk-invoice-page .print-container,
        .bulk-invoice-page .a4-container {
            box-shadow: none !important;
            margin: 0 auto !important;
        }
    }
</style>
CSS;

        $mergedHtml = '<!DOCTYPE html><html lang="fa" dir="rtl"><head>'
            . $headHtml
            . $extraStyle
            . '</head><body>'
            . implode("\n", $bodyParts)
            . '</body></html>';

        $pdf = $this->renderPdfFromHtml($mergedHtml);

        $mergedUtf8Name = $this->buildBulkPdfFilename($invoices, $dateSuffix, 'pdf');
        $mergedAsciiFallback = 'invoices-' . $dateSuffix . '.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $this->buildContentDispositionHeader('attachment', $mergedUtf8Name, $mergedAsciiFallback),
        ]);
    }

    private function renderPdfFromHtml(string $html): string
    {
        $browsershot = Browsershot::html($html);

        if (PHP_OS_FAMILY === 'Windows') {
            $browsershot->setNodeBinary('C:\\Program Files\\nodejs\\node.exe')
                ->setNpmBinary('C:\\Program Files\\nodejs\\npm.cmd')
                ->setChromePath('C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe');
        } else {
            $browsershot->noSandbox()
                ->setNodeModulePath(base_path('node_modules'))
                ->setChromePath('/usr/bin/google-chrome');
        }

        return $browsershot
            ->format('A4')
            ->margins(15, 10, 15, 10)
            ->showBackground()
            ->waitUntilNetworkIdle()
            ->pdf();
    }

    private function buildInvoicePdfBaseName(Invoice $invoice): string
    {
        $customerName = trim((string)($invoice->customer?->full_name ?: $invoice->client_name ?: ''));
        $number = trim((string)($invoice->invoice_number ?: $invoice->proforma_invoice_number ?: $invoice->id));

        $cleanCustomer = $this->sanitizePdfDisplayName($customerName);
        $cleanNumber = $this->sanitizePdfDisplayName($number);

        if ($cleanCustomer !== '' && $cleanNumber !== '') {
            return "{$cleanCustomer} - {$cleanNumber}";
        }

        if ($cleanNumber !== '') {
            return "invoice - {$cleanNumber}";
        }

        return $cleanCustomer !== '' ? $cleanCustomer : 'document';
    }

    private function buildInvoicePdfFilename(Invoice $invoice): string
    {
        return $this->buildInvoicePdfBaseName($invoice) . '.pdf';
    }

    private function buildBulkPdfFilename($invoices, string $dateSuffix, string $extension): string
    {
        if ($invoices->count() === 1) {
            return $this->buildInvoicePdfBaseName($invoices->first()) . '.' . $extension;
        }

        $uniqueCustomers = $invoices
            ->map(fn($inv) => $this->sanitizePdfDisplayName((string)($inv->customer?->full_name ?: $inv->client_name ?: '')))
            ->filter()
            ->unique()
            ->values();

        if ($uniqueCustomers->count() === 1) {
            $customerName = $uniqueCustomers->first();
            $numbers = $invoices
                ->map(fn($inv) => $this->sanitizePdfDisplayName((string)($inv->invoice_number ?: $inv->proforma_invoice_number ?: $inv->id)))
                ->filter()
                ->values();

            if ($numbers->count() <= 3) {
                return "{$customerName} - " . $numbers->implode(' - ') . '.' . $extension;
            }

            return "{$customerName} - {$invoices->count()} فاکتور - {$dateSuffix}.{$extension}";
        }

        return "invoices-{$dateSuffix}.{$extension}";
    }

    private function buildContentDispositionHeader(string $disposition, string $utf8Filename, string $asciiFallback): string
    {
        $safeAscii = preg_replace('/[^\x20-\x7E]|["\\\\;]+/', '-', $asciiFallback) ?: 'document.pdf';
        $encodedUtf8 = rawurlencode($utf8Filename);

        return "{$disposition}; filename=\"{$safeAscii}\"; filename*=UTF-8''{$encodedUtf8}";
    }

    private function sanitizePdfDisplayName(string $name): string
    {
        $cleaned = preg_replace('/[\\\\\/:\*\?"<>\|]+/u', ' ', trim($name));
        $cleaned = preg_replace('/[\x00-\x1F\x7F]+/u', '', (string)$cleaned);
        $cleaned = preg_replace('/\s+/u', ' ', (string)$cleaned);
        return trim((string)$cleaned, " .-");
    }

    private function sanitizePdfFilename(string $name): string
    {
        $cleaned = preg_replace('/[^\p{L}\p{N}_-]+/u', '-', trim($name));
        $cleaned = trim((string)$cleaned, '-');
        return $cleaned !== '' ? $cleaned : 'document';
    }

    public function pay(Request $request, Invoice $invoice)
    {
        $this->authorize('pay', $invoice);

        $request->validate([
            'payment_mode' => 'required|in:cash,installment',
            'payment_method' => 'nullable|in:online,transfer,pos,installment',
            'gateway' => 'nullable|in:zarinpal,zibal,behpardakht',
            'installment_down_payment' => 'nullable|integer|min:0',
            'installment_steps' => 'nullable|integer|min:1|max:60',
            'installment_interest_rate' => 'nullable|numeric|min:0|max:100',
        ]);

        $mode = $request->payment_mode;

        if ($mode === 'installment') {
            $invoice->update([
                'payment_mode' => 'installment',
                'payment_method' => 'installment',
                'installment_down_payment' => $request->installment_down_payment ?? 0,
                'installment_steps' => $request->installment_steps ?? 1,
                'installment_interest_rate' => $request->installment_interest_rate ?? 0,
            ]);

            return back()->with('success', 'برنامه اقساطی با موفقیت ثبت شد.');
        }

        $method = $request->payment_method ?? 'transfer';

        if ($method === 'online') {
            return back()->with('error', 'درگاه اینترنتی هنوز پیاده‌سازی نشده.');
        }

        $invoice->update([
            'payment_mode' => 'cash',
            'payment_method' => $method,
            'paid_amount' => $invoice->total,
        ]);

        $invoice->updatePaymentStatus();
        $this->syncOrdersForInvoice($invoice);

        return back()->with('success', 'پرداخت با موفقیت ثبت شد.');
    }

    public function verify(Request $request, string $gateway)
    {
        return redirect()->route('services.invoices.index');
    }

    public function convertToInvoice(Request $request, Invoice $invoice)
    {
        $this->authorize('convertToInvoice', $invoice);

        $lock = Cache::lock("services_invoice_convert_{$invoice->id}", 10);
        if (!$lock->get()) {
            return back()->with('error', 'عملیات تبدیل این پیش‌فاکتور در حال پردازش است.');
        }

        try {
            $invoice->refresh();

            if ($invoice->invoice_number) {
                return back()->with('error', 'این پیش‌فاکتور قبلاً به فاکتور تبدیل شده است.');
            }

            $settings = Setting::pluck('value', 'key')->toArray();
            $invoiceAuto = !empty($settings['services_invoice_auto_numbering']) || !empty($settings['services_invoice_auto']);
            $invoiceNumber = $request->invoice_number;

            if ($invoiceAuto && !$invoiceNumber) {
                $invoiceNumber = Invoice::generateNumber();
            } elseif (!$invoiceNumber) {
                return back()->with('error', 'شماره فاکتور ارائه نشده و شماره‌گذاری خودکار نیز غیرفعال است.');
            }

            if (Invoice::where('invoice_number', $invoiceNumber)->exists()) {
                return back()->with('error', 'این شماره فاکتور قبلاً استفاده شده است.');
            }

            $invoice->invoice_number = $invoiceNumber;
            $invoice->converted_at = now();

            $resolvedStatusId = $this->resolveInitialStatusId(false, (float)$invoice->total, $invoice->isPaid());
            if ($resolvedStatusId) {
                $invoice->status_id = $resolvedStatusId;
            } else {
                $status = Status::where('attributes->converts_to_invoice', true)->first();
                if ($status) {
                    $invoice->status_id = $status->id;
                }
            }

            $invoice->save();
            $this->syncOrdersForInvoice($invoice);

            if (Module::has('Accounting') && Module::isEnabled('Accounting')) {
                try {
                    app(AccountingEngine::class)->recordFromServiceInvoice($invoice);
                } catch (Throwable $e) {
                    Log::error('[AccountingEngine] Error recording service invoice on convertToInvoice: ' . $e->getMessage());
                }
            }

            $this->triggerInvoiceCreatedWorkflows($invoice, ['converted_from_proforma' => true]);

            return redirect()
                ->route('services.invoices.show', $invoice)
                ->with('success', 'پیش‌فاکتور با موفقیت به فاکتور تبدیل شد.');
        } finally {
            optional($lock)->release();
        }
    }

    private function buildItems(array $items, string $taxMode = 'invoice', bool $taxApplyCustomFields = false): array
    {
        $subtotal = 0;
        $totalDiscount = 0;
        $itemsTotal = 0;
        $itemsTaxTotal = 0;
        $prepared = [];
        $serviceIds = collect($items)->pluck('service_id')->filter()->unique()->values();

        $services = $serviceIds->isNotEmpty()
            ? Service::with('customFields')->whereIn('id', $serviceIds)->get()->keyBy('id')
            : collect();

        foreach ($items as $item) {
            $qty = $this->parseNumber($item['quantity'] ?? 1);
            if ($qty <= 0) $qty = 1;
            $price = (int)round($this->parseNumber($item['unit_price'] ?? 0));
            $discount = (int)round($this->parseNumber($item['discount'] ?? 0));
            $discount = min(max(0, $discount), max(0, (int)round($price * $qty)));
            $billingPeriod = $item['billing_period'] ?? null;
            $itemTaxPercent = $this->parseNumber($item['tax_percent'] ?? 0);

            $customFieldsValues = $item['custom_fields'] ?? [];
            $customFieldsOld = $item['custom_fields_old'] ?? [];

            foreach ($customFieldsValues as $key => $val) {
                if ($val instanceof UploadedFile || $val instanceof \Illuminate\Http\UploadedFile) {
                    $path = $val->store('invoice_custom_fields', 'public');
                    $customFieldsValues[$key] = $path;
                }
            }

            foreach ($customFieldsOld as $key => $oldVal) {
                if (!empty($oldVal) && empty($customFieldsValues[$key])) {
                    $customFieldsValues[$key] = $oldVal;
                }
            }

            $customFieldsQuantities = $item['custom_fields_quantities'] ?? [];
            $customFieldsPrices = $item['custom_fields_prices'] ?? [];
            $customFieldsDiscounts = $item['custom_fields_discounts'] ?? [];
            $customFieldsTaxes = $item['custom_fields_taxes'] ?? [];
            $customFieldsUseDefaultPrice = $item['custom_fields_use_default_price'] ?? [];

            $customFieldsGrossTotal = 0;
            $customFieldsDiscountTotal = 0;
            $customFieldsTaxTotal = 0;

            if (!empty($item['service_id']) && $services->has((int)$item['service_id'])) {
                $service = $services->get((int)$item['service_id']);

                foreach ($service->customFields as $field) {
                    if (!$field->has_pricing) {
                        continue;
                    }

                    $val = $customFieldsValues[$field->id] ?? null;
                    $useDef = !empty($customFieldsUseDefaultPrice[$field->id]);

                    if ($field->type === 'multiselect') {
                        if (!is_array($val) || empty($val)) {
                            unset($customFieldsQuantities[$field->id], $customFieldsPrices[$field->id]);
                            continue;
                        }
                        // filter out empty values in multiselect
                        $val = array_values(array_filter($val, fn($x) => $x !== null && trim((string)$x) !== ''));
                        if (empty($val)) {
                            unset($customFieldsQuantities[$field->id], $customFieldsPrices[$field->id]);
                            continue;
                        }
                        $customFieldsValues[$field->id] = $val;

                        foreach ($val as $selectedOpt) {
                            $optQty = 1;
                            if (isset($customFieldsQuantities[$field->id]) && is_array($customFieldsQuantities[$field->id])) {
                                $optQty = $this->parseNumber($customFieldsQuantities[$field->id][$selectedOpt] ?? $qty);
                            } elseif (isset($customFieldsQuantities[$field->id])) {
                                $optQty = $this->parseNumber($customFieldsQuantities[$field->id]);
                            } else {
                                $optQty = $qty;
                            }
                            if ($optQty <= 0) $optQty = 1;

                            $defaultOptPrice = $field->getOptionPrice($selectedOpt, $price, $useDef);

                            if (isset($customFieldsPrices[$field->id]) && is_array($customFieldsPrices[$field->id]) && isset($customFieldsPrices[$field->id][$selectedOpt]) && $customFieldsPrices[$field->id][$selectedOpt] !== '') {
                                $optAmount = $this->parseNumber($customFieldsPrices[$field->id][$selectedOpt]);
                                $customFieldsPrices[$field->id][$selectedOpt] = $optAmount;
                            } elseif (isset($customFieldsPrices[$field->id]) && !is_array($customFieldsPrices[$field->id]) && $customFieldsPrices[$field->id] !== '') {
                                $optAmount = $this->parseNumber($customFieldsPrices[$field->id]);
                                $customFieldsPrices[$field->id] = $optAmount;
                            } else {
                                $optAmount = (float)$defaultOptPrice;
                            }

                            $optDiscount = 0;
                            if (isset($customFieldsDiscounts[$field->id]) && is_array($customFieldsDiscounts[$field->id])) {
                                $optDiscount = (int)round($this->parseNumber($customFieldsDiscounts[$field->id][$selectedOpt] ?? 0));
                                $optDiscount = min(max(0, $optDiscount), max(0, (int)round($optAmount * $optQty)));
                                $customFieldsDiscounts[$field->id][$selectedOpt] = $optDiscount;
                            } elseif (isset($customFieldsDiscounts[$field->id])) {
                                $optDiscount = (int)round($this->parseNumber($customFieldsDiscounts[$field->id]));
                                $optDiscount = min(max(0, $optDiscount), max(0, (int)round($optAmount * $optQty)));
                                $customFieldsDiscounts[$field->id] = $optDiscount;
                            }

                            $cfRowGross = $optAmount * $optQty;
                            $customFieldsGrossTotal += $cfRowGross;
                            $customFieldsDiscountTotal += $optDiscount;

                            if ($taxMode === 'item' && $taxApplyCustomFields) {
                                $cfTaxPercent = 0;
                                if (isset($customFieldsTaxes[$field->id]) && is_array($customFieldsTaxes[$field->id])) {
                                    $cfTaxPercent = (float)$this->parseNumber($customFieldsTaxes[$field->id][$selectedOpt] ?? 0);
                                } elseif (isset($customFieldsTaxes[$field->id])) {
                                    $cfTaxPercent = (float)$this->parseNumber($customFieldsTaxes[$field->id]);
                                }
                                $customFieldsTaxTotal += $cfRowGross * ($cfTaxPercent / 100);
                            }
                        }
                    } else {
                        $isSelected = match ($field->type) {
                            'checkbox' => in_array($val, [true, '1', 1, 'true'], true),
                            'number' => $val !== null && $val !== '' && $this->parseNumber($val) > 0,
                            default => ($val !== null && $val !== ''),
                        };

                        if (!$isSelected) {
                            unset($customFieldsQuantities[$field->id], $customFieldsPrices[$field->id]);
                            continue;
                        }

                        $defaultFieldPrice = $field->getOptionPrice($val, $price, $useDef);

                        $fieldQty = isset($customFieldsQuantities[$field->id])
                            ? $this->parseNumber($customFieldsQuantities[$field->id])
                            : ($field->type === 'number' ? $this->parseNumber($val) : $qty);

                        if ($field->type === 'number' && $fieldQty <= 0 && $this->parseNumber($val) > 0) {
                            $fieldQty = $this->parseNumber($val);
                        }

                        if ($fieldQty <= 0) $fieldQty = 1;

                        $customFieldsQuantities[$field->id] = $fieldQty;
                        if ($field->type === 'number') {
                            $customFieldsValues[$field->id] = $fieldQty;
                        }

                        if (isset($customFieldsPrices[$field->id]) && !is_array($customFieldsPrices[$field->id]) && $customFieldsPrices[$field->id] !== '') {
                            $amount = $this->parseNumber($customFieldsPrices[$field->id]);
                            $customFieldsPrices[$field->id] = $amount;
                        } else {
                            $amount = (float)$defaultFieldPrice;
                        }

                        $fieldDiscount = 0;
                        if (isset($customFieldsDiscounts[$field->id])) {
                            $fieldDiscount = (int)round($this->parseNumber($customFieldsDiscounts[$field->id]));
                            $fieldDiscount = min(max(0, $fieldDiscount), max(0, (int)round($amount * $fieldQty)));
                            $customFieldsDiscounts[$field->id] = $fieldDiscount;
                        }

                        $cfRowGross = $amount * $fieldQty;
                        $customFieldsGrossTotal += $cfRowGross;
                        $customFieldsDiscountTotal += $fieldDiscount;

                        if ($taxMode === 'item' && $taxApplyCustomFields) {
                            $cfTaxPercent = (float)$this->parseNumber($customFieldsTaxes[$field->id] ?? 0);
                            $customFieldsTaxTotal += $cfRowGross * ($cfTaxPercent / 100);
                        }
                    }
                }
            }

            $serviceGross = $price * $qty;
            $rowGross = $serviceGross + $customFieldsGrossTotal;
            $rowDiscount = $discount + $customFieldsDiscountTotal;
            $rowBase = max(0, $rowGross - $rowDiscount);

            $subtotal += $rowGross;
            $totalDiscount += $rowDiscount;

            $rowTaxPercent = (float)$itemTaxPercent;
            $rowTaxAmount = $rowBase * ($rowTaxPercent / 100);

            $rowFinalTotal = $rowBase;
            if ($taxMode === 'item') {
                $rowFinalTotal += $rowTaxAmount;
                if ($taxApplyCustomFields) {
                    $rowFinalTotal += $customFieldsTaxTotal;
                }
            }

            $itemsTotal += $rowFinalTotal;
            $itemsTaxTotal += $rowTaxAmount + ($taxApplyCustomFields ? $customFieldsTaxTotal : 0);

            $prepared[] = [
                'service_id' => !empty($item['service_id']) ? (int)$item['service_id'] : null,
                'custom_service_name' => $item['custom_service_name'] ?? null,
                'description' => $item['description'] ?? null,
                'unit' => $item['unit'] ?? 'عدد',
                'quantity' => $qty,
                'unit_price' => $price,
                'discount' => $discount,
                'tax_percent' => $rowTaxPercent,
                'tax_amount' => (int)round($rowTaxAmount + $customFieldsTaxTotal),
                'total' => (int)round($rowBase),
                'meta' => [
                    'billing_period' => $billingPeriod,
                    'custom_fields' => $customFieldsValues,
                    'custom_fields_quantities' => $customFieldsQuantities,
                    'custom_fields_prices' => $customFieldsPrices,
                    'custom_fields_discounts' => $customFieldsDiscounts,
                    'custom_fields_taxes' => $customFieldsTaxes,
                    'custom_fields_use_default_price' => $customFieldsUseDefaultPrice,
                    'product_id' => $item['product_id'] ?? null,
                    'product_variant_id' => $item['product_variant_id'] ?? null,
                    '_packageGroupId' => $item['_packageGroupId'] ?? null,
                    '_packageTitle' => $item['_packageTitle'] ?? null,
                    '_baseQuantity' => isset($item['_baseQuantity']) && $item['_baseQuantity'] !== '' ? (float)$item['_baseQuantity'] : null,
                    '_baseCustomFieldQuantities' => $item['_baseCustomFieldQuantities'] ?? null,
                    '_baseCustomFieldValues' => $item['_baseCustomFieldValues'] ?? null,
                    '_isMerged' => $item['_isMerged'] ?? false,
                    '_isDebt' => !empty($item['_isDebt']) || (($item['mode'] ?? '') === 'debt'),
                    'debt_invoice_ids' => $item['debt_invoice_ids'] ?? null,
                    'source_order_id' => !empty($item['source_order_id']) ? (int)$item['source_order_id'] : (!empty($item['meta']['source_order_id']) ? (int)$item['meta']['source_order_id'] : null),
                    'is_renewal_item' => !empty($item['is_renewal_item']) || !empty($item['meta']['is_renewal_item']),
                    'original_invoice_id' => $item['original_invoice_id'] ?? ($item['meta']['original_invoice_id'] ?? null),
                    'type' => (!empty($item['product_id']) || !empty($item['product_variant_id'])) ? 'product' : (!empty($item['service_id']) ? 'service' : (!empty($item['_isDebt']) || (($item['mode'] ?? '') === 'debt') ? 'debt' : 'manual')),
                ],
            ];
        }

        return [$prepared, $subtotal, $totalDiscount, $itemsTotal, $itemsTaxTotal];
    }

    private function getProductsForInvoice(): array
    {
        $products = [];
        if (!$this->isMarketModuleEnabled()) {
            return $products;
        }

        if (class_exists(MasterProduct::class)) {
            try {
                $masterProducts = MasterProduct::where('status', 'active')
                    ->with(['variants.vendorProducts', 'category.parent', 'brand'])
                    ->orderBy('title')
                    ->get();

                foreach ($masterProducts as $mp) {
                    if ($mp->variants && $mp->variants->count() > 0) {
                        foreach ($mp->variants as $v) {
                            $price = method_exists($v, 'getEffectivePrice') ? $v->getEffectivePrice() : ($v->selling_price ?? $v->price);

                            if (!$price || $price <= 0) {
                                $priceInfo = $mp->price_info ?? [];
                                $price = $priceInfo['min_price'] ?? $priceInfo['original_price'] ?? 0;
                            }

                            // Calculate available stock
                            $stock = 0;
                            $isWmsActive = class_exists(MarketSetting::class)
                                && (bool)MarketSetting::getValue('wms.enabled', false);

                            if ($isWmsActive && class_exists(WarehouseStockService::class) && class_exists(WarehouseStock::class)) {
                                $stockField = app(WarehouseStockService::class)->getStockDeductionStrategy() === 'separated' ? 'online_stock' : 'physical_stock';
                                $stocks = WarehouseStock::where('product_variant_id', $v->id)
                                    ->whereHas('warehouse', function ($q) {
                                        $q->where('is_active', true);
                                    })
                                    ->get();
                                $stock = (int)$stocks->sum(function ($s) use ($stockField) {
                                    return max(0, $s->{$stockField} - $s->reserved_stock);
                                });
                            } else {
                                if ($v->vendorProducts && $v->vendorProducts->count() > 0) {
                                    $stock = (int)$v->vendorProducts->where('status', 'published')->sum('stock');
                                } else {
                                    $stock = (int)($v->stock ?? 0);
                                }
                            }

                            $variantName = isset($v->name) ? $v->name : '';
                            $fullTitle = $mp->title . ($variantName ? ' - ' . $variantName : '');

                            $searchText = $mp->title;
                            if (isset($v->variant_attributes) && is_array($v->variant_attributes)) {
                                foreach ($v->variant_attributes as $key => $value) {
                                    if ($key === 'name' && $value === 'استاندارد') continue;
                                    $searchText .= ' ' . $value;
                                }
                            }

                            $category = $mp->category;
                            if ($category && $category->parent_id) {
                                $group = $category->parent;
                                $subCategory = $category;
                            } else {
                                $group = $category;
                                $subCategory = null;
                            }

                            $groupId = $group ? $group->id : 0;
                            $groupName = $group ? $group->name : 'سایر گروه‌ها';
                            $categoryId = $subCategory ? $subCategory->id : 0;
                            $categoryName = $subCategory ? $subCategory->name : 'عمومی';

                            $products[] = [
                                'id' => $mp->id . '_' . $v->id,
                                'master_id' => $mp->id,
                                'variant_id' => $v->id,
                                'name' => $fullTitle,
                                'search_text' => $searchText,
                                'price' => (float)($price ?? 0),
                                'stock' => $stock,
                                'unit' => 'عدد',
                                'group_id' => $groupId,
                                'group_name' => $groupName,
                                'category_id' => $categoryId,
                                'category_name' => $categoryName,
                                'brand_id' => $mp->brand_id ?? 0,
                                'brand_name' => $mp->brand ? $mp->brand->name : 'بدون برند',
                                'master_title' => $mp->title,
                                'single_sell' => (bool)$mp->single_sell,
                                'attributes' => $v->variant_attributes ?? [],
                            ];
                        }
                    } else {
                        $priceInfo = $mp->price_info ?? [];
                        $price = $priceInfo['min_price'] ?? $priceInfo['original_price'] ?? 0;
                        $stock = (int)($priceInfo['total_stock'] ?? 0);

                        $category = $mp->category;
                        if ($category && $category->parent_id) {
                            $group = $category->parent;
                            $subCategory = $category;
                        } else {
                            $group = $category;
                            $subCategory = null;
                        }

                        $groupId = $group ? $group->id : 0;
                        $groupName = $group ? $group->name : 'سایر گروه‌ها';
                        $categoryId = $subCategory ? $subCategory->id : 0;
                        $categoryName = $subCategory ? $subCategory->name : 'عمومی';

                        $products[] = [
                            'id' => (string)$mp->id,
                            'master_id' => $mp->id,
                            'variant_id' => null,
                            'name' => $mp->title,
                            'search_text' => $mp->title,
                            'price' => (float)($price ?? 0),
                            'stock' => $stock,
                            'unit' => 'عدد',
                            'group_id' => $groupId,
                            'group_name' => $groupName,
                            'category_id' => $categoryId,
                            'category_name' => $categoryName,
                            'brand_id' => $mp->brand_id ?? 0,
                            'brand_name' => $mp->brand ? $mp->brand->name : 'بدون برند',
                            'master_title' => $mp->title,
                            'attributes' => [],
                        ];
                    }
                }
            } catch (Throwable $e) {
                Log::error('[InvoiceController] Error loading market products: ' . $e->getMessage());
            }
        }
        return $products;
    }

    private function computeExtraDiscount(array $data, float $subtotal, float $totalTax = 0, int $itemsDiscount = 0): int
    {
        $type = $data['extra_discount_type'] ?? 'amount';
        $value = (float)($data['extra_discount_value'] ?? 0);

        $base = max(0, $subtotal + $totalTax - $itemsDiscount);

        if ($value <= 0 || $base <= 0) {
            return 0;
        }

        $discount = $type === 'percent'
            ? $base * ($value / 100)
            : $value;

        return (int)round(min(max(0, $discount), $base));
    }

    private function applyInvoiceTax(float $subtotal, mixed $taxPercent, string $taxMode = 'invoice', float $itemsTaxTotal = 0): float
    {
        if ($taxMode === 'item') {
            return $itemsTaxTotal;
        }
        $taxPercent = (float)$taxPercent;
        return $subtotal * ($taxPercent / 100);
    }

    private function applyRounding(float $grandTotal, array $settings): array
    {
        $mode = $settings['services_rounding_mode'] ?? 'none';
        $factor = (int)($settings['services_rounding_factor'] ?? 1000);

        $unrounded = (int)round($grandTotal);
        $finalTotal = $unrounded;
        $diff = 0;

        if ($mode === 'up' && $factor > 0) {
            $finalTotal = (int)(ceil($grandTotal / $factor) * $factor);
            $diff = $finalTotal - $unrounded;
        } elseif ($mode === 'down' && $factor > 0) {
            $finalTotal = (int)(floor($grandTotal / $factor) * $factor);
            $diff = $finalTotal - $unrounded;
        } elseif ($mode === 'nearest' && $factor > 0) {
            $finalTotal = (int)(round($grandTotal / $factor) * $factor);
            $diff = $finalTotal - $unrounded;
        }

        $meta = [
            'mode' => $mode,
            'factor' => $factor,
            'original_total' => $unrounded,
            'diff' => $diff,
            'is_rounded' => ($mode !== 'none' && $factor > 0 && $diff !== 0),
        ];

        return [$finalTotal, $meta];
    }

    private function buildInvoiceData(
        array  $data,
        int    $userId,
        float  $subtotal,
        float  $totalDiscount,
        float  $totalTax,
        float  $grandTotal,
        bool   $isProforma = false,
        array  $roundingMeta = [],
        string $currency = 'toman'
    ): array
    {
        $invoiceNumber = $isProforma ? null : ($data['invoice_number'] ?? Invoice::generateNumber());
        $proformaInvoiceNumber = $isProforma ? ($data['proforma_invoice_number'] ?? Invoice::generateProformaNumber()) : null;

        $statusId = $this->resolveInitialStatusId($isProforma, $grandTotal);

        $existingMeta = $data['meta'] ?? [];
        if (is_string($existingMeta)) {
            $existingMeta = json_decode($existingMeta, true) ?? [];
        }
        if (!is_array($existingMeta)) {
            $existingMeta = [];
        }
        if (!empty($roundingMeta)) {
            $existingMeta['rounding'] = $roundingMeta;
        }
        if (isset($data['client_selected_fields']) && is_array($data['client_selected_fields'])) {
            $cleanedSelectedFields = [];
            foreach ($data['client_selected_fields'] as $fid => $vals) {
                if (is_array($vals)) {
                    $cleanedSelectedFields[$fid] = array_values(array_filter(array_map('trim', $vals)));
                } elseif (is_string($vals) && trim($vals) !== '') {
                    $cleanedSelectedFields[$fid] = trim($vals);
                } elseif (is_numeric($vals)) {
                    $cleanedSelectedFields[$fid] = $vals;
                }
            }
            $existingMeta['client_selected_fields'] = $cleanedSelectedFields;
        }

        if (isset($data['extra_discount_type'])) {
            $existingMeta['extra_discount_type'] = in_array($data['extra_discount_type'], ['amount', 'percent'], true) ? $data['extra_discount_type'] : 'amount';
        }
        if (isset($data['extra_discount_value'])) {
            $existingMeta['extra_discount_value'] = (float)($data['extra_discount_value'] ?? 0);
        }

        return [
            'status_id' => $statusId,
            'invoice_number' => $invoiceNumber,
            'proforma_invoice_number' => $proformaInvoiceNumber,
            'customer_id' => $data['customer_id'] ?? null,
            'client_name' => $data['client_name'],
            'client_phone' => $data['client_phone'] ?? null,
            'client_email' => $data['client_email'] ?? null,
            'created_by' => $userId,
            'currency' => $data['currency'] ?? $currency,
            'issue_date' => $data['issue_date'] ?? now(),
            'due_date' => $data['due_date'] ?? null,
            'subtotal' => (int)round($subtotal),
            'discount_amount' => $totalDiscount,
            'tax_percent' => (float)($data['tax_percent'] ?? 0),
            'tax_amount' => (int)round($totalTax),
            'total' => (int)round($grandTotal),
            'notes' => $data['notes'] ?? null,
            'meta' => $existingMeta,
            'payment_mode' => $data['payment_mode'] ?? null,
            'payment_method' => $data['payment_method'] ?? null,
            'payment_gateway' => $data['gateway'] ?? null,
            'installment_down_payment' => $data['installment_down_payment'] ?? 0,
            'installment_steps' => $data['installment_steps'] ?? 0,
            'installment_interest_rate' => $data['installment_interest_rate'] ?? 0,
            'installment_option_id' => $data['installment_option_id'] ?? null,
            'installment_option_title' => $data['installment_option_title'] ?? null,
            'installment_start_date' => $data['installment_start_date'] ?? null,
            'installment_schedule' => isset($data['installment_schedule'])
                ? json_decode($data['installment_schedule'], true)
                : null,
        ];
    }

    /**
     * Resolve the default pending payment status for formal invoices.
     */
    private function resolvePendingPaymentStatus(): ?Status
    {
        return Status::where('type', 'payment')->where('name', 'در انتظار پرداخت')->first()
            ?? Status::where('type', 'payment')->where('name', 'LIKE', '%انتظار%')->first()
            ?? Status::where('type', 'payment')->where('is_default', 1)->first()
            ?? Status::where('type', 'payment')->first();
    }

    /**
     * Resolve the "merged" status regardless of whether it was seeded as type=invoice or type=payment.
     */
    private function resolveMergedStatus(): ?Status
    {
        return Status::where('type', 'invoice')->where('name', 'ادغام شده')->first()
            ?? Status::where('type', 'payment')->where('name', 'ادغام شده')->first()
            ?? Status::where('name', 'LIKE', '%ادغام%')->first();
    }

    /**
     * Determine the proper status ID when restoring a source invoice from a merge,
     * never restoring the document-type label "فاکتور" (type=invoice) as a payment status.
     */
    private function resolveRestoredInvoiceStatusId(
        Invoice $invoice,
        array $meta,
        ?Status $pendingPaymentStatus,
        ?Status $paidStatus
    ): ?int {
        $prevStatusId = isset($meta['previous_status_id']) ? (int)$meta['previous_status_id'] : null;
        if ($prevStatusId) {
            $prevStatus = Status::find($prevStatusId);
            $isWrongDocType = $prevStatus
                && $prevStatus->type === 'invoice'
                && trim((string)$prevStatus->name) === 'فاکتور';
            if ($prevStatus && !$isWrongDocType) {
                return $prevStatus->id;
            }
        }

        $calcPaid = $invoice->calculatePaidAmount();
        if ($calcPaid >= (int)$invoice->total && (int)$invoice->total > 0 && $paidStatus) {
            return $paidStatus->id;
        }

        return $pendingPaymentStatus?->id ?? $invoice->status_id;
    }

    /**
     * Resolve the initial status ID for a newly created or converted invoice/proforma.
     */
    private function resolveInitialStatusId(bool $isProforma, float $grandTotal, bool $isPaid = false): ?int
    {
        if ($isProforma) {
            $proformaStatus = Status::where('type', 'invoice')->where('name', 'پیش فاکتور')->first()
                ?? Status::where('type', 'invoice')->where('is_default', 1)->first()
                ?? Status::where('type', 'invoice')->first();

            return $proformaStatus?->id;
        }

        if ($isPaid || (int)round($grandTotal) <= 0) {
            $paidStatus = Status::where('type', 'payment')->where('name', 'پرداخت شده')->first()
                ?? Status::where('name', 'LIKE', '%پرداخت شده%')->first();

            return $paidStatus?->id;
        }

        return $this->resolvePendingPaymentStatus()?->id
            ?? Status::where('type', 'invoice')->where('is_default', 1)->first()?->id;
    }

    /**
     * Trigger invoice_created (and invoice_paid when settled) workflows for a formal invoice.
     */
    private function triggerInvoiceCreatedWorkflows(Invoice $invoice, array $payload = []): void
    {
        if (!class_exists(WorkflowEngine::class) || empty($invoice->invoice_number)) {
            return;
        }

        try {
            $engine = app(WorkflowEngine::class);
            $engine->start('invoice_created', 'INVOICE', $invoice->id, $payload);

            if ($invoice->isPaid()) {
                $engine->start('invoice_paid', 'INVOICE', $invoice->id, [
                    'amount' => 0,
                    'is_paid' => true,
                    'is_overdue' => false,
                    'remaining' => 0,
                ]);
            }
        } catch (Throwable $e) {
            Log::error('[Workflows] Error starting invoice_created workflow: ' . $e->getMessage());
        }
    }

    private function sellerInfo(): array
    {
        $s = Setting::all()->pluck('value', 'key');

        $pick = function (array $keys) use ($s) {
            foreach ($keys as $key) {
                if (!empty($s[$key])) {
                    return $s[$key];
                }
            }
            return null;
        };

        $customFieldsRaw = $pick(['identity_custom_fields', 'seller_custom_fields']);
        $customFields = [];
        if ($customFieldsRaw) {
            $decoded = json_decode($customFieldsRaw, true);
            if (is_array($decoded)) {
                $customFields = array_values(array_filter(
                    $decoded,
                    fn($field) => !empty($field['value'] ?? null)
                ));
            }
        }

        return [
            'name' => $pick(['identity_name', 'seller_name', 'company_name']) ?? '',
            'economic_number' => $pick([
                    'identity_economic_code',
                    'identity_economic_number',
                    'seller_economic_number',
                    'economic_number',
                ]) ?? '',
            'national_id' => $pick(['identity_national_id', 'seller_national_id', 'national_id']) ?? '',
            'registration_number' => $pick(['identity_registration_number', 'seller_registration_number', 'registration_number']) ?? '',
            'phone_fax' => $pick(['identity_phone_fax', 'seller_phone_fax', 'phone_fax']) ?? '',
            'address' => $pick([
                    'identity_full_address',
                    'identity_address',
                    'seller_address',
                    'address',
                ]) ?? '',
            'stamp_signature_image' => $pick(['identity_seal_signature', 'seller_stamp_signature', 'stamp_signature_image']),
            'custom_fields' => $customFields,
        ];
    }

    private function siteBrand(array $settings, array $sellerInfo): array
    {
        $pick = function (array $keys) use ($settings) {
            foreach ($keys as $key) {
                if (!empty($settings[$key])) {
                    return $settings[$key];
                }
            }
            return null;
        };

        $siteName = $pick(['identity_site_name', 'site_name', 'app_name', 'identity_name'])
            ?: ($sellerInfo['name'] ?: 'فاکتور');

        $appLogo = $pick(['identity_logo', 'site_logo', 'app_logo', 'company_logo']);

        return [$siteName, $appLogo];
    }

    private function installmentSettings(array $settings): array
    {
        $types = $settings['installment_types'] ?? '[]';
        $types = is_string($types) ? json_decode($types, true) : $types;
        if (!is_array($types)) $types = [];

        $dueDaysRaw = $settings['installment_due_days'] ?? '[]';
        $dueDays = is_string($dueDaysRaw) ? json_decode($dueDaysRaw, true) : $dueDaysRaw;
        if (!is_array($dueDays)) $dueDays = [];
        $dueDays = array_values(array_map('intval', $dueDays));

        $mode = strtolower(trim((string)($settings['installment_rounding_mode'] ?? 'none')));
        if (!in_array($mode, ['none', 'up', 'down'], true)) $mode = 'none';

        $factor = (int)($settings['installment_rounding_factor'] ?? 1000);

        return compact('types', 'dueDays', 'mode', 'factor');
    }

    private function activePaymentMethods(array $settings): array
    {
        $methods = [];

        if (!empty($settings['zarinpal_active']) || !empty($settings['zibal_active']) || !empty($settings['behpardakht_active'])) {
            $methods[] = 'online';
        }
        if (!empty($settings['transfer_active'])) {
            $methods[] = 'transfer';
        }
        if (!empty($settings['pos_active'])) {
            $methods[] = 'pos';
        }
        if (!empty($settings['installment_active'])) {
            $methods[] = 'installment';
        }

        if (empty($methods)) {
            $methods = ['online', 'transfer', 'pos'];
        }

        return $methods;
    }

    public function syncOrdersForInvoice(Invoice $invoice, array $preparedItems = [])
    {
        if (!$invoice->invoice_number) return;

        if (empty($preparedItems)) {
            $preparedItems = $invoice->items->map(function ($item) {
                return [
                    'service_id' => $item->service_id,
                    'custom_service_name' => $item->custom_service_name,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'discount' => $item->discount,
                    'tax_percent' => $item->tax_percent,
                    'tax_amount' => $item->tax_amount,
                    'total' => max(0, ($item->unit_price * $item->quantity) - $item->discount),
                    'meta' => is_string($item->meta) ? json_decode($item->meta, true) : ($item->meta ?? []),
                ];
            })->toArray();
        }

        $serviceItems = [];
        $marketItems = [];

        foreach ($preparedItems as $index => $item) {
            $isDebt = !empty($item['meta']['debt_invoice_ids']) || !empty($item['meta']['_isDebt']);
            if ($isDebt) {
                continue;
            }
            $type = $item['meta']['type'] ?? (!empty($item['service_id']) ? 'service' : 'manual');
            if ($type === 'product') {
                $marketItems[$index] = $item;
            } else {
                $serviceItems[$index] = $item;
            }
        }

        if (!empty($serviceItems)) {
            $this->syncServiceOrders($invoice, $serviceItems);
        }

        try {
            if (!empty($marketItems) && $this->isMarketModuleEnabled()) {
                $this->syncMarketOrder($invoice, $marketItems);
            } elseif (empty($marketItems) && $this->isMarketModuleEnabled()) {
                $this->removeMarketOrderIfExists($invoice);
            }
        } catch (Throwable $e) {
            Log::error('[InvoiceController] Market order sync failed: ' . $e->getMessage());
        }
    }


    private function syncServiceOrders(Invoice $invoice, array $serviceItems)
    {
        $invoiceMeta = is_array($invoice->meta) ? $invoice->meta : (json_decode($invoice->meta, true) ?? []);
        $isRenewal = !empty($invoiceMeta['is_renewal']) || !empty($invoiceMeta['source_order_id']);

        if (!$isRenewal) {
            foreach ($serviceItems as $it) {
                if (!empty($it['meta']['is_renewal_item'])) {
                    $isRenewal = true;
                    break;
                }
            }
        }

        if (!$isRenewal && !empty($invoice->notes) && str_contains($invoice->notes, 'فاکتور تمدید')) {
            $isRenewal = true;
        }

        // For renewal invoices: DO NOT create a new order; update the existing source order!
        if ($isRenewal) {
            $sourceOrderId = $invoiceMeta['source_order_id'] ?? null;
            $sourceOrder = $sourceOrderId ? Order::find($sourceOrderId) : null;
            if (!$sourceOrder && method_exists($invoice, 'getLinkedOrderAttribute')) {
                $sourceOrder = $invoice->linked_order;
            }

            if ($sourceOrder) {
                if ($invoice->isPaid()) {
                    $activeStatus = Status::where('type', 'order')->where('name', 'فعال')->first()
                        ?? Status::where('type', 'order')->where('name', 'LIKE', '%فعال%')->first();

                    $updateData = [];
                    if ($activeStatus && $sourceOrder->status_id != $activeStatus->id) {
                        $updateData['status_id'] = $activeStatus->id;
                    }

                    $nextRenewalDate = $invoiceMeta['next_renewal_date'] 
                        ?? (method_exists($sourceOrder, 'calculateNextRenewalDate') ? $sourceOrder->calculateNextRenewalDate() : $invoice->due_date);

                    if ($nextRenewalDate) {
                        $currentRenewal = $sourceOrder->renewal_date ? Carbon::parse($sourceOrder->renewal_date) : null;
                        $candidateRenewal = Carbon::parse($nextRenewalDate);
                        if (!$currentRenewal || $currentRenewal->lt($candidateRenewal)) {
                            $updateData['renewal_date'] = $candidateRenewal->format('Y-m-d');
                        }
                    }

                    if (!empty($updateData)) {
                        $sourceOrder->update($updateData);
                    }
                }

                // Clean up any accidental duplicate orders attached to this renewal invoice
                Order::where('invoice_id', $invoice->id)->where('id', '!=', $sourceOrder->id)->delete();
            } else {
                Log::warning("[InvoiceController] Renewal invoice #{$invoice->id} has no valid source order. Skipping duplicate order creation.");
            }

            // A renewal invoice MUST NEVER create a new order in service_orders
            return;
        }

        $isMerged = $invoice->isMerged() 
            || !empty($invoiceMeta['is_merged_invoice']) 
            || !empty($invoiceMeta['merged_from_invoice_ids']);

        if ($isMerged) {
            $mergedOrderIds = is_array($invoiceMeta['merged_order_ids'] ?? null) 
                ? array_values(array_unique(array_filter(array_map('intval', $invoiceMeta['merged_order_ids'])))) 
                : [];

            // If merged_order_ids was not populated in meta, recover from source invoices
            if (empty($mergedOrderIds) && !empty($invoiceMeta['merged_from_invoice_ids'])) {
                $srcInvs = Invoice::whereIn('id', (array)$invoiceMeta['merged_from_invoice_ids'])->get();
                foreach ($srcInvs as $sInv) {
                    $sMeta = is_array($sInv->meta) ? $sInv->meta : (json_decode($sInv->meta, true) ?? []);
                    $ordIds = Order::where('invoice_id', $sInv->id)->pluck('id')->all();
                    if (!empty($sMeta['source_order_id'])) $ordIds[] = (int)$sMeta['source_order_id'];
                    if (!empty($sMeta['merged_order_ids']) && is_array($sMeta['merged_order_ids'])) {
                        $ordIds = array_merge($ordIds, $sMeta['merged_order_ids']);
                    }
                    $mergedOrderIds = array_merge($mergedOrderIds, $ordIds);
                }
                $mergedOrderIds = array_values(array_unique(array_filter(array_map('intval', $mergedOrderIds))));
                if (!empty($mergedOrderIds)) {
                    $invoiceMeta['merged_order_ids'] = $mergedOrderIds;
                    $invoice->update(['meta' => $invoiceMeta]);
                }
            }

            // Also check items' source_order_id
            foreach ($serviceItems as $it) {
                if (!empty($it['meta']['source_order_id'])) {
                    $mergedOrderIds[] = (int)$it['meta']['source_order_id'];
                }
            }
            $mergedOrderIds = array_values(array_unique(array_filter($mergedOrderIds)));

            // If the merged invoice is paid: activate all source orders and advance renewal_date if this is a renewal invoice
            if ($invoice->isPaid() && !empty($mergedOrderIds)) {
                $activeStatus = Status::where('type', 'order')->where('name', 'فعال')->first()
                    ?? Status::where('type', 'order')->where('name', 'LIKE', '%فعال%')->first();

                foreach ($mergedOrderIds as $mOrdId) {
                    $mOrder = Order::find($mOrdId);
                    if (!$mOrder) continue;

                    $mUpdateData = [];
                    if ($activeStatus && $mOrder->status_id != $activeStatus->id) {
                        $mUpdateData['status_id'] = $activeStatus->id;
                    }

                    // If order has billing cycle, calculate next renewal date
                    if ($mOrder->billing_cycle && method_exists($mOrder, 'calculateNextRenewalDate')) {
                        $calcNext = $mOrder->calculateNextRenewalDate();
                        if ($calcNext) {
                            $currRenewal = $mOrder->renewal_date ? Carbon::parse($mOrder->renewal_date) : null;
                            $candRenewal = Carbon::parse($calcNext);
                            if (!$currRenewal || $currRenewal->lt($candRenewal)) {
                                $mUpdateData['renewal_date'] = $candRenewal->format('Y-m-d');
                            }
                        }
                    }

                    if (!empty($mUpdateData)) {
                        $mOrder->update($mUpdateData);
                    }
                }
            }

            // Identify which service items correspond to existing merged/renewal orders
            $matchedOrderIds = [];
            $unmatchedItems = [];

            foreach ($serviceItems as $item) {
                $itemSourceOrderId = (int)($item['meta']['source_order_id'] ?? 0);
                $isItemRenewal = !empty($item['meta']['is_renewal_item']);

                // If explicit source_order_id
                if ($itemSourceOrderId && in_array($itemSourceOrderId, $mergedOrderIds)) {
                    $matchedOrderIds[] = $itemSourceOrderId;
                    continue;
                }

                // Match by service_id among remaining merged orders
                $serviceId = $item['service_id'] ?? null;
                $candidateOrderId = null;
                if ($serviceId && !empty($mergedOrderIds)) {
                    foreach ($mergedOrderIds as $mId) {
                        if (!in_array($mId, $matchedOrderIds)) {
                            $mOrd = Order::find($mId);
                            if ($mOrd && $mOrd->service_id == $serviceId) {
                                $candidateOrderId = $mId;
                                break;
                            }
                        }
                    }
                }

                if ($candidateOrderId || $isItemRenewal) {
                    if ($candidateOrderId) {
                        $matchedOrderIds[] = $candidateOrderId;
                    }
                    continue;
                }

                // If truly a brand-new service item added into the merged invoice
                $unmatchedItems[] = $item;
            }

            // Clean up any ghost duplicate orders created for the merged orders
            Order::where('invoice_id', $invoice->id)->whereNotIn('id', $mergedOrderIds)->delete();

            // If there are no brand-new items, we are completely done!
            if (empty($unmatchedItems)) {
                return;
            }

            // Otherwise, only sync the truly unmatched new items into service_orders
            $serviceItems = $unmatchedItems;
        }

        // Permanently clear any orphaned soft-deleted orders for this invoice to prevent unique constraint collisions
        Order::onlyTrashed()->where('invoice_id', $invoice->id)->forceDelete();

        $existingOrders = Order::where('invoice_id', $invoice->id)->orderBy('id')->get();

        $orderStatus = Status::where('type', 'order')->where('name', 'در انتظار')->first()
            ?? Status::where('type', 'order')->first();

        $newIndexPosition = 0;
        $usedOrderIds = [];

        foreach ($serviceItems as $item) {
            $serviceId = $item['service_id'] ?? null;
            $service = $serviceId ? Service::find($serviceId) : null;

            $customName = !empty($item['custom_service_name'])
                ? $item['custom_service_name']
                : ($service?->name ?? 'ردیف دستی');

            $renewalPrice = 0;
            $renewalDate = null;
            $billingCycle = $item['meta']['billing_period'] ?? null;

            if ($service && $service->billing_type === 'recurring' && $billingCycle) {
                $renewalPrice = $service->renewal_prices[$billingCycle] ?? 0;
                $issueDate = $invoice->issue_date ? Carbon::parse($invoice->issue_date) : now();
                try {
                    $issueJalali = Jalalian::fromCarbon($issueDate);
                    switch ($billingCycle) {
                        case 'monthly':
                            $renewalJalali = $issueJalali->addMonths(1);
                            break;
                        case 'quarterly':
                            $renewalJalali = $issueJalali->addMonths(3);
                            break;
                        case 'semi_annual':
                            $renewalJalali = $issueJalali->addMonths(6);
                            break;
                        case 'annual':
                            $renewalJalali = $issueJalali->addYears(1);
                            break;
                    }
                    $renewalDate = $renewalJalali->toCarbon()->format('Y-m-d');
                } catch (Exception $e) {
                    switch ($billingCycle) {
                        case 'monthly':
                            $renewalDate = (clone $issueDate)->addMonth()->format('Y-m-d');
                            break;
                        case 'quarterly':
                            $renewalDate = (clone $issueDate)->addMonths(3)->format('Y-m-d');
                            break;
                        case 'semi_annual':
                            $renewalDate = (clone $issueDate)->addMonths(6)->format('Y-m-d');
                            break;
                        case 'annual':
                            $renewalDate = (clone $issueDate)->addYear()->format('Y-m-d');
                            break;
                    }
                }
            }

            $order = $existingOrders->get($newIndexPosition);

            $orderNumber = $order?->order_number;
            if (!$orderNumber) {
                $num = $newIndexPosition + 1;
                do {
                    $candidateNumber = 'ORD-' . $invoice->id . '-' . $num;
                    $num++;
                } while (Order::withTrashed()->where('order_number', $candidateNumber)->exists());
                $orderNumber = $candidateNumber;
            }

            $orderData = [
                'order_number' => $orderNumber,
                'invoice_id' => $invoice->id,
                'service_id' => $serviceId,
                'customer_id' => $invoice->customer_id,
                'created_by' => $invoice->created_by,
                'client_name' => $invoice->client_name,
                'client_phone' => $invoice->client_phone,
                'client_email' => $invoice->client_email,
                'issue_date' => $invoice->issue_date,
                'renewal_date' => $renewalDate,
                'billing_cycle' => $billingCycle,
                'first_payment_amount' => $item['total'],
                'total_amount' => $item['total'],
                'renewal_price' => $renewalPrice,
                'renewal_price_type' => 'auto',
                'notes' => $customName,
            ];

            if ($order) {
                $order->update($orderData);
                $usedOrderIds[] = $order->id;
            } else {
                $orderData['status_id'] = $orderStatus?->id ?? $invoice->status_id;
                $newOrder = Order::create($orderData);
                $usedOrderIds[] = $newOrder->id;

                if (class_exists(WorkflowEngine::class)) {
                    try {
                        app(WorkflowEngine::class)->start('order_created', 'ORDER', $newOrder->id, [
                            'invoice_id' => $invoice->id,
                            'service_id' => $serviceId,
                        ]);
                    } catch (Throwable $e) {
                        Log::error('[Workflows] Error starting order_created workflow: ' . $e->getMessage());
                    }
                }
            }

            $newIndexPosition++;
        }

        $existingOrders->whereNotIn('id', $usedOrderIds)->each->forceDelete();
    }


    private function syncMarketOrder(Invoice $invoice, array $marketItems)
    {
        try {
            if (!$this->isMarketModuleEnabled() || !Schema::hasTable('market_orders')) {
                return;
            }

            $marketOrderModel = MarketOrder::class;
            $marketOrderItemModel = MarketOrderItem::class;
            $vendorProductModel = VendorProduct::class;

            $hasSourceCol = Schema::hasColumn('market_orders', 'source_invoice_id');
            $marker = 'INVOICE_SOURCE_ID:' . $invoice->id;

            $totalItemsPrice = 0;
            $taxAmount = 0;
            $discountAmount = 0;

            $invoiceSubtotal = (float)($invoice->subtotal ?? 0);
            $invoiceTax = (float)($invoice->tax_amount ?? 0);

            foreach ($marketItems as $item) {
                $qty = (int)($item['quantity'] ?? 1);
                if ($qty < 1) $qty = 1;
                $unitPrice = (float)($item['unit_price'] ?? ($item['total'] / max(1, $qty)));
                $itemGross = $unitPrice * $qty;
                $totalItemsPrice += (int)round($itemGross);

                $itemDiscount = (float)($item['discount'] ?? 0);
                $discountAmount += $itemDiscount;

                if (isset($item['tax_amount']) && $item['tax_amount'] > 0) {
                    $itemTax = (float)$item['tax_amount'];
                } elseif (isset($item['tax_percent']) && $item['tax_percent'] > 0) {
                    $itemTax = $itemGross * ((float)$item['tax_percent'] / 100);
                } elseif ($invoiceTax > 0 && $invoiceSubtotal > 0) {
                    $itemTax = ($invoiceTax / $invoiceSubtotal) * $itemGross;
                } else {
                    $itemTax = 0;
                }
                $taxAmount += $itemTax;
            }

            $taxAmount = (float)round($taxAmount);
            $discountAmount = (float)round($discountAmount);
            $finalGrandTotal = max(0, $totalItemsPrice - $discountAmount + $taxAmount);

            $marketOrder = null;
            if ($hasSourceCol) {
                $marketOrder = $marketOrderModel::where('source_invoice_id', $invoice->id)->first();
            }
            if (!$marketOrder && method_exists($marketOrderModel, 'scopeWhereSourceInvoiceId')) {
                try {
                    $marketOrder = $marketOrderModel::whereSourceInvoiceId($invoice->id)->first();
                } catch (Throwable) {}
            }
            if (!$marketOrder) {
                $marketOrder = $marketOrderModel::where('customer_notes', 'like', "%{$marker}%")->first();
            }

            $invStatus = $invoice->status_id ? Status::find($invoice->status_id) : ($invoice->status ?? null);
            $isInvoiceCanceled = false;
            $isInvoicePaid = false;

            if ($invStatus) {
                $statusName = mb_strtolower($invStatus->name ?? '');
                if (mb_strpos($statusName, 'لغو') !== false || mb_strpos($statusName, 'باطل') !== false || ($invStatus->type ?? '') === 'canceled') {
                    $isInvoiceCanceled = true;
                } elseif (mb_strpos($statusName, 'پرداخت شده') !== false || mb_strpos($statusName, 'تکمیل') !== false) {
                    $isInvoicePaid = true;
                }
            } else {
                if ($invoice->paid_amount >= $invoice->total && $invoice->total > 0) {
                    $isInvoicePaid = true;
                }
            }

            $paymentStatus = 'unpaid';
            $marketOrderStatusId = null;

            if ($isInvoiceCanceled) {
                $paymentStatus = 'failed';
                $canceledStatus = MarketOrderStatus::where('system_type', 'canceled')->first()
                    ?? MarketOrderStatus::where('admin_label', 'like', '%لغو%')->first();
                $marketOrderStatusId = $canceledStatus?->id;
            } elseif ($isInvoicePaid) {
                $paymentStatus = 'paid';
                $processingStatus = MarketOrderStatus::where('admin_label', 'like', '%پرداخت تایید شده%')->first()
                    ?? MarketOrderStatus::where('system_type', 'processing')->first();
                $marketOrderStatusId = $processingStatus?->id;
            } else {
                $paymentStatus = 'unpaid';
                $defaultStatus = MarketOrderStatus::getDefaultStatus();
                $marketOrderStatusId = $defaultStatus?->id;
            }

            $customerNotes = $invoice->notes ?? '';
            if (!$hasSourceCol && !str_contains($customerNotes, $marker)) {
                $customerNotes = trim($customerNotes . "\n[" . $marker . ']');
            }

            $orderData = [
                'client_id' => $invoice->customer_id,
                'shipping_address_json' => [
                    'name' => $invoice->client_name,
                    'mobile' => $invoice->client_phone,
                    'email' => $invoice->client_email,
                ],
                'payment_method' => $invoice->payment_method ?: 'transfer',
                'payment_status' => $paymentStatus,
                'paid_at' => $isInvoicePaid ? ($invoice->paid_at ?: now()) : null,
                'total_items_price' => $totalItemsPrice,
                'total_tax' => $taxAmount,
                'total_discount' => $discountAmount,
                'grand_total' => $finalGrandTotal,
                'market_order_status_id' => $marketOrderStatusId ?: MarketOrderStatus::getDefaultStatus()?->id,
                'customer_notes' => $customerNotes,
            ];

            if ($hasSourceCol) {
                $orderData['source_invoice_id'] = $invoice->id;
            }

            if ($marketOrder) {
                if (class_exists(StockService::class)) {
                    try {
                        app(StockService::class)->releaseReservation($marketOrder);
                    } catch (Throwable $e) {
                        Log::error('Failed to release market stock before sync: ' . $e->getMessage());
                    }
                }
                $marketOrder->update($orderData);
            } else {
                $marketOrder = $marketOrderModel::create($orderData);
            }

            if (method_exists($marketOrder, 'meta')) {
                $marketOrder->meta()->updateOrCreate(
                    ['key' => 'source_invoice_id'],
                    ['value' => (string)$invoice->id]
                );
            }

            $marketOrder->items()->delete();

            foreach ($marketItems as $item) {
                $variantId = $item['meta']['product_variant_id'] ?? null;
                $qty = (int)($item['quantity'] ?? 1);
                if ($qty < 1) $qty = 1;
                $vendorProductId = null;
                $vendorId = null;

                if ($variantId && class_exists($vendorProductModel)) {
                    $vendorProduct = $vendorProductModel::where('product_variant_id', $variantId)->first();
                    if ($vendorProduct) {
                        $vendorProductId = $vendorProduct->id;
                        $vendorId = $vendorProduct->vendor_id;
                    }
                }

                $unitPrice = (float)($item['unit_price'] ?? ($item['total'] / max(1, $qty)));

                $marketOrderItemModel::create([
                    'order_id' => $marketOrder->id,
                    'vendor_product_id' => $vendorProductId,
                    'vendor_id' => $vendorId,
                    'product_title' => $item['custom_service_name'] ?? 'محصول فروشگاه',
                    'quantity' => $qty,
                    'unit_price' => (int)$unitPrice,
                    'total_price' => (int)$item['total'],
                ]);

                if (!$isInvoiceCanceled && class_exists(StockService::class)) {
                    try {
                        $stockService = app(StockService::class);
                        if ($vendorProductId) {
                            $vp = $vendorProductModel::find($vendorProductId);
                            if ($vp) {
                                $stockService->deduct($vp->product_variant_id, $qty, $vp->id, $unitPrice);
                            }
                        } elseif ($variantId) {
                            $stockService->deduct((int)$variantId, $qty, null, $unitPrice);
                        }
                    } catch (Throwable $e) {
                        Log::error('Failed to deduct stock during market order sync: ' . $e->getMessage());
                    }
                }
            }
        } catch (Throwable $e) {
            Log::error('[InvoiceController] syncMarketOrder error: ' . $e->getMessage());
        }
    }


    private function removeMarketOrderIfExists(Invoice $invoice)
    {
        try {
            if (!$this->isMarketModuleEnabled() || !Schema::hasTable('market_orders')) {
                return;
            }

            $marketOrderModel = MarketOrder::class;
            $hasSourceCol = Schema::hasColumn('market_orders', 'source_invoice_id');
            $marker = 'INVOICE_SOURCE_ID:' . $invoice->id;

            $marketOrder = null;
            if ($hasSourceCol) {
                $marketOrder = $marketOrderModel::where('source_invoice_id', $invoice->id)->first();
            }
            if (!$marketOrder && method_exists($marketOrderModel, 'scopeWhereSourceInvoiceId')) {
                try {
                    $marketOrder = $marketOrderModel::whereSourceInvoiceId($invoice->id)->first();
                } catch (Throwable) {}
            }
            if (!$marketOrder) {
                $marketOrder = $marketOrderModel::where('customer_notes', 'like', "%{$marker}%")->first();
            }

            if ($marketOrder) {
                if (class_exists(StockService::class)) {
                    try {
                        app(StockService::class)->releaseReservation($marketOrder);
                    } catch (Throwable $e) {
                        Log::error('Failed to release market stock on removeMarketOrderIfExists: ' . $e->getMessage());
                    }
                }
                $marketOrder->items()->delete();
                $marketOrder->delete();
            }
        } catch (Throwable $e) {
            Log::error('[InvoiceController] removeMarketOrderIfExists error: ' . $e->getMessage());
        }
    }

    private function parseJalaliToGregorian($dateStr)
    {
        if (empty($dateStr)) return null;

        $dateStr = substr((string)$dateStr, 0, 10);
        $dateNorm = str_replace('/', '-', $dateStr);
        if (str_starts_with($dateNorm, '13') || str_starts_with($dateNorm, '14')) {
            try {
                return Jalalian::fromFormat('Y-m-d', $dateNorm)->toCarbon()->format('Y-m-d');
            } catch (Exception $e) {
                try {
                    return Carbon::parse($dateNorm)->format('Y-m-d');
                } catch (Exception $e2) {
                    return null;
                }
            }
        }

        try {
            return Carbon::parse($dateStr)->format('Y-m-d');
        } catch (Exception $e) {
            return null;
        }
    }

}
