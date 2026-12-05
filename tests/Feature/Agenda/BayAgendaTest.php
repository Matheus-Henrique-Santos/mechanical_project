<?php

use App\Agenda\BayAgenda;
use App\Enums\BayKind;
use App\Enums\ServiceOrderStatus;
use App\Exceptions\BookingRuleViolation;
use App\Models\Bay;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\ServiceOrders\ServiceOrderDesk;
use App\Support\Quantity;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    // Monday.
    Carbon::setTestNow('2026-12-07 07:00');

    $this->workshop = Workshop::factory()->create();
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
    $this->actingAs($this->advisor);

    $this->agenda = app(BayAgenda::class);
    $this->lift = $this->agenda->addBay('Elevador 1', BayKind::Lift);
    $this->box = $this->agenda->addBay('Box 2', BayKind::Box);
});

function agendaAt(string $time): CarbonImmutable
{
    return CarbonImmutable::parse("2026-12-07 {$time}");
}

it('books a bay inside the opening hours', function () {
    $booking = $this->agenda->book($this->lift, agendaAt('09:00'), agendaAt('10:30'), notes: '  Alinhamento  ', actor: $this->advisor);

    expect($booking->fresh())
        ->bay_id->toBe($this->lift->id)
        ->notes->toBe('Alinhamento')
        ->created_by->toBe($this->advisor->id)
        ->and($booking->starts_at->format('Y-m-d H:i'))->toBe('2026-12-07 09:00')
        ->and($booking->durationInMinutes())->toBe(90);
});

it('refuses an overlapping booking of the same bay and says what is in the way', function (string $start, string $end) {
    $this->agenda->book($this->lift, agendaAt('09:00'), agendaAt('11:00'));

    expect(fn () => $this->agenda->book($this->lift, agendaAt($start), agendaAt($end)))
        ->toThrow(BookingRuleViolation::class, 'Este box já está reservado das 09:00 às 11:00.');

    expect(Booking::query()->count())->toBe(1);
})->with([
    'same slot' => ['09:00', '11:00'],
    'starts inside' => ['10:00', '12:00'],
    'ends inside' => ['08:00', '09:15'],
    'contains it' => ['08:00', '12:00'],
    'inside it' => ['09:30', '10:00'],
]);

it('lets bookings touch end to start and other bays run in parallel', function () {
    $this->agenda->book($this->lift, agendaAt('09:00'), agendaAt('10:00'));
    $this->agenda->book($this->lift, agendaAt('10:00'), agendaAt('11:00'));
    $this->agenda->book($this->lift, agendaAt('08:00'), agendaAt('09:00'));
    $this->agenda->book($this->box, agendaAt('09:00'), agendaAt('10:00'));

    expect(Booking::query()->count())->toBe(4);
});

it('refuses bookings outside the opening hours', function (string $start, string $end) {
    $this->agenda->book($this->lift, CarbonImmutable::parse($start), CarbonImmutable::parse($end));
})->with([
    'before opening' => ['2026-12-07 07:30', '2026-12-07 08:30'],
    'after closing' => ['2026-12-07 17:30', '2026-12-07 18:30'],
    'sunday' => ['2026-12-13 09:00', '2026-12-13 10:00'],
    'overnight' => ['2026-12-07 17:00', '2026-12-08 09:00'],
])->throws(BookingRuleViolation::class, 'Fora do expediente da oficina (Segunda a sábado, 08:00–18:00).');

it('follows the opening hours the owner sets', function () {
    $this->agenda->setOpeningHours($this->workshop, [1, 2, 3, 4, 5], '07:00', '12:00');

    $this->agenda->book($this->lift, agendaAt('07:00'), agendaAt('08:00'));

    expect(fn () => $this->agenda->book($this->lift, agendaAt('12:00'), agendaAt('13:00')))
        ->toThrow(BookingRuleViolation::class, 'Fora do expediente da oficina (Segunda a sexta, 07:00–12:00).')
        ->and($this->workshop->fresh()->working_days)->toBe('1,2,3,4,5');
});

it('refuses empty intervals and times off the 15-minute grid', function (string $start, string $end, string $message) {
    expect(fn () => $this->agenda->book($this->lift, agendaAt($start), agendaAt($end)))->toThrow(BookingRuleViolation::class, $message);
})->with([
    ['10:00', '10:00', 'O fim da reserva deve ser depois do início.'],
    ['11:00', '10:00', 'O fim da reserva deve ser depois do início.'],
    ['09:10', '10:00', 'Use horários de 15 em 15 minutos.'],
    ['09:00', '09:50', 'Use horários de 15 em 15 minutos.'],
]);

