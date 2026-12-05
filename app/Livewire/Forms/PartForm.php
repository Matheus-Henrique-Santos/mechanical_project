<?php

namespace App\Livewire\Forms;

use App\Enums\PartUnit;
use App\Models\Part;
use App\Rules\ValidMoney;
use App\Support\Money;
use Closure;
use Illuminate\Validation\Rule;
use Livewire\Form;

class PartForm extends Form
{
    public ?Part $part = null;

    public string $sku = '';

    public string $name = '';

    public string $cost = '';

    public string $price = '';

    public string $unit = 'un';

    public string $minimumStock = '0';

    public function edit(Part $part): void
    {
        $this->resetErrorBag();
        $this->part = $part;
        $this->sku = $part->sku;
        $this->name = $part->name;
        $this->cost = $part->cost->toInput();
        $this->price = $part->price->toInput();
        $this->unit = $part->unit->value;
        $this->minimumStock = str_replace('.', '', Part::formatQuantity($part->minimum_stock));
    }

    public function blank(): void
    {
        $this->resetErrorBag();
        $this->reset();
    }

    public function persist(): Part
    {
        $this->sku = Part::normalizeSku($this->sku);
        $this->name = (string) preg_replace('/\s+/u', ' ', trim($this->name));
        $this->minimumStock = trim($this->minimumStock) === '' ? '0' : trim($this->minimumStock);
        $this->validate();

        $part = $this->part ?? new Part;
        $part->fill([
            'sku' => $this->sku,
            'name' => $this->name,
            'cost' => Money::parse($this->cost),
            'price' => Money::parse($this->price),
            'unit' => PartUnit::from($this->unit),
            'minimum_stock' => str_replace(',', '.', $this->minimumStock),
        ])->save();

        return $part;
    }

    /** Selling price minus cost, live while typing; null until both amounts parse. */
    public function previewMargin(): ?Money
    {
        $cost = Money::tryParse($this->cost);
        $price = Money::tryParse($this->price);

        return $cost !== null && $price !== null ? $price->subtract($cost) : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9][A-Z0-9.\/-]*$/', function (string $attribute, mixed $value, Closure $fail): void {
                $taken = Part::query()
                    ->where('sku', $this->sku)
                    ->when($this->part, fn ($query, Part $part) => $query->whereKeyNot($part->id))
                    ->exists();

                if ($taken) {
                    $fail('Já existe uma peça com este código na oficina.');
                }
            }],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'cost' => ['required', new ValidMoney],
            'price' => ['required', new ValidMoney],
            'unit' => ['required', Rule::enum(PartUnit::class)],
            'minimumStock' => ['required', 'regex:/^\d{1,9}(,\d{1,3})?$/', function (string $attribute, mixed $value, Closure $fail): void {
                $unit = PartUnit::tryFrom($this->unit);

                if ($unit !== null && ! $unit->allowsFractions() && str_contains($this->minimumStock, ',')) {
                    $fail("Peças vendidas por {$unit->label()} não aceitam fração no estoque mínimo.");
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'sku.required' => 'Informe o código da peça.',
            'sku.max' => 'Use no máximo :max caracteres no código.',
            'sku.regex' => 'Use letras, números, ponto, barra ou hífen no código.',
            'name.required' => 'Informe o nome da peça.',
            'name.min' => 'O nome precisa ter pelo menos :min caracteres.',
            'name.max' => 'Use no máximo :max caracteres.',
            'cost.required' => 'Informe quanto a oficina paga pela peça.',
            'price.required' => 'Informe o preço cobrado do cliente.',
            'unit.*' => 'Escolha a unidade da peça.',
            'minimumStock.required' => 'Informe o estoque mínimo (pode ser 0).',
            'minimumStock.regex' => 'Informe o estoque mínimo como 4 ou 2,5.',
        ];
    }
}
