<?php

namespace App\Support;

/**
 * Stable DOM id for a field's validation message, so the input can point at it with
 * aria-describedby and screen readers read the error together with the label.
 */
final class FieldError
{
    public static function id(string $field): string
    {
        $slug = trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $field), '-');

        return 'error-'.($slug === '' ? 'field' : $slug);
    }
}
