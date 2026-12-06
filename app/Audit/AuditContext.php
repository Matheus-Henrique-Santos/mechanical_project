<?php

namespace App\Audit;

/**
 * Who is acting when no member is signed in: the customer answering a quote by its
 * link, for instance. Entries written inside as() carry that name instead of
 * "Sistema". Scoped, so it never leaks into the next request or job.
 */
final class AuditContext
{
    public const CUSTOMER_LINK = 'Cliente (link de aprovação)';

    private ?string $actor = null;

    public function actor(): ?string
    {
        return $this->actor;
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function as(string $actor, callable $callback): mixed
    {
        $previous = $this->actor;
        $this->actor = $actor;

        try {
            return $callback();
        } finally {
            $this->actor = $previous;
        }
    }
}
