<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ServiceOrderStatus;
use App\Http\Resources\V1\ServiceOrderResource;
use App\Models\ServiceOrder;
use App\Support\LicensePlate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ServiceOrderController extends ApiController
{
    private const RELATIONS = ['customer', 'vehicle', 'mechanic', 'items'];

    /**
     * Newest first. ?plate answers the question customers actually ask ("is my car ready?").
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(ServiceOrderStatus::class)],
            'plate' => ['nullable', 'string', 'max:10'],
        ]);

        $plate = $filters['plate'] ?? null;

        if (is_string($plate) && ! LicensePlate::isValid($plate)) {
            throw ValidationException::withMessages(['plate' => 'Placa inválida. Use o formato ABC1234 ou ABC1D23.']);
        }

        $orders = ServiceOrder::query()
            ->with(self::RELATIONS)
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when(is_string($plate), fn ($query) => $query->whereHas(
                'vehicle',
                fn ($vehicles) => $vehicles->where('plate_key', LicensePlate::fromString((string) $plate)->toMercosul()->value),
            ))
            ->orderByDesc('number')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return ServiceOrderResource::collection($orders);
    }

    public function show(ServiceOrder $serviceOrder): ServiceOrderResource
    {
        return new ServiceOrderResource($serviceOrder->load(self::RELATIONS));
    }
}
