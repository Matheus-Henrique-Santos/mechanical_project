<?php

use App\Enums\PartUnit;
use App\Enums\ServiceOrderStatus;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Quote;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Quotes\QuoteBook;
use App\ServiceOrders\ServiceOrderDesk;
use App\Support\Money;
use App\Support\Quantity;
use App\Tenancy\CurrentWorkshop;
use Illuminate\Support\Carbon;

/*
| Every test authenticates with a real token in the Authorization header, the way an
| integration does. Data is created up front: once a request authenticates, the
| guard keeps that user for the rest of the test.
*/

function torqueToken(User $user, array $abilities): string
{
    return $user->createToken('Integração de teste', $abilities)->plainTextToken;
}

beforeEach(function () {
    Carbon::setTestNow('2026-12-05 15:00');

    $this->workshop = Workshop::factory()->create(['name' => 'Oficina Pistão']);
    $this->owner = User::factory()->for($this->workshop)->owner()->create();
    $this->mechanic = User::factory()->for($this->workshop)->mechanic()->create(['name' => 'Otto']);

    $this->bruna = Customer::factory()->for($this->workshop)->create(['name' => 'Bruna Freitas']);
    $this->carlos = Customer::factory()->for($this->workshop)->create(['name' => 'Carlos Lima']);
    // Registered in the old format; the API finds it by the Mercosul version too.
    $this->argo = Vehicle::factory()->for($this->bruna)->create(['plate' => 'ABC1234', 'brand' => 'Fiat', 'model' => 'Argo', 'mileage' => 42_000]);
    $this->onix = Vehicle::factory()->for($this->carlos)->create(['plate' => 'XYZ9A87', 'brand' => 'Chevrolet', 'model' => 'Onix']);

    $this->oil = Part::factory()->for($this->workshop)->create(['sku' => 'OL-5W30', 'name' => 'Óleo 5W30', 'unit' => PartUnit::Litre, 'price' => Money::parse('60,00')]);
    $this->filter = Part::factory()->for($this->workshop)->create(['sku' => 'FL-001', 'name' => 'Filtro de óleo', 'price' => Money::parse('45,00')]);
    $this->labour = Service::factory()->for($this->workshop)->create(['name' => 'Troca de óleo', 'price' => Money::parse('80,00')]);
    $this->retired = Service::factory()->for($this->workshop)->inactive()->create(['name' => 'Serviço antigo']);

    [$this->order, $this->otherOrder] = app(CurrentWorkshop::class)->runAs($this->workshop, function () {
        $desk = app(ServiceOrderDesk::class);
        $order = $desk->openWalkIn($this->bruna, $this->argo, 'Barulho no freio', $this->owner);
        $desk->addService($order, $this->labour, Quantity::fromMilli(1000));
        $desk->assign($order, $this->mechanic);
        $desk->moveTo($order, ServiceOrderStatus::InProgress, $this->owner);

        return [$order, $desk->openWalkIn($this->carlos, $this->onix, null, $this->owner)];
    });

    $this->quote = app(CurrentWorkshop::class)->runAs($this->workshop, fn () => app(QuoteBook::class)->open($this->bruna, $this->argo, 7, $this->owner));

    // Another workshop, with a car of the same plate.
    $this->otherWorkshop = Workshop::factory()->create();
    $this->otherOwner = User::factory()->for($this->otherWorkshop)->owner()->create();
    $this->stranger = Customer::factory()->for($this->otherWorkshop)->create(['name' => 'Cliente Alheio']);
    $this->strangerCar = Vehicle::factory()->for($this->stranger)->create(['plate' => 'ABC1C34']);
    $this->foreignPart = Part::factory()->for($this->otherWorkshop)->create();
    $this->foreignOrder = app(CurrentWorkshop::class)->runAs($this->otherWorkshop, fn () => app(ServiceOrderDesk::class)->openWalkIn($this->stranger, $this->strangerCar, null, $this->otherOwner));
});

