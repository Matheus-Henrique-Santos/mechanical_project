<?php

namespace App\Customers;

use App\Aftercare\ServiceAftercare;
use App\Enums\QuoteStatus;
use App\Enums\ServiceOrderStatus;
use App\Exceptions\VehicleTransferRefused;
use App\Models\Customer;
use App\Models\Quote;
use App\Models\ServiceOrder;
use App\Models\Vehicle;
use App\Models\Workshop;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A car sold from one customer to another. Quotes and orders stay with who asked and
 * paid for them; the car takes along its odometer, its warranties (they are the car's)
 * and the reminders still to come, which from now on reach the new owner.
 */
final class VehicleTransfer
{
    public function __construct(private readonly ServiceAftercare $aftercare) {}

    /**
     * @throws VehicleTransferRefused
     */
    public function transfer(Vehicle $vehicle, Customer $newOwner): void
    {
        DB::transaction(function () use ($vehicle, $newOwner): void {
            // The lock that opening and sending quotes and opening orders also take:
            // none of them slips in between the check and the change of owner.
            Workshop::query()->whereKey($newOwner->workshop_id)->lockForUpdate()->firstOrFail();
            $locked = Vehicle::query()->whereKey($vehicle->id)->lock('for no key update')->firstOrFail();

            if ($locked->customer_id === $newOwner->id) {
                return;
            }

            $this->refuseWhileInProgress($locked);

            $locked->customer()->associate($newOwner);
            $locked->save();
            $this->aftercare->handOver($locked);
        });

        $vehicle->refresh();
    }

    private function refuseWhileInProgress(Vehicle $vehicle): void
    {
        $order = ServiceOrder::query()
            ->where('vehicle_id', $vehicle->id)
            ->whereIn('status', ServiceOrderStatus::active())
            ->orderBy('number')
            ->first();

        if ($order !== null) {
            throw VehicleTransferRefused::inTheShop($order);
        }

        $quote = Quote::query()
            ->where('vehicle_id', $vehicle->id)
            ->where(fn ($query) => $query
                // A draft does not hold the car: the customer never saw it, and it can no longer be sent.
                ->where(fn ($query) => $query
                    ->where('status', QuoteStatus::Sent)
                    ->where('valid_until', '>=', Carbon::today()->toDateString()))
                ->orWhere(fn ($query) => $query
                    ->where('status', QuoteStatus::Approved)
                    ->whereNotExists(fn ($query) => $query->from('service_orders')->whereColumn('service_orders.quote_id', 'quotes.id'))))
            ->orderBy('number')
            ->first();

        if ($quote !== null) {
            throw VehicleTransferRefused::quoteOpen($quote);
        }
    }
}
