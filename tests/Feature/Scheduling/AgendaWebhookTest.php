<?php

use App\Agenda\BayAgenda;
use App\Enums\BayKind;
use App\Models\Booking;
use App\Models\User;
use App\Models\Workshop;
use App\Scheduling\WebhookSignature;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Carbon::setTestNow('2026-12-07 07:00');

    config([
        'scheduling.driver' => 'agenda-api',
        'scheduling.agenda_api.webhook_secret' => 'whsec_test',
    ]);

    $this->workshop = Workshop::factory()->create();
    $this->actingAs(User::factory()->for($this->workshop)->advisor()->create());
    $agenda = app(BayAgenda::class);
    $lift = $agenda->addBay('Elevador 1', BayKind::Lift);
    $this->booking = $agenda->book($lift, CarbonImmutable::parse('2026-12-07 09:00'), CarbonImmutable::parse('2026-12-07 10:00'), externalId: 'bk_1');
    $this->kept = $agenda->book($lift, CarbonImmutable::parse('2026-12-07 10:00'), CarbonImmutable::parse('2026-12-07 11:00'), externalId: 'bk_2');

    // Webhooks come from a server, not from a signed-in person.
    auth()->logout();
});

/**
 * @param  array<string, mixed>  $payload
 */
function deliverAgendaWebhook(array $payload, ?string $signature = null): TestResponse
{
    $body = json_encode($payload, JSON_THROW_ON_ERROR);
    $signature ??= WebhookSignature::sign($body, 'whsec_test', now()->getTimestamp());

    return test()->call('POST', '/api/webhooks/agenda', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_AGENDA_SIGNATURE' => $signature,
    ], content: $body);
}

it('removes the mirror of a booking cancelled in the agenda, once', function () {
    $payload = ['type' => 'booking.cancelled', 'data' => ['id' => 'bk_1']];

    deliverAgendaWebhook($payload)->assertOk()->assertJson(['status' => 'ok']);
    deliverAgendaWebhook($payload)->assertOk();

    expect(Booking::query()->withoutGlobalScopes()->pluck('external_id')->all())->toBe(['bk_2']);
});

it('refuses unsigned, badly signed and stale deliveries', function (?string $signature) {
    deliverAgendaWebhook(['type' => 'booking.cancelled', 'data' => ['id' => 'bk_1']], $signature ?? '')->assertUnauthorized();

    expect(Booking::query()->withoutGlobalScopes()->count())->toBe(2);
})->with([
    'no signature' => [null],
    'wrong secret' => fn () => WebhookSignature::sign('{"type":"booking.cancelled","data":{"id":"bk_1"}}', 'outro', now()->getTimestamp()),
    'other body' => fn () => WebhookSignature::sign('{"type":"booking.cancelled","data":{"id":"bk_2"}}', 'whsec_test', now()->getTimestamp()),
    'ten minutes old' => fn () => WebhookSignature::sign('{"type":"booking.cancelled","data":{"id":"bk_1"}}', 'whsec_test', now()->subMinutes(10)->getTimestamp()),
    'garbage' => ['t=abc,v1=123'],
]);

it('accepts any of the signatures sent while the secret rotates', function () {
    $body = '{"type":"booking.cancelled","data":{"id":"bk_1"}}';
    $now = now()->getTimestamp();
    $old = explode(',', WebhookSignature::sign($body, 'old_secret', $now))[1];
    $header = WebhookSignature::sign($body, 'whsec_test', $now).','.$old;

    expect(WebhookSignature::verify($header, $body, 'whsec_test', $now, 300))->toBeTrue()
        ->and(WebhookSignature::verify($header, $body, 'old_secret', $now, 300))->toBeTrue()
        ->and(WebhookSignature::verify($header, $body, '', $now, 300))->toBeFalse();
});

it('ignores other events', function () {
    deliverAgendaWebhook(['type' => 'booking.created', 'data' => ['id' => 'bk_9']])->assertStatus(202);

    expect(Booking::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('does not exist while the agenda is local', function () {
    config(['scheduling.driver' => 'local']);

    deliverAgendaWebhook(['type' => 'booking.cancelled', 'data' => ['id' => 'bk_1']])->assertNotFound();
});

it('only removes the booking when the event names its own workshop and bay', function () {
    $ref = "torque:workshop:{$this->workshop->id}:bay:{$this->booking->bay_id}";

    deliverAgendaWebhook(['type' => 'booking.cancelled', 'data' => ['id' => 'bk_1', 'external_ref' => "torque:workshop:999:bay:{$this->booking->bay_id}"]])
        ->assertStatus(202)->assertJson(['status' => 'ignored']);
    expect(Booking::query()->withoutGlobalScopes()->count())->toBe(2);

    deliverAgendaWebhook(['type' => 'booking.cancelled', 'data' => ['id' => 'bk_1', 'external_ref' => $ref]])->assertOk();
    expect(Booking::query()->withoutGlobalScopes()->pluck('external_id')->all())->toBe(['bk_2']);
});

it('never mirrors one external booking twice', function () {
    $this->actingAs(User::factory()->for($this->workshop)->advisor()->create());
    $agenda = app(BayAgenda::class);

    expect(fn () => $agenda->book($this->booking->bay()->firstOrFail(), CarbonImmutable::parse('2026-12-07 11:00'), CarbonImmutable::parse('2026-12-07 12:00'), externalId: 'bk_1'))
        ->toThrow(QueryException::class);
});
