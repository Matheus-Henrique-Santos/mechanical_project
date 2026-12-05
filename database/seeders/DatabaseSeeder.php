<?php

namespace Database\Seeders;

use App\Actions\RegisterWorkshop;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * A demo login for local development: demo@torque.test / password.
     */
    public function run(): void
    {
        if (User::query()->where('email', 'demo@torque.test')->exists()) {
            return;
        }

        app(RegisterWorkshop::class)->handle(
            workshopName: 'Auto Center Demonstração',
            cnpj: null,
            phone: '11987654321',
            ownerName: 'Conta Demo',
            email: 'demo@torque.test',
            password: 'password',
        );
    }
}
