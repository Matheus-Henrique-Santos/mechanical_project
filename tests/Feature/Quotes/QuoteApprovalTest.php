<?php

use App\Enums\QuoteStatus;
use App\Exceptions\QuoteRuleViolation;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Notifications\QuoteAnswered;
use App\Quotes\QuoteBook;
use App\Quotes\QuotePdf;
use App\Support\Money;
use App\Support\Quantity;
use App\Tenancy\CurrentWorkshop;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Carbon::setTestNow('2026-12-05 10:00');
    Notification::fake();

    $this->workshop = Workshop::factory()->create(['name' => 'Oficina Pistão', 'phone' => '11987654321']);
    $this->owner = User::factory()->for($this->workshop)->create();
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
    $this->mechanic = User::factory()->for($this->workshop)->mechanic()->create();
    $customer = Customer::factory()->for($this->workshop)->create(['name' => 'Bruna Freitas']);
    $vehicle = Vehicle::factory()->for($customer)->create(['plate' => 'ABC1D23', 'brand' => 'Fiat', 'model' => 'Argo']);

    // Built by the shop: R$ 300,00 of labour, 2 × R$ 50,00 of parts and R$ 40,00 off the whole quote.
    $this->actingAs($this->advisor);
    $book = app(QuoteBook::class);
    $this->quote = $book->open($customer, $vehicle, 7, $this->advisor);
    $this->service = $book->addService($this->quote, Service::factory()->for($this->workshop)->create(['name' => 'Troca de embreagem', 'price' => Money::parse('300,00')]), Quantity::fromMilli(1000), Money::zero());
    $this->part = $book->addPart($this->quote, Part::factory()->for($this->workshop)->create(['name' => 'Cabo de embreagem', 'price' => Money::parse('50,00')]), Quantity::fromMilli(2000), Money::zero());
    $book->setDiscount($this->quote, Money::parse('40,00'));
    $book->send($this->quote);
    $this->link = $this->quote->approvalUrl();

    // From here on it is the customer, who has no account.
    auth()->logout();
});

function storedQuote(Quote $quote): Quote
{
    return Quote::withoutWorkshopScope()->findOrFail($quote->id);
}

function storedItem(QuoteItem $item): QuoteItem
{
    return QuoteItem::withoutWorkshopScope()->findOrFail($item->id);
}

it('shows the quote to the customer through the signed link, without login', function () {
    $this->get($this->link)
        ->assertOk()
        ->assertSee(['Oficina Pistão', 'Orçamento 000001', 'Fiat Argo', 'ABC1D23', 'Troca de embreagem', 'Cabo de embreagem', 'R$ 360,00', 'Aguardando sua resposta', '12/12/2026'], false)
        ->assertSee('name="items['.$this->service->id.']"', false);
});

it('refuses a link without a signature or with a tampered one', function () {
    $this->get(route('quotes.approval.show', $this->quote))->assertForbidden();

    $other = str_replace('/orcamento/'.$this->quote->id, '/orcamento/'.($this->quote->id + 1), $this->link);
    $this->get($other)->assertForbidden();
    $this->post($other, ['items' => []])->assertForbidden();
});

it('has no page for a draft, even with a valid signature', function () {
    $this->actingAs($this->advisor);
    $draft = app(QuoteBook::class)->open($this->quote->customer, $this->quote->vehicle, 7);
    $link = $draft->approvalUrl();
    auth()->logout();

    $this->get($link)->assertNotFound();
});

it('shows a quote past its validity as expired and does not take answers', function () {
    Carbon::setTestNow('2026-12-13 08:00');

    $this->get($this->link)->assertStatus(410)->assertSee('Este orçamento venceu em 12/12/2026');

    $this->post($this->link, ['items' => [$this->service->id => 'approve', $this->part->id => 'approve']])
        ->assertStatus(410);

    expect(storedQuote($this->quote)->status)->toBe(QuoteStatus::Sent);
    Notification::assertNothingSent();
});

it('records a partial approval with when and from where, and tells the shop', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Android 14)'])
        ->post($this->link, ['items' => [$this->service->id => 'approve', $this->part->id => 'reject']])
        ->assertRedirect($this->link);

    $quote = storedQuote($this->quote);
    expect($quote)
        ->status->toBe(QuoteStatus::Approved)
        ->decided_ip->toBe('203.0.113.9')
        ->decided_user_agent->toBe('Mozilla/5.0 (Android 14)')
        ->and($quote->decided_at->toDateTimeString())->toBe('2026-12-05 10:00:00')
        ->and(storedItem($this->service)->approved)->toBeTrue()
        ->and(storedItem($this->part)->approved)->toBeFalse();

    // R$ 300,00 approved of R$ 400,00: the R$ 40,00 discount follows the share, R$ 30,00.
    $this->get($this->link)
        ->assertOk()
        ->assertSee(['Aprovado em parte', 'Recusado', 'R$ 270,00', '-R$ 30,00']);

    Notification::assertSentTo([$this->owner, $this->advisor], QuoteAnswered::class, function (QuoteAnswered $notification): bool {
        return $notification->outcome === 'aprovado em parte'
            && $notification->approvedTotal === 'R$ 270,00'
            && $notification->quoteNumber === '000001';
    });
    Notification::assertNotSentTo($this->mechanic, QuoteAnswered::class);
});

it('marks the quote rejected when every line is turned down', function () {
    $this->post($this->link, ['items' => [$this->service->id => 'reject', $this->part->id => 'reject']])
        ->assertRedirect($this->link);

    expect(storedQuote($this->quote)->status)->toBe(QuoteStatus::Rejected);

    $this->get($this->link)->assertOk()->assertSee(['Recusado', 'R$ 0,00']);
});

