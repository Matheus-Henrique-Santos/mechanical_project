<?php

namespace App\ServiceOrders;

use App\Aftercare\ServiceAftercare;
use App\Enums\QuoteItemKind;
use App\Enums\QuoteStatus;
use App\Enums\ServiceOrderStatus;
use App\Exceptions\MileageWentBackwards;
use App\Exceptions\ServiceOrderRuleViolation;
use App\Exceptions\StockRuleViolation;
use App\Inventory\StockLedger;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Payments\Cashier;
use App\Quotes\QuoteTotals;
use App\Scheduling\BayScheduler;
use App\Scheduling\SchedulingUnavailable;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The only writer of service orders.
 *
 * Numbers are handed out with the workshop row locked (sequential, no gaps), every
 * change re-reads the order locked, and status changes follow
 * ServiceOrderStatus::transitions(). Starting the work takes the parts off the shelf
 * through the stock ledger, keyed by the order line, so a retry, a double click or
 * going back to work after "ready" never takes the same parts twice. The car is
 * only handed back paid in full, unless the caller explicitly lets it go with a balance;
 * delivering freezes the warranties and schedules the revision reminders.
 */
final class ServiceOrderDesk
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly Cashier $cashier,
        private readonly ServiceAftercare $aftercare,
        private readonly BayScheduler $scheduler,
    ) {}

    /**
     * Turns an approved quote into an order with the lines the customer approved, at
     * the prices they approved. Opening it again returns the order already opened.
     */
    public function openFromQuote(Quote $quote, ?User $actor = null): ServiceOrder
    {
        $order = DB::transaction(function () use ($quote, $actor): ServiceOrder {
            $locked = Quote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();

            $existing = ServiceOrder::query()->where('quote_id', $locked->id)->first();

            if ($existing !== null) {
                return $existing;
            }

            if ($locked->status !== QuoteStatus::Approved) {
                throw ServiceOrderRuleViolation::quoteNotApproved();
            }

            $locked->load('items');

            // The customer may have taken weeks to approve: the car's last reading, not the quote's copy.
            $mileage = Vehicle::query()->findOrFail($locked->vehicle_id)->mileage ?? $locked->mileage;

            $order = $this->newOrder($locked->workshop_id, $locked->customer_id, $locked->vehicle_id, $mileage, $actor, function (ServiceOrder $order) use ($locked): void {
                $order->quote_id = $locked->id;
                // The approved lines carry their share of the quote discount, never all of it.
                $order->discount = $locked->approvedTotals()->discount;
            });

            $position = 0;

            foreach ($locked->items->filter(fn (QuoteItem $item): bool => $item->approved === true) as $item) {
                $order->items()->create([
                    'quote_item_id' => $item->id,
                    'kind' => $item->kind,
                    'part_id' => $item->part_id,
                    'service_id' => $item->service_id,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'discount' => $item->discount,
                    'position' => ++$position,
                ]);
            }

            return $order;
        });

        return $order->load('items');
    }

    /**
     * A car that came in without a quote: lines are added from the catalog while the
     * order is open. $mileage is the odometer read at check-in, when it was read.
     *
     * @throws MileageWentBackwards
     * @throws ServiceOrderRuleViolation
     */
    public function openWalkIn(Customer $customer, Vehicle $vehicle, ?string $complaint = null, ?User $actor = null, ?int $mileage = null, bool $confirmDecrease = false): ServiceOrder
    {
        $order = DB::transaction(function () use ($customer, $vehicle, $complaint, $actor, $mileage, $confirmDecrease): ServiceOrder {
            Workshop::query()->whereKey($customer->workshop_id)->lockForUpdate()->firstOrFail();

            if (! $vehicle->stillBelongsTo($customer)) {
                throw ServiceOrderRuleViolation::vehicleOfAnotherCustomer();
            }

            if ($mileage !== null) {
                $this->readOdometer($customer->workshop_id, $vehicle->id, $mileage, $confirmDecrease);
            }

            return $this->newOrder($customer->workshop_id, $customer->id, $vehicle->id, $mileage ?? $vehicle->mileage, $actor, function (ServiceOrder $order) use ($complaint): void {
                $order->complaint = $complaint !== null && trim($complaint) !== '' ? mb_substr(trim($complaint), 0, 2000) : null;
            });
        });

        return $order->load('items');
    }

    /**
     * The odometer read (or corrected) while the car is in the shop. It goes to the
     * vehicle too: the warranties and the next revision count from there.
     *
     * @throws MileageWentBackwards
     * @throws ServiceOrderRuleViolation
     */
    public function recordMileage(ServiceOrder $order, int $mileage, bool $confirmDecrease = false): void
    {
        $this->change($order, function (ServiceOrder $locked) use ($mileage, $confirmDecrease): void {
            if ($locked->status === ServiceOrderStatus::Delivered) {
                throw ServiceOrderRuleViolation::delivered();
            }

            if ($locked->status === ServiceOrderStatus::Cancelled) {
                throw ServiceOrderRuleViolation::cancelled();
            }

            $this->readOdometer($locked->workshop_id, $locked->vehicle_id, $mileage, $confirmDecrease);
            $locked->mileage = $mileage;
            $locked->save();
        });
    }

    public function addPart(ServiceOrder $order, Part $part, Quantity $quantity): ServiceOrderItem
    {
        if (! $part->active) {
            throw new ServiceOrderRuleViolation("\"{$part->name}\" está desativada no catálogo.");
        }

        if (! $part->unit->allowsFractions() && ! $quantity->isWhole()) {
            throw new ServiceOrderRuleViolation("\"{$part->name}\" não aceita quantidade fracionada.");
        }

        return $this->addLine($order, QuoteItemKind::Part, $part->id, "{$part->name} ({$part->sku})", $quantity, $part->price);
    }

    public function addService(ServiceOrder $order, Service $service, Quantity $quantity): ServiceOrderItem
    {
        if (! $service->active) {
            throw new ServiceOrderRuleViolation("\"{$service->name}\" está desativado no catálogo.");
        }

        return $this->addLine($order, QuoteItemKind::Service, $service->id, $service->name, $quantity, $service->price);
    }

    /**
     * Takes a line off the order while the car is still being worked on (open, in
     * progress or waiting for parts): a part found unnecessary, or the one the order
     * is waiting for. A part already taken off the shelf goes back through the stock
     * ledger at the cost it left with, keyed by the line, the same key cancelling uses,
     * so the parts are never returned twice.
     */
    public function removeItem(ServiceOrder $order, int $itemId, ?User $actor = null): void
    {
        $this->change($order, function (ServiceOrder $locked) use ($itemId, $actor): void {
            if (! $locked->status->cancellable()) {
                throw ServiceOrderRuleViolation::linesLocked($locked->status);
            }

            $item = $locked->items()->whereKey($itemId)->firstOrFail();
            $before = self::quotedSubtotal($locked);

            if ($item->stock_movement_id !== null) {
                $exit = StockMovement::query()->findOrFail($item->stock_movement_id);
                $this->ledger->returnIssued($exit, "Item removido da OS {$locked->formattedNumber()}", $item->stockReference().':return', $actor);
            }

            $item->delete();
            $locked->load('items');

            // The order discount is the share the approved quote lines carry: removing one
            // of them takes its share away too, so what is left is never discounted twice.
            if ($item->quote_item_id !== null) {
                $locked->discount = self::proportionalDiscount($locked->discount, $before, self::quotedSubtotal($locked));
                $locked->save();
            }

            // A deposit already taken must still be covered by what is left on the order.
            $paid = $this->cashier->paid($locked);

            if ($locked->totals()->total()->cents < $paid->cents) {
                throw ServiceOrderRuleViolation::belowPaid($paid);
            }
        });
    }

    /** Hands the order to a member of the team, or takes it back with null. */
    public function assign(ServiceOrder $order, ?User $mechanic): void
    {
        $this->change($order, function (ServiceOrder $locked) use ($mechanic): void {
            if ($locked->status === ServiceOrderStatus::Delivered) {
                throw ServiceOrderRuleViolation::delivered();
            }

            if ($locked->status === ServiceOrderStatus::Cancelled) {
                throw ServiceOrderRuleViolation::cancelled();
            }

            if ($mechanic !== null && ($mechanic->workshop_id !== $locked->workshop_id || ! $mechanic->isActive())) {
                throw ServiceOrderRuleViolation::invalidMechanic();
            }

            $locked->mechanic_id = $mechanic?->id;
            $locked->save();
        });
    }

    /**
     * Moves the order along the yard. Starting (or resuming) the work issues every
     * part line not issued yet; when the shelf is short the order waits for parts
     * instead, and the shortages say what is missing. Delivering needs the order paid
     * in full; $withBalance hands the car back with money still owed (the caller
     * checks who may do that).
     */
    public function moveTo(ServiceOrder $order, ServiceOrderStatus $target, ?User $actor = null, bool $withBalance = false): StatusChange
    {
        return $this->change($order, function (ServiceOrder $locked) use ($target, $actor, $withBalance): StatusChange {
            if (! $locked->status->canMoveTo($target)) {
                throw ServiceOrderRuleViolation::transition($locked->status, $target);
            }

            $shortages = [];
            $now = Carbon::now();

            switch ($target) {
                case ServiceOrderStatus::InProgress:
                    if ($locked->items->isEmpty()) {
                        throw ServiceOrderRuleViolation::empty();
                    }

                    $shortages = $this->issueParts($locked, $actor);
                    $locked->status = $shortages === [] ? ServiceOrderStatus::InProgress : ServiceOrderStatus::WaitingParts;
                    $locked->started_at ??= $now;
                    break;

                case ServiceOrderStatus::Ready:
                    if ($locked->pendingParts() > 0) {
                        throw ServiceOrderRuleViolation::partsPending();
                    }

                    $locked->status = ServiceOrderStatus::Ready;
                    $locked->ready_at = $now;
                    break;

                case ServiceOrderStatus::Delivered:
                    $balance = $this->cashier->balanceOf($locked);

                    if ($balance->cents > 0 && ! $withBalance) {
                        throw ServiceOrderRuleViolation::unpaid($balance);
                    }

                    $locked->status = ServiceOrderStatus::Delivered;
                    $locked->delivered_at = $now;
                    // Warranty of each service line and the next revisions, in the same transaction.
                    $this->aftercare->recordDelivery($locked, $now);
                    break;

                default:
                    $locked->status = $target;
            }

            $locked->save();

            return new StatusChange($locked->status, $shortages);
        });
    }

    /**
     * Gives the order up before delivery. The reason is required; parts already taken
     * off the shelf go back through the stock ledger (once, keyed by the order line),
     * bays booked from now on are freed, and an order with money received is refused
     * until the payments are refunded. Cancelling a cancelled order changes nothing.
     */
    public function cancel(ServiceOrder $order, string $reason, ?User $actor = null): void
    {
        $reason = trim((string) preg_replace('/\s+/', ' ', $reason));

        if ($reason === '' || mb_strlen($reason) > 500) {
            throw ServiceOrderRuleViolation::cancellationReason();
        }

        $this->change($order, function (ServiceOrder $locked) use ($reason, $actor): void {
            if ($locked->status === ServiceOrderStatus::Cancelled) {
                return;
            }

            if (! $locked->status->cancellable()) {
                throw ServiceOrderRuleViolation::notCancellable($locked->status);
            }

            $paid = $this->cashier->paid($locked);

            if ($paid->cents > 0) {
                throw ServiceOrderRuleViolation::paidBeforeCancelling($paid);
            }

            // Parts are locked in one order (by part) so two cancellations sharing parts
            // wait for each other instead of deadlocking.
            foreach ($locked->items->sortBy(fn (ServiceOrderItem $item): array => [$item->part_id ?? 0, $item->id]) as $item) {
                if ($item->stock_movement_id === null) {
                    continue;
                }

                $exit = StockMovement::query()->findOrFail($item->stock_movement_id);
                $this->ledger->returnIssued($exit, "Cancelamento da OS {$locked->formattedNumber()}", $item->stockReference().':return', $actor);
            }

            $now = Carbon::now();

            Booking::query()
                ->where('service_order_id', $locked->id)
                ->where('ends_at', '>', $now)
                ->get()
                ->each(function (Booking $booking) use ($locked): void {
                    try {
                        $this->scheduler->cancel($booking);
                    } catch (SchedulingUnavailable $unreachable) {
                        // Rolling back would not bring back the bays already released over
                        // there. A slot the external agenda still holds only refuses new
                        // bookings (never double-books), so free it here and log it.
                        Log::warning('Service order cancelled while the external agenda was unreachable', [
                            'service_order' => $locked->id,
                            'booking' => $booking->id,
                            'external_id' => $booking->external_id,
                        ]);
                        $booking->delete();
                    }
                });

            $locked->status = ServiceOrderStatus::Cancelled;
            $locked->cancelled_at = $now;
            $locked->cancelled_by = $actor?->id;
            $locked->cancellation_reason = $reason;
            $locked->save();
        });
    }

    /**
     * @param  callable(ServiceOrder): void  $fill
     */
    private function newOrder(int $workshopId, int $customerId, int $vehicleId, ?int $mileage, ?User $actor, callable $fill): ServiceOrder
    {
        $workshop = Workshop::query()->whereKey($workshopId)->lockForUpdate()->firstOrFail();
        $workshop->last_service_order_number++;
        $workshop->save();

        $order = new ServiceOrder([
            'customer_id' => $customerId,
            'vehicle_id' => $vehicleId,
            'mileage' => $mileage,
        ]);
        $order->number = $workshop->last_service_order_number;
        $order->opened_by = $actor?->id;
        $fill($order);
        $order->save();

        return $order;
    }

    /**
     * The workshop row is locked first, as when an order is opened: the audit entry of the
     * vehicle references it, so two advisors reading odometers at once would otherwise wait
     * for each other. The vehicle lock leaves room for rows that only point to the vehicle.
     *
     * @throws MileageWentBackwards
     */
    private function readOdometer(int $workshopId, int $vehicleId, int $mileage, bool $confirmDecrease): void
    {
        Workshop::query()->whereKey($workshopId)->lockForUpdate()->firstOrFail();
        $vehicle = Vehicle::query()->whereKey($vehicleId)->lock('for no key update')->firstOrFail();
        $vehicle->recordMileage($mileage, $confirmDecrease);
        $vehicle->save();
    }

    private function addLine(ServiceOrder $order, QuoteItemKind $kind, int $catalogId, string $description, Quantity $quantity, Money $unitPrice): ServiceOrderItem
    {
        if (! $quantity->isPositive()) {
            throw new ServiceOrderRuleViolation('Informe uma quantidade maior que zero.');
        }

        return $this->change($order, function (ServiceOrder $locked) use ($kind, $catalogId, $description, $quantity, $unitPrice): ServiceOrderItem {
            $this->guardOpen($locked);

            return $locked->items()->create([
                'kind' => $kind,
                'part_id' => $kind === QuoteItemKind::Part ? $catalogId : null,
                'service_id' => $kind === QuoteItemKind::Service ? $catalogId : null,
                'description' => mb_substr($description, 0, 160),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount' => Money::zero(),
                'position' => (int) ServiceOrderItem::query()->where('service_order_id', $locked->id)->max('position') + 1,
            ]);
        });
    }

    /**
     * @return list<string> what could not be issued
     */
    private function issueParts(ServiceOrder $order, ?User $actor): array
    {
        $shortages = [];

        foreach ($order->items as $item) {
            if ($item->kind !== QuoteItemKind::Part || $item->isIssued() || $item->part_id === null) {
                continue;
            }

            $part = Part::query()->findOrFail($item->part_id);

            try {
                $movement = $this->ledger->issue($part, $item->quantity, "OS {$order->formattedNumber()}", $item->stockReference(), $actor);
            } catch (StockRuleViolation $shortage) {
                $shortages[] = $shortage->getMessage();

                continue;
            }

            $item->stock_movement_id = $movement->id;
            $item->save();
        }

        return $shortages;
    }

    /** Lines that came from the quote, after their own discounts. */
    private static function quotedSubtotal(ServiceOrder $order): Money
    {
        return QuoteTotals::of($order->items->filter(fn (ServiceOrderItem $item): bool => $item->quote_item_id !== null), Money::zero())->subtotal();
    }

    /** discount × after ÷ before, rounded half up; nothing left means nothing off. */
    private static function proportionalDiscount(Money $discount, Money $before, Money $after): Money
    {
        if ($discount->isZero() || $before->cents <= 0 || $after->cents <= 0) {
            return Money::zero();
        }

        if ($after->cents >= $before->cents) {
            return $discount;
        }

        return Money::fromCents(intdiv($discount->cents * $after->cents * 2 + $before->cents, $before->cents * 2));
    }

    private function guardOpen(ServiceOrder $order): void
    {
        if ($order->status !== ServiceOrderStatus::Open) {
            throw ServiceOrderRuleViolation::notOpen();
        }
    }

    /**
     * @template TResult
     *
     * @param  callable(ServiceOrder): TResult  $change
     * @return TResult
     */
    private function change(ServiceOrder $order, callable $change): mixed
    {
        $result = DB::transaction(function () use ($order, $change): mixed {
            $locked = ServiceOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $locked->load('items');

            return $change($locked);
        });

        // The caller's instance (a screen, a test) sees the change, lines included.
        $order->refresh()->load('items');

        return $result;
    }
}
