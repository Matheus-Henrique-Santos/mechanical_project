<?php

use App\Audit\Activity;
use App\Customers\VehicleTransfer;
use App\Enums\AuditSubject;
use App\Enums\QuoteStatus;
use App\Exceptions\QuoteRuleViolation;
use App\Livewire\Quotes\QuoteEditor;
use App\Models\Customer;
use App\Models\Quote;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Quotes\QuoteBook;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow('2026-12-05 10:00');

    $this->workshop = Workshop::factory()->create(['name' => 'Oficina Pistão']);
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
    $this->customer = Customer::factory()->for($this->workshop)->create(['name' => 'Bruna Freitas']);
    $this->vehicle = Vehicle::factory()->for($this->customer)->create(['plate' => 'ABC1D23', 'brand' => 'Fiat', 'model' => 'Argo']);
    $this->actingAs($this->advisor);

    $this->book = app(QuoteBook::class);
    $this->quote = $this->book->open($this->customer, $this->vehicle, 7, $this->advisor);
    $this->book->addService($this->quote, Service::factory()->for($this->workshop)->create(['name' => 'Troca de embreagem', 'price' => Money::parse('300,00')]), Quantity::fromMilli(1000), Money::zero());
    $this->book->send($this->quote);
    $this->link = $this->quote->approvalUrl();
});

/** The customer, who has no account, opens the link; the page tells it was seen. */
function openAsCustomer(object $test): void
{
    auth()->logout();
    $page = $test->get($test->link)->assertOk();
    $test->post(viewedUrlIn($page->getContent()))->assertNoContent();
    $test->actingAs($test->advisor);
}

function viewedUrlIn(string $html): string
{
    // @js writes a single-quoted string with JSON escapes inside.
    preg_match("#fetch\\('(.*?)'#", $html, $match);

    return json_decode('"'.($match[1] ?? '').'"') ?: throw new RuntimeException('The page has no view beacon.');
}

it('keeps the first time when two beacons cross: the one that read the quote before the other wrote changes nothing', function () {
    auth()->logout();
    $beacon = viewedUrlIn($this->get($this->link)->getContent());

    // The other beacon writes between this one reading the quote and writing to it.
    $crossed = false;
    Quote::retrieved(function (Quote $quote) use (&$crossed): void {
        if (! $crossed && $quote->id === $this->quote->id) {
            $crossed = true;
            Quote::withoutWorkshopScope()->whereKey($quote->id)->toBase()->update(['customer_viewed_at' => '2026-12-05 18:29:00']);
        }
    });

    Carbon::setTestNow('2026-12-05 18:30');
    $this->post($beacon)->assertNoContent();
    $this->post($beacon)->assertNoContent();

    expect($crossed)->toBeTrue()
        ->and(Quote::withoutWorkshopScope()->findOrFail($this->quote->id)->customer_viewed_at->toDateTimeString())->toBe('2026-12-05 18:29:00');
});

it('takes a sent quote back to draft, editable, with the validity counting again on the next send', function () {
    Carbon::setTestNow('2026-12-08 09:00');
    $this->book->withdraw($this->quote);

    expect($this->quote)
        ->status->toBe(QuoteStatus::Draft)
        ->sent_at->toBeNull()
        ->and($this->quote->withdrawn_at->toDateTimeString())->toBe('2026-12-08 09:00:00');

    $this->book->setDiscount($this->quote, Money::parse('30,00'));
    $this->book->send($this->quote);

    expect($this->quote->status)->toBe(QuoteStatus::Sent)
        ->and($this->quote->valid_until->toDateString())->toBe('2026-12-15')
        ->and($this->quote->totals()->total()->format())->toBe('R$ 270,00');
});

it('records the withdrawal in the activity log', function () {
    $this->book->withdraw($this->quote);

    $entry = Activity::query()->forSubject(AuditSubject::Quote, $this->quote->id)->latest('id')->firstOrFail();

    expect($entry->user_id)->toBe($this->advisor->id)
        ->and($entry->diff['before'])->toMatchArray(['status' => 'sent'])
        ->and($entry->diff['after'])->toMatchArray(['status' => 'draft']);
});

it('does not withdraw a quote that was answered, is past its validity or was never sent', function () {
    $draft = $this->book->open($this->customer, $this->vehicle, 7, $this->advisor);
    expect(fn () => $this->book->withdraw($draft))->toThrow(QuoteRuleViolation::class, 'Só dá para retirar um orçamento enviado');

    Carbon::setTestNow('2026-12-13 08:00');
    expect(fn () => $this->book->withdraw($this->quote))->toThrow(QuoteRuleViolation::class, 'Se ele já venceu, use "Refazer orçamento".');

    Carbon::setTestNow('2026-12-06 08:00');
    $this->book->answer($this->quote, [$this->quote->items->sole()->id => false], null, null);
    expect(fn () => $this->book->withdraw($this->quote))->toThrow(QuoteRuleViolation::class, 'O cliente já respondeu este orçamento');

    expect($this->quote->fresh()->status)->toBe(QuoteStatus::Rejected);
});