describe('authentication', function () {
    it('answers 401 in JSON without a token, even without an Accept header', function () {
        $this->get('/api/v1/customers')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Token ausente, inválido ou expirado.']);
    });

    it('ignores a browser session: the API only takes tokens', function () {
        $this->actingAs($this->owner)->getJson('/api/v1/customers')->assertUnauthorized();
    });

    it('refuses a revoked token', function () {
        $token = $this->owner->createToken('Revogado', ['customers:read']);
        $token->accessToken->delete();

        $this->withToken($token->plainTextToken)->getJson('/api/v1/customers')->assertUnauthorized();
    });

    it('refuses an expired token', function () {
        $plain = $this->owner->createToken('Velho', ['customers:read'], now()->subMinute())->plainTextToken;

        $this->withToken($plain)->getJson('/api/v1/customers')->assertUnauthorized();
    });

    it('refuses a token whose owner was deactivated, even if it survived somehow', function () {
        $plain = torqueToken($this->owner, ['customers:read']);
        // Bypasses the model event that revokes tokens, to prove the guard checks too.
        User::query()->whereKey($this->owner->id)->update(['deactivated_at' => now()]);

        $this->withToken($plain)->getJson('/api/v1/customers')->assertUnauthorized();
    });

    it('answers 403 when the token lacks the ability', function () {
        $plain = torqueToken($this->owner, ['customers:read']);

        $this->withToken($plain)->getJson('/api/v1/service-orders')->assertForbidden();
        $this->withToken($plain)->postJson('/api/v1/quotes', [])->assertForbidden();
    });

    it('limits each token to 60 requests a minute', function () {
        $plain = torqueToken($this->owner, ['customers:read']);

        for ($i = 0; $i < 60; $i++) {
            $this->withToken($plain)->getJson('/api/v1/customers?per_page=1')->assertOk();
        }

        $this->withToken($plain)->getJson('/api/v1/customers?per_page=1')->assertTooManyRequests();
    });
});

describe('customers', function () {
    it('lists the workshop customers with their vehicles, paginated', function () {
        $this->withToken(torqueToken($this->owner, ['customers:read']))
            ->getJson('/api/v1/customers?per_page=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.name', 'Bruna Freitas')
            ->assertJsonPath('data.0.vehicles.0.plate', 'ABC1234')
            ->assertJsonPath('data.0.vehicles.0.plate_formatted', 'ABC-1234')
            ->assertJsonMissing(['name' => 'Cliente Alheio']);
    });

    it('searches by name or plate', function () {
        $plain = torqueToken($this->owner, ['customers:read']);

        $this->withToken($plain)->getJson('/api/v1/customers?search=carlos')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Carlos Lima');
        $this->withToken($plain)->getJson('/api/v1/customers?search=XYZ9A87')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Carlos Lima');
    });

    it('404s on a customer of another workshop', function () {
        $plain = torqueToken($this->owner, ['customers:read']);

        $this->withToken($plain)->getJson("/api/v1/customers/{$this->bruna->id}")->assertOk()->assertJsonPath('data.name', 'Bruna Freitas');
        $this->withToken($plain)->getJson("/api/v1/customers/{$this->stranger->id}")->assertNotFound();
    });
});

describe('vehicles', function () {
    it('finds a car by plate in either format, inside the workshop only', function (string $typed) {
        $this->withToken(torqueToken($this->owner, ['vehicles:read']))
            ->getJson('/api/v1/vehicles?plate='.urlencode($typed))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->argo->id)
            ->assertJsonPath('data.0.customer.name', 'Bruna Freitas')
            ->assertJsonPath('data.0.mileage', 42_000);
    })->with(['ABC1234', 'abc-1234', 'ABC1C34']);

    it('rejects a malformed plate with 422', function () {
        $this->withToken(torqueToken($this->owner, ['vehicles:read']))
            ->getJson('/api/v1/vehicles?plate=12345')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('plate');
    });

    it('404s on a vehicle of another workshop', function () {
        $this->withToken(torqueToken($this->owner, ['vehicles:read']))
            ->getJson("/api/v1/vehicles/{$this->strangerCar->id}")
            ->assertNotFound();
    });
});

