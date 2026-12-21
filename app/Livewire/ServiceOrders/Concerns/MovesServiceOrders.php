<?php

namespace App\Livewire\ServiceOrders\Concerns;

use App\Enums\ServiceOrderStatus;
use App\Exceptions\ServiceOrderRuleViolation;
use App\Models\ServiceOrder;
use App\Models\User;
use App\ServiceOrders\ServiceOrderDesk;
use Illuminate\Support\Facades\Gate;

/**
 * The status buttons shared by the yard board and the order page. Expects the
 * component to use App\Livewire\Concerns\ShowsFeedback.
 */
trait MovesServiceOrders
{
    protected function moveOrder(ServiceOrderDesk $desk, ServiceOrder $order, string $target, bool $withBalance = false): void
    {
        $status = ServiceOrderStatus::tryFrom($target);
        abort_if($status === null, 404);

        Gate::authorize('move-service-order', [$order, $status]);

        if ($withBalance) {
            Gate::authorize('deliver-with-balance');
        }

        /** @var User $actor */
        $actor = auth()->user();

        try {
            $change = $desk->moveTo($order, $status, $actor, $withBalance);
        } catch (ServiceOrderRuleViolation $violation) {
            $this->complain("OS {$order->formattedNumber()}: {$violation->getMessage()}");

            return;
        }

        if ($change->waitingParts()) {
            $this->complain("OS {$order->formattedNumber()} aguardando peça. ".implode(' ', $change->shortages));

            return;
        }

        $this->say("OS {$order->formattedNumber()}: {$change->status->label()}.");
    }

    /**
     * The moves this person may make on the order, in button order.
     *
     * @return list<ServiceOrderStatus>
     */
    protected function movesFor(ServiceOrder $order): array
    {
        /** @var User $user */
        $user = auth()->user();

        return array_values(array_filter(
            $order->status->transitions(),
            fn (ServiceOrderStatus $target): bool => $user->can('move-service-order', [$order, $target]),
        ));
    }
}