it('keeps the first answer when the form is sent again', function () {
    $answer = ['items' => [$this->service->id => 'approve', $this->part->id => 'approve']];

    $this->post($this->link, $answer)->assertRedirect($this->link);
    $first = storedQuote($this->quote)->decided_at;

    Carbon::setTestNow('2026-12-05 10:05');
    $this->post($this->link, ['items' => [$this->service->id => 'reject', $this->part->id => 'reject']])
        ->assertRedirect($this->link);

    $quote = storedQuote($this->quote);
    expect($quote->status)->toBe(QuoteStatus::Approved)
        ->and($quote->decided_at->equalTo($first))->toBeTrue()
        ->and(storedItem($this->part)->approved)->toBeTrue();

    Notification::assertSentToTimes($this->owner, QuoteAnswered::class, 1);
});

it('requires an answer for every line and saves nothing otherwise', function () {
    $this->from($this->link)
        ->post($this->link, ['items' => [$this->service->id => 'approve']])
        ->assertRedirect($this->link)
        ->assertSessionHasErrors(['items' => 'Responda todos os itens: aprovar ou recusar.']);

    $this->from($this->link)
        ->post($this->link, ['items' => [$this->service->id => 'maybe', $this->part->id => 'approve']])
        ->assertSessionHasErrors('items.'.$this->service->id);

    expect(storedQuote($this->quote)->status)->toBe(QuoteStatus::Sent)
        ->and(storedItem($this->service)->approved)->toBeNull();
});

it('freezes an answered quote', function () {
    $this->post($this->link, ['items' => [$this->service->id => 'approve', $this->part->id => 'reject']]);

    app(CurrentWorkshop::class)->runAs($this->workshop, function (): void {
        $quote = Quote::query()->findOrFail($this->quote->id);

        expect(fn () => app(QuoteBook::class)->removeItem($quote, $this->part->id))
            ->toThrow(QuoteRuleViolation::class)
            ->and(app(QuoteBook::class)->answer($quote, [$this->service->id => false, $this->part->id => false], '127.0.0.1', null))
            ->toBeFalse();
    });

    expect(storedItem($this->part)->approved)->toBeFalse();
});

it('refuses changes to an answered quote in the database itself', function () {
    $this->post($this->link, ['items' => [$this->service->id => 'approve', $this->part->id => 'reject']]);

    // Each attempt in its own savepoint: a failed statement aborts the surrounding transaction.
    expect(fn () => DB::transaction(fn () => DB::table('quote_items')->where('id', $this->part->id)->update(['approved' => true])))
        ->toThrow(QueryException::class, 'already answered');

    expect(fn () => DB::transaction(fn () => DB::table('quote_items')->where('id', $this->part->id)->delete()))
        ->toThrow(QueryException::class, 'already answered');

    expect(fn () => DB::transaction(fn () => DB::table('quotes')->where('id', $this->quote->id)->update(['status' => 'rejected'])))
        ->toThrow(QueryException::class, 'already answered');
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'Triggers are PostgreSQL only.');

it('scales the quote discount to the approved lines, half up to the cent', function () {
    $this->actingAs($this->advisor);
    $book = app(QuoteBook::class);
    $quote = $book->open($this->quote->customer, $this->quote->vehicle, 7);
    $cheap = $book->addService($quote, Service::factory()->for($this->workshop)->create(['price' => Money::parse('100,00')]), Quantity::fromMilli(1000), Money::zero());
    $dear = $book->addService($quote, Service::factory()->for($this->workshop)->create(['price' => Money::parse('200,00')]), Quantity::fromMilli(1000), Money::zero());
    $book->setDiscount($quote, Money::parse('10,00'));
    $book->send($quote);

    $book->answer($quote, [$cheap->id => true, $dear->id => false], null, null);

    // 10,00 × 100 / 300 = 3,333… → 3,33
    $approved = $quote->approvedTotals();

    expect($approved->discount->format())->toBe('R$ 3,33')
        ->and($approved->total()->format())->toBe('R$ 96,67')
        ->and($quote->isPartiallyApproved())->toBeTrue();
});

it('prints the customer\'s answer on the quote PDF once it is answered', function () {
    $pdf = app(QuotePdf::class);
    $before = app(CurrentWorkshop::class)->runAs($this->workshop, fn () => $pdf->html(storedQuote($this->quote)));

    // As the approval page does: the signed link puts the request in the quote's workshop.
    app(CurrentWorkshop::class)->runAs($this->workshop, fn () => app(QuoteBook::class)->answer($this->quote, [$this->service->id => true, $this->part->id => false], '203.0.113.7', 'Teste'));

    [$html, $document] = app(CurrentWorkshop::class)->runAs($this->workshop, function () use ($pdf): array {
        $quote = storedQuote($this->quote);

        return [$pdf->html($quote), $pdf->render($quote)];
    });

    expect($before)->not->toContain('Resposta do cliente')
        ->and($html)->toContain('Resposta do cliente')
        ->toContain('Aprovado em parte')
        ->toContain('05/12/2026 às 10:00')
        // R$ 40,00 off a R$ 400,00 quote: the approved R$ 300,00 carry R$ 30,00 of it.
        ->toContain('Total aprovado: <strong>R$ 270,00</strong>')
        ->toContain('(com desconto de R$ 30,00)')
        ->toContain('<tr class="declined">')
        ->toContain('Recusado')
        ->and(substr($document, 0, 5))->toBe('%PDF-');
});
