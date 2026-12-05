<?php

namespace App\Api;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * API tokens are not workshop-scoped by themselves (Sanctum looks them up before any
 * workshop is known), so every query from the team screens goes through here: tokens
 * issued by members of one workshop, and nothing else.
 */
final class WorkshopTokens
{
    /**
     * @return Builder<PersonalAccessToken>
     */
    public static function query(?int $workshopId): Builder
    {
        return PersonalAccessToken::query()->whereHasMorph(
            'tokenable',
            [User::class],
            fn ($query) => $query->where('workshop_id', $workshopId),
        );
    }
}
