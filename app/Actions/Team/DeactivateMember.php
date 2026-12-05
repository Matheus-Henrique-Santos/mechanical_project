<?php

namespace App\Actions\Team;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Takes a member off the team without deleting them: service orders, quotes and
 * stock movements keep pointing at who did the work. A deactivated user cannot sign
 * in, and any session they still have is ended on its next request.
 */
final class DeactivateMember
{
    public function __construct(private readonly OwnerGuard $owners) {}

    public function handle(User $member): User
    {
        return DB::transaction(function () use ($member): User {
            if (! $member->isActive()) {
                return $member;
            }

            $this->owners->ensureAnotherOwnerRemains($member);

            $member->forceFill([
                'deactivated_at' => now(),
                // "Remember me" cookies stop working right away.
                'remember_token' => null,
            ])->save();

            // Database sessions are dropped here; other drivers are covered by EnsureUserIsActive.
            if (config('session.driver') === 'database') {
                DB::table((string) config('session.table', 'sessions'))->where('user_id', $member->id)->delete();
            }

            return $member;
        });
    }
}