it('moves a booking without clashing with itself', function () {
    $booking = $this->agenda->book($this->lift, agendaAt('09:00'), agendaAt('11:00'));
    $this->agenda->book($this->box, agendaAt('13:00'), agendaAt('14:00'));

    $this->agenda->reschedule($booking, $this->lift, agendaAt('10:00'), agendaAt('12:00'));
    expect($booking->fresh()->starts_at->format('H:i'))->toBe('10:00');

    expect(fn () => $this->agenda->reschedule($booking, $this->box, agendaAt('13:30'), agendaAt('14:30')))
        ->toThrow(BookingRuleViolation::class, 'das 13:00 às 14:00');

    $this->agenda->reschedule($booking, $this->box, agendaAt('14:00'), agendaAt('15:00'));
    expect($booking->fresh()->bay_id)->toBe($this->box->id);
});

it('links bookings to open service orders only', function () {
    $customer = Customer::factory()->for($this->workshop)->create();
    $vehicle = Vehicle::factory()->for($customer)->create();
    $desk = app(ServiceOrderDesk::class);
    $order = $desk->openWalkIn($customer, $vehicle);

    $booking = $this->agenda->book($this->lift, agendaAt('09:00'), agendaAt('10:00'), $order);
    expect($booking->serviceOrder?->is($order))->toBeTrue();

    $desk->addService($order, Service::factory()->for($this->workshop)->create(), Quantity::fromMilli(1000));
    foreach ([ServiceOrderStatus::InProgress, ServiceOrderStatus::Ready, ServiceOrderStatus::Delivered] as $status) {
        $desk->moveTo($order, $status, withBalance: true);
    }

    expect(fn () => $this->agenda->book($this->lift, agendaAt('10:00'), agendaAt('11:00'), $order->fresh()))
        ->toThrow(BookingRuleViolation::class, 'Esta ordem de serviço já foi entregue.');
});

it('keeps deactivated bays out of the agenda and protects their upcoming bookings', function () {
    $booking = $this->agenda->book($this->lift, agendaAt('09:00'), agendaAt('10:00'));

    expect(fn () => $this->agenda->deactivateBay($this->lift))
        ->toThrow(BookingRuleViolation::class, 'Há 1 reserva futura neste box');

    $this->agenda->cancel($booking);
    $this->agenda->deactivateBay($this->lift);

    expect($this->lift->fresh()->active)->toBeFalse()
        ->and(fn () => $this->agenda->book($this->lift->fresh(), agendaAt('09:00'), agendaAt('10:00')))
        ->toThrow(BookingRuleViolation::class, 'Este box está desativado.');

    $this->agenda->reactivateBay($this->lift);
    expect($this->agenda->book($this->lift->fresh(), agendaAt('09:00'), agendaAt('10:00'))->exists)->toBeTrue();
});

it('does not let past bookings block deactivating a bay', function () {
    $this->agenda->book($this->lift, agendaAt('09:00'), agendaAt('10:00'));
    Carbon::setTestNow('2026-12-07 10:00');

    $this->agenda->deactivateBay($this->lift);

    expect($this->lift->fresh()->active)->toBeFalse();
});

it('keeps bay names unique per workshop, ignoring case', function () {
    expect(fn () => $this->agenda->addBay('  elevador   1 ', BayKind::Box))
        ->toThrow(BookingRuleViolation::class, 'Já existe um box com esse nome.');

    $this->agenda->renameBay($this->lift, 'ELEVADOR 1', BayKind::Lift);
    expect($this->lift->fresh()->name)->toBe('ELEVADOR 1');

    $other = Workshop::factory()->create();
    $this->actingAs(User::factory()->for($other)->owner()->create());

    expect($this->agenda->addBay('Elevador 1', BayKind::Lift)->workshop_id)->toBe($other->id);
});

it('keeps each workshop agenda to itself', function () {
    $this->agenda->book($this->lift, agendaAt('09:00'), agendaAt('10:00'));

    $this->actingAs(User::factory()->for(Workshop::factory())->owner()->create());

    expect(Bay::query()->count())->toBe(0)
        ->and(Booking::query()->count())->toBe(0);
});

it('lets the database refuse overlaps written around the agenda', function () {
    $this->agenda->book($this->lift, agendaAt('09:00'), agendaAt('11:00'));

    $sneak = new Booking(['bay_id' => $this->lift->id, 'starts_at' => agendaAt('10:00'), 'ends_at' => agendaAt('12:00')]);

    expect(fn () => DB::transaction(fn () => $sneak->save()))->toThrow(QueryException::class, 'bookings_no_overlap');

    $this->agenda->book($this->box, agendaAt('10:00'), agendaAt('12:00'));
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'Exclusion constraints need PostgreSQL.');
