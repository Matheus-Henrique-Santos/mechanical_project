<?php

namespace App\Quotes;

use App\Enums\QuoteItemKind;
use App\Enums\QuoteStatus;
use App\Exceptions\QuoteRuleViolation;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of quotes. Numbers are handed out with the workshop row locked
 * (sequential, no gaps, even with two advisors saving at once) and every change
 * re-reads the quote locked, so nothing slips into a quote that was just sent.
 */
final class QuoteBook
{
    public const MAX_VALID_DAYS = 90;

    public function open(Customer $customer, Vehicle $vehicle, int $validDays, ?User $actor = null, ?string $notes = null): Quote
    {
        return DB::transaction(function () use ($customer, $vehicle, $validDays, $actor, $notes): Quote {
            $workshop = Workshop::hold($customer->workshop_id);

            if (! $vehicle->stillBelongsTo($customer)) {
                throw QuoteRuleViolation::vehicleOfAnotherCustomer();
            }

            $workshop->last_quote_number++;
            $workshop->save();

            $quote = new Quote([
                'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'mileage' => $vehicle->mileage,
                'valid_days' => $validDays,
                'valid_until' => Carbon::today()->addDays($validDays),
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);
            $quote->number = $workshop->last_quote_number;
            $quote->created_by = $actor?->id;
            $quote->save();

            return $quote;
        });
    }

    public function addPart(Quote $quote, Part $part, Quantity $quantity, Money $discount): QuoteItem
    {
        if (! $part->active) {
            throw QuoteRuleViolation::inactive($part->name);
        }

        if (! $part->unit->allowsFractions() && ! $quantity->isWhole()) {
            throw QuoteRuleViolation::fraction($part->name);
        }

        return $this->addLine($quote, QuoteItemKind::Part, $part->id, "{$part->name} ({$part->sku})", $quantity, $part->price, $discount);
    }

    public function addService(Quote $quote, Service $service, Quantity $quantity, Money $discount): QuoteItem
    {
        if (! $service->active) {
            throw QuoteRuleViolation::inactive($service->name);
        }

        return $this->addLine($quote, QuoteItemKind::Service, $service->id, $service->name, $quantity, $service->price, $discount);
    }

    public function removeItem(Quote $quote, int $itemId): void
    {
        $this->editDraft($quote, function (Quote $locked) use ($itemId): void {
            $locked->items()->whereKey($itemId)->firstOrFail()->delete();
        });
    }

    public function setDiscount(Quote $quote, Money $discount): void
    {
        $this->editDraft($quote, function (Quote $locked) use ($discount): void {
            if ($discount->isNegative() || $discount->cents > $locked->totals()->subtotal()->cents) {
                throw QuoteRuleViolation::discountAboveSubtotal();
            }

            $locked->discount = $discount;
            $locked->save();
        });
    }

    /** Days the customer gets to answer, counted from the day the quote is sent. */
    public function setValidity(Quote $quote, int $days): void
    {
        $this->editDraft($quote, function (Quote $locked) use ($days): void {
            if ($days < 1 || $days > self::MAX_VALID_DAYS) {
                throw QuoteRuleViolation::validityOutOfRange(self::MAX_VALID_DAYS);
            }

            $locked->valid_days = $days;
            $locked->valid_until = Carbon::today()->addDays($days);
            $locked->save();
        });
    }

    /**
     * Draft → sent. Prices are frozen from here on and the validity starts to count:
     * a draft that waited a week for a supplier's price still gives the customer all
     * the days promised.
     */
    public function send(Quote $quote): void
    {
        $this->editDraft($quote, function (Quote $locked): void {
            if ($locked->items->isEmpty()) {
                throw QuoteRuleViolation::empty();
            }

            // A draft does not hold the car: it may have been sold since.
            Workshop::hold($locked->workshop_id);

            if (! $locked->vehicle->stillBelongsTo($locked->customer)) {
                throw QuoteRuleViolation::vehicleChangedOwner();
            }

            $locked->valid_until = Carbon::today()->addDays($locked->valid_days);
            $locked->status = QuoteStatus::Sent;
            $locked->sent_at = Carbon::now();
            $locked->save();
        });
    }

    /**
     * Sent → draft, to fix something before the customer answers: lines and prices change
     * again and the validity counts anew on the next send. The link already shared stops
     * taking answers and tells the customer the quote is being reviewed. Not once answered,
     * nor once past its validity (that one is redone at today's prices instead).
     */
    public function withdraw(Quote $quote): void
    {
        DB::transaction(function () use ($quote): void {
            $locked = Quote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();

            if ($locked->isAnswered()) {
                throw QuoteRuleViolation::alreadyAnswered();
            }

            if ($locked->effectiveStatus() !== QuoteStatus::Sent) {
                throw QuoteRuleViolation::notWithdrawable();
            }

            $locked->status = QuoteStatus::Draft;
            $locked->sent_at = null;
            $locked->customer_viewed_at = null;
            $locked->withdrawn_at = Carbon::now();
            $locked->save();
        });

        $quote->refresh()->load('items');
    }

    /**
     * Records the customer's answer, line by line. Every line must be answered; the
     * quote becomes approved when at least one line is, rejected otherwise, and
     * keeps when and from where it was answered. Answering an answered quote again
     * changes nothing (a double click, a reloaded form): returns false.
     *
     * @param  array<int, bool>  $answers  approved or not, by item id
     */
    public function answer(Quote $quote, array $answers, ?string $ip, ?string $userAgent): bool
    {
        $answered = DB::transaction(function () use ($quote, $answers, $ip, $userAgent): bool {
            $locked = Quote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();

            if ($locked->isAnswered()) {
                return false;
            }

            if ($locked->status !== QuoteStatus::Sent) {
                throw QuoteRuleViolation::notAwaitingAnswer();
            }

            if ($locked->effectiveStatus() === QuoteStatus::Expired) {
                throw QuoteRuleViolation::expired();
            }

            $locked->load('items');

            foreach ($locked->items as $item) {
                if (! array_key_exists($item->id, $answers)) {
                    throw QuoteRuleViolation::unansweredItems();
                }
            }

            foreach ($locked->items as $item) {
                $item->approved = $answers[$item->id];
                $item->save();
            }

            $locked->status = $locked->items->contains(fn (QuoteItem $item): bool => $item->approved === true) ? QuoteStatus::Approved : QuoteStatus::Rejected;
            $locked->decided_at = Carbon::now();
            $locked->decided_ip = $ip;
            $locked->decided_user_agent = $userAgent !== null ? mb_substr($userAgent, 0, 255) : null;
            $locked->save();

            return true;
        });

        $quote->refresh()->load('items');

        return $answered;
    }

    /**
     * A new draft with the same lines at today's catalog prices, for a quote that can go
     * no further (expired, rejected, or approved into an order that was cancelled). The
     * old quote stays as it is. Lines no longer sold are left out and reported; discounts
     * are kept as far as the new prices allow.
     */
    public function redo(Quote $quote, ?User $actor = null): RedoneQuote
    {
        if (! $quote->canBeRedone()) {
            throw QuoteRuleViolation::notRedoable();
        }

        return DB::transaction(function () use ($quote, $actor): RedoneQuote {
            $quote->loadMissing(['customer', 'vehicle', 'items']);
            $draft = $this->open($quote->customer, $quote->vehicle, $quote->valid_days, $actor, $quote->notes);
            $leftOut = [];

            foreach ($quote->items as $item) {
                $part = $item->part_id !== null ? Part::query()->find($item->part_id) : null;
                $service = $item->service_id !== null ? Service::query()->find($item->service_id) : null;
                $catalog = $part ?? $service;

                if ($catalog === null) {
                    $leftOut[] = $item->description;

                    continue;
                }

                $discount = self::atMost($item->discount, $item->quantity->times($catalog->price));

                try {
                    $catalog instanceof Part
                        ? $this->addPart($draft, $catalog, $item->quantity, $discount)
                        : $this->addService($draft, $catalog, $item->quantity, $discount);
                } catch (QuoteRuleViolation) {
                    // Deactivated since, or a unit that no longer takes fractions.
                    $leftOut[] = $item->description;
                }
            }

            if (! $quote->discount->isZero()) {
                $this->setDiscount($draft, self::atMost($quote->discount, $draft->totals()->subtotal()));
            }

            return new RedoneQuote($draft->load('items'), $leftOut);
        });
    }

    private static function atMost(Money $amount, Money $limit): Money
    {
        return $amount->cents > $limit->cents ? $limit : $amount;
    }

    private function addLine(Quote $quote, QuoteItemKind $kind, int $catalogId, string $description, Quantity $quantity, Money $unitPrice, Money $discount): QuoteItem
    {
        if (! $quantity->isPositive()) {
            throw new QuoteRuleViolation('Informe uma quantidade maior que zero.');
        }

        if ($discount->isNegative() || $discount->cents > $quantity->times($unitPrice)->cents) {
            throw QuoteRuleViolation::discountAboveLine();
        }

        return $this->editDraft($quote, function (Quote $locked) use ($kind, $catalogId, $description, $quantity, $unitPrice, $discount): QuoteItem {
            return $locked->items()->create([
                'kind' => $kind,
                'part_id' => $kind === QuoteItemKind::Part ? $catalogId : null,
                'service_id' => $kind === QuoteItemKind::Service ? $catalogId : null,
                'description' => mb_substr($description, 0, 160),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount' => $discount,
                'position' => (int) QuoteItem::query()->where('quote_id', $locked->id)->max('position') + 1,
            ]);
        });
    }

    /**
     * @template TResult
     *
     * @param  callable(Quote): TResult  $change
     * @return TResult
     */
    private function editDraft(Quote $quote, callable $change): mixed
    {
        $result = DB::transaction(function () use ($quote, $change): mixed {
            $locked = Quote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();
            $locked->load('items');

            if (! $locked->isDraft()) {
                throw QuoteRuleViolation::notDraft();
            }

            return $change($locked);
        });

        // The caller's instance (a screen, a test) sees the change, lines included.
        $quote->refresh()->load('items');

        return $result;
    }
}
