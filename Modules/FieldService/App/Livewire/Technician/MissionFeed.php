<?php

namespace Modules\FieldService\App\Livewire\Technician;

use Livewire\Component;
use Modules\FieldService\App\Enums\OrderStatus;
use Modules\FieldService\App\Events\ServiceOrderOfferSubmitted;
use Modules\FieldService\App\Models\BackupRequest;
use Modules\FieldService\App\Models\FieldServiceSetting;
use Modules\FieldService\App\Models\ServiceOrder;
use Modules\FieldService\App\Models\ServiceOrderOffer;
use Modules\FieldService\App\Models\Technician;
use Modules\FieldService\App\Services\DispatchRadarService;
use Modules\FieldService\App\Services\FieldServiceWorkflowBridgeService;

class MissionFeed extends Component
{
    public ?int $technicianId = null;
    public bool $showBackupModal = false;
    public ?int $backupOrderId = null;
    public string $backupReason = 'heavy_lifting';
    public string $backupNotes = '';

    // Request Review & Details Modal State
    public ?int $previewOrderId = null;
    public array $dismissedOrderIds = [];

    // Cancellation Modal State
    public bool $showCancelModal = false;
    public string $cancelAction = 'redispatch';
    public string $cancelReason = 'vehicle_breakdown';
    public string $cancelNote = '';

    // Price Offer Modal State
    public bool $showOfferModal = false;
    public ?int $offerOrderId = null;
    public string $offerPrice = '';
    public ?string $offerError = null;
    public bool $isEditingOffer = false;

    // Live GPS Area State (managed in background; radius is controlled by backend settings)
    public ?float $liveLat = null;
    public ?float $liveLng = null;
    public ?string $liveAreaName = null;

    public function getListeners()
    {
        return [
            'technician-authenticated'                          => 'refreshTechnician',
            'technician-duty-changed'                           => '$refresh',
            'refresh-mission-feed'                              => '$refresh',
            'live-gps-location-updated'                         => 'updateLiveLocation',
            'order-pin-clicked'                                 => 'selectMissionFromMap',
            'echo:fieldservice.fleet,ServiceOrderCreated'       => 'onServiceOrderCreated',
            'echo:fieldservice.fleet,.ServiceOrderCreated'      => 'onServiceOrderCreated',
            'echo:fieldservice.fleet,ServiceOrderStatusChanged'  => 'onServiceOrderStatusChanged',
            'echo:fieldservice.fleet,.ServiceOrderStatusChanged' => 'onServiceOrderStatusChanged',
            'echo:fieldservice.fleet,ServiceOrderOfferSubmitted' => '$refresh',
            'echo:fieldservice.fleet,.ServiceOrderOfferSubmitted' => '$refresh',
        ];
    }

    public function updateLiveLocation(float $lat, float $lng, ?string $areaName = null): void
    {
        $this->liveLat = $lat;
        $this->liveLng = $lng;
        if ($areaName !== null && $areaName !== '') {
            $this->liveAreaName = $areaName;
        }
    }

    public function onServiceOrderCreated(array $payload)
    {
        $tech = Technician::find($this->technicianId);
        if (!$tech || !$tech->is_online || $tech->is_busy) {
            return;
        }

        // Check if category matches technician skills (categories pivot)
        if (!empty($payload['category_id'])) {
            $techCategoryIds = $tech->categories()
                ->pluck('field_service_categories.id')
                ->map(fn ($id) => (int) $id)
                ->all();
            if (!empty($techCategoryIds) && !in_array((int) $payload['category_id'], $techCategoryIds, true)) {
                return;
            }
        }

        $techLat = $this->liveLat ?: (float) $tech->lat;
        $techLng = $this->liveLng ?: (float) $tech->lng;
        $maxRadius = (float) ($tech->operational_radius_km ?: \Modules\FieldService\App\Models\FieldServiceSetting::get('default_technician_radius_km', 25));

        // Check distance if coordinates present, otherwise fall back to registered city
        if (!empty($payload['lat']) && !empty($payload['lng']) && $techLat && $techLng) {
            $dist = self::calculateDistance($techLat, $techLng, (float) $payload['lat'], (float) $payload['lng']);
            if ($dist > $maxRadius) {
                return;
            }
            $payload['distance_km'] = round($dist, 1);
        } elseif (!empty($payload['city']) && !empty($tech->city) && $payload['city'] !== $tech->city) {
            return;
        }

        // Dispatch to map
        $this->dispatch('new-mission-received-on-map', $payload);

        // Notify technician
        $this->dispatch('notify', [
            'type' => 'info',
            'text' => "سفارش جدید #{$payload['order_number']} در محدوده کاری شما ثبت شد!",
        ]);
    }

