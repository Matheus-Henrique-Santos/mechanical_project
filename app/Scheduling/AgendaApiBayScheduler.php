<?php

namespace App\Scheduling;

use App\Agenda\BayAgenda;
use App\Agenda\OpeningHours;
use App\Exceptions\BookingRuleViolation;
use App\Models\Bay;
use App\Models\Booking;
use App\Models\ServiceOrder;
use App\Models\Workshop;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * The agenda kept by the external agenda service (SCHEDULING_DRIVER=agenda-api).
 *
 * The service is the judge of overlaps: every booking, move and cancellation is
 * confirmed there first and then mirrored in the local `bookings` table, which the
 * week grid keeps reading. Local rules (grid, opening hours, open order) are checked
 * before calling out; if the mirror still fails, the remote change is undone.
 *
 * Contract used (agenda-api v1, bearer API key):
 * - POST  /v1/resources            {name, external_ref}                         → 201 {id}
 * - GET   /v1/availability         ?resource&from&to&duration (minutes)         → 200 {data: [{starts_at, ends_at}]}
 * - POST  /v1/bookings             {resource_id, starts_at, ends_at, external_ref, metadata} → 201 {id} | 409
 * - PATCH /v1/bookings/{id}        {resource_id, starts_at, ends_at}            → 200 | 404 | 409
 * - POST  /v1/bookings/{id}/cancel                                              → 200 | 404
 * POSTs carry an Idempotency-Key, so retrying them after a timeout is safe;
 * errors come as {error: {code, message}}.
 */
