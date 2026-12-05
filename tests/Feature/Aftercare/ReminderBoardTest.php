<?php

use App\Enums\ReminderStatus;
use App\Livewire\Aftercare\ReminderBoard;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ServiceReminder;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Tenancy\CurrentWorkshop;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow('2027-06-01 09:00');

    $this->workshop = Workshop::factory()->create();
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
    $this->actingAs($this->advisor);
});

/** A pending reminder written straight to the table, as the delivery would leave it. */
function reminderFor(Workshop $workshop, string $reason, ?string $dueOn, ?int $dueKm = null, int $mileage = 60_000, ?string $email = 'cliente@example.com'): ServiceReminder
{
    return app(CurrentWorkshop::class)->runAs($workshop, function () use ($workshop, $reason, $dueOn, $dueKm, $mileage, $email): ServiceReminder {
        $customer = Customer::factory()->for($workshop)->create(['email' => $email]);
        $vehicle = Vehicle::factory()->for($customer)->create(['mileage' => $mileage]);
        $service = Service::factory()->for($workshop)->create();
        $orderId = DB::table('service_orders')->insertGetId([
            'workshop_id' => $workshop->id, 'number' => random_int(1, 999_999), 'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $id = DB::table('service_reminders')->insertGetId([
            'workshop_id' => $workshop->id, 'customer_id' => $customer->id, 'vehicle_id' => $vehicle->id,
            'service_order_id' => $orderId, 'service_id' => $service->id, 'reason' => $reason,
            'due_on' => $dueOn, 'due_km' => $dueKm, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ServiceReminder::withoutWorkshopScope()->findOrFail($id);
    });
}

it('lists what is due or coming in the next 30 days, by date or mileage', function () {
    reminderFor($this->workshop, 'Revisão: Troca de óleo', '2027-05-20');
    reminderFor($this->workshop, 'Revisão: Freios', '2027-06-25');
    reminderFor($this->workshop, 'Revisão: Correia dentada', null, 60_800, 60_000);
    reminderFor($this->workshop, 'Revisão: Arrefecimento', '2027-09-01');
    reminderFor($this->workshop, 'Revisão: Suspensão', null, 70_000, 60_000);
    reminderFor(Workshop::factory()->create(), 'Revisão de Outra Oficina', '2027-05-01');

    $this->get(route('reminders.index'))
        ->assertOk()
        ->assertSeeLivewire(ReminderBoard::class)
        ->assertSeeInOrder(['Revisão: Troca de óleo', 'Vencido', 'Revisão: Freios', 'faltam 24 dias', 'Revisão: Correia dentada', 'faltam 800 km'])
        ->assertDontSee('Revisão: Arrefecimento')
        ->assertDontSee('Revisão: Suspensão')
        ->assertDontSee('Revisão de Outra Oficina');

    Livewire::test(ReminderBoard::class)
        ->set('window', 'vencidos')
        ->assertSee('Revisão: Troca de óleo')
        ->assertDontSee('Revisão: Freios')
        ->set('window', 'todos')
        ->assertSee(['Revisão: Arrefecimento', 'Revisão: Suspensão'])
        ->assertDontSee('Revisão de Outra Oficina');
});

it('warns when the customer can only be reached by phone', function () {
    reminderFor($this->workshop, 'Revisão: Troca de óleo', '2027-05-20', email: null);

    Livewire::test(ReminderBoard::class)->assertSee('Cliente sem e-mail');
});

it('completes, snoozes and dismisses reminders', function () {
    $done = reminderFor($this->workshop, 'Revisão: Troca de óleo', '2027-05-20');
    $later = reminderFor($this->workshop, 'Revisão: Freios', '2027-05-28');
    $dismissed = reminderFor($this->workshop, 'Revisão: Correia', '2027-05-29');

    Livewire::test(ReminderBoard::class)
        ->call('complete', $done->id)
        ->assertSee('Lembrete concluído')
        ->call('openSnooze', $later->id)
        ->set('snoozeDays', 60)
        ->call('snooze')
        ->assertSee('Lembrete adiado por 60 dias.')
        ->assertDontSee('Revisão: Freios')
        ->call('dismiss', $dismissed->id)
        ->assertSee('Lembrete dispensado.')
        ->call('complete', $done->id)
        ->assertSee('Este lembrete já foi encerrado.');

    expect($done->fresh())->status->toBe(ReminderStatus::Done)->closed_by->toBe($this->advisor->id)
        ->and($later->fresh()?->snoozed_until?->toDateString())->toBe('2027-07-31')
        ->and($dismissed->fresh()?->status)->toBe(ReminderStatus::Dismissed);
});

it('finds only reminders of the signed in workshop', function () {
    $stranger = reminderFor(Workshop::factory()->create(), 'Revisão de Outra Oficina', '2027-05-01');

    Livewire::test(ReminderBoard::class)->call('complete', $stranger->id)->assertNotFound();
    Livewire::test(ReminderBoard::class)->call('openSnooze', $stranger->id)->assertNotFound();

    expect($stranger->fresh()?->status)->toBe(ReminderStatus::Pending);
});

it('is for owners and advisors, not mechanics', function () {
    $mechanic = User::factory()->for($this->workshop)->mechanic()->create();

    $this->actingAs($mechanic)->get(route('reminders.index'))->assertForbidden();
    $this->actingAs(User::factory()->for($this->workshop)->owner()->create())->get(route('reminders.index'))->assertOk();
});