it('notes the first time the customer opens the link, not a preview nor someone of the shop', function () {
    // Someone of the shop: the page has no beacon, and the beacon itself does not count them.
    $this->get($this->link)->assertOk()->assertDontSee('X-CSRF-TOKEN', false);
    auth()->logout();
    $beacon = viewedUrlIn($this->get($this->link)->getContent());
    $this->actingAs($this->advisor)->post($beacon)->assertNoContent();
    // A link preview fetches the page and runs no script.
    auth()->logout();
    $this->get($this->link)->assertOk();
    expect($this->quote->fresh()->customer_viewed_at)->toBeNull();
    $this->post(str_replace('signature=', 'signature=0', $beacon))->assertForbidden();
    $this->actingAs($this->advisor);

    $updatedAt = $this->quote->fresh()->updated_at;
    $logged = Activity::query()->count();
    Carbon::setTestNow('2026-12-05 18:30');
    openAsCustomer($this);
    Carbon::setTestNow('2026-12-06 08:00');
    openAsCustomer($this);

    $stored = Quote::withoutWorkshopScope()->findOrFail($this->quote->id);
    expect($stored->customer_viewed_at->toDateTimeString())->toBe('2026-12-05 18:30:00')
        ->and($stored->updated_at->equalTo($updatedAt))->toBeTrue()
        ->and(Activity::query()->count())->toBe($logged);
});

it('tells the customer behind the old link that the quote is being reviewed, and takes no answer', function () {
    $this->book->withdraw($this->quote);
    $itemId = $this->quote->items->sole()->id;
    auth()->logout();

    $this->get($this->link)
        ->assertOk()
        ->assertSee(['A oficina está revisando este orçamento', 'Em revisão', 'Fiat Argo'])
        ->assertDontSee('Troca de embreagem');

    $this->post($this->link, ['items' => [$itemId => 'approve']])
        ->assertStatus(409)
        ->assertSee(['A oficina está revisando este orçamento', 'Sua resposta não foi registrada.']);

    expect(Quote::withoutWorkshopScope()->findOrFail($this->quote->id))
        ->status->toBe(QuoteStatus::Draft)
        ->decided_at->toBeNull()
        ->customer_viewed_at->toBeNull();
});

it('lets the front desk withdraw from the quote screen, warning when the customer already opened it', function () {
    Carbon::setTestNow('2026-12-05 18:30');
    openAsCustomer($this);

    Livewire::test(QuoteEditor::class, ['quote' => $this->quote->fresh()])
        ->assertSee('O cliente abriu o link em 05/12/2026 às 18:30.')
        ->assertSeeHtml('O cliente já abriu o orçamento em 05/12 às 18:30: avise-o de que os valores podem mudar.')
        ->call('withdraw')
        ->assertSee('Avise o cliente: ele já tinha aberto o orçamento em 05/12 às 18:30.')
        // On a phone the notice is far above the button: it is brought into view.
        ->assertSet('noticeAsks', true)
        ->assertSeeHtml('data-asks')
        ->assertSee('Rascunho')
        ->assertDontSee('Retirar para revisão')
        // The next answer is an ordinary one again.
        ->call('send')
        ->assertSet('noticeAsks', false)
        ->assertDontSeeHtml('data-asks');

    expect($this->quote->fresh()->customer_viewed_at)->toBeNull();
});

it('does not pull the notice into view when the customer had not opened the quote', function () {
    Livewire::test(QuoteEditor::class, ['quote' => $this->quote->fresh()])
        ->call('withdraw')
        ->assertSet('problem', null)
        ->assertSee('Orçamento de volta a rascunho.')
        ->assertDontSee('Avise o cliente')
        ->assertSet('noticeAsks', false)
        ->assertDontSeeHtml('data-asks');
});

it('keeps the withdrawal to who manages quotes', function () {
    $this->actingAs(User::factory()->for($this->workshop)->mechanic()->create());

    Livewire::test(QuoteEditor::class, ['quote' => $this->quote])
        ->call('withdraw')
        ->assertForbidden();

    expect($this->quote->fresh()->status)->toBe(QuoteStatus::Sent);
});

it('frees the car for a transfer once the quote is back to draft', function () {
    $buyer = Customer::factory()->for($this->workshop)->create();
    $this->book->withdraw($this->quote);

    app(VehicleTransfer::class)->transfer($this->vehicle, $buyer);

    expect($this->vehicle->customer_id)->toBe($buyer->id)
        ->and(fn () => $this->book->send($this->quote))->toThrow(QuoteRuleViolation::class, 'Este carro foi transferido');
});
