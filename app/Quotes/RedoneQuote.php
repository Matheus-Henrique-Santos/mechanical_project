<?php

namespace App\Quotes;

use App\Models\Quote;

/** A new draft made from a quote that led nowhere, and the lines that could not come along. */
final readonly class RedoneQuote
{
    /**
     * @param  list<string>  $leftOut  descriptions of the lines no longer sold
     */
    public function __construct(
        public Quote $quote,
        public array $leftOut,
    ) {}
}