describe('service orders', function () {
    it('lists orders newest first with their stage, filtered by status and plate', function () {
        $plain = torqueToken($this->owner, ['orders:read']);

        $this->withToken($plain)->getJson('/api/v1/service-orders')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $this->otherOrder->id)
            ->assertJsonPath('data.1.status.code', 'in_progress')
            ->assertJsonPath('data.1.status.label', 'Em execução');

        $this->withToken($plain)->getJson('/api/v1/service-orders?status=open')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->otherOrder->id);
        $this->withToken($plain)->getJson('/api/v1/service-orders?plate=ABC1C34')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->order->id);
        $this->withToken($plain)->getJson('/api/v1/service-orders?status=flying')->assertUnprocessable()->assertJsonValidationErrors('status');
    });

    it('shows one order with mechanic, items and totals in cents', function () {
        $this->withToken(torqueToken($this->owner, ['orders:read']))
            ->getJson("/api/v1/service-orders/{$this->order->id}")
            ->assertOk()
            ->assertJsonPath('data.number', $this->order->formattedNumber())
            ->assertJsonPath('data.mechanic.name', 'Otto')
            ->assertJsonPath('data.complaint', 'Barulho no freio')
            ->assertJsonPath('data.items.0.description', 'Troca de óleo')
            ->assertJsonPath('data.items.0.quantity', '1.000')
            ->assertJsonPath('data.total.cents', 8000)
            ->assertJsonPath('data.total.formatted', 'R$ 80,00');
    });

    it('404s on an order of another workshop', function () {
        $this->withToken(torqueToken($this->owner, ['orders:read']))
            ->getJson("/api/v1/service-orders/{$this->foreignOrder->id}")
            ->assertNotFound();
    });
});

