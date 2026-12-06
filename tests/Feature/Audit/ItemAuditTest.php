<?php

use App\Audit\Activity;
use App\Audit\AuditContext;
use App\Enums\AuditAction;
use App\Enums\AuditSubject;
use App\Livewire\Audit\ActivityLog;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Quotes\QuoteBook;
use App\ServiceOrders\ServiceOrderDesk;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow('2026-12-05 10:00');

    $this->workshop = Workshop::factory()->create();
    $this->owner = User::factory()->for($this->workshop)->owner()->create();
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create(['name' => 'Lia Souza']);
    $this->customer = Customer::factory()->for($this->workshop)->create();
    $this->vehicle = Vehicle::factory()->for($this->customer)->create();
    $this->actingAs($this->advisor);
});

/**
 * @return list<Activity>
 */
function itemEntries(AuditSubject $subject): array
{
    return Activity::query()->where('subject_type', $subject)->orderBy('id')->get()->all();
}

it('logs quote lines added, changed by the customer and removed, with who did it', function () {
    $book = app(QuoteBook::class);
    $quote = $book->open($this->customer, $this->vehicle, 7, $this->advisor);
    $service = $book->addService($quote, Service::factory()->for($this->workshop)->create(['name' => 'Alinhamento', 'price' => Money::parse('120,00')]), Quantity::fromMilli(1000), Money::zero());
    $part = $book->addPart($quote, Part::factory()->for($this->workshop)->create(['name' => 'Óleo 5W30', 'sku' => 'OLEO-5W30', 'price' => Money::parse('39,90')]), Quantity::fromMilli(4000), Money::zero());
    $extra = $book->addService($quote, Service::factory()->for($this->workshop)->create(['name' => 'Lavagem']), Quantity::fromMilli(1000), Money::zero());
    $book->removeItem($quote, $extra->id);
    $book->send($quote);

    // The customer answers through the link, with no one signed in.
    auth()->logout();
    $this->post($quote->approvalUrl(), ['items' => [$service->id => 'approve', $part->id => 'reject']])->assertRedirect();
    $this->actingAs($this->owner);

    $entries = itemEntries(AuditSubject::QuoteItem);
    $number = $quote->formattedNumber();

    expect(array_map(fn (Activity $entry): string => "{$entry->action->value} {$entry->subject_label} · {$entry->actorName()}", $entries))->toBe([
        "created Alinhamento (orçamento {$number}) · Lia Souza",
        "created Óleo 5W30 (OLEO-5W30) (orçamento {$number}) · Lia Souza",
        "created Lavagem (orçamento {$number}) · Lia Souza",
        "deleted Lavagem (orçamento {$number}) · Lia Souza",
        "updated Alinhamento (orçamento {$number}) · Cliente (link de aprovação)",
        "updated Óleo 5W30 (OLEO-5W30) (orçamento {$number}) · Cliente (link de aprovação)",
    ]);

    $oil = collect($entries[1]->changedFields())->pluck('after', 'field');
    expect($oil['Quantidade'])->toBe('4')
        ->and($oil['Preço unitário'])->toBe('R$ 39,90')
        ->and($oil)->not->toHaveKey('position');

    expect(collect($entries[5]->changedFields())->firstWhere('field', 'Aprovado pelo cliente'))
        ->toMatchArray(['after' => 'Não']);

    // The quote's own status change is the customer's too, not "Sistema".
    expect(Activity::query()->forSubject(AuditSubject::Quote, $quote->id)->latest('id')->firstOrFail()->actorName())
        ->toBe(AuditContext::CUSTOMER_LINK);
});

it('logs service order lines with the member who changed them', function () {
    $desk = app(ServiceOrderDesk::class);
    $order = $desk->openWalkIn($this->customer, $this->vehicle);
    $line = $desk->addService($order, Service::factory()->for($this->workshop)->create(['name' => 'Revisão', 'price' => Money::parse('300,00')]), Quantity::fromMilli(1000));
    $desk->removeItem($order, $line->id);

    $entries = itemEntries(AuditSubject::ServiceOrderItem);

    expect($entries)->toHaveCount(2)
        ->and($entries[0]->action)->toBe(AuditAction::Created)
        ->and($entries[1]->action)->toBe(AuditAction::Deleted)
        ->and($entries[1]->subject_label)->toBe('Revisão (OS '.$order->formattedNumber().')')
        ->and($entries[1]->user_name)->toBe('Lia Souza');
});

it('filters the customer answers apart from system writes', function () {
    auth()->logout();
    app(AuditContext::class)->as(AuditContext::CUSTOMER_LINK, fn () => Customer::factory()->for($this->workshop)->create(['name' => 'Pelo link']));
    Customer::factory()->for($this->workshop)->create(['name' => 'Sem ninguém']);
    $this->actingAs($this->owner);

    Livewire::test(ActivityLog::class)
        ->set('member', 'cliente')
        ->assertSee('Pelo link')
        ->assertDontSee('Sem ninguém')
        ->set('member', 'sistema')
        ->assertSee('Sem ninguém')
        ->assertDontSee('Pelo link');
});

it('forgets the acting customer once the answer is recorded', function () {
    $context = app(AuditContext::class);

    expect($context->as(AuditContext::CUSTOMER_LINK, fn () => $context->actor()))->toBe(AuditContext::CUSTOMER_LINK)
        ->and($context->actor())->toBeNull();
});
