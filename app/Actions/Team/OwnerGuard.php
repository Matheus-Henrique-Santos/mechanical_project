<?php

namespace App\Actions\Team;

use App\Enums\WorkshopRole;
use App\Exceptions\TeamRuleViolation;
use App\Models\User;

/**
 * Keeps every workshop with at least one active owner.
 *
 * Must run inside a transaction: the owner rows are locked so two owners demoting
 * or deactivating each other at the same time cannot both succeed and leave the
 * workshop orphaned.
 */
final class OwnerGuard
{
    public function ensureAnotherOwnerRemains(User $member): void
    {
        $ownerIds = User::query()
            ->where('workshop_id', $member->workshop_id)
            ->where('role', WorkshopRole::Owner)
            ->whereNull('deactivated_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');

        if ($ownerIds->contains($member->id) && $ownerIds->count() === 1) {
            throw TeamRuleViolation::lastOwner();
        }
    }
}
