<?php

namespace App\Scheduling;

/**
 * Signature of the agenda's webhooks: header "t=<unix time>,v1=<hex HMAC-SHA256 of "t.body">".
 * The timestamp is signed too, so an old delivery cannot be replayed with a fresh one.
 */
final class WebhookSignature
{
    public static function sign(string $body, string $secret, int $timestamp): string
    {
        return "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
    }

    public static function verify(?string $header, string $body, string $secret, int $now, int $tolerance): bool
    {
        if ($header === null || $header === '' || $secret === '') {
            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$name, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($name === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($name === 'v1' && $value !== '') {
                // Several v1 entries while the secret is being rotated.
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || $signatures === [] || abs($now - $timestamp) > $tolerance) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$body}", $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }
}
