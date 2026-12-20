<?php

use App\Livewire\Quotes\QuoteEditor;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Quote;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Quotes\QuoteBook;
use App\ServiceOrders\ServiceOrderDesk;
use App\Support\Money;
use App\Support\Quantity;
use Livewire\Livewire;

beforeEach(function () {
    $this->workshop = Workshop::factory()->create();
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
    $customer = Customer::factory()->for($this->workshop)->create();
    $vehicle = Vehicle::factory()->for($customer)->create();
    $this->actingAs($this->advisor);

    $book = app(QuoteBook::class);
    $this->quote = $book->open($customer, $vehicle, 7, $this->advisor);
    $this->labour = $book->addService($this->quote, Service::factory()->for($this->workshop)->create(['name' => 'Troca de correia', 'price' => Money::parse('420,00')]), Quantity::fromMilli(1000), Money::zero());
    $this->belt = $book->addPart($this->quote, Part::factory()->for($this->workshop)->create(['name' => 'Correia dentada', 'price' => Money::parse('160,00')]), Quantity::fromMilli(1000), Money::zero());
    $book->send($this->quote);
});

function answerQuote(Quote $quote, array $answers): void
{
    app(QuoteBook::class)->answer($quote, $answers, '198.51.100.4', 'Teste');
}

it('opens the service order from the approved quote, once', function () {
    answerQuote($this->quote, [$this->labour->id => true, $this->belt->id => false]);

    Livewire::test(QuoteEditor::class, ['quote' => $this->quote])
        ->assertSee('Abrir ordem de serviço')
        ->call('openServiceOrder')
        ->assertRedirect(route('service-orders.show', ServiceOrder::sole()));

    expect(ServiceOrder::sole())
        ->quote_id->toBe($this->quote->id)
        ->opened_by->toBe($this->advisor->id)
        ->and(ServiceOrder::sole()->items->pluck('description')->all())->toBe(['Troca de correia']);

    Livewire::test(QuoteEditor::class, ['quote' => $this->quote])
        ->assertDontSee('Abrir ordem de serviço')
        ->assertSee(['OS 000001', 'Ver ordem de serviço'])
        ->call('openServiceOrder')
        ->assertRedirect(route('service-orders.show', ServiceOrder::sole()));

    expect(ServiceOrder::query()->count())->toBe(1);
});

it('offers no service order before the customer approves', function () {
    Livewire::test(QuoteEditor::class, ['quote' => $this->quote])
        ->assertDontSee('Abrir ordem de serviço')
        ->call('openServiceOrder')
        ->assertSet('problem', 'Só orçamentos aprovados pelo cliente viram ordem de serviço.')
        ->assertNoRedirect();

    answerQuote($this->quote, [$this->labour->id => false, $this->belt->id => false]);

    Livewire::test(QuoteEditor::class, ['quote' => $this->quote])->assertDontSee('Abrir ordem de serviço');

    expect(ServiceOrder::query()->count())->toBe(0);
});

it('offers to redo a quote only when it can go no further', function () {
    Livewire::test(QuoteEditor::class, ['quote' => $this->quote])
        ->assertDontSee('Refazer orçamento')
        ->call('redo')
        ->assertNoRedirect();

    answerQuote($this->quote, [$this->labour->id => true, $this->belt->id => true]);
    $desk = app(ServiceOrderDesk::class);
    $order = $desk->openFromQuote($this->quote, $this->advisor);

    Livewire::test(QuoteEditor::class, ['quote' => $this->quote->fresh()])->assertDontSee('Refazer orçamento');

    // Cancelled by mistake: the approved quote never opens another order, a new quote does.
    $desk->cancel($order, 'Aberta por engano', $this->advisor);

    Livewire::test(QuoteEditor::class, ['quote' => $this->quote->fresh()])
        ->assertSee(['Ordem de serviço cancelada', 'Refazer orçamento'])
        ->call('redo')
        ->assertRedirect(route('quotes.show', Quote::query()->latest('number')->first()));

    $page = $this->get(route('quotes.show', Quote::query()->latest('number')->first()));

    expect(substr_count((string) $page->getContent(), 'Rascunho criado a partir'))->toBe(1);

    $page->assertOk()
        ->assertSee(['Rascunho criado a partir do orçamento 000001', 'Troca de correia', 'Correia dentada', '7 dias a partir do envio']);
});
