<?php

namespace App\Http\Requests\Api;

use App\Models\Part;
use App\Models\Service;
use App\Tenancy\CurrentWorkshop;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A draft quote sent by an integration. Customer, vehicle and catalog ids are checked
 * inside the token's workshop, so another workshop's id fails exactly like one that
 * does not exist.
 */
class StoreQuoteRequest extends FormRequest
{
    public const MAX_ITEMS = 50;

    /** "2", "1.5", "0.125": up to 3 decimals, like the quantity columns. */
    private const QUANTITY_PATTERN = '/^\d{1,9}(\.\d{1,3})?$/';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $workshopId = app(CurrentWorkshop::class)->id();

        return [
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('workshop_id', $workshopId)],
            'vehicle_id' => [
                'required',
                'integer',
                Rule::exists('vehicles', 'id')->where('workshop_id', $workshopId)->where('customer_id', $this->integer('customer_id')),
            ],
            'valid_days' => ['nullable', 'integer', 'between:1,90'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'discount_cents' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*' => ['required', 'array:type,id,quantity,discount_cents'],
            'items.*.type' => ['required', 'string', Rule::in(['part', 'service'])],
            'items.*.id' => ['required', 'integer'],
            'items.*.quantity' => ['required', function (string $attribute, mixed $value, Closure $fail): void {
                if ((! is_string($value) && ! is_int($value) && ! is_float($value)) || preg_match(self::QUANTITY_PATTERN, (string) $value) !== 1) {
                    $fail('A quantidade deve ser um número positivo com até 3 casas decimais (ex.: 2 ou 1.5).');
                }
            }],
            'items.*.discount_cents' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
        ];
    }

    /**
     * Catalog ids are looked up through the models, so the workshop scope applies.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var array<int, array{type: string, id: int|string}> $items */
                $items = $this->input('items', []);

                $parts = Part::query()->whereKey(collect($items)->where('type', 'part')->pluck('id')->map(fn ($id): int => (int) $id)->all())->pluck('id')->all();
                $services = Service::query()->whereKey(collect($items)->where('type', 'service')->pluck('id')->map(fn ($id): int => (int) $id)->all())->pluck('id')->all();

                foreach ($items as $index => $item) {
                    $known = $item['type'] === 'part' ? $parts : $services;

                    if (! in_array((int) $item['id'], $known, true)) {
                        $validator->errors()->add("items.{$index}.id", $item['type'] === 'part' ? 'Peça não encontrada no catálogo.' : 'Serviço não encontrado no catálogo.');
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_id.exists' => 'Cliente não encontrado.',
            'vehicle_id.exists' => 'Veículo não encontrado para este cliente.',
            'items.required' => 'Informe ao menos um item.',
            'items.*.array' => 'Cada item aceita só type, id, quantity e discount_cents.',
            'items.*.type.in' => 'O tipo do item deve ser part ou service.',
        ];
    }
}
