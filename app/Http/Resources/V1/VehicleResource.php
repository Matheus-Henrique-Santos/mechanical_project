<?php

namespace App\Http\Resources\V1;

use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A vehicle and who owns it. Expects customer loaded.
 *
 * @mixin Vehicle
 */
class VehicleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Vehicle $vehicle */
        $vehicle = $this->resource;

        return [
            ...self::summary($vehicle),
            'customer' => ['id' => $this->customer->id, 'name' => $this->customer->name],
            'mileage_recorded_at' => $this->mileage_recorded_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }

    /**
     * The vehicle on its own, as nested in customers.
     *
     * @return array{id: int, plate: string, plate_formatted: string, brand: string, model: string, model_year: int|null, color: string|null, mileage: int|null}
     */
    public static function summary(Vehicle $vehicle): array
    {
        return [
            'id' => $vehicle->id,
            'plate' => $vehicle->plate,
            'plate_formatted' => $vehicle->licensePlate()->formatted(),
            'brand' => $vehicle->brand,
            'model' => $vehicle->model,
            'model_year' => $vehicle->model_year,
            'color' => $vehicle->color,
            'mileage' => $vehicle->mileage,
        ];
    }
}
