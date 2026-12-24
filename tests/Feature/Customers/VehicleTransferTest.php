<?php

use App\Customers\VehicleTransfer;
use App\Enums\ServiceOrderStatus;
use App\Exceptions\QuoteRuleViolation;
use App\Exceptions\ServiceOrderRuleViolation;
use App\Exceptions\VehicleTransferRefused;
use App\Livewire\Aftercare\ReminderBoard;
use App\Livewire\Customers\CustomerProfile;
use App\Models\Customer;
use App\Models\Quote;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\ServiceReminder;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Quotes\QuoteBook;
use App\ServiceOrders\ServiceOrderDesk;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow('2026-12-05 10:00');

    $this->workshop = Workshop::factory()->create();
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
    $this->seller = Customer::factory()->for($this->workshop)->create(['name' => 'Rita Lopes', 'email' => 'rita@example.com']);
    $this->buyer = Customer::factory()->for($this->workshop)->create(['name' => 'Bruno Dias', 'email' => 'bruno@example.com']);
    $this->car = Vehicle::factory()->for($this->seller)->create(['plate' => 'RIT4A21', 'brand' => 'Honda', 'model' => 'Fit', 'mileage' => 60_000]);
    $this->oilChange = Service::factory()->for($this->workshop)->create(['name' => 'Troca de óleo', 'warranty_days' => 365, 'revision_months' => 6]);
    $this->actingAs($this->advisor);
});

/** An oil change on the car, taken by its owner of the day. */
function oilChangeFor(object $test, Customer $owner, ServiceOrderStatus $until = ServiceOrderStatus::Delivered): ServiceOrder
{
    $desk = app(ServiceOrderDesk::class);
    $order = $desk->openWalkIn($owner, $test->car, null, $test->advisor);
    $desk->addService($order, $test->oilChange, Quantity::fromMilli(1000));

    foreach ([ServiceOrderStatus::InProgress, ServiceOrderStatus::Ready, ServiceOrderStatus::Delivered] as $status) {
        if ($order->status === $until) {
            break;
        }

        $desk->moveTo($order, $status, withBalance: true);
    }

    return $order;
}

function quoteFor(object $test, Customer $owner): Quote
{
    $book = app(QuoteBook::class);
    $quote = $book->open($owner, $test->car, 7, $test->advisor);
    $book->addService($quote, $test->oilChange, Quantity::fromMilli(1000), Money::zero());

    return $quote;
}

it('offers the transfer when the plate of a new vehicle belongs to another customer', function () {
    $order = oilChangeFor($this, $this->seller);

    Livewire::test(CustomerProfile::class, ['customer' => $this->buyer])
        ->call('addVehicle')
        ->assertDontSee('O carro mudou de dono?')
        // The old spelling of the same plate, and nothing else typed yet.
        ->set('vehicleForm.plate', 'rit-4021')
        ->call('saveVehicle')
        ->assertHasErrors('vehicleForm.plate')
        ->assertHasNoErrors(['vehicleForm.brand', 'vehicleForm.model'])
        ->assertSee(['O carro mudou de dono?', 'Honda Fit', 'Rita Lopes', 'Transferir para Bruno Dias'])
        ->call('transferVehicle')
        ->assertSet('modal', null)
        ->assertSet('notice', 'Honda Fit (RIT4A21) transferido. Os orçamentos e as ordens antigas continuam com Rita Lopes.')
        // The warranty is the car's.
        ->assertSee(['60.000 km', 'Garantias vigentes']);

    expect($this->car->fresh()->customer_id)->toBe($this->buyer->id)
        ->and($order->fresh()->customer_id)->toBe($this->seller->id);

    Livewire::test(CustomerProfile::class, ['customer' => $this->seller])
        ->assertSee(['Nenhum veículo cadastrado', 'OS '.$order->formattedNumber()]);
});

it('does not offer a car that already belongs to this customer', function () {
    Livewire::test(CustomerProfile::class, ['customer' => $this->seller])
        ->call('addVehicle')
        ->set('vehicleForm.plate', 'RIT4A21')
        ->call('saveVehicle')
        ->assertHasErrors('vehicleForm.plate')
        ->assertDontSee('O carro mudou de dono?');
});

it('transfers only what it offered, and only for who manages customers', function () {
    Livewire::test(CustomerProfile::class, ['customer' => $this->buyer])
        ->call('transferVehicle')
        ->assertNotFound();

    $this->actingAs(User::factory()->for($this->workshop)->mechanic()->create());
    Livewire::test(CustomerProfile::class, ['customer' => $this->buyer])
        ->call('transferVehicle')
        ->assertForbidden();

    expect($this->car->fresh()->customer_id)->toBe($this->seller->id);
});

