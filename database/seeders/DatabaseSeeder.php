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
     * outside production. Safe to run on every start. In production it does
     * nothing: a known login with a known password has no place there.
     */
    public function run(DemoWorkshop $demo): void
    {
        if (app()->isProduction()) {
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
