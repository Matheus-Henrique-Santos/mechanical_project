<?php

namespace App\Reports;

use App\Enums\QuoteItemKind;
use App\Enums\ServiceOrderStatus;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * The workshop's numbers for a period in a fixed number of aggregate queries
 * (five for the front desk, one for a mechanic), whatever the volume. Delivered
 * orders count on the day they were handed back; money received counts on the
 * day it was received, refunds included (they are negative rows). Line amounts
 * follow the domain rounding: quantity × unit price half up, minus the line discount.
 */
final class WorkshopReport
{
    private const LINE_NET = 'ROUND(i.quantity * i.unit_price) - i.discount';

    public function for(int $workshopId, ReportPeriod $period, User $viewer): WorkshopSummary
    {
        // Mechanics see their own productivity and nothing about money.
        if (! $viewer->role->canReceivePayments()) {
            return new WorkshopSummary($period, null, 0, null, [], $this->mechanics($workshopId, $period, $viewer->id), null, null);
        }

        $delivered = $this->deliveredOrders($workshopId, $period);
        $parts = $this->parts($workshopId, $period);

        return new WorkshopSummary(
            period: $period,
            received: Money::fromCents((int) DB::table('payments')
                ->where('workshop_id', $workshopId)
                ->where('received_at', '>=', $period->start())
                ->where('received_at', '<', $period->end())
                ->sum('amount')),
            deliveredOrders: $delivered['orders'],
            deliveredTotal: Money::fromCents($delivered['total']),
            topServices: $this->topServices($workshopId, $period),
            mechanics: $this->mechanics($workshopId, $period, null),
            partsRevenue: Money::fromCents($parts['revenue']),
            partsCost: Money::fromCents($parts['cost']),
        );
    }

    /**
     * @return array{orders: int, total: int}
     */
    private function deliveredOrders(int $workshopId, ReportPeriod $period): array
    {
        $subtotals = DB::table('service_order_items as i')
            ->selectRaw('i.service_order_id, SUM('.self::LINE_NET.') AS subtotal')
            ->where('i.workshop_id', $workshopId)
            ->groupBy('i.service_order_id');

        $row = $this->delivered(DB::table('service_orders as so'), $workshopId, $period)
            ->leftJoinSub($subtotals, 'l', 'l.service_order_id', '=', 'so.id')
            // As on the order itself: the order discount never takes the total below zero.
            ->selectRaw('COUNT(*) AS orders, COALESCE(SUM(GREATEST(COALESCE(l.subtotal, 0) - so.discount, 0)), 0) AS total')
            ->first();

        return ['orders' => (int) ($row->orders ?? 0), 'total' => (int) ($row->total ?? 0)];
    }

    /**
     * @return array<int, array{name: string, quantity: string, revenue: Money}>
     */
    private function topServices(int $workshopId, ReportPeriod $period): array
    {
        return $this->delivered(DB::table('service_order_items as i'), $workshopId, $period, 'i')
            ->join('services as s', 's.id', '=', 'i.service_id')
            ->where('i.kind', QuoteItemKind::Service->value)
            ->groupBy('s.id', 's.name')
            ->selectRaw('s.name, SUM(i.quantity) AS quantity, SUM('.self::LINE_NET.') AS revenue')
            ->orderByDesc('revenue')
            ->orderBy('s.name')
            ->limit(5)
            ->get()
            ->map(fn (object $row): array => [
                'name' => (string) $row->name,
                'quantity' => rtrim(rtrim(number_format((float) $row->quantity, 3, ',', '.'), '0'), ','),
                'revenue' => Money::fromCents((int) $row->revenue),
            ])
            ->values()
            ->all();
    }

    /**
     * Delivered orders and standard minutes of labour per mechanic in charge.
     *
     * @return array<int, array{name: string, orders: int, minutes: int}>
     */
    private function mechanics(int $workshopId, ReportPeriod $period, ?int $onlyUserId): array
    {
        return $this->delivered(DB::table('service_orders as so'), $workshopId, $period)
            ->join('users as u', 'u.id', '=', 'so.mechanic_id')
            ->leftJoin('service_order_items as i', fn (JoinClause $join) => $join->on('i.service_order_id', '=', 'so.id')->where('i.kind', QuoteItemKind::Service->value))
            ->leftJoin('services as s', 's.id', '=', 'i.service_id')
            ->when($onlyUserId !== null, fn (Builder $query) => $query->where('so.mechanic_id', $onlyUserId))
            ->groupBy('u.id', 'u.name')
            ->selectRaw('u.name, COUNT(DISTINCT so.id) AS orders, COALESCE(ROUND(SUM(s.standard_minutes * i.quantity)), 0) AS minutes')
            ->orderByDesc('orders')
            ->orderBy('u.name')
            ->get()
            ->map(fn (object $row): array => ['name' => (string) $row->name, 'orders' => (int) $row->orders, 'minutes' => (int) $row->minutes])
            ->values()
            ->all();
    }

    /**
     * What the parts that left on delivered orders sold for, and what they cost at
     * the moment they left the shelf (the moving average cost of that stock exit).
     *
     * @return array{revenue: int, cost: int}
     */
    private function parts(int $workshopId, ReportPeriod $period): array
    {
        $row = $this->delivered(DB::table('service_order_items as i'), $workshopId, $period, 'i')
            ->join('stock_movements as m', 'm.id', '=', 'i.stock_movement_id')
            ->where('i.kind', QuoteItemKind::Part->value)
            ->selectRaw('COALESCE(SUM('.self::LINE_NET.'), 0) AS revenue, COALESCE(SUM(ROUND(i.quantity * m.average_cost)), 0) AS cost')
            ->first();

        return ['revenue' => (int) ($row->revenue ?? 0), 'cost' => (int) ($row->cost ?? 0)];
    }

    /** Restricts to the orders of this workshop handed back in the period ("so" is joined from items when $from is "i"). */
    private function delivered(Builder $query, int $workshopId, ReportPeriod $period, string $from = 'so'): Builder
    {
        if ($from === 'i') {
            $query->join('service_orders as so', 'so.id', '=', 'i.service_order_id')->where('i.workshop_id', $workshopId);
        }

        return $query
            ->where('so.workshop_id', $workshopId)
            ->where('so.status', ServiceOrderStatus::Delivered->value)
            ->where('so.delivered_at', '>=', $period->start())
            ->where('so.delivered_at', '<', $period->end());
    }
}
