<?php

use App\Enums\QuoteStatus;
use App\Livewire\Quotes\QuoteEditor;
use App\Livewire\Quotes\QuoteIndex;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Quote;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Quotes\QuoteBook;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->workshop = Workshop::factory()->create(['name' => 'Oficina Pistão']);
    $this->customer = Customer::factory()->for($this->workshop)->create(['name' => 'Bruna Freitas']);
    $this->vehicle = Vehicle::factory()->for($this->customer)->create(['plate' => 'ABC1D23', 'brand' => 'Fiat', 'model' => 'Argo']);
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
});

function draftFor(Customer $customer, Vehicle $vehicle): Quote
{
    return app(QuoteBook::class)->open($customer, $vehicle, 7);
}

it('creates a draft by picking the customer and their only vehicle', function () {
    $this->actingAs($this->advisor);

    Livewire::test(QuoteIndex::class)
        ->call('create')
        ->set('customerSearch', 'bruna')
        ->assertSee('Bruna Freitas')
        ->call('chooseCustomer', $this->customer->id)
        ->assertSet('vehicleId', $this->vehicle->id)
        ->set('validDays', '10')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('quotes.show', Quote::sole()));

    expect(Quote::sole())->number->toBe(1)->vehicle_id->toBe($this->vehicle->id);
});

it('lists quotes with total and status, filtered by situation', function () {
    $this->actingAs($this->advisor);
    $draft = draftFor($this->customer, $this->vehicle);
    $sent = draftFor($this->customer, $this->vehicle);
    app(QuoteBook::class)->addService($sent, Service::factory()->for($this->workshop)->create(['price' => Money::parse('250,00')]), Quantity::fromMilli(1000), Money::zero());
    app(QuoteBook::class)->send($sent);

    $this->get(route('quotes.index'))
        ->assertOk()
        ->assertSee(['000001', '000002', 'Bruna Freitas', 'ABC1D23', 'Rascunho', 'Enviado', 'R$ 250,00']);

    Livewire::test(QuoteIndex::class)
        ->set('status', 'draft')
        ->assertSee('000001')
        ->assertDontSee('000002');
});

it('changes the validity on the draft', function () {
    $this->actingAs($this->advisor);
    $quote = draftFor($this->customer, $this->vehicle);

    Livewire::test(QuoteEditor::class, ['quote' => $quote])
        ->assertSet('validDays', '7')
        ->set('validDays', 'dez')
        ->call('changeValidity')
        ->assertHasErrors('validDays')
        ->assertSee('Informe a validade em dias (de 1 a 90).')
        ->set('validDays', '15')
        ->call('changeValidity')
        ->assertHasNoErrors()
        ->assertSet('notice', 'Validade alterada: 15 dias a partir do envio.');

    expect($quote->fresh()?->valid_days)->toBe(15);
});

it('adds catalog items, applies a discount and sends the quote', function () {
    $this->actingAs($this->advisor);
    $quote = draftFor($this->customer, $this->vehicle);
    $service = Service::factory()->for($this->workshop)->create(['name' => 'Revisão de freios', 'price' => Money::parse('180,00')]);
    $part = Part::factory()->for($this->workshop)->create(['sku' => 'PSL-90', 'name' => 'Pastilha', 'price' => Money::parse('89,90')]);

    Livewire::test(QuoteEditor::class, ['quote' => $quote])
        ->assertSee('Revisão de freios')
        ->set('catalogId', (string) $service->id)
        ->set('lineDiscount', '30,00')
        ->call('addItem')
        ->assertHasNoErrors()
        ->set('kind', 'part')
        ->set('catalogId', (string) $part->id)
        ->set('quantity', '2')
        ->call('addItem')
        ->assertHasNoErrors()
        ->assertSee(['Pastilha (PSL-90)', 'R$ 179,80', 'R$ 329,80'])
        ->set('discount', '9,80')
        ->call('applyDiscount')
        ->assertHasNoErrors()
        ->assertSee('R$ 320,00')
        ->call('send')
        ->assertSee('Orçamento marcado como enviado.')
        ->assertDontSee('Adicionar item');

    expect($quote->fresh()?->status)->toBe(QuoteStatus::Sent);
});

it('shows rule violations on the right field', function () {
    $this->actingAs($this->advisor);
    $quote = draftFor($this->customer, $this->vehicle);
    $service = Service::factory()->for($this->workshop)->create(['price' => Money::parse('50,00')]);

    Livewire::test(QuoteEditor::class, ['quote' => $quote])
        ->call('addItem')
        ->assertHasErrors('catalogId')
        ->set('catalogId', (string) $service->id)
        ->set('lineDiscount', '60,00')
        ->call('addItem')
        ->assertHasErrors('lineDiscount')
        ->call('send')
        ->assertSee('Adicione ao menos um item antes de enviar o orçamento.');
});

