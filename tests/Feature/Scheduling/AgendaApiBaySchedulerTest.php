<?php

use App\Agenda\BayAgenda;
use App\Enums\BayKind;
use App\Exceptions\BookingRuleViolation;
use App\Models\Booking;
use App\Models\User;
use App\Models\Workshop;
use App\Scheduling\BayScheduler;
use App\Scheduling\BookingRequest;
use App\Scheduling\SchedulingUnavailable;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    // Monday.
    Carbon::setTestNow('2026-12-07 07:00');

    config([
        'scheduling.driver' => 'agenda-api',
        'scheduling.agenda_api.url' => 'https://agenda.test',
        'scheduling.agenda_api.key' => 'ag_test_key',
        'scheduling.agenda_api.retries' => 2,
    ]);

    $this->workshop = Workshop::factory()->create();
    $this->actingAs(User::factory()->for($this->workshop)->advisor()->create());

    $this->agenda = app(BayAgenda::class);
    $this->lift = $this->agenda->addBay('Elevador 1', BayKind::Lift);
    $this->scheduler = app(BayScheduler::class);
});

function remoteAt(string $time, string $day = '2026-12-07'): CarbonImmutable
{
    return CarbonImmutable::parse("{$day} {$time}");
}

it('creates the bay resource once, books with the idempotency key and mirrors the booking', function () {
    Http::fake([
        'agenda.test/v1/resources' => Http::response(['id' => 'res_1'], 201),
        'agenda.test/v1/bookings' => Http::sequence()->push(['id' => 'bk_1'], 201)->push(['id' => 'bk_2'], 201),
    ]);

    $booking = $this->scheduler->book(new BookingRequest($this->lift, remoteAt('09:00'), remoteAt('10:00'), notes: 'Revisão', idempotencyKey: 'form-1'));
    $this->scheduler->book(new BookingRequest($this->lift, remoteAt('10:00'), remoteAt('11:00')));

    expect($booking->fresh())
        ->external_id->toBe('bk_1')
        ->idempotency_key->toBe('form-1')
        ->notes->toBe('Revisão')
        ->and($this->lift->fresh()->external_resource_id)->toBe('res_1');

    Http::assertSentCount(3);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://agenda.test/v1/bookings'
        && $request->hasHeader('Authorization', 'Bearer ag_test_key')
        && $request->hasHeader('Idempotency-Key', "torque-{$this->workshop->id}-form-1")
        && $request['resource_id'] === 'res_1'
        && $request['starts_at'] === '2026-12-07T09:00:00-03:00'
        && $request['ends_at'] === '2026-12-07T10:00:00-03:00');
});

it('returns the mirrored booking for a repeated key without calling the agenda', function () {
    Http::fake(['agenda.test/v1/resources' => Http::response(['id' => 'res_1'], 201), 'agenda.test/v1/bookings' => Http::response(['id' => 'bk_1'], 201)]);
    $request = new BookingRequest($this->lift, remoteAt('09:00'), remoteAt('10:00'), idempotencyKey: 'form-1');

    $first = $this->scheduler->book($request);
    expect($this->scheduler->book($request)->id)->toBe($first->id);

    Http::assertSentCount(2);
});

it('turns a 409 of the agenda into the overlap message and keeps nothing locally', function () {
    $this->lift->forceFill(['external_resource_id' => 'res_1'])->save();
    Http::fake(['agenda.test/v1/bookings' => Http::response(['error' => ['code' => 'overlap', 'message' => 'overlap']], 409)]);

    expect(fn () => $this->scheduler->book(new BookingRequest($this->lift, remoteAt('09:00'), remoteAt('10:00'))))
        ->toThrow(BookingRuleViolation::class, 'Este box já está reservado nesse horário.');

    expect(Booking::query()->count())->toBe(0);
    Http::assertSentCount(1);
});

it('retries a 5xx and books when the agenda recovers', function () {
    $this->lift->forceFill(['external_resource_id' => 'res_1'])->save();
    Http::fake(['agenda.test/v1/bookings' => Http::sequence()->push('', 503)->push(['id' => 'bk_1'], 201)]);

    $booking = $this->scheduler->book(new BookingRequest($this->lift, remoteAt('09:00'), remoteAt('10:00')));

    expect($booking->external_id)->toBe('bk_1');
    Http::assertSentCount(2);
});

