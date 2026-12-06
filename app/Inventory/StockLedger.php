<?php

namespace App\Inventory;

use App\Enums\StockMovementType;
use App\Exceptions\StockRuleViolation;
use App\Models\Part;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Support\Facades\DB;
use OverflowException;

/**
 * The only writer of stock movements.
 *
 * Every movement runs in a transaction that first locks the part row, so two people
 * (or a person and a service order) taking the last unit at the same time are
 * serialized: the second one sees the new balance and is refused instead of driving
 * it negative. The balance itself is never stored, only summed from the movements.
 */
final class StockLedger
{
    /**
     * Parts arriving at a purchase cost. Updates the moving average and the part's
     * catalog cost (what the shop pays now).
     */
    public function receive(Part $part, Quantity $quantity, Money $unitCost, ?string $reason = null, ?User $actor = null): StockMovement
    {
        $movement = $this->record($part, function (Part $locked, StockLevel $level) use ($quantity, $unitCost, $reason, $actor): StockMovement {
            $this->guardQuantity($locked, $quantity);

            $movement = $this->write($locked, StockMovementType::Entry, $quantity, $unitCost, $this->averageAfterEntry($level, $quantity, $unitCost), $reason, null, $actor);

            $locked->cost = $unitCost;
            $locked->save();

            return $movement;
        });

        // Keep the caller's instance in step with what was just saved.
        $part->cost = $unitCost;
        $part->syncOriginalAttribute('cost');

        return $movement;
    }

    /**
     * Parts leaving the shelf. With a reference (e.g. "service-order-item:42") the
     * call is idempotent: repeating it returns the movement already recorded.
     */
    public function issue(Part $part, Quantity $quantity, string $reason, ?string $reference = null, ?User $actor = null): StockMovement
    {
        return $this->record($part, function (Part $part, StockLevel $level) use ($quantity, $reason, $reference, $actor): StockMovement {
            if ($reference !== null) {
                $existing = StockMovement::query()->where('reference', $reference)->first();

                if ($existing !== null) {
                    return $existing;
                }
            }

            $this->guardQuantity($part, $quantity);
            $this->guardReason($reason);

            if ($level->balance->lessThan($quantity)) {
                throw StockRuleViolation::insufficient($part, $level->balance, $quantity);
            }

            return $this->write($part, StockMovementType::Exit, $quantity->negate(), $level->averageCost, $level->averageCost, trim($reason), $reference, $actor);
        });
    }

    /**
     * Puts back on the shelf what an exit took, at the cost it left with (the catalog
     * cost is not touched: nothing was bought). Idempotent by $reference, so cancelling
     * twice never returns the same parts twice.
     */
    public function returnIssued(StockMovement $exit, string $reason, string $reference, ?User $actor = null): StockMovement
    {
        $part = Part::query()->findOrFail($exit->part_id);

        return $this->record($part, function (Part $part, StockLevel $level) use ($exit, $reason, $reference, $actor): StockMovement {
            $existing = StockMovement::query()->where('reference', $reference)->first();

            if ($existing !== null) {
                return $existing;
            }

            if ($exit->type !== StockMovementType::Exit) {
                throw new StockRuleViolation('Só uma saída de estoque pode ser estornada.');
            }

            $this->guardReason($reason);
            $quantity = $exit->quantity->negate();

            return $this->write($part, StockMovementType::Entry, $quantity, $exit->unit_cost, $this->averageAfterEntry($level, $quantity, $exit->unit_cost), trim($reason), $reference, $actor);
        });
    }

    /**
     * Brings the books in line with a physical count. Returns null when the count
     * already matches. Differences are valued at the average cost, which they do not change.
     */
    public function adjustTo(Part $part, Quantity $counted, string $reason, ?User $actor = null): ?StockMovement
    {
        return $this->record($part, function (Part $part, StockLevel $level) use ($counted, $reason, $actor): ?StockMovement {
            if ($counted->isNegative()) {
                throw StockRuleViolation::notPositive();
            }

            if (! $part->unit->allowsFractions() && ! $counted->isWhole()) {
                throw StockRuleViolation::fraction($part);
            }

            $this->guardReason($reason);

            $difference = $counted->subtract($level->balance);

            if ($difference->isZero()) {
                return null;
            }

            return $this->write($part, StockMovementType::Adjustment, $difference, $level->averageCost, $level->averageCost, trim($reason), null, $actor);
        });
    }

    /**
     * @template TResult
     *
     * @param  callable(Part, StockLevel): TResult  $callback
     * @return TResult
     */
    private function record(Part $part, callable $callback): mixed
    {
        return DB::transaction(function () use ($part, $callback): mixed {
            $locked = Part::query()->whereKey($part->id)->lockForUpdate()->firstOrFail();

            return $callback($locked, $this->levelOf($locked));
        });
    }

    private function levelOf(Part $part): StockLevel
    {
        $balance = StockMovement::query()->where('part_id', $part->id)->sum('quantity');
        // toBase(): the raw cents, not the Money cast.
        $average = StockMovement::query()->where('part_id', $part->id)->latest('id')->toBase()->value('average_cost');

        return new StockLevel(
            Quantity::fromDecimal($balance),
            // No movement yet: the catalog cost is the best estimate there is.
            is_numeric($average) ? Money::fromCents((int) $average) : $part->cost,
        );
    }

    private function averageAfterEntry(StockLevel $level, Quantity $quantity, Money $unitCost): Money
    {
        if (! $level->balance->isPositive()) {
            return $unitCost;
        }

        // PHP would silently turn an overflowing product into a float.
        if ((float) $level->balance->milli * $level->averageCost->cents + (float) $quantity->milli * $unitCost->cents >= PHP_INT_MAX / 2) {
            throw new OverflowException('Stock value too large to average.');
        }

        $value = $level->balance->milli * $level->averageCost->cents + $quantity->milli * $unitCost->cents;

        $total = $level->balance->milli + $quantity->milli;

        // Half up to the cent.
        return Money::fromCents(intdiv(2 * $value + $total, 2 * $total));
    }

    private function guardQuantity(Part $part, Quantity $quantity): void
    {
        if (! $quantity->isPositive()) {
            throw StockRuleViolation::notPositive();
        }

        if (! $part->unit->allowsFractions() && ! $quantity->isWhole()) {
            throw StockRuleViolation::fraction($part);
        }
    }

    private function guardReason(string $reason): void
    {
        if (trim($reason) === '') {
            throw StockRuleViolation::missingReason();
        }
    }

    private function write(Part $part, StockMovementType $type, Quantity $quantity, Money $unitCost, Money $averageCost, ?string $reason, ?string $reference, ?User $actor): StockMovement
    {
        return StockMovement::query()->create([
            'part_id' => $part->id,
            'type' => $type,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'average_cost' => $averageCost,
            'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
            'reference' => $reference,
            'user_id' => $actor?->id,
        ]);
    }
}
