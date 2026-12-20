<?php

namespace App\Livewire\Forms;

use App\Models\Customer;
use App\Models\Vehicle;
use App\Rules\ValidLicensePlate;
use App\Support\LicensePlate;
use Closure;
use Livewire\Form;

class VehicleForm extends Form
{
    public ?Vehicle $vehicle = null;

    public string $plate = '';

    public string $brand = '';

    public string $model = '';

    public string $modelYear = '';

    public string $color = '';

    /** Only asked when registering: later readings go through recordMileage(). */
    public string $mileage = '';

    public function edit(Vehicle $vehicle): void
    {
        $this->resetErrorBag();
        $this->vehicle = $vehicle;
        $this->plate = $vehicle->licensePlate()->formatted();
        $this->brand = $vehicle->brand;
        $this->model = $vehicle->model;
        $this->modelYear = (string) $vehicle->model_year;
        $this->color = (string) $vehicle->color;
        $this->mileage = (string) $vehicle->mileage;
    }

    public function blank(): void
    {
        $this->resetErrorBag();
        $this->reset();
    }

    public function persist(Customer $owner): Vehicle
    {
        $this->brand = trim($this->brand);
        $this->model = trim($this->model);
        $this->color = trim($this->color);
        $this->validate();

        $vehicle = $this->vehicle ?? new Vehicle;

        // Only a new one: an edit left open must not bring back a car transferred meanwhile.
        if ($this->vehicle === null) {
            $vehicle->customer()->associate($owner);
        }

        $vehicle->setPlate($this->plate);
        $vehicle->fill([
            'brand' => $this->brand,
            'model' => $this->model,
            'model_year' => $this->modelYear !== '' ? (int) $this->modelYear : null,
            'color' => $this->color !== '' ? $this->color : null,
        ]);

        if ($this->vehicle === null && $this->mileage !== '') {
            $vehicle->recordMileage((int) $this->mileage);
        }

        $vehicle->save();

        return $vehicle;
    }

    /** The car with this plate, when it is registered under another customer of the workshop. */
    public function registeredUnderAnother(Customer $customer): ?Vehicle
    {
        $key = LicensePlate::tryFrom($this->plate)?->toMercosul()->value;

        return $key === null ? null : Vehicle::query()
            ->where('plate_key', $key)
            ->where('customer_id', '!=', $customer->id)
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'plate' => ['required', 'string', new ValidLicensePlate, function (string $attribute, mixed $value, Closure $fail): void {
                $key = LicensePlate::tryFrom($this->plate)?->toMercosul()->value;

                $taken = $key !== null && Vehicle::query()
                    ->where('plate_key', $key)
                    ->when($this->vehicle, fn ($query, Vehicle $vehicle) => $query->whereKeyNot($vehicle->id))
                    ->exists();

                if ($taken) {
                    $fail('Esta placa já está cadastrada na oficina (mesmo carro, no formato antigo ou Mercosul).');
                }
            }],
            'brand' => ['required', 'string', 'max:40'],
            'model' => ['required', 'string', 'max:60'],
            'modelYear' => ['nullable', 'integer', 'between:1950,'.(now()->year + 1)],
            'color' => ['nullable', 'string', 'max:30'],
            'mileage' => ['nullable', 'integer', 'between:0,2000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'plate.required' => 'Informe a placa.',
            'brand.required' => 'Informe a marca.',
            'model.required' => 'Informe o modelo.',
            'modelYear.*' => 'Informe um ano entre 1950 e '.(now()->year + 1).'.',
            'mileage.*' => 'Informe a quilometragem em números inteiros.',
            'brand.max' => 'Use no máximo :max caracteres.',
            'model.max' => 'Use no máximo :max caracteres.',
            'color.max' => 'Use no máximo :max caracteres.',
        ];
    }
}