    public function onServiceOrderStatusChanged(array $payload)
    {
        $orderId = (int) ($payload['order_id'] ?? 0);
        $newStatus = $payload['status'] ?? '';
        $assignedTechId = isset($payload['technician_id']) ? (int) $payload['technician_id'] : null;

        if ($newStatus === 'cancelled') {
            if ($assignedTechId === (int) $this->technicianId) {
                // This technician's active mission was cancelled!
                $this->previewOrderId = null;
                $this->dispatch('mission-cancelled-by-admin');
                $this->dispatch('notify', [
                    'type' => 'warning',
                    'text' => "ماموریت #{$payload['order_number']} توسط مدیریت یا مشتری لغو گردید.",
                ]);
            } else {
                $this->dispatch('mission-removed-from-map', ['orderId' => $orderId]);
            }
        } elseif (in_array($newStatus, ['accepted', 'en_route', 'arrived', 'in_progress', 'completed'])) {
            if ($assignedTechId !== (int) $this->technicianId) {
                if ($this->previewOrderId === $orderId) {
                    $this->previewOrderId = null;
                }
                if ($this->offerOrderId === $orderId) {
                    $this->closeOfferModal();
                }
                $this->dispatch('mission-removed-from-map', ['orderId' => $orderId]);
            }
        }
    }

    public function heartbeat()
    {
        // Periodic sync trigger for polling fallback
        $this->refreshTechnician();
    }

    public function mount(?int $technicianId = null)
    {
        if (!$technicianId && auth()->check()) {
            $tech = Technician::where('user_id', auth()->id())->first();
            $technicianId = $tech?->id;
        }

        $this->technicianId = $technicianId;
    }

    public function refreshTechnician()
    {
        if (auth()->check()) {
            $tech = Technician::where('user_id', auth()->id())->first();
            $this->technicianId = $tech?->id;
        }
    }

    public function focusMission(int $orderId)
    {
        $this->previewOrderId = $orderId;
        $order = ServiceOrder::with('category')->find($orderId);

        if ($order && $order->lat && $order->lng) {
            $this->dispatch('focus-mission-on-map', [
                'orderId'  => $order->id,
                'lat'      => (float) $order->lat,
                'lng'      => (float) $order->lng,
                'title'    => $order->category?->name ?: $order->customer_name,
                'distance' => $order->distance_km ?? null,
            ]);
        }
    }

    public function selectMissionFromMap(int $orderId)
    {
        $this->previewOrderId = $orderId;
        $this->dispatch('mission-card-selected', ['orderId' => $orderId]);
    }

    public function viewOrderDetails(int $orderId)
    {
        $this->focusMission($orderId);
    }

    public function closeOrderDetails()
    {
        $this->previewOrderId = null;
        $this->dispatch('clear-mission-focus-on-map');
    }

    public function dismissOrder(int $orderId)
    {
        if (!in_array($orderId, $this->dismissedOrderIds, true)) {
            $this->dismissedOrderIds[] = $orderId;
        }

        if ($this->previewOrderId === $orderId) {
            $this->previewOrderId = null;
        }

        $this->dispatch('mission-dismissed-from-map', ['orderId' => $orderId]);

        $this->dispatch('notify', [
            'type' => 'info',
            'text' => 'سفارش از لیست پیشنهادات فعال شما کنار گذاشته شد.',
        ]);
    }