it('downloads the quote as a PDF', function () {
    $this->actingAs($this->advisor);
    $quote = draftFor($this->customer, $this->vehicle);
    app(QuoteBook::class)->addService($quote, Service::factory()->for($this->workshop)->create(), Quantity::fromMilli(1000), Money::zero());

    $response = $this->get(route('quotes.pdf', $quote));

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename="orcamento-000001.pdf"');

    expect(substr((string) $response->getContent(), 0, 5))->toBe('%PDF-');
});

it('downloads the quote through doc-forge when it is the documents driver', function () {
    config(['documents.driver' => 'doc-forge', 'documents.doc_forge.url' => 'https://forge.test', 'documents.doc_forge.key' => 'df_test']);
    Http::fake([
        'forge.test/v1/renders' => Http::response(['id' => 'f-1', 'contentType' => 'application/pdf'], 201),
        'forge.test/v1/files/f-1/content' => Http::response("%PDF-1.7\nforge", 200, ['Content-Type' => 'application/pdf']),
    ]);
    $this->actingAs($this->advisor);
    $quote = draftFor($this->customer, $this->vehicle);
    app(QuoteBook::class)->addService($quote, Service::factory()->for($this->workshop)->create(['name' => 'Alinhamento']), Quantity::fromMilli(1000), Money::zero());

    $this->get(route('quotes.pdf', $quote))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertContent("%PDF-1.7\nforge");

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && ($request['options']['format'] ?? null) === 'A4'
        && str_contains((string) $request['html'], 'Alinhamento'));
});

it('answers 503 when doc-forge fails and the fallback is off', function () {
    config(['documents.driver' => 'doc-forge', 'documents.fallback' => false, 'documents.doc_forge.url' => 'https://forge.test', 'documents.doc_forge.key' => 'df_test', 'documents.doc_forge.retries' => 0]);
    Http::fake(['forge.test/v1/renders' => Http::response('down', 502)]);
    $this->actingAs($this->advisor);
    $quote = draftFor($this->customer, $this->vehicle);

    $this->get(route('quotes.pdf', $quote))->assertStatus(503);
});

it('answers 404 for a quote of another workshop', function () {
    $foreign = Quote::factory()->create();

    $this->actingAs($this->advisor);

    $this->get(route('quotes.show', $foreign))->assertNotFound();
    $this->get(route('quotes.pdf', $foreign))->assertNotFound();
});

it('keeps mechanics out of quotes', function () {
    $mechanic = User::factory()->for($this->workshop)->mechanic()->create();
    $this->actingAs($this->advisor);
    $quote = draftFor($this->customer, $this->vehicle);

    $this->actingAs($mechanic);

    $this->get(route('quotes.index'))->assertForbidden();
    $this->get(route('quotes.show', $quote))->assertForbidden();
    $this->get(route('quotes.pdf', $quote))->assertForbidden();
    Livewire::test(QuoteIndex::class)->call('create')->assertForbidden();
    Livewire::test(QuoteEditor::class, ['quote' => $quote])->call('send')->assertForbidden();
});

it('searches quotes by phone without breaking on long numbers', function () {
    $this->actingAs($this->advisor);
    $this->customer->forceFill(['phone' => '11987654321'])->save();
    draftFor($this->customer, $this->vehicle);

    Livewire::test(QuoteIndex::class)
        ->set('search', '11987654321')
        ->assertOk()
        ->assertSee('000001')
        ->set('search', '99999999999')
        ->assertOk()
        ->assertDontSee('000001');
});

it('sends the validity and the discount on screen, also when they were not saved first', function () {
    $this->actingAs($this->advisor);
    $quote = draftFor($this->customer, $this->vehicle);
    $service = Service::factory()->for($this->workshop)->create(['price' => Money::parse('150,00')]);
    app(QuoteBook::class)->addService($quote, $service, Quantity::fromMilli(1000), Money::zero());

    $page = Livewire::test(QuoteEditor::class, ['quote' => $quote])
        ->set('validDays', '120')
        ->set('discount', '15,00')
        ->call('send')
        ->assertHasErrors('validDays')
        ->assertSee('O orçamento não foi enviado: Informe a validade em dias (de 1 a 90).');

    expect($quote->fresh()?->status)->toBe(QuoteStatus::Draft);

    $page->set('validDays', '30')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('problem', null);

    expect($quote->fresh())
        ->status->toBe(QuoteStatus::Sent)
        ->valid_days->toBe(30)
        ->discount->cents->toBe(1500)
        ->and($quote->fresh()?->valid_until->toDateString())->toBe(now()->addDays(30)->toDateString());
});
