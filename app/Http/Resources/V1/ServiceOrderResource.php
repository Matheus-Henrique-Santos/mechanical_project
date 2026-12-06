<?php

namespace App\Http\Resources\V1;

use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A service order, where the car is in the yard and what it costs.
 * Expects customer, vehicle, mechanic and items loaded.
 *
 * @mixin ServiceOrder
 */
class ServiceOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $totals = $this->totals();

        return [
            'id' => $this->id,
            'number' => $this->formattedNumber(),
            'status' => ['code' => $this->status->value, 'label' => $this->status->label()],
            'customer' => ['id' => $this->customer->id, 'name' => $this->customer->name],
            'vehicle' => VehicleResource::summary($this->vehicle),
            'mechanic' => $this->mechanic !== null ? ['id' => $this->mechanic->id, 'name' => $this->mechanic->name] : null,
            'quote_id' => $this->quote_id,
            'mileage' => $this->mileage,
            'complaint' => $this->complaint,
            'items' => $this->items->map(fn (ServiceOrderItem $item): array => [
                'id' => $item->id,
                'kind' => $item->kind->value,
                'description' => $item->description,
                'quantity' => $item->quantity->toDecimal(),
                'unit_price' => $item->unit_price,
                'discount' => $item->discount,
                'total' => $item->net(),
            ])->values()->all(),
            'subtotal' => $totals->subtotal(),
            'discount' => $totals->discount,
            'total' => $totals->total(),
            'started_at' => $this->started_at?->toIso8601String(),
            'ready_at' => $this->ready_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $this->cancellation_reason,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