it('keeps the car with its owner while there is an order in the shop', function (ServiceOrderStatus $status) {
    $order = oilChangeFor($this, $this->seller, $status);
    $refusal = "A OS {$order->formattedNumber()} deste carro ainda está aberta em nome de Rita Lopes. Entregue ou cancele a ordem antes de transferir.";

    Livewire::test(CustomerProfile::class, ['customer' => $this->buyer])
        ->set('vehicleForm.plate', 'RIT4A21')
        ->set('modal', 'vehicle')
        ->call('saveVehicle')
        ->call('transferVehicle')
        ->assertSet('modal', 'vehicle')
        ->assertSee($refusal)
        ->assertSet('transferProblemLink', [route('service-orders.show', $order), "Abrir a OS {$order->formattedNumber()}"])
        ->assertSeeHtml('href="'.route('service-orders.show', $order).'"');

    expect($this->car->fresh()->customer_id)->toBe($this->seller->id);
})->with([ServiceOrderStatus::Open, ServiceOrderStatus::InProgress, ServiceOrderStatus::Ready]);

it('links the refusal to the quote that holds the car, and forgets it with the modal', function () {
    $quote = quoteFor($this, $this->seller);
    app(QuoteBook::class)->send($quote);

    Livewire::test(CustomerProfile::class, ['customer' => $this->buyer])
        ->set('vehicleForm.plate', 'RIT4A21')
        ->set('modal', 'vehicle')
        ->call('saveVehicle')
        ->call('transferVehicle')
        ->assertSee('retire o orçamento para revisão')
        ->assertSeeHtml('href="'.route('quotes.show', $quote).'"')
        ->assertSee('Abrir o orçamento 000001')
        ->call('closeModal')
        ->assertSet('transferProblemLink', null);
});

it('waits for a quote the previous owner may still approve or turn into an order', function () {
    $transfers = app(VehicleTransfer::class);
    $book = app(QuoteBook::class);
    $quote = quoteFor($this, $this->seller);

    $book->send($quote);
    expect(fn () => $transfers->transfer($this->car, $this->buyer))
        ->toThrow(VehicleTransferRefused::class, 'O orçamento 000001 deste carro aguarda a resposta de Rita Lopes até 12/12/2026. Transfira depois da resposta ou do vencimento, ou retire o orçamento para revisão.');

    $book->answer($quote, [$quote->items->sole()->id => true], null, null);
    expect(fn () => $transfers->transfer($this->car, $this->buyer))->toThrow(VehicleTransferRefused::class, 'Rita Lopes aprovou o orçamento 000001');

    $desk = app(ServiceOrderDesk::class);
    $desk->cancel($desk->openFromQuote($quote, $this->advisor), 'Vendeu o carro', $this->advisor);
    $transfers->transfer($this->car, $this->buyer);

    expect($this->car->customer_id)->toBe($this->buyer->id)
        ->and($quote->fresh()->customer_id)->toBe($this->seller->id);
});

it('is not held by a draft or an expired quote, which cannot come back for who sold the car', function () {
    $draft = quoteFor($this, $this->seller);
    $sent = quoteFor($this, $this->seller);
    $book = app(QuoteBook::class);
    $book->send($sent);

    Carbon::setTestNow('2026-12-13 10:00');
    app(VehicleTransfer::class)->transfer($this->car, $this->buyer);

    expect(fn () => $book->send($draft))->toThrow(QuoteRuleViolation::class, 'Este carro foi transferido para outro cliente.')
        ->and(fn () => $book->redo($sent->fresh()))->toThrow(QuoteRuleViolation::class)
        ->and($draft->fresh()->isDraft())->toBeTrue()
        ->and(Quote::count())->toBe(2);
});

it('opens nothing for the previous owner from a screen loaded before the transfer', function () {
    $stale = Vehicle::query()->findOrFail($this->car->id);
    app(VehicleTransfer::class)->transfer($this->car, $this->buyer);

    expect($stale->customer_id)->toBe($this->seller->id)
        ->and(fn () => app(QuoteBook::class)->open($this->seller, $stale, 7))->toThrow(QuoteRuleViolation::class)
        ->and(fn () => app(ServiceOrderDesk::class)->openWalkIn($this->seller, $stale, null, $this->advisor, 70_000))->toThrow(ServiceOrderRuleViolation::class)
        ->and($this->car->fresh()->mileage)->toBe(60_000)
        ->and($this->workshop->fresh()->last_quote_number)->toBe(0);
});

