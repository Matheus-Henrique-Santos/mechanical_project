<?php

namespace App\Livewire\Forms;

use App\Models\Service;
use App\Rules\ValidMoney;
use App\Support\Money;
use Closure;
use Livewire\Form;

class ServiceForm extends Form
{
    public ?Service $service = null;

    public string $name = '';

    public string $price = '';

    public string $minutes = '60';

    public function edit(Service $service): void
    {
        $this->resetErrorBag();
        $this->service = $service;
        $this->name = $service->name;
        $this->price = $service->price->toInput();
        $this->minutes = (string) $service->standard_minutes;
    }

    public function blank(): void
    {
        $this->resetErrorBag();
        $this->reset();
    }

    public function persist(): Service
    {
        $this->name = (string) preg_replace('/\s+/u', ' ', trim($this->name));
        $this->validate();

        $service = $this->service ?? new Service;
        $service->fill([
            'name' => $this->name,
            'price' => Money::parse($this->price),
            'standard_minutes' => (int) $this->minutes,
        ])->save();

        return $service;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:120', function (string $attribute, mixed $value, Closure $fail): void {
                $taken = Service::query()
                    ->whereRaw('lower(name) = ?', [mb_strtolower($this->name)])
                    ->when($this->service, fn ($query, Service $service) => $query->whereKeyNot($service->id))
                    ->exists();

                if ($taken) {
                    $fail('Já existe um serviço com este nome no catálogo.');
                }
            }],
            'price' => ['required', new ValidMoney],
            'minutes' => ['required', 'integer', 'between:1,6000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do serviço.',
            'name.min' => 'O nome precisa ter pelo menos :min caracteres.',
            'name.max' => 'Use no máximo :max caracteres.',
            'price.required' => 'Informe o preço cobrado do cliente.',
            'minutes.*' => 'Informe o tempo padrão em minutos (de 1 a 6000).',
        ];
    }
}
