<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\VehicleResource;
use App\Models\Vehicle;
use App\Support\LicensePlate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class VehicleController extends ApiController
{
    /**
     * With ?plate, an exact lookup that ignores the format: ABC-1234 finds the car
     * registered as ABC1C34 (the same plate after the Mercosul conversion).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'plate' => ['nullable', 'string', 'max:10'],
        ]);

        $plate = $filters['plate'] ?? null;

        if (is_string($plate) && ! LicensePlate::isValid($plate)) {
            throw ValidationException::withMessages(['plate' => 'Placa inválida. Use o formato ABC1234 ou ABC1D23.']);
        }

        $vehicles = Vehicle::query()
            ->with('customer')
            ->when(is_string($plate), fn ($query) => $query->where('plate_key', LicensePlate::fromString((string) $plate)->toMercosul()->value))
            ->orderBy('plate')
            ->orderBy('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return VehicleResource::collection($vehicles);
    }

    public function show(Vehicle $vehicle): VehicleResource
    {
        return new VehicleResource($vehicle->load('customer'));
    }
}
