<?php

namespace Modules\FieldService\App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\FieldService\App\Models\FieldServiceSetting;
use Modules\FieldService\App\Models\ServiceOrderOffer;

class ServiceOrderOfferSubmitted implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public ServiceOrderOffer $offer;
    public bool $isUpdated;

    public function __construct(ServiceOrderOffer $offer, bool $isUpdated = false)
    {
        $this->offer = $offer;
        $this->isUpdated = $isUpdated;
    }

    public function broadcastOn(): array
    {
        return [
            new Channel('orders.' . $this->offer->order_id),
            new Channel('fieldservice.fleet'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'ServiceOrderOfferSubmitted';
    }

    public function broadcastWith(): array
    {
        $tech = $this->offer->technician;

        return [
            'offer_id'       => $this->offer->id,
            'order_id'       => $this->offer->order_id,
            'technician_id'  => $this->offer->technician_id,
            'proposed_price' => (int) $this->offer->proposed_price,
            'display_price'  => FieldServiceSetting::fromRial((int) $this->offer->proposed_price),
            'currency'       => FieldServiceSetting::getSystemCurrency(),
            'currency_label' => FieldServiceSetting::getSystemCurrencyLabel(),
            'distance_km'    => $this->offer->distance_km,
            'status'         => $this->offer->status,
            'is_updated'     => $this->isUpdated,
            'technician'     => $tech ? [
                'id'         => $tech->id,
                'full_name'  => $tech->full_name,
                'rating_avg' => $tech->rating_avg,
                'avatar_url' => $tech->resolveAvatarUrl(),
            ] : null,
            'timestamp'      => now()->toIso8601String(),
        ];
    }
}
