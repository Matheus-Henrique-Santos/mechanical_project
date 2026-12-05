<?php

namespace App\Actions\Team;

use App\Models\User;

final class ReactivateMember
{
    public function handle(User $member): User
    {
        $member->forceFill(['deactivated_at' => null])->save();

        return $member;
    }
}
