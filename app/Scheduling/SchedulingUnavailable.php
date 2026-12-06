<?php

namespace App\Scheduling;

use App\Exceptions\BookingRuleViolation;

/** The external agenda did not answer (or answered with an error) after the retries. */
final class SchedulingUnavailable extends BookingRuleViolation
{
    public static function afterRetries(): self
    {
        return new self('A agenda externa não respondeu. Tente de novo em instantes.');
    }

    public static function notConfigured(): self
    {
        return new self('A agenda externa não está configurada (AGENDA_API_URL e AGENDA_API_KEY).');
    }
}
