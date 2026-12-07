<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Workshop;
use App\Scheduling\WebhookSignature;
use App\Tenancy\CurrentWorkshop;
use App\Tenancy\WorkshopScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Changes made directly in the external agenda (SCHEDULING_DRIVER=agenda-api) reach
 * the local mirror here. Unsigned, badly signed or stale deliveries are a 401; the
 * route does not exist while the local driver is in use. When the event carries the
 * external_ref Torque sent on creation, it must name the booking's own workshop and
 * bay, otherwise nothing is touched.
 */
class AgendaWebhookController extends Controller
{
    public function __invoke(Request $request, CurrentWorkshop $tenant): JsonResponse
    {
        abort_unless(config('scheduling.driver') === 'agenda-api', 404);

        $valid = WebhookSignature::verify(
            $request->headers->get('X-Agenda-Signature'),
            $request->getContent(),
            (string) config('scheduling.agenda_api.webhook_secret'),
            now()->getTimestamp(),
            (int) config('scheduling.agenda_api.webhook_tolerance'),
        );

        if (! $valid) {
            return response()->json(['message' => 'Assinatura inválida.'], 401);
        }

        $type = $request->json('type');
        $externalId = $request->json('data.id');

        if ($type !== 'booking.cancelled' || ! is_scalar($externalId)) {
            return response()->json(['status' => 'ignored'], 202);
        }

        // The webhook has no user: find the mirror across workshops, then act as its workshop.
        $booking = Booking::query()->withoutGlobalScope(WorkshopScope::class)->where('external_id', (string) $externalId)->first();

        if ($booking !== null && ! $this->sameBay($request->json('data.external_ref'), $booking)) {
            Log::warning('agenda-api: webhook names a booking of another bay', ['booking' => $booking->id, 'external_id' => $externalId]);

            return response()->json(['status' => 'ignored'], 202);
        }

        if ($booking !== null) {
            $tenant->runAs(Workshop::query()->findOrFail($booking->workshop_id), fn () => $booking->delete());
        }

        // Cancelling what is already gone is fine: deliveries can repeat.
        return response()->json(['status' => 'ok']);
    }

    private function sameBay(mixed $externalRef, Booking $booking): bool
    {
        return $externalRef === null
            || $externalRef === "torque:workshop:{$booking->workshop_id}:bay:{$booking->bay_id}";
    }
}
