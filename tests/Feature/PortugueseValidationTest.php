<?php

use App\Models\User;
use App\Models\Workshop;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/**
 * @param  list<string>  $abilities
 */
function portugueseApiToken(array $abilities): string
{
    $owner = User::factory()->for(Workshop::factory()->create())->owner()->create();

    return $owner->createToken('Integração', $abilities)->plainTextToken;
}

it('names the missing fields of a quote in Portuguese', function () {
    $this->withToken(portugueseApiToken(['quotes:write']))
        ->postJson('/api/v1/quotes', [])
        ->assertUnprocessable()
        ->assertExactJson([
            'message' => 'Informe o campo cliente. (e mais 2 erros)',
            'errors' => [
                'customer_id' => ['Informe o campo cliente.'],
                'vehicle_id' => ['Informe o campo veículo.'],
                'items' => ['Informe ao menos um item.'],
            ],
        ]);
});

it('explains what is wrong in each quote line in Portuguese', function () {
    $errors = $this->withToken(portugueseApiToken(['quotes:write']))
        ->postJson('/api/v1/quotes', [
            'valid_days' => 91,
            'discount_cents' => -1,
            'items' => [
                ['type' => 'part', 'id' => 'abc'],
                ['type' => 'part', 'id' => 1, 'quantity' => 1, 'price' => 10],
            ],
        ])
        ->assertUnprocessable()
        ->json('errors');

    expect($errors)
        ->toHaveKey('valid_days', ['O campo validade em dias deve estar entre 1 e 90.'])
        ->toHaveKey('discount_cents', ['O campo desconto deve ser pelo menos 0.'])
        ->and($errors['items.0.id'])->toBe(['O campo código do item deve ser um número inteiro.'])
        ->and($errors['items.0.quantity'])->toBe(['Informe o campo quantidade.'])
        ->and($errors['items.1'])->toBe(['Cada item aceita só type, id, quantity e discount_cents.']);
});

it('refuses an unknown status filter in Portuguese', function () {
    $this->withToken(portugueseApiToken(['orders:read']))
        ->getJson('/api/v1/service-orders?status=flying')
        ->assertUnprocessable()
        ->assertJsonPath('message', 'O valor escolhido para status é inválido.');
});

it('has a Portuguese message for every validation rule used in the app', function () {
    $code = collect(File::allFiles(app_path()))->map(fn ($file) => $file->getContents())->implode("\n");

    $missing = collect(Lang::get('validation', [], 'en'))->keys()
        ->filter(fn (string $rule) => preg_match("/'".preg_quote($rule, '/')."(:[^']*)?'|Rule::".str($rule)->camel()."\(/", $code) === 1)
        ->reject(fn (string $rule) => Lang::hasForLocale("validation.{$rule}", 'pt_BR'))
        ->values()->all();

    expect($missing)->toBe([]);
});
