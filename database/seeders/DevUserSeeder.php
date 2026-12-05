<?php

namespace Database\Seeders;

use App\Enums\WorkshopRole;
use App\Models\User;
use App\Models\Workshop;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * The development login: user "Matheus", password "123", owner of the demo workshop.
 *
 * Runs only in the local environment (or with DEV_SEED_USER=true) and never in
 * production. It is created here, directly, because "123" would never pass the
 * password rules of the sign up form, which still apply to everyone else.
 * Safe to run more than once.
 */
class DevUserSeeder extends Seeder
{
    public const USERNAME = 'Matheus';

    public const PASSWORD = '123';

    public const EMAIL = 'matheus@torque.test';

    public static function shouldRun(): bool
    {
        if (app()->isProduction()) {
            return false;
        }

        return app()->environment('local') || config('app.dev_seed_user') === true;
    }

    public function run(): void
    {
        if (! self::shouldRun()) {
            return;
        }

        $user = User::query()->whereRaw('lower(username) = ?', [mb_strtolower(self::USERNAME)])->first();

        if ($user === null) {
            $workshop = DatabaseSeeder::demoWorkshop();

            $user = new User;
            $user->workshop_id = $workshop->id;
            $user->role = WorkshopRole::Owner;
            $user->forceFill([
                'name' => self::USERNAME,
                'username' => self::USERNAME,
                'email' => self::EMAIL,
                'email_verified_at' => now(),
            ]);
        }

        // Re-hashing on every run would rewrite the row (and the audit log) for nothing.
        if (! $user->exists || ! Hash::check(self::PASSWORD, $user->password)) {
            $user->password = Hash::make(self::PASSWORD);
        }

        // A deactivated development login would be a dead end: bring it back.
        $user->deactivated_at = null;

        if ($user->isDirty()) {
            $user->save();
        }
    }
}
