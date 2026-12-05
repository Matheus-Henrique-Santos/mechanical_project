<?php

namespace App\Payments;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * The cash of one day, in the application time zone: what came in by payment
 * method, refunds taken off, and every payment and refund of that day. Two
 * queries (plus eager loads), whatever the number of payments.
 */
final class CashDay
{
    /**
     * @param  array<string, array{count: int, total: Money}>  $byMethod  every method, in enum order
     * @param  Collection<int, Payment>  $payments
     */
    private function __construct(
        public readonly CarbonImmutable $day,
        public readonly array $byMethod,
        public readonly Money $received,
        public readonly Money $refunded,
        public readonly Collection $payments,
    ) {}

    public static function of(CarbonImmutable $day): self
    {
        $start = $day->startOfDay();
        $end = $start->addDay();

        $rows = Payment::query()
            ->where('received_at', '>=', $start)
            ->where('received_at', '<', $end)
            ->groupBy('method')
            ->selectRaw('method, sum(case when amount > 0 then 1 else 0 end) as received_count, coalesce(sum(amount), 0) as net, coalesce(sum(case when amount < 0 then -amount else 0 end), 0) as refunded')
            ->toBase()
            ->get()
            ->keyBy('method');

        $byMethod = [];
        $received = 0;
        $refunded = 0;

        foreach (PaymentMethod::cases() as $method) {
            /** @var object{received_count: int|string, net: int|string, refunded: int|string}|null $row */
            $row = $rows->get($method->value);
            $net = (int) ($row->net ?? 0);
            $byMethod[$method->value] = ['count' => (int) ($row->received_count ?? 0), 'total' => Money::fromCents($net)];
            $refunded += (int) ($row->refunded ?? 0);
            $received += $net + (int) ($row->refunded ?? 0);
        }

        $payments = Payment::query()
            ->where('received_at', '>=', $start)
            ->where('received_at', '<', $end)
            ->with(['serviceOrder.customer', 'receiver'])
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();

        return new self($start, $byMethod, Money::fromCents($received), Money::fromCents($refunded), $payments);
    }

    /** What is in the till at the end of the day: received minus refunded. */
    public function net(): Money
    {
        return $this->received->subtract($this->refunded);
    }
}
