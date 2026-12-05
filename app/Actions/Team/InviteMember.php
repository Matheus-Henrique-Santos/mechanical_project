<?php

namespace App\Actions\Team;

use App\Enums\WorkshopRole;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\TeamInvitation;
use App\Tenancy\CurrentWorkshop;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Invites someone to the inviter's workshop. Inviting the same address again
 * replaces the previous invitation, so only the newest link works.
 */
final class InviteMember
{
    public function __construct(private readonly CurrentWorkshop $currentWorkshop) {}

    public function handle(User $inviter, string $email, WorkshopRole $role): Invitation
    {
        $workshop = $inviter->loadMissing('workshop')->workshop;

        // Acts as the inviter's workshop explicitly, so it also works from a job or command.
        $invitation = $this->currentWorkshop->runAs($workshop, fn (): Invitation => DB::transaction(function () use ($inviter, $email, $role): Invitation {
            Invitation::query()->where('email', $email)->delete();

            $invitation = new Invitation([
                'email' => $email,
                'role' => $role,
                'expires_at' => now()->addDays(Invitation::VALID_FOR_DAYS),
            ]);
            $invitation->invited_by_id = $inviter->id;
            $invitation->save();

            return $invitation;
        }));

        Notification::route('mail', $invitation->email)->notify(new TeamInvitation(
            acceptUrl: $invitation->acceptUrl(),
            workshopName: $workshop->name,
            inviterName: $inviter->name,
            roleLabel: $invitation->role->label(),
            expiresAt: $invitation->expires_at->toImmutable(),
        ));

        return $invitation;
    }
}
