<?php

use App\Audit\Activity;
use App\Audit\Exceptions\ImmutableActivity;
use App\Enums\AuditAction;
use App\Enums\AuditSubject;
use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderStatus;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Payments\Cashier;
use App\ServiceOrders\ServiceOrderDesk;
use App\Support\Money;
use App\Support\Quantity;
use App\Tenancy\CurrentWorkshop;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->workshop = Workshop::factory()->create();
    $this->owner = User::factory()->for($this->workshop)->owner()->create(['name' => 'Olga Dona']);
    $this->actingAs($this->owner);
});

function lastActivity(): Activity
{
    return Activity::query()->latest('id')->firstOrFail();
}

it('records who created a record, never with the customer\'s document in clear', function () {
    $customer = Customer::factory()->for($this->workshop)->create(['name' => 'Bruna Freitas', 'document' => '52998224725']);

    $entry = lastActivity();

    expect($entry->action)->toBe(AuditAction::Created)
        ->and($entry->subject_type)->toBe(AuditSubject::Customer)
        ->and($entry->subject_id)->toBe($customer->id)
        ->and($entry->subject_label)->toBe('Bruna Freitas')
        ->and($entry->user_id)->toBe($this->owner->id)
        ->and($entry->actorName())->toBe('Olga Dona')
        ->and($entry->workshop_id)->toBe($this->workshop->id)
        ->and($entry->diff['after'])->toMatchArray(['name' => 'Bruna Freitas', 'document' => Activity::REDACTED])
        ->and($entry->diff['after'])->not->toHaveKeys(['id', 'workshop_id', 'created_at', 'updated_at'])
        ->and(json_encode($entry->diff))->not->toContain('52998224725');

    $customer->update(['document' => '11144477735']);

    expect(lastActivity()->changedFields())->toBe([['field' => 'CPF/CNPJ', 'before' => 'alterado (valor oculto)', 'after' => 'alterado (valor oculto)']]);
});

it('records only the fields that changed, money shown as money', function () {
    $part = Part::factory()->for($this->workshop)->create(['sku' => 'PST-01', 'name' => 'Pastilha', 'price' => Money::parse('10,00')]);

    $part->update(['price' => Money::parse('12,50'), 'name' => 'Pastilha']);

    $entry = lastActivity();

    expect($entry->action)->toBe(AuditAction::Updated)
        ->and($entry->subject_label)->toBe('PST-01 — Pastilha')
        ->and($entry->diff)->toBe(['before' => ['price' => 1000], 'after' => ['price' => 1250]])
        ->and($entry->changedFields())->toBe([['field' => 'Preço', 'before' => 'R$ 10,00', 'after' => 'R$ 12,50']]);
});

it('records nothing when a save changes nothing worth auditing', function () {
    $service = Service::factory()->for($this->workshop)->create();
    $count = Activity::query()->count();

    $service->save();
    $service->touch();

    expect(Activity::query()->count())->toBe($count);
});

it('never logs passwords or tokens of team members', function () {
    $member = User::factory()->for($this->workshop)->mechanic()->create(['name' => 'Otto']);
    $created = lastActivity();

    $member->forceFill(['password' => 'uma-senha-nova-bem-longa1', 'remember_token' => 'abc'])->save();

    expect(lastActivity()->id)->toBe($created->id)
        ->and($created->subject_type)->toBe(AuditSubject::Member)
        ->and($created->diff['after'])->not->toHaveKeys(['password', 'remember_token']);
});

it('follows a service order and its payments', function () {
    $customer = Customer::factory()->for($this->workshop)->create();
    $vehicle = Vehicle::factory()->for($customer)->create(['plate' => 'ABC1D23', 'brand' => 'Fiat', 'model' => 'Argo']);
    $service = Service::factory()->for($this->workshop)->create(['price' => Money::parse('100,00')]);
    $desk = app(ServiceOrderDesk::class);

    $order = $desk->openWalkIn($customer, $vehicle);
    $desk->addService($order, $service, Quantity::fromMilli(1000));
    $desk->moveTo($order, ServiceOrderStatus::InProgress);
    app(Cashier::class)->receive($order, PaymentMethod::Pix, Money::parse('100,00'));

    $orderEntries = Activity::query()->forSubject(AuditSubject::ServiceOrder, $order->id)->orderBy('id')->get();

    expect(Activity::query()->forSubject(AuditSubject::Vehicle, $vehicle->id)->firstOrFail()->subject_label)->toBe('Fiat Argo (ABC1D23)')
        ->and($orderEntries->pluck('action')->all())->toBe([AuditAction::Created, AuditAction::Updated])
        ->and($orderEntries->last()?->subject_label)->toBe('OS 000001')
        ->and($orderEntries->last()?->diff['after']['status'])->toBe('in_progress')
        ->and(lastActivity()->subject_type)->toBe(AuditSubject::Payment)
        ->and(lastActivity()->subject_label)->toBe('R$ 100,00 (Pix)');
});

it('attributes writes made without a signed-in member to the system, in the record\'s own workshop', function () {
    auth()->logout();
    $other = Workshop::factory()->create();

    $service = app(CurrentWorkshop::class)->runAs($other, fn () => Service::factory()->for($other)->create());

    $entry = Activity::withoutWorkshopScope()->where('subject_type', AuditSubject::Service)->where('subject_id', $service->id)->firstOrFail();

    expect($entry->workshop_id)->toBe($other->id)
        ->and($entry->user_id)->toBeNull()
        ->and($entry->actorName())->toBe('Sistema');
});

it('shows each workshop only its own log', function () {
    $other = Workshop::factory()->create();
    app(CurrentWorkshop::class)->runAs($other, fn () => Service::factory()->for($other)->create(['name' => 'Serviço alheio']));
    Service::factory()->for($this->workshop)->create(['name' => 'Serviço nosso']);

    expect(Activity::query()->pluck('subject_label')->all())->toContain('Serviço nosso')->not->toContain('Serviço alheio');
});

it('refuses to change or delete log entries', function () {
    Service::factory()->for($this->workshop)->create();
    $entry = lastActivity();

    expect(fn () => $entry->forceFill(['subject_label' => 'outro'])->save())->toThrow(ImmutableActivity::class)
        ->and(fn () => $entry->delete())->toThrow(ImmutableActivity::class);
});

it('refuses raw SQL rewrites of the log on PostgreSQL', function () {
    Service::factory()->for($this->workshop)->create();

    expect(fn () => DB::table('activity_log')->update(['subject_label' => 'adulterado']))->toThrow(QueryException::class);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'the trigger only exists on PostgreSQL');