it('gives up after the retries without booking anything', function () {
    $this->lift->forceFill(['external_resource_id' => 'res_1'])->save();
    Http::fake(['agenda.test/*' => Http::response('', 502)]);

    expect(fn () => $this->scheduler->book(new BookingRequest($this->lift, remoteAt('09:00'), remoteAt('10:00'))))
        ->toThrow(SchedulingUnavailable::class, 'A agenda externa não respondeu.');

    expect(Booking::query()->count())->toBe(0);
    Http::assertSentCount(3);
});

it('checks the local rules before calling the agenda', function () {
    Http::fake();

    expect(fn () => $this->scheduler->book(new BookingRequest($this->lift, remoteAt('09:00', '2026-12-13'), remoteAt('10:00', '2026-12-13'))))
        ->toThrow(BookingRuleViolation::class, 'Fora do expediente da oficina');

    Http::assertNothingSent();
});

it('releases the remote booking when the local mirror refuses it', function () {
    // A booking the agenda does not know about (made before the driver was switched on).
    $this->agenda->book($this->lift, remoteAt('09:00'), remoteAt('10:00'));
    $this->lift->forceFill(['external_resource_id' => 'res_1'])->save();
    Http::fake([
        'agenda.test/v1/bookings' => Http::response(['id' => 'bk_9'], 201),
        'agenda.test/v1/bookings/bk_9/cancel' => Http::response(['id' => 'bk_9', 'status' => 'cancelled']),
    ]);

    expect(fn () => $this->scheduler->book(new BookingRequest($this->lift, remoteAt('09:30'), remoteAt('10:30'))))
        ->toThrow(BookingRuleViolation::class, 'das 09:00 às 10:00');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://agenda.test/v1/bookings/bk_9/cancel');
    expect(Booking::query()->count())->toBe(1);
});

it('moves through PATCH and keeps the local slot when the agenda says it is taken', function () {
    $this->lift->forceFill(['external_resource_id' => 'res_1'])->save();
    Http::fake([
        'agenda.test/v1/bookings' => Http::response(['id' => 'bk_1'], 201),
        'agenda.test/v1/bookings/bk_1' => Http::sequence()->push(['id' => 'bk_1'])->push(['error' => ['code' => 'overlap']], 409),
    ]);
    $booking = $this->scheduler->book(new BookingRequest($this->lift, remoteAt('09:00'), remoteAt('10:00')));

    $this->scheduler->move($booking, $this->lift, remoteAt('11:00'), remoteAt('12:00'));
    expect($booking->fresh()->starts_at->format('H:i'))->toBe('11:00');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'PATCH' && $request['starts_at'] === '2026-12-07T11:00:00-03:00');

    expect(fn () => $this->scheduler->move($booking, $this->lift, remoteAt('15:00'), remoteAt('16:00')))
        ->toThrow(BookingRuleViolation::class, 'Este box já está reservado nesse horário.');
    expect($booking->fresh()->starts_at->format('H:i'))->toBe('11:00');
});

it('cancels remotely first, and frees the slot when the agenda already lost it', function () {
    $this->lift->forceFill(['external_resource_id' => 'res_1'])->save();
    Http::fake([
        'agenda.test/v1/bookings' => Http::sequence()->push(['id' => 'bk_1'], 201)->push(['id' => 'bk_2'], 201)->push(['id' => 'bk_3'], 201),
        'agenda.test/v1/bookings/bk_1/cancel' => Http::response(['status' => 'cancelled']),
        'agenda.test/v1/bookings/bk_2/cancel' => Http::response(['error' => ['code' => 'not_found']], 404),
        'agenda.test/v1/bookings/bk_3/cancel' => Http::response('', 500),
    ]);
    $first = $this->scheduler->book(new BookingRequest($this->lift, remoteAt('09:00'), remoteAt('10:00')));
    $second = $this->scheduler->book(new BookingRequest($this->lift, remoteAt('10:00'), remoteAt('11:00')));
    $third = $this->scheduler->book(new BookingRequest($this->lift, remoteAt('11:00'), remoteAt('12:00')));

    $this->scheduler->cancel($first);
    $this->scheduler->cancel($second);
    expect(fn () => $this->scheduler->cancel($third))->toThrow(SchedulingUnavailable::class);

    // The one the agenda could not cancel stays, so both sides still agree.
    expect(Booking::query()->pluck('external_id')->all())->toBe(['bk_3']);
});