describe('quotes', function () {
    it('gives the customer 7 days when valid_days is null', function () {
        $this->withToken(torqueToken($this->owner, ['quotes:write', 'quotes:read']))
            ->postJson('/api/v1/quotes', [
                'customer_id' => $this->bruna->id,
                'vehicle_id' => $this->argo->id,
                'valid_days' => null,
                'items' => [['type' => 'service', 'id' => $this->labour->id, 'quantity' => 1]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.valid_until', '2026-12-12');
    });

    it('creates a draft quote with lines, discounts and totals', function () {
        $response = $this->withToken(torqueToken($this->owner, ['quotes:write', 'quotes:read']))
            ->postJson('/api/v1/quotes', [
                'customer_id' => $this->bruna->id,
                'vehicle_id' => $this->argo->id,
                'valid_days' => 10,
                'notes' => 'Pedido pelo site',
                'discount_cents' => 1000,
                'items' => [
                    ['type' => 'part', 'id' => $this->oil->id, 'quantity' => '3.5'],
                    ['type' => 'part', 'id' => $this->filter->id, 'quantity' => 1, 'discount_cents' => 500],
                    ['type' => 'service', 'id' => $this->labour->id, 'quantity' => 1],
                ],
            ]);

        $quote = Quote::withoutWorkshopScope()->latest('id')->firstOrFail();

        // 3,5 × 60,00 + (45,00 − 5,00) + 80,00 = 330,00; − 10,00 = 320,00.
        $response->assertCreated()
            ->assertHeader('Location', route('api.v1.quotes.show', $quote))
            ->assertJsonPath('data.status.code', 'draft')
            ->assertJsonPath('data.valid_until', '2026-12-15')
            ->assertJsonPath('data.mileage', 42_000)
            ->assertJsonPath('data.items.0.quantity', '3.500')
            ->assertJsonPath('data.items.0.total.cents', 21000)
            ->assertJsonPath('data.items.1.discount.cents', 500)
            ->assertJsonPath('data.subtotal.cents', 33000)
            ->assertJsonPath('data.discount.cents', 1000)
            ->assertJsonPath('data.total.cents', 32000);

        expect($quote->workshop_id)->toBe($this->workshop->id)
            ->and($quote->number)->toBe($this->quote->number + 1)
            ->and($quote->created_by)->toBe($this->owner->id)
            ->and($quote->items()->count())->toBe(3);

        $this->getJson($response->headers->get('Location'))->assertOk()->assertJsonPath('data.total.cents', 32000);
    });

    it('validates fields and ids inside the workshop', function (string $case, string $field) {
        $override = match ($case) {
            'foreign customer' => ['customer_id' => $this->stranger->id],
            'vehicle of another customer' => ['vehicle_id' => $this->onix->id],
            'foreign vehicle' => ['vehicle_id' => $this->strangerCar->id],
            'no items' => ['items' => []],
            'unknown type' => ['items' => [['type' => 'gift', 'id' => 1, 'quantity' => 1]]],
            'foreign part' => ['items' => [['type' => 'part', 'id' => $this->foreignPart->id, 'quantity' => 1]]],
            'negative quantity' => ['items' => [['type' => 'service', 'id' => $this->labour->id, 'quantity' => -1]]],
            'four decimals' => ['items' => [['type' => 'service', 'id' => $this->labour->id, 'quantity' => '1.0001']]],
            'validity too long' => ['valid_days' => 91],
        };

        $payload = array_replace([
            'customer_id' => $this->bruna->id,
            'vehicle_id' => $this->argo->id,
            'items' => [['type' => 'service', 'id' => $this->labour->id, 'quantity' => 1]],
        ], $override);

        $this->withToken(torqueToken($this->owner, ['quotes:write']))
            ->postJson('/api/v1/quotes', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    })->with([
        ['foreign customer', 'customer_id'],
        ['vehicle of another customer', 'vehicle_id'],
        ['foreign vehicle', 'vehicle_id'],
        ['no items', 'items'],
        ['unknown type', 'items.0.type'],
        ['foreign part', 'items.0.id'],
        ['negative quantity', 'items.0.quantity'],
        ['four decimals', 'items.0.quantity'],
        ['validity too long', 'valid_days'],
    ]);

    it('rejects lines the quote book refuses, leaving no quote and no number used', function (string $case, string $field) {
        $before = Quote::withoutWorkshopScope()->count();

        $payload = [
            'customer_id' => $this->bruna->id,
            'vehicle_id' => $this->argo->id,
            'items' => [
                ['type' => 'service', 'id' => $this->labour->id, 'quantity' => 1],
                match ($case) {
                    'inactive service' => ['type' => 'service', 'id' => $this->retired->id, 'quantity' => 1],
                    'half a filter' => ['type' => 'part', 'id' => $this->filter->id, 'quantity' => '0.5'],
                    'discount above the line' => ['type' => 'part', 'id' => $this->filter->id, 'quantity' => 1, 'discount_cents' => 4501],
                    'discount above the quote' => ['type' => 'part', 'id' => $this->filter->id, 'quantity' => 1],
                },
            ],
        ];

        if ($case === 'discount above the quote') {
            $payload['discount_cents'] = 99_999;
        }

        $this->withToken(torqueToken($this->owner, ['quotes:write']))
            ->postJson('/api/v1/quotes', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        expect(Quote::withoutWorkshopScope()->count())->toBe($before)
            ->and($this->workshop->fresh()->last_quote_number)->toBe($this->quote->number);
    })->with([
        ['inactive service', 'items.1'],
        ['half a filter', 'items.1'],
        ['discount above the line', 'items.1'],
        ['discount above the quote', 'discount_cents'],
    ]);

    it('404s on a quote of another workshop', function () {
        $foreign = app(CurrentWorkshop::class)->runAs($this->otherWorkshop, fn () => app(QuoteBook::class)->open($this->stranger, $this->strangerCar, 7));

        $plain = torqueToken($this->owner, ['quotes:read']);

        $this->withToken($plain)->getJson("/api/v1/quotes/{$this->quote->id}")->assertOk()->assertJsonPath('data.customer.name', 'Bruna Freitas');
        $this->withToken($plain)->getJson("/api/v1/quotes/{$foreign->id}")->assertNotFound();
    });
});
