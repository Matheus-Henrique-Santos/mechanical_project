<?php

namespace App\Http\Resources\V1;

use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A customer with their vehicles. Expects vehicles loaded.
 *
 * @mixin Customer
 */
class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => ['code' => $this->type->value, 'label' => $this->type->label()],
            'name' => $this->name,
            'document' => $this->formattedDocument(),
            'phone' => $this->formattedPhone(),
            'email' => $this->email,
            'vehicles' => $this->vehicles->map(fn (Vehicle $vehicle): array => VehicleResource::summary($vehicle))->values()->all(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
