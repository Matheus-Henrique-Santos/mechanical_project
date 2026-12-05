<?php

namespace App\Tenancy;

use App\Models\User;
use App\Models\Workshop;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/**
 * Answers "which workshop is this request (or job) acting for?".
 *
 * By default the tenant comes from the authenticated user, resolved lazily so it
 * works no matter where middleware such as route model binding runs. Console
 * commands and queued jobs, which have no user, opt in explicitly with runAs().
 * Registered as a scoped binding, so the state never leaks between requests or jobs.
 */
final class CurrentWorkshop
{
    private ?Workshop $override = null;

    public function __construct(private readonly AuthFactory $auth) {}

    public function id(): ?int
    {
        if ($this->override !== null) {
            return $this->override->id;
        }

        $user = $this->auth->guard()->user();

        return $user instanceof User ? $user->workshop_id : null;
    }

    public function get(): ?Workshop
    {
        if ($this->override !== null) {
            return $this->override;
        }

        $user = $this->auth->guard()->user();

        return $user instanceof User ? $user->loadMissing('workshop')->workshop : null;
    }

    public function check(): bool
    {
        return $this->id() !== null;
    }

    /**
     * Run a callback acting as the given tenant, restoring the previous context afterwards.
     *
     * @template TReturn
     *
     * @param  callable(Workshop): TReturn  $callback
     * @return TReturn
     */
    public function runAs(Workshop $workshop, callable $callback): mixed
    {
        $previous = $this->override;
        $this->override = $workshop;

        try {
            return $callback($workshop);
        } finally {
            $this->override = $previous;
        }
    }
}
