<?php

namespace App\Http\Resources\V1;

use App\Models\Quote;
use App\Models\QuoteItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A quote with its lines and totals. Expects customer, vehicle and items loaded.
 *
 * @mixin Quote
 */
class QuoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $totals = $this->totals();
        $status = $this->effectiveStatus();

        return [
            'id' => $this->id,
            'number' => $this->formattedNumber(),
            'status' => ['code' => $status->value, 'label' => $status->label()],
            'customer' => ['id' => $this->customer->id, 'name' => $this->customer->name],
            'vehicle' => VehicleResource::summary($this->vehicle),
            'mileage' => $this->mileage,
            'valid_until' => $this->valid_until->toDateString(),
            'notes' => $this->notes,
            'items' => $this->items->map(fn (QuoteItem $item): array => [
                'id' => $item->id,
                'kind' => $item->kind->value,
                'catalog_id' => $item->part_id ?? $item->service_id,
                'description' => $item->description,
                'quantity' => $item->quantity->toDecimal(),
                'unit_price' => $item->unit_price,
                'discount' => $item->discount,
                'total' => $item->net(),
                'approved' => $item->approved,
            ])->values()->all(),
            'subtotal' => $totals->subtotal(),
            'discount' => $totals->discount,
            'total' => $totals->total(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'decided_at' => $this->decided_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
