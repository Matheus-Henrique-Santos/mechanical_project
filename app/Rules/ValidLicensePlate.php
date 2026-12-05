<?php

namespace App\Rules;

use App\Support\LicensePlate;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts old (ABC-1234) and Mercosul (ABC1D23) plates, with or without punctuation.
 */
class ValidLicensePlate implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! LicensePlate::isValid($value)) {
            $fail('Informe uma placa válida, no formato ABC-1234 ou ABC1D23.');
        }
    }
}
