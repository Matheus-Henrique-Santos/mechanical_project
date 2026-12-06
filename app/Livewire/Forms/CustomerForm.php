<?php

namespace App\Livewire\Forms;

use App\Enums\ContactChannel;
use App\Enums\CustomerType;
use App\Models\Customer;
use App\Rules\ValidCnpj;
use App\Rules\ValidCpf;
use App\Support\Cnpj;
use App\Support\Cpf;
use Closure;
use Illuminate\Validation\Rule;
use Livewire\Form;

class CustomerForm extends Form
{
    public ?Customer $customer = null;

    public string $type = 'individual';

    public string $name = '';

    public string $document = '';

    public string $phone = '';

    public string $email = '';

    public string $preferredChannel = 'email';

    public string $notes = '';

    public function edit(Customer $customer): void
    {
        $this->resetErrorBag();
        $this->customer = $customer;
        $this->type = $customer->type->value;
        $this->name = $customer->name;
        $this->document = (string) $customer->formattedDocument();
        $this->phone = (string) $customer->formattedPhone();
        $this->email = (string) $customer->email;
        $this->preferredChannel = $customer->preferred_channel->value;
        $this->notes = (string) $customer->notes;
    }

    public function blank(): void
    {
        $this->resetErrorBag();
        $this->reset();
    }

    public function persist(): Customer
    {
        $this->name = trim($this->name);
        $this->email = mb_strtolower(trim($this->email));
        $this->validate();

        $customer = $this->customer ?? new Customer;
        $customer->fill([
            'type' => CustomerType::from($this->type),
            'name' => $this->name,
            'document' => $this->normalizedDocument(),
            'phone' => $this->normalizedPhone(),
            'email' => $this->email !== '' ? $this->email : null,
            'preferred_channel' => ContactChannel::from($this->preferredChannel),
            'notes' => trim($this->notes) !== '' ? trim($this->notes) : null,
        ])->save();

        return $customer;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $isCompany = $this->type === CustomerType::Company->value;

        return [
            'type' => ['required', Rule::enum(CustomerType::class)],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'document' => [
                'nullable', 'string',
                $isCompany ? new ValidCnpj : new ValidCpf,
                function (string $attribute, mixed $value, Closure $fail): void {
                    $document = $this->normalizedDocument();

                    $taken = $document !== null && Customer::query()
                        ->where('document', $document)
                        ->when($this->customer, fn ($query, Customer $customer) => $query->whereKeyNot($customer->id))
                        ->exists();

                    if ($taken) {
                        $fail('Já existe um cliente com este documento na oficina.');
                    }
                },
            ],
            'phone' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                $phone = $this->normalizedPhone();

                if ($phone !== null && preg_match('/^[1-9]{2}9?[2-9][0-9]{7}$/', $phone) !== 1) {
                    $fail('Informe o telefone com DDD, por exemplo (11) 98765-4321.');
                }
            }],
            'email' => ['nullable', 'email', 'max:120'],
            'preferredChannel' => ['required', Rule::enum(ContactChannel::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do cliente.',
            'name.min' => 'O nome precisa ter pelo menos :min caracteres.',
            'name.max' => 'Use no máximo :max caracteres.',
            'type.*' => 'Escolha pessoa física ou jurídica.',
            'email.email' => 'Informe um e-mail válido.',
            'preferredChannel.*' => 'Escolha e-mail ou WhatsApp.',
            'notes.max' => 'Use no máximo :max caracteres nas observações.',
        ];
    }

    private function normalizedDocument(): ?string
    {
        if (trim($this->document) === '') {
            return null;
        }

        return $this->type === CustomerType::Company->value ? Cnpj::normalize($this->document) : Cpf::normalize($this->document);
    }

    private function normalizedPhone(): ?string
    {
        $digits = (string) preg_replace('/\D/', '', $this->phone);

        return $digits !== '' ? $digits : null;
    }
}
