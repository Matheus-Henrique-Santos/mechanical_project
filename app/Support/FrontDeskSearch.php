<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What the front desk types to find a quote or a service order: its number, the
 * customer's name, document or phone, or the plate. Both records have the same
 * "number" column and the same customer and vehicle relations.
 */
final class FrontDeskSearch
{
    /** "number" is a 4-byte integer: a phone or a CPF is compared with the customer only. */
    private const MAX_NUMBER_DIGITS = 9;

    /** Shorter terms would match a piece of almost every document and phone. */
    private const MIN_DOCUMENT_LENGTH = 6;

    private const MIN_PHONE_DIGITS = 8;

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function apply(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $compact = strtoupper((string) preg_replace('/[\s.\/\-()+]/', '', $term));

        $query->where(function (Builder $query) use ($term, $compact): void {
            $query->whereHas('customer', function (Builder $customers) use ($term, $compact): void {
                $customers->where(function (Builder $match) use ($term, $compact): void {
                    $match->whereLike('name', "%{$term}%");

                    if (strlen($compact) >= self::MIN_DOCUMENT_LENGTH) {
                        $match->orWhereLike('document', "{$compact}%");
                    }

                    if (ctype_digit($compact) && strlen($compact) >= self::MIN_PHONE_DIGITS) {
                        $match->orWhereLike('phone', "%{$compact}%");
                    }
                });
            });

            if ($compact !== '') {
                $query->orWhereHas('vehicle', fn (Builder $vehicles) => $vehicles->where(fn (Builder $plates) => $plates
                    ->whereLike('plate', "%{$compact}%")
                    ->orWhereLike('plate_key', "%{$compact}%")));
            }

            if (ctype_digit($term) && strlen(ltrim($term, '0')) <= self::MAX_NUMBER_DIGITS) {
                $query->orWhere('number', (int) $term);
            }
        });
    }
}