final readonly class AgendaApiBayScheduler implements BayScheduler
{
    public function __construct(
        private BayAgenda $agenda,
        private string $url,
        private ?string $key,
        private int $timeout = 5,
        private int $retries = 2,
        private int $retrySleepMs = 200,
    ) {}

    public function availability(Bay $bay, CarbonInterface $day, int $minutes): array
    {
        if ($minutes <= 0 || $minutes % BayAgenda::SLOT_MINUTES !== 0) {
            throw BookingRuleViolation::offGrid(BayAgenda::SLOT_MINUTES);
        }

        $day = CarbonImmutable::instance($day)->startOfDay();
        $hours = OpeningHours::fromWorkshop(Workshop::query()->findOrFail($bay->workshop_id));

        if (! $bay->active || ! $hours->isOpenOn($day)) {
            return [];
        }

        $response = $this->call(fn (PendingRequest $http): Response => $http->get('/v1/availability', [
            'resource' => $this->resourceFor($bay),
            'from' => $day->setTimeFromTimeString($hours->opens)->toIso8601String(),
            'to' => $day->setTimeFromTimeString($hours->closes)->toIso8601String(),
            'duration' => $minutes,
        ]));
        $this->refuse($response);

        /** @var list<array{starts_at?: mixed}> $slots */
        $slots = (array) $response->json('data', []);
        $free = [];

        foreach ($slots as $slot) {
            $start = CarbonImmutable::parse((string) ($slot['starts_at'] ?? ''))->setTimezone((string) config('app.timezone'));

            // The service knows bookings; the workshop's grid and hours are still ours.
            if ($start->minute % BayAgenda::SLOT_MINUTES === 0 && $hours->covers($start, $start->addMinutes($minutes))) {
                $free[] = $start;
            }
        }

        return $free;
    }

    public function book(BookingRequest $request): Booking
    {
        if ($request->idempotencyKey !== null && ($existing = $this->agenda->bookingWithKey($request->idempotencyKey)) !== null) {
            return LocalBayScheduler::replay($existing, $request);
        }

        $this->agenda->assertBookable($request->bay, $request->startsAt, $request->endsAt, $request->order);

        $externalId = $this->createRemote(
            $request->bay,
            $request->startsAt,
            $request->endsAt,
            $request->idempotencyKey ?? (string) Str::uuid(),
            $request->order,
        );

        try {
            return $this->agenda->book(
                $request->bay,
                $request->startsAt,
                $request->endsAt,
                $request->order,
                $request->notes,
                $request->actor,
                $request->idempotencyKey,
                $externalId,
            );
        } catch (Throwable $exception) {
            // A twin request with the same key got the same remote booking and mirrored it
            // first: that booking is the answer, and releasing it would free a taken slot.
            $twin = $request->idempotencyKey !== null ? $this->agenda->bookingWithKey($request->idempotencyKey) : null;

            if ($twin !== null && $twin->external_id === $externalId) {
                return LocalBayScheduler::replay($twin, $request);
            }

            $this->cancelRemoteQuietly($externalId);

            throw $exception;
        }
    }

    public function move(Booking $booking, Bay $bay, CarbonInterface $startsAt, CarbonInterface $endsAt, ?ServiceOrder $order = null, ?string $notes = null): Booking
    {
        $this->agenda->assertBookable($bay, $startsAt, $endsAt, $order);
        $start = CarbonImmutable::instance($startsAt)->setSecond(0)->setMicrosecond(0);
        $end = CarbonImmutable::instance($endsAt)->setSecond(0)->setMicrosecond(0);

        $previousBay = $booking->bay()->firstOrFail();
        [$previousStart, $previousEnd] = [$booking->starts_at, $booking->ends_at];

        $createdNow = $booking->external_id === null;

        if ($createdNow) {
            // Booked before the driver was switched on: the agenda learns about it now.
            $externalId = $this->createRemote($bay, $start, $end, 'booking-'.$booking->id, $order);
            $booking->external_id = $externalId;
        } else {
            $externalId = $booking->external_id;
            $this->patchRemote($externalId, $bay, $start, $end);
        }

        try {
            return $this->agenda->reschedule($booking, $bay, $start, $end, $order, $notes);
        } catch (Throwable $exception) {
            if ($createdNow) {
                // The agenda never had the old slot: drop what this call created there.
                $booking->external_id = null;
                $this->cancelRemoteQuietly($externalId);

                throw $exception;
            }

            try {
                $this->patchRemote($externalId, $previousBay, $previousStart, $previousEnd);
            } catch (Throwable $undo) {
                Log::warning('agenda-api: could not undo a move', ['booking' => $booking->id, 'error' => $undo->getMessage()]);
            }

            throw $exception;
        }
    }

    public function cancel(Booking $booking): void
    {
        if ($booking->external_id !== null) {
            $response = $this->call(fn (PendingRequest $http): Response => $http->post("/v1/bookings/{$booking->external_id}/cancel"));

            // Already gone over there: freeing it here is all that is left.
            if ($response->status() !== 404) {
                $this->refuse($response);
            }
        }

        $this->agenda->cancel($booking);
    }

    private function createRemote(Bay $bay, CarbonImmutable $start, CarbonImmutable $end, string $key, ?ServiceOrder $order): string
    {
        $resource = $this->resourceFor($bay);

        $response = $this->call(fn (PendingRequest $http): Response => $http
            ->withHeaders(['Idempotency-Key' => "torque-{$bay->workshop_id}-{$key}"])
            ->post('/v1/bookings', [
                'resource_id' => $resource,
                'starts_at' => $start->toIso8601String(),
                'ends_at' => $end->toIso8601String(),
                'external_ref' => "torque:workshop:{$bay->workshop_id}:bay:{$bay->id}",
                'metadata' => ['service_order_id' => $order?->id],
            ]));
        $this->refuse($response);

        return $this->idOf($response);
    }

    private function patchRemote(string $externalId, Bay $bay, CarbonInterface $start, CarbonInterface $end): void
    {
        $resource = $this->resourceFor($bay);

        $response = $this->call(fn (PendingRequest $http): Response => $http->patch("/v1/bookings/{$externalId}", [
            'resource_id' => $resource,
            'starts_at' => CarbonImmutable::instance($start)->toIso8601String(),
            'ends_at' => CarbonImmutable::instance($end)->toIso8601String(),
        ]));

        if ($response->status() === 404) {
            throw BookingRuleViolation::goneElsewhere();
        }

        $this->refuse($response);
    }

    /** The bay's resource in the agenda, created (once, idempotently) the first time it is needed. */
    private function resourceFor(Bay $bay): string
    {
        if ($bay->external_resource_id !== null) {
            return $bay->external_resource_id;
        }

        $response = $this->call(fn (PendingRequest $http): Response => $http
            ->withHeaders(['Idempotency-Key' => "torque-{$bay->workshop_id}-bay-{$bay->id}"])
            ->post('/v1/resources', [
                'name' => $bay->name,
                'external_ref' => "torque:workshop:{$bay->workshop_id}:bay:{$bay->id}",
            ]));
        $this->refuse($response);

        $bay->forceFill(['external_resource_id' => $this->idOf($response)])->save();

        return (string) $bay->external_resource_id;
    }

    private function cancelRemoteQuietly(string $externalId): void
    {
        try {
            $this->call(fn (PendingRequest $http): Response => $http->post("/v1/bookings/{$externalId}/cancel"));
        } catch (Throwable $exception) {
            Log::warning('agenda-api: could not release a booking after a local failure', ['booking' => $externalId, 'error' => $exception->getMessage()]);
        }
    }

    /**
     * Sends one request with the API key, retrying connection errors and 5xx answers.
     *
     * @param  Closure(PendingRequest): Response  $send
     */
    private function call(Closure $send): Response
    {
        if ($this->url === '' || $this->key === null || $this->key === '') {
            throw SchedulingUnavailable::notConfigured();
        }

        $http = Http::baseUrl($this->url)
            ->withToken($this->key)
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeout)
            ->retry(
                $this->retries + 1,
                $this->retrySleepMs,
                fn (Throwable $exception): bool => $exception instanceof ConnectionException
                    || ($exception instanceof RequestException && $exception->response->serverError()),
                throw: false,
            );

        try {
            return $send($http);
        } catch (ConnectionException) {
            throw SchedulingUnavailable::afterRetries();
        }
    }

    /** Turns an unsuccessful answer into the violation the person sees. */
    private function refuse(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        if ($response->status() === 409) {
            throw BookingRuleViolation::overlap();
        }

        if ($response->status() === 422) {
            throw BookingRuleViolation::refusedElsewhere((string) ($response->json('error.message') ?? 'dados inválidos.'));
        }

        // 5xx after the retries, or anything the contract does not foresee (bad key, 404 of a resource).
        Log::warning('agenda-api: unexpected answer', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);

        throw SchedulingUnavailable::afterRetries();
    }

    private function idOf(Response $response): string
    {
        $id = $response->json('id');

        if (! is_scalar($id) || (string) $id === '') {
            throw SchedulingUnavailable::afterRetries();
        }

        return (string) $id;
    }
}
