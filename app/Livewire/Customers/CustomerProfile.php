<?php

namespace App\Livewire\Customers;

use App\Enums\CustomerType;
use App\Exceptions\MileageWentBackwards;
use App\Livewire\Concerns\ShowsFeedback;
use App\Livewire\Forms\CustomerForm;
use App\Livewire\Forms\VehicleForm;
use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A customer's page: contact details and the vehicles they bring in, with the
 * odometer history the service orders will rely on.
 */
class CustomerProfile extends Component
{
    use ShowsFeedback;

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
            ['mileage.*' => 'Informe a quilometragem em números inteiros.'],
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
        return view('livewire.customers.customer-profile', [
            'vehicles' => $this->customer->vehicles()->orderBy('plate')->get(),
            'types' => CustomerType::options(),
            'canManage' => Gate::allows('manage-customers'),
        ]);
    }

    /**
     * Ids arrive from the browser: only vehicles of this customer (and so of this workshop) are found.
     */
    private function findVehicle(int $id): Vehicle
    {
        return $this->customer->vehicles()->findOrFail($id);
    }
}
