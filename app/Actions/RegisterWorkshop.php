<?php

namespace App\Actions;

use App\Enums\WorkshopRole;
use App\Models\User;
use App\Models\Workshop;
use Illuminate\Support\Facades\DB;

/**
 * Signs up a new workshop together with its first user, the owner.
 * Both rows are written in one transaction: there is never a workshop without
 * an owner, nor a user without a workshop.
 */
final class RegisterWorkshop
{
    public function handle(string $workshopName, ?string $cnpj, ?string $phone, string $ownerName, string $email, string $password): User
    {
        return DB::transaction(function () use ($workshopName, $cnpj, $phone, $ownerName, $email, $password): User {
            $workshop = Workshop::query()->create(['name' => $workshopName, 'cnpj' => $cnpj, 'phone' => $phone]);

            $owner = $workshop->users()->make([
                'name' => $ownerName,
                'email' => $email,
                'password' => $password,
            ]);
            $owner->role = WorkshopRole::Owner;
            $owner->save();

            return $owner;
        });
    }
}
