<?php

namespace App\Livewire\Customers;

use App\Enums\CustomerType;
use App\Exceptions\MileageWentBackwards;
use App\Livewire\Concerns\ShowsFeedback;
use App\Livewire\Forms\CustomerForm;
use App\Livewire\Forms\VehicleForm;
use App\Models\Customer;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A customer's page: contact details and the vehicles they bring in, with the
 * odometer history the service orders rely on, and their latest orders.
 */
class CustomerProfile extends Component
{
    use ShowsFeedback;

    /** The page lists this many orders at most, newest first. */
    public const ORDER_HISTORY = 10;

    #[Locked]
    public Customer $customer;

    public CustomerForm $customerForm;

    public VehicleForm $vehicleForm;

    /** Which modal is open: "customer", "vehicle", "mileage" or null. */
    public ?string $modal = null;

    #[Locked]
    public ?int $mileageVehicleId = null;

    public string $mileage = '';

    public bool $confirmDecrease = false;

    public ?string $mileageWarning = null;

    public function editCustomer(): void
    {
        Gate::authorize('manage-customers');

        $this->customerForm->edit($this->customer);
        $this->modal = 'customer';
    }

    public function saveCustomer(): void
    {
        Gate::authorize('manage-customers');

        // Always this page's customer, whatever state the form arrived in.
        $this->customerForm->customer = $this->customer;
        $this->customer = $this->customerForm->persist();
        $this->closeModal();
        $this->say('Dados do cliente atualizados.');
    }

    public function addVehicle(): void
    {
        Gate::authorize('manage-customers');

        $this->vehicleForm->blank();
        $this->modal = 'vehicle';
    }

    public function editVehicle(int $id): void
    {
        Gate::authorize('manage-customers');

        $this->vehicleForm->edit($this->findVehicle($id));
        $this->modal = 'vehicle';
    }

    public function saveVehicle(): void
    {
        Gate::authorize('manage-customers');

        $isNew = $this->vehicleForm->vehicle === null;
        $vehicle = $this->vehicleForm->persist($this->customer);

        $this->closeModal();
        $this->say(($isNew ? 'Veículo ' : 'Dados do veículo ').$vehicle->licensePlate()->formatted().($isNew ? ' cadastrado.' : ' atualizados.'));
    }

    public function openMileage(int $id): void
    {
        Gate::authorize('manage-customers');

        $vehicle = $this->findVehicle($id);
        $this->mileageVehicleId = $vehicle->id;
        $this->mileage = '';
        $this->confirmDecrease = false;
        $this->mileageWarning = null;
        $this->resetErrorBag();
        $this->modal = 'mileage';
    }

    public function saveMileage(): void
    {
        Gate::authorize('manage-customers');

        $this->validate(
            ['mileage' => ['required', 'integer', 'between:0,2000000']],
            [
                'mileage.between' => 'Informe uma quilometragem de 0 a 2.000.000 km.',
                'mileage.*' => 'Informe a quilometragem em números inteiros.',
            ],
        );

        $vehicle = $this->findVehicle((int) $this->mileageVehicleId);

        try {
            $vehicle->recordMileage((int) $this->mileage, $this->confirmDecrease);
        } catch (MileageWentBackwards $backwards) {
            $this->mileageWarning = $backwards->getMessage();

            return;
        }

        $vehicle->save();

        $this->closeModal();
        $this->say('Quilometragem de '.$vehicle->licensePlate()->formatted().' atualizada para '.number_format((int) $vehicle->mileage, 0, ',', '.').' km.');
    }

    public function closeModal(): void
    {
        $this->modal = null;
        $this->mileageVehicleId = null;
        $this->mileageWarning = null;
        $this->confirmDecrease = false;
        $this->customerForm->blank();
        $this->vehicleForm->blank();
        $this->resetErrorBag();
    }

    public function render(): View
    {
        $vehicles = $this->customer->vehicles()->orderBy('plate')->get();
        /** @var User $user */
        $user = auth()->user();

        $orders = ServiceOrder::query()
            ->visibleTo($user)
            ->where('customer_id', $this->customer->id)
            ->with(['vehicle', 'items'])
            ->orderByDesc('number')
            ->limit(self::ORDER_HISTORY + 1)
            ->get();

        return view('livewire.customers.customer-profile', [
            'vehicles' => $vehicles,
            'warranties' => $this->activeWarranties($vehicles),
            'orders' => $orders->take(self::ORDER_HISTORY),
            'moreOrders' => $orders->count() > self::ORDER_HISTORY,
            'showTotals' => $user->can('receive-payments'),
            'types' => CustomerType::options(),
            'canManage' => Gate::allows('manage-customers'),
        ]);
    }

    /**
     * Service lines still under warranty, by vehicle id: one query, then the mileage
     * limit checked against each car's current odometer.
     *
     * @param  EloquentCollection<int, Vehicle>  $vehicles
     * @return array<int, list<ServiceOrderItem>>
     */
    private function activeWarranties(EloquentCollection $vehicles): array
    {
        if ($vehicles->isEmpty()) {
            return [];
        }

        $today = Carbon::today();
        $mileage = $vehicles->pluck('mileage', 'id')->all();
        $warranties = [];

        $items = ServiceOrderItem::query()
            ->select('service_order_items.*', 'service_orders.vehicle_id', 'service_orders.number as order_number')
            ->join('service_orders', 'service_orders.id', '=', 'service_order_items.service_order_id')
            ->whereIn('service_orders.vehicle_id', $vehicles->modelKeys())
            ->where(fn ($query) => $query->whereNotNull('service_order_items.warranty_until')->orWhereNotNull('service_order_items.warranty_until_km'))
            ->where(fn ($query) => $query->whereNull('service_order_items.warranty_until')->orWhere('service_order_items.warranty_until', '>=', $today->toDateString()))
            ->orderBy('service_order_items.warranty_until')
            ->orderBy('service_order_items.id')
            ->get();

        foreach ($items as $item) {
            $vehicleId = (int) $item->getAttribute('vehicle_id');

            if ($item->warrantyActive($today, $mileage[$vehicleId] ?? null)) {
                $warranties[$vehicleId][] = $item;
            }
        }

        return $warranties;
    }

    /**
     * Ids arrive from the browser: only vehicles of this customer (and so of this workshop) are found.
     */
    private function findVehicle(int $id): Vehicle
    {
        return $this->customer->vehicles()->findOrFail($id);
    }
}
