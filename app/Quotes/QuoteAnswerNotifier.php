<?php

namespace App\Quotes;

use App\Enums\WorkshopRole;
use App\Models\Quote;
use App\Models\User;
use App\Notifications\QuoteAnswered;
use Illuminate\Support\Facades\Notification;

/**
 * E-mails the active owners and advisors of the quote's workshop, plus whoever
 * wrote the quote if they are still active, once the customer has answered.
 */
final class QuoteAnswerNotifier
{
    public function notify(Quote $quote): void
    {
        $quote->loadMissing(['items', 'customer', 'vehicle']);

        $recipients = User::query()
            ->where('workshop_id', $quote->workshop_id)
            ->whereNull('deactivated_at')
            ->get()
            ->filter(fn (User $user): bool => in_array($user->role, [WorkshopRole::Owner, WorkshopRole::Advisor], true)
                || $user->id === $quote->created_by);

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send($recipients, new QuoteAnswered(
            quoteNumber: $quote->formattedNumber(),
            customerName: $quote->customer->name,
            vehicle: trim($quote->vehicle->licensePlate()->formatted().' · '.$quote->vehicle->brand.' '.$quote->vehicle->model),
            outcome: $quote->isPartiallyApproved() ? 'aprovado em parte' : mb_strtolower($quote->status->label()),
            approvedTotal: $quote->approvedTotals()->total()->format(),
            quoteUrl: route('quotes.show', $quote),
        ));
    }
}