    public function acceptMission(int $orderId)
    {
        $this->openOfferModal($orderId);
    }

    public function openOfferModal(int $orderId): void
    {
        $order = ServiceOrder::with('category')->find($orderId);
        $tech = Technician::find($this->technicianId);

        if (!$order || !$tech) {
            return;
        }

        if ($tech->hasPendingContract()) {
            $this->dispatch('notify', [
                'type' => 'warning',
                'text' => 'برای پذیرش سفارش‌ها ابتدا باید قرارداد همکاری خود را مطالعه و تایید کنید.',
            ]);
            $this->dispatch('open-pending-contract-modal');
            return;
        }

        if (!$order->canAccept() || $order->technician_id !== null) {
            $this->dispatch('notify', [
                'type' => 'warning',
                'text' => 'این سفارش دیگر در وضعیت دریافت پیشنهاد نیست.',
            ]);
            return;
        }

        $this->offerError = null;
        $this->offerOrderId = $order->id;
        $this->previewOrderId = $order->id;

        $existingOffer = ServiceOrderOffer::where('order_id', $order->id)
            ->where('technician_id', $tech->id)
            ->where('status', ServiceOrderOffer::STATUS_PENDING)
            ->first();

        if ($existingOffer) {
            $this->isEditingOffer = true;
            $displayVal = FieldServiceSetting::fromRial((int) $existingOffer->proposed_price);
            $this->offerPrice = $displayVal > 0 ? number_format($displayVal) : '';
        } else {
            $this->isEditingOffer = false;
            $this->offerPrice = '';
        }

        $this->showOfferModal = true;
    }

    public function closeOfferModal(): void
    {
        $this->showOfferModal = false;
        $this->offerOrderId = null;
        $this->offerPrice = '';
        $this->offerError = null;
        $this->isEditingOffer = false;
    }

    public function submitOffer(): void
    {
        $this->offerError = null;

        $order = $this->offerOrderId ? ServiceOrder::find($this->offerOrderId) : null;
        $tech = Technician::find($this->technicianId);

        if (!$order || !$tech) {
            $this->offerError = 'سفارش یا حساب تکنسین یافت نشد.';
            return;
        }

        if ($tech->hasPendingContract()) {
            $this->closeOfferModal();
            $this->dispatch('notify', [
                'type' => 'warning',
                'text' => 'برای ارسال پیشنهاد ابتدا باید قرارداد همکاری خود را مطالعه و تایید کنید.',
            ]);
            $this->dispatch('open-pending-contract-modal');
            return;
        }

        if (!$order->canAccept() || $order->technician_id !== null) {
            $this->closeOfferModal();
            $this->dispatch('notify', [
                'type' => 'warning',
                'text' => 'این سفارش پیش‌تر به تکنسین دیگری واگذار شده یا لغو شده است.',
            ]);
            return;
        }

        $displayAmount = self::parseFormattedPrice($this->offerPrice);
        $currencyLabel = FieldServiceSetting::getSystemCurrencyLabel();
        $minDisplay = FieldServiceSetting::getSystemCurrency() === 'rial' ? 10000 : 1000;
        $maxDisplay = FieldServiceSetting::getSystemCurrency() === 'rial' ? 5000000000 : 500000000;

        if ($displayAmount <= 0) {
            $this->offerError = 'لطفاً مبلغ پیشنهادی را وارد نمایید.';
            return;
        }

        if ($displayAmount < $minDisplay) {
            $this->offerError = 'حداقل مبلغ پیشنهادی ' . number_format($minDisplay) . " {$currencyLabel} است.";
            return;
        }

        if ($displayAmount > $maxDisplay) {
            $this->offerError = 'مبلغ وارد شده بیشتر از سقف مجاز است.';
            return;
        }

        // Store canonical amount in Rial (matching invoices & categories)
        $priceInRial = FieldServiceSetting::toRial($displayAmount);

        $techLat = $this->liveLat ?: (float) $tech->lat;
        $techLng = $this->liveLng ?: (float) $tech->lng;
        $distanceKm = ($order->lat && $order->lng && $techLat && $techLng)
            ? self::calculateDistance($techLat, $techLng, (float) $order->lat, (float) $order->lng)
            : null;

        $wasEditing = ServiceOrderOffer::where('order_id', $order->id)
            ->where('technician_id', $tech->id)
            ->where('status', ServiceOrderOffer::STATUS_PENDING)
            ->exists();

        $offer = ServiceOrderOffer::updateOrCreate(
            [
                'order_id'      => $order->id,
                'technician_id' => $tech->id,
            ],
            [
                'proposed_price' => $priceInRial,
                'distance_km'    => $distanceKm,
                'status'         => ServiceOrderOffer::STATUS_PENDING,
                'accepted_at'    => null,
                'rejected_at'    => null,
            ]
        );

        $offer->load('technician');

        try {
            event(new ServiceOrderOfferSubmitted($offer, $wasEditing));
        } catch (\Throwable $e) {
            // Keep DB write successful even if WebSocket broadcaster is offline
        }

        $formatted = number_format($displayAmount);
        $this->closeOfferModal();

        $this->dispatch('notify', [
            'type' => 'success',
            'text' => $wasEditing
                ? "قیمت پیشنهادی شما به {$formatted} {$currencyLabel} به‌روزرسانی شد."
                : "پیشنهاد قیمت {$formatted} {$currencyLabel} برای مشتری ارسال شد.",
        ]);
    }