it('reads availability from the agenda inside the workshop hours and grid', function () {
    $this->lift->forceFill(['external_resource_id' => 'res_1'])->save();
    Http::fake(['agenda.test/v1/availability*' => Http::response(['data' => [
        ['starts_at' => '2026-12-07T07:00:00-03:00', 'ends_at' => '2026-12-07T08:00:00-03:00'],
        ['starts_at' => '2026-12-07T12:00:00Z', 'ends_at' => '2026-12-07T13:00:00Z'],
        ['starts_at' => '2026-12-07T10:10:00-03:00', 'ends_at' => '2026-12-07T11:10:00-03:00'],
        ['starts_at' => '2026-12-07T17:30:00-03:00', 'ends_at' => '2026-12-07T18:30:00-03:00'],
    ]])]);

    $starts = array_map(fn (CarbonImmutable $start): string => $start->format('H:i'), $this->scheduler->availability($this->lift, remoteAt('00:00'), 60));

    expect($starts)->toBe(['09:00']);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'resource=res_1') && str_contains($request->url(), 'duration=60'));
});

it('says the agenda is not configured instead of calling it without a key', function () {
    config(['scheduling.agenda_api.key' => null]);

    expect(fn () => app(BayScheduler::class)->book(new BookingRequest($this->lift, remoteAt('09:00'), remoteAt('10:00'))))
        ->toThrow(SchedulingUnavailable::class, 'A agenda externa não está configurada');
});

it('answers a twin request with the booking it mirrored first and keeps the remote one', function () {
    $this->lift->forceFill(['external_resource_id' => 'res_1'])->save();
    Http::fake([
        'agenda.test/v1/bookings' => function () {
            // The twin request (same key) mirrors the same remote booking while this one waits.
            $this->agenda->book($this->lift, remoteAt('09:00'), remoteAt('10:00'), idempotencyKey: 'form-1', externalId: 'bk_1');

            return Http::response(['id' => 'bk_1'], 201);
        },
        'agenda.test/v1/bookings/*' => Http::response(['status' => 'cancelled']),
    ]);

    $booking = $this->scheduler->book(new BookingRequest($this->lift, remoteAt('09:00'), remoteAt('10:00'), idempotencyKey: 'form-1'));

    expect($booking->external_id)->toBe('bk_1')
        ->and(Booking::query()->count())->toBe(1);
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/cancel'));
});

it('drops the remote booking it created when moving a booking the agenda did not know fails locally', function () {
    // Booked before the driver was switched on, so it has no external id yet.
    $old = $this->agenda->book($this->lift, remoteAt('09:00'), remoteAt('10:00'));
    $this->agenda->book($this->lift, remoteAt('11:00'), remoteAt('12:00'));
    $this->lift->forceFill(['external_resource_id' => 'res_1'])->save();
    Http::fake([
        'agenda.test/v1/bookings' => Http::response(['id' => 'bk_7'], 201),
        'agenda.test/v1/bookings/bk_7/cancel' => Http::response(['status' => 'cancelled']),
        'agenda.test/v1/bookings/bk_7' => Http::response(['id' => 'bk_7']),
    ]);

    expect(fn () => $this->scheduler->move($old, $this->lift, remoteAt('11:00'), remoteAt('12:00')))
        ->toThrow(BookingRuleViolation::class);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://agenda.test/v1/bookings/bk_7/cancel');
    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'PATCH');
    expect($old->fresh()->external_id)->toBeNull()
        ->and($old->fresh()->starts_at->format('H:i'))->toBe('09:00');
});
