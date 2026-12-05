<?php

namespace Database\Seeders;

use App\Actions\RegisterWorkshop;
use App\Models\User;
use App\Models\Workshop;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public const DEMO_EMAIL = 'demo@torque.test';

    /**
     * The demo workshop (owner demo@torque.test / password) with a catalog, stock,
     * customers, vehicles and bays, plus the development login (Matheus / 123)
     * Safe to run on every start. Both logins have well-known passwords, so it runs
     * under the same rule as the development login: in the local environment or
     * with DEV_SEED_USER=true, and never in production.
     */
    public function run(DemoWorkshop $demo): void
    {
        if (! DevUserSeeder::shouldRun()) {
            return;
        }

        $demo->seed(self::demoWorkshop());

        $this->call(DevUserSeeder::class);
    }

    public static function demoWorkshop(): Workshop
    {
        $owner = User::query()->where('email', self::DEMO_EMAIL)->first()
            ?? app(RegisterWorkshop::class)->handle(
                workshopName: 'Auto Center Demonstração',
                cnpj: null,
                phone: '11987654321',
                ownerName: 'Conta Demo',
                email: self::DEMO_EMAIL,
                password: 'password',
            );

        return $owner->workshop;
    }
}