    public function withdrawOffer(int $orderId): void
    {
        $tech = Technician::find($this->technicianId);
        if (!$tech) {
            return;
        }

        $offer = ServiceOrderOffer::where('order_id', $orderId)
            ->where('technician_id', $tech->id)
            ->where('status', ServiceOrderOffer::STATUS_PENDING)
            ->first();

        if (!$offer) {
            return;
        }

        $offer->status = ServiceOrderOffer::STATUS_WITHDRAWN;
        $offer->save();

        try {
            event(new ServiceOrderOfferSubmitted($offer->load('technician'), true));
        } catch (\Throwable $e) {}

        $this->dispatch('notify', [
            'type' => 'info',
            'text' => 'پیشنهاد قیمت شما لغو شد.',
        ]);
    }

    private static function parseFormattedPrice(?string $raw): int
    {
        if ($raw === null || $raw === '') {
            return 0;
        }

        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $arabic  = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        $normalized = str_replace($persian, $english, $raw);
        $normalized = str_replace($arabic, $english, $normalized);
        $digits = preg_replace('/[^0-9]/', '', $normalized);

        return $digits !== '' ? (int) $digits : 0;
    }

    public function startRoute(int $orderId)
    {
        $order = ServiceOrder::find($orderId);
        if ($order) {
            $order->status = OrderStatus::EN_ROUTE;
            $order->en_route_at = now();
            $order->save();

            $this->dispatch('mission-route-started', [
                'orderId' => $order->id,
                'lat'     => (float) $order->lat,
                'lng'     => (float) $order->lng,
            ]);

            $this->dispatch('notify', [
                'type' => 'info',
                'text' => 'وضعیت به «در مسیر به سمت مشتری» تغییر یافت. مسیریابی فعال شد.',
            ]);
        }
    }

    public function markArrived(int $orderId)
    {
        $order = ServiceOrder::find($orderId);
        if ($order) {
            $order->status = OrderStatus::ARRIVED;
            $order->arrived_at = now();
            $order->save();

            app(FieldServiceWorkflowBridgeService::class)->triggerTechnicianArrived($order);

            $this->dispatch('mission-arrived', [
                'orderId' => $order->id,
                'lat'     => (float) $order->lat,
                'lng'     => (float) $order->lng,
            ]);

            $this->dispatch('notify', [
                'type' => 'success',
                'text' => 'اعلام حضور در محل مشتری ثبت و پیامک اطلاع‌رسانی ارسال گردید.',
            ]);
        }
    }

