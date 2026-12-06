<?php

use App\Agenda\BayAgenda;
use App\Enums\BayKind;
use App\Exceptions\BookingRuleViolation;
use App\Livewire\Agenda\BaySchedule;
use App\Models\Booking;
use App\Models\User;
use App\Models\Workshop;
use App\Scheduling\AgendaApiBayScheduler;
use App\Scheduling\BayScheduler;
use App\Scheduling\BookingRequest;
use App\Scheduling\LocalBayScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
| The BayScheduler contract, run against the default (local) driver.
*/

beforeEach(function () {
    // Monday.
    Carbon::setTestNow('2026-12-07 07:00');

    $this->workshop = Workshop::factory()->create();
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
    $this->actingAs($this->advisor);

    $this->lift = app(BayAgenda::class)->addBay('Elevador 1', BayKind::Lift);
    $this->box = app(BayAgenda::class)->addBay('Box 2', BayKind::Box);
    $this->scheduler = app(BayScheduler::class);
});

function slotAt(string $time, string $day = '2026-12-07'): CarbonImmutable
{
    return CarbonImmutable::parse("{$day} {$time}");
}

it('uses the local driver unless configured otherwise', function () {
    expect($this->scheduler)->toBeInstanceOf(LocalBayScheduler::class);

    config(['scheduling.driver' => 'agenda-api']);
    expect(app(BayScheduler::class))->toBeInstanceOf(AgendaApiBayScheduler::class);

    config(['scheduling.driver' => 'outro']);
    expect(fn () => app(BayScheduler::class))->toThrow(InvalidArgumentException::class);
});

it('lists the free starts of a day around the bookings', function () {
    $this->scheduler->book(new BookingRequest($this->lift, slotAt('09:00'), slotAt('10:00')));

    $starts = array_map(fn (CarbonImmutable $start): string => $start->format('H:i'), $this->scheduler->availability($this->lift, slotAt('00:00'), 60));

    // 08:00 to 17:00 every 15 minutes is 37 starts; the seven that would cross 09:00–10:00 are gone.
    expect($starts)->toHaveCount(30)
        ->toContain('08:00', '10:00', '17:00')
        ->not->toContain('08:15', '09:00', '09:45', '17:15')
        ->and($this->scheduler->availability($this->box, slotAt('00:00'), 60))->toHaveCount(37);
});

it('has nothing free on closed days or in an inactive bay, and refuses durations off the grid', function () {
    expect($this->scheduler->availability($this->lift, slotAt('00:00', '2026-12-13'), 60))->toBe([]);

    app(BayAgenda::class)->deactivateBay($this->box);
    expect($this->scheduler->availability($this->box, slotAt('00:00'), 60))->toBe([]);

    expect(fn () => $this->scheduler->availability($this->lift, slotAt('00:00'), 50))
        ->toThrow(BookingRuleViolation::class, 'Use horários de 15 em 15 minutos.');
});

it('books once per idempotency key', function () {
    $request = new BookingRequest($this->lift, slotAt('09:00'), slotAt('10:00'), notes: 'Revisão', actor: $this->advisor, idempotencyKey: 'form-1');

    $first = $this->scheduler->book($request);
    $again = $this->scheduler->book($request);

    expect($again->id)->toBe($first->id)
        ->and(Booking::query()->count())->toBe(1)
        ->and($first->fresh()->idempotency_key)->toBe('form-1');

    expect(fn () => $this->scheduler->book(new BookingRequest($this->lift, slotAt('11:00'), slotAt('12:00'), idempotencyKey: 'form-1')))
        ->toThrow(BookingRuleViolation::class, 'Esta chave de idempotência já foi usada para outra reserva.');

    expect(Booking::query()->count())->toBe(1);
});

it('keeps idempotency keys per workshop', function () {
    $this->scheduler->book(new BookingRequest($this->lift, slotAt('09:00'), slotAt('10:00'), idempotencyKey: 'form-1'));

    $other = Workshop::factory()->create();
    $this->actingAs(User::factory()->for($other)->owner()->create());
    $bay = app(BayAgenda::class)->addBay('Elevador 1', BayKind::Lift);

    $booking = app(BayScheduler::class)->book(new BookingRequest($bay, slotAt('09:00'), slotAt('10:00'), idempotencyKey: 'form-1'));

    expect($booking->workshop_id)->toBe($other->id)
        ->and(Booking::query()->count())->toBe(1);
});

it('moves and cancels through the contract', function () {
    $booking = $this->scheduler->book(new BookingRequest($this->lift, slotAt('09:00'), slotAt('10:00')));
    $this->scheduler->book(new BookingRequest($this->box, slotAt('13:00'), slotAt('14:00')));

    $this->scheduler->move($booking, $this->box, slotAt('14:00'), slotAt('15:00'));
    expect($booking->fresh())->bay_id->toBe($this->box->id);

    expect(fn () => $this->scheduler->move($booking, $this->box, slotAt('13:30'), slotAt('14:30')))
        ->toThrow(BookingRuleViolation::class, 'das 13:00 às 14:00');

    $this->scheduler->cancel($booking);
    expect(Booking::query()->count())->toBe(1);
});

it('books once when the agenda form is submitted twice', function () {
    $component = Livewire::test(BaySchedule::class)
        ->call('newBooking', $this->lift->id, '2026-12-09')
        ->set('startTime', '14:00')
        ->set('endTime', '15:00');

    $component->call('saveBooking')->assertHasNoErrors();
    $component->call('saveBooking')->assertHasNoErrors();

    expect(Booking::query()->count())->toBe(1);
});

it('gives a refused attempt a fresh key so the corrected one is booked', function () {
    $this->scheduler->book(new BookingRequest($this->lift, slotAt('14:00', '2026-12-09'), slotAt('15:00', '2026-12-09')));

    $component = Livewire::test(BaySchedule::class)
        ->call('newBooking', $this->lift->id, '2026-12-09')
        ->set('startTime', '14:00')
        ->set('endTime', '15:00');
    $key = $component->get('bookingKey');

    $component->call('saveBooking')->assertHasErrors('startTime');
    expect($component->get('bookingKey'))->not->toBe($key)->not->toBe('');

    $component->set('startTime', '15:00')->set('endTime', '16:00')->call('saveBooking')->assertHasNoErrors();
    expect(Booking::query()->count())->toBe(2);
});
