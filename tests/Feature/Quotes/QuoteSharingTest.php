<?php

use App\Livewire\Quotes\QuoteEditor;
use App\Models\Customer;
use App\Models\Quote;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Notifications\QuoteApprovalRequested;
use App\Quotes\QuoteBook;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow('2026-12-05 10:00');
    Notification::fake();

    $this->workshop = Workshop::factory()->create(['name' => 'Oficina Pistão']);
    $this->customer = Customer::factory()->for($this->workshop)->create([
        'name' => 'Bruna Freitas',
        'email' => 'bruna@example.com',
        'phone' => '11987654321',
    ]);
    $vehicle = Vehicle::factory()->for($this->customer)->create(['plate' => 'ABC1D23', 'brand' => 'Fiat', 'model' => 'Argo']);
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
    $this->actingAs($this->advisor);

    $this->book = app(QuoteBook::class);
    $this->quote = $this->book->open($this->customer, $vehicle, 7);
    $this->service = $this->book->addService($this->quote, Service::factory()->for($this->workshop)->create(['name' => 'Alinhamento', 'price' => Money::parse('120,00')]), Quantity::fromMilli(1000), Money::zero());
});

function sentQuote(QuoteBook $book, Quote $quote): Quote
{
    $book->send($quote);

    return $quote;
}

it('offers no customer link while the quote is a draft', function () {
    $this->get(route('quotes.show', $this->quote))
        ->assertOk()
        ->assertDontSee('Aprovação do cliente');
});

it('shows the signed link and a WhatsApp message once the quote is sent', function () {
    $quote = sentQuote($this->book, $this->quote);

    $this->get(route('quotes.show', $quote))
        ->assertOk()
        ->assertSee(['Aprovação do cliente', 'Vale até 12/12/2026', 'Enviar pelo WhatsApp', 'Enviar por e-mail'])
        ->assertSee(e($quote->approvalUrl()), false)
        ->assertSee('https://wa.me/5511987654321?text=', false);
});

it('e-mails the signed link to the customer', function () {
    $quote = sentQuote($this->book, $this->quote);

    Livewire::test(QuoteEditor::class, ['quote' => $quote])
        ->call('emailLink')
        ->assertSet('notice', 'Link enviado para bruna@example.com.');

    Notification::assertSentOnDemand(QuoteApprovalRequested::class, function (QuoteApprovalRequested $notification, array $channels, AnonymousNotifiable $notifiable) use ($quote): bool {
        return $notifiable->routes['mail'] === 'bruna@example.com'
            && $notification->approvalUrl === $quote->approvalUrl()
            && $notification->total === 'R$ 120,00'
            && $notification->validUntil === '12/12/2026';
    });
});

it('does not e-mail a link for a quote that is no longer waiting for an answer', function () {
    $quote = sentQuote($this->book, $this->quote);
    Carbon::setTestNow('2026-12-13 09:00');

    Livewire::test(QuoteEditor::class, ['quote' => $quote])
        ->call('emailLink')
        ->assertSet('problem', 'Este orçamento não está aguardando resposta do cliente.');

    Notification::assertNothingSent();
});

it('shows the customer answer with when and from where it came', function () {
    $quote = sentQuote($this->book, $this->quote);
    $this->book->answer($quote, [$this->service->id => true], '198.51.100.7', 'Mozilla/5.0 (iPhone)');

    $this->get(route('quotes.show', $quote))
        ->assertOk()
        ->assertSee(['Aprovado', 'Resposta do cliente', 'R$ 120,00', '05/12/2026 10:00', '198.51.100.7', 'Mozilla/5.0 (iPhone)'])
        ->assertDontSee('Aprovação do cliente');
});

it('does not let a mechanic send links', function () {
    $quote = sentQuote($this->book, $this->quote);
    $this->actingAs(User::factory()->for($this->workshop)->mechanic()->create());

    Livewire::test(QuoteEditor::class, ['quote' => $quote])
        ->call('emailLink')
        ->assertForbidden();

    Notification::assertNothingSent();
});