    public function completeOrder(int $orderId)
    {
        $order = ServiceOrder::find($orderId);
        if ($order) {
            $order->status = OrderStatus::COMPLETED;
            $order->completed_at = now();
            $order->save();

            $tech = Technician::find($this->technicianId);
            if ($tech) {
                $tech->increment('completed_orders_count');
                $tech->is_busy = false;
                $tech->save();
            }

            $this->dispatch('mission-completed');

            $this->dispatch('notify', [
                'type' => 'success',
                'text' => "ماموریت #{$order->order_number} با موفقیت خاتمه یافت و در سوابق امروز ثبت شد.",
            ]);
        }
    }

    public function openBackupModal(int $orderId)
    {
        $this->backupOrderId = $orderId;
        $this->showBackupModal = true;
    }

    public function submitBackupRequest()
    {
        if (!$this->backupOrderId) return;

        $order = ServiceOrder::find($this->backupOrderId);
        $tech = Technician::find($this->technicianId);

        if ($order && $tech) {
            $backup = BackupRequest::create([
                'order_id'              => $order->id,
                'primary_technician_id' => $tech->id,
                'reason'                => $this->backupReason,
                'notes'                 => $this->backupNotes,
                'status'                => 'pending',
                'requested_at'          => now(),
            ]);

            app(FieldServiceWorkflowBridgeService::class)->triggerBackupRequested($backup);

            $this->showBackupModal = false;
            $this->reset(['backupReason', 'backupNotes']);

            $this->dispatch('notify', [
                'type' => 'success',
                'text' => 'درخواست اعزام تکنسین کمکی در رادار ارسال شد.',
            ]);
        }
    }

    public function openCancelModal(): void
    {
        $this->cancelAction = 'redispatch';
        $this->cancelReason = 'vehicle_breakdown';
        $this->cancelNote = '';
        $this->showCancelModal = true;
    }

    public function closeCancelModal(): void
    {
        $this->showCancelModal = false;
    }

    public function confirmTechnicianCancel(): void
    {
        $tech = Technician::find($this->technicianId);
        if (!$tech) {
            return;
        }

        $order = ServiceOrder::where('technician_id', $tech->id)
            ->whereIn('status', [
                OrderStatus::ACCEPTED,
                OrderStatus::EN_ROUTE,
            ])
            ->latest()
            ->first();

        if (!$order) {
            $this->showCancelModal = false;
            return;
        }

        $reasons = ServiceOrder::technicianCancellationReasons();
        $reasonTitle = $reasons[$this->cancelReason] ?? 'انصراف تکنسین';
        $fullNote = $reasonTitle . (!empty($this->cancelNote) ? ' - ' . trim($this->cancelNote) : '');

        if ($this->cancelAction === 'redispatch') {
            // 1. Release technician and re-queue order in radar for other technicians
            $order->technician_id = null;
            $order->status = OrderStatus::SEARCHING;
            $order->dispatched_at = now();
            $meta = $order->meta ?? [];
            $meta['unassigned_history'][] = [
                'technician_id'   => $tech->id,
                'technician_name' => $tech->full_name,
                'reason'          => $fullNote,
                'at'              => now()->toIso8601String(),
            ];
            $order->meta = $meta;
            $order->save();

            $tech->is_busy = false;
            $tech->save();

            $this->previewOrderId = null;
            $this->showCancelModal = false;

            // Clear route line and focus on map
            $this->dispatch('mission-cancelled-by-admin');

            $this->dispatch('notify', [
                'type' => 'info',
                'text' => "ماموریت #{$order->order_number} از کارتابل شما آزاد و مجدداً به رادار همکاران واگذار شد.",
            ]);
        } else {
            // 2. Full cancellation
            $order->status = OrderStatus::CANCELLED;
            $order->cancelled_at = now();
            $order->cancellation_reason = "لغو توسط تکنسین: {$fullNote}";
            $meta = $order->meta ?? [];
            $meta['cancelled_by'] = 'technician';
            $meta['cancel_reason_key'] = $this->cancelReason;
            $order->meta = $meta;
            $order->save();

            $tech->is_busy = false;
            $tech->save();

            $this->previewOrderId = null;
            $this->showCancelModal = false;

            $this->dispatch('mission-cancelled-by-admin');

            $this->dispatch('notify', [
                'type' => 'warning',
                'text' => "سفارش #{$order->order_number} به عنوان لغو نهایی ثبت گردید.",
            ]);
        }
    }