it('does not bring the car back when an edit left open is saved', function () {
    $page = Livewire::test(CustomerProfile::class, ['customer' => $this->seller])
        ->call('editVehicle', $this->car->id)
        ->set('vehicleForm.color', 'Verde-limão');
    app(VehicleTransfer::class)->transfer($this->car, $this->buyer);

    $page->call('saveVehicle')
        ->assertSet('modal', null)
        ->assertSee('Este carro foi transferido para outro cliente enquanto você editava.');

    expect($this->car->fresh())->customer_id->toBe($this->buyer->id)->color->not->toBe('Verde-limão');
});

it('sends to notifica-api with a key of its own for each owner, the same through the retries', function () {
    config(['reminders.driver' => 'notifica-api', 'reminders.notifica_api.url' => 'https://notifica.test', 'reminders.notifica_api.key' => 'nt_test']);
    $keys = [];
    Http::fake(function (Request $request) use (&$keys) {
        $keys[] = [$request->header('Idempotency-Key')[0], $request['to']];

        return Http::response(['id' => 'ntf_1'], 202);
    });
    oilChangeFor($this, $this->seller);

    Carbon::setTestNow('2027-06-05 08:00');
    $this->artisan('reminders:send')->assertSuccessful();
    app(VehicleTransfer::class)->transfer($this->car, $this->buyer);
    $this->artisan('reminders:send')->assertSuccessful();
    app(VehicleTransfer::class)->transfer($this->car, $this->seller);
    $this->artisan('reminders:send')->assertSuccessful();

    expect(array_column($keys, 1))->toBe(['rita@example.com', 'bruno@example.com', 'rita@example.com'])
        ->and(array_unique(array_column($keys, 0)))->toHaveCount(3);
});

it('tells the new owner when the car is sold while the daily run is on its way', function () {
    oilChangeFor($this, $this->seller);
    Carbon::setTestNow('2027-06-05 08:00');

    // The run marks the reminder as due after loading the batch: the sale happens right there.
    $sold = false;
    DB::listen(function ($query) use (&$sold) {
        if (! $sold && str_contains($query->sql, 'became_due_at') && str_starts_with(strtolower($query->sql), 'update')) {
            $sold = true;
            app(VehicleTransfer::class)->transfer($this->car, $this->buyer);
        }
    });
    $this->artisan('reminders:send')->assertSuccessful();

    expect($sold)->toBeTrue()
        ->and(DB::table('reminder_notifications')->pluck('recipient')->all())->toBe(['bruno@example.com']);
});

it('hands the pending reminders over, telling the new owner even if the previous one already knew', function () {
    oilChangeFor($this, $this->seller);
    $done = ServiceReminder::sole();
    oilChangeFor($this, $this->seller);
    $pending = ServiceReminder::query()->whereKeyNot($done->id)->sole();

    Carbon::setTestNow('2027-06-05 08:00');
    $this->artisan('reminders:send')->assertSuccessful();
    expect(DB::table('reminder_notifications')->pluck('recipient')->all())->toBe(['rita@example.com']);

    app(VehicleTransfer::class)->transfer($this->car, $this->buyer);

    expect($pending->fresh()->customer_id)->toBe($this->buyer->id)
        ->and($done->fresh()->customer_id)->toBe($this->seller->id);
    Livewire::test(ReminderBoard::class)->assertSee('Bruno Dias')->assertDontSee('Aviso enviado por e-mail');

    $this->artisan('reminders:send')->assertSuccessful();
    $this->artisan('reminders:send')->assertSuccessful();
    expect(DB::table('reminder_notifications')->orderBy('id')->pluck('recipient')->all())->toBe(['rita@example.com', 'bruno@example.com']);

    // Sold again and bought back: every change of hands starts over, with the history kept.
    app(VehicleTransfer::class)->transfer($this->car, $this->seller);
    $this->artisan('reminders:send')->assertSuccessful();
    expect(DB::table('reminder_notifications')->orderBy('id')->pluck('recipient')->all())->toBe(['rita@example.com', 'bruno@example.com', 'rita@example.com']);
});

it('locks the workshop before looking for anything in progress', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = strtolower($query->sql);
    });

    app(VehicleTransfer::class)->transfer($this->car, $this->buyer);

    $first = fn (string $table): int => (int) collect($queries)->search(fn (string $sql): bool => str_contains($sql, "from \"{$table}\""));

    expect($first('workshops'))->toBe(0)
        ->and($first('vehicles'))->toBeLessThan($first('service_orders'))
        ->and($first('service_orders'))->toBeLessThan($first('quotes'));

    if (DB::getDriverName() === 'pgsql') {
        expect($queries[0])->toContain('for no key update');
    }
});