    private static function calculateDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371; // km
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon / 2) * sin($dLon / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return round($earthRadius * $c, 1);
    }

    public function render()
    {
        $tech = $this->technicianId ? Technician::find($this->technicianId) : null;

        $availableMissions = collect();
        $activeMission = null;
        $previewOrder = $this->previewOrderId ? ServiceOrder::with(['client', 'category'])->find($this->previewOrderId) : null;

        if ($tech) {
            // Only search for available missions if technician is online
            if ($tech->is_online) {
                $techCategoryIds = $tech->categories()->pluck('field_service_categories.id')->toArray();

                $query = ServiceOrder::whereIn('status', [OrderStatus::SEARCHING, OrderStatus::DISPATCHED])
                    ->whereNull('technician_id')
                    ->with(['client', 'category'])
                    ->latest();

                if (!empty($this->dismissedOrderIds)) {
                    $query->whereNotIn('id', $this->dismissedOrderIds);
                }

                if (!empty($techCategoryIds)) {
                    $query->whereIn('category_id', $techCategoryIds);
                }

                $techLat = $this->liveLat ?: ((float) $tech->lat ?: 36.5444);
                $techLng = $this->liveLng ?: ((float) $tech->lng ?: 52.6780);
                $hasTechCoords = ($this->liveLat && $this->liveLng) || ($tech->lat && $tech->lng);
                $maxRadius = (int) ($tech->operational_radius_km ?: \Modules\FieldService\App\Models\FieldServiceSetting::get('default_technician_radius_km', 25));

                if ($hasTechCoords) {
                    // Bounding box pre-filter around live GPS position (approx. 1 deg lat ~= 111km)
                    $latDelta = ($maxRadius / 111.0) * 1.35;
                    $lngDelta = ($maxRadius / max(10.0, 111.0 * cos(deg2rad($techLat)))) * 1.35;

                    $query->where(function ($q) use ($techLat, $techLng, $latDelta, $lngDelta, $tech) {
                        $q->where(function ($geo) use ($techLat, $techLng, $latDelta, $lngDelta) {
                            $geo->whereBetween('lat', [$techLat - $latDelta, $techLat + $latDelta])
                                ->whereBetween('lng', [$techLng - $lngDelta, $techLng + $lngDelta]);
                        })->orWhere(function ($noGeo) use ($tech) {
                            $noGeo->where(function ($n) {
                                $n->whereNull('lat')->orWhereNull('lng');
                            });
                            if (!empty($tech->city)) {
                                $noGeo->where(function ($c) use ($tech) {
                                    $c->where('city', $tech->city)->orWhereNull('city');
                                });
                            }
                        });
                    });
                } elseif (!empty($tech->city)) {
                    $query->where(function ($q) use ($tech) {
                        $q->where('city', $tech->city)
                          ->orWhereNull('city');
                    });
                }

                $availableMissions = $query->take(40)->get();

                $availableMissions = $availableMissions->map(function ($order) use ($techLat, $techLng) {
                    if ($order->lat && $order->lng) {
                        $order->distance_km = self::calculateDistance($techLat, $techLng, (float) $order->lat, (float) $order->lng);
                    } else {
                        $order->distance_km = null;
                    }
                    return $order;
                })->filter(function ($order) use ($maxRadius) {
                    return is_null($order->distance_km) || $order->distance_km <= $maxRadius;
                })->sortByDesc(function ($order) {
                    return $order->created_at?->timestamp ?? $order->id;
                })->take(12)->values();
            }

            $activeMission = ServiceOrder::where('technician_id', $tech->id)
                ->whereIn('status', [
                    OrderStatus::ACCEPTED,
                    OrderStatus::EN_ROUTE,
                    OrderStatus::ARRIVED,
                    OrderStatus::IN_PROGRESS,
                    OrderStatus::INVOICE_PENDING
                ])
                ->with(['client', 'category', 'invoice.items'])
                ->latest()
                ->first();
        }

        $activeDist = null;
        $activeEta = null;
        if ($activeMission && $activeMission->lat && $activeMission->lng) {
            $tLat = (float) ($tech?->lat ?: 36.5444);
            $tLng = (float) ($tech?->lng ?: 52.6780);
            $routeData = app(\Modules\FieldService\App\Services\RoutingService::class)->getRoute(
                $tLat,
                $tLng,
                (float) $activeMission->lat,
                (float) $activeMission->lng
            );
            $activeDist = $routeData['distance_km'] ?? null;
            $activeEta = $routeData['eta_minutes'] ?? null;
            $activeMission->distance_km = $activeDist;
            $activeMission->eta_minutes = $activeEta;
        }

        $missionsPayload = $availableMissions->map(function ($m) {
            return [
                'id'            => $m->id,
                'order_number'  => $m->order_number,
                'lat'           => (float) $m->lat,
                'lng'           => (float) $m->lng,
                'is_emergency'  => (bool) $m->is_emergency,
                'category_name' => $m->category?->name ?: 'سفارش',
                'customer_name' => $m->customer_name,
                'distance_km'   => $m->distance_km ?? null,
            ];
        })->values()->toArray();

        // Synchronize outer Alpine peek bar and Leaflet map with latest mission state & markers
        $this->dispatch('active-mission-state-changed', [
            'hasActiveMission' => (bool) $activeMission,
            'title'            => $activeMission ? ($activeMission->category?->name ?: $activeMission->customer_name) : '',
            'status'           => $activeMission ? $activeMission->status->label() : '',
            'statusCode'       => $activeMission ? $activeMission->status->value : '',
            'city'             => $activeMission ? $activeMission->city : '',
            'customerName'     => $activeMission ? $activeMission->customer_name : '',
            'customerPhone'    => $activeMission ? $activeMission->customer_phone : '',
            'destLat'          => $activeMission ? (float) $activeMission->lat : null,
            'destLng'          => $activeMission ? (float) $activeMission->lng : null,
            'distanceKm'       => $activeDist,
            'etaMinutes'       => $activeEta,
            'etaText'          => $activeEta ? ('حدود ' . $activeEta . ' دقیقه') : '',
            'availableCount'   => $availableMissions->count(),
            'missions'         => $missionsPayload,
        ]);

        $myPendingOffers = collect();
        if ($tech && $availableMissions->isNotEmpty()) {
            $myPendingOffers = ServiceOrderOffer::where('technician_id', $tech->id)
                ->whereIn('order_id', $availableMissions->pluck('id')->all())
                ->where('status', ServiceOrderOffer::STATUS_PENDING)
                ->get()
                ->keyBy('order_id');
        }

        $offerOrder = ($this->showOfferModal && $this->offerOrderId)
            ? ServiceOrder::with('category')->find($this->offerOrderId)
            : null;
        $offerBaseDisplayFee = ($offerOrder && $offerOrder->category && $offerOrder->category->base_labor_fee)
            ? FieldServiceSetting::fromRial((int) $offerOrder->category->base_labor_fee)
            : null;
        $currencyLabel = FieldServiceSetting::getSystemCurrencyLabel();

        return view('fieldservice::livewire.technician.mission-feed', [
            'tech'                          => $tech,
            'availableMissions'             => $availableMissions,
            'activeMission'                 => $activeMission,
            'previewOrder'                  => $previewOrder,
            'myPendingOffers'               => $myPendingOffers,
            'offerOrder'                    => $offerOrder,
            'offerBaseDisplayFee'           => $offerBaseDisplayFee,
            'currencyLabel'                 => $currencyLabel,
            'activeRadiusKm'                => $tech ? (int) ($tech->operational_radius_km ?: FieldServiceSetting::get('default_technician_radius_km', 25)) : 25,
            'technicianCancellationReasons' => ServiceOrder::technicianCancellationReasons(),
        ]);
    }
}
