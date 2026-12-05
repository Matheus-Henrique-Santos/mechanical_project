<?php

use App\Enums\WorkshopRole;
use App\Models\Bay;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Service;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Tenancy\CurrentWorkshop;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DevUserSeeder;

function devUser(): ?User
{
    return User::query()->whereRaw('lower(username) = ?', ['matheus'])->first();
}

/**
 * Back to the testing environment before posting forms: outside it the CSRF
 * middleware is live and every test POST would be a 419.
 */
function signInAsTesting(): void
{
    app()->detectEnvironment(fn () => 'testing');
}

/**
 * @return array<string, int>
 */
function demoCounts(Workshop $workshop): array
{
    return app(CurrentWorkshop::class)->runAs($workshop, fn () => [
        'services' => Service::query()->count(),
        'parts' => Part::query()->count(),
        'movements' => StockMovement::query()->count(),
        'customers' => Customer::query()->count(),
        'vehicles' => Vehicle::query()->count(),
        'bays' => Bay::query()->count(),
    ]);
}

it('creates the development login in the local environment as owner of the demo workshop', function () {
    app()->detectEnvironment(fn () => 'local');

    $this->seed(DatabaseSeeder::class);

    $user = devUser();
    expect($user)->not->toBeNull()
        ->and($user->username)->toBe('Matheus')
        ->and($user->role)->toBe(WorkshopRole::Owner)
        ->and($user->workshop->name)->toBe('Auto Center Demonstração')
        ->and($user->isActive())->toBeTrue();

    signInAsTesting();
    $this->post(route('login.store'), ['login' => 'Matheus', 'password' => '123'])
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

it('seeds nothing in production: no development login (not even with the flag on) and no demo owner', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['app.dev_seed_user' => true]);

    // Called directly: through `db:seed` it would stop at the production
    // confirmation and the test would pass without the seeder ever running.
    app(DatabaseSeeder::class)->setContainer(app())->__invoke();

    expect(devUser())->toBeNull()
        ->and(User::query()->count())->toBe(0)
        ->and(Workshop::query()->count())->toBe(0);
});

it('seeds outside local only when the flag asks for it, demo owner included', function (bool $flag) {
    app()->detectEnvironment(fn () => 'staging');
    config(['app.dev_seed_user' => $flag]);

    $this->seed(DatabaseSeeder::class);

    expect(devUser() !== null)->toBe($flag)
        ->and(User::query()->where('email', DatabaseSeeder::DEMO_EMAIL)->exists())->toBe($flag);
})->with(['flag on' => true, 'flag off' => false]);

it('can be seeded twice without duplicating anything', function () {
    app()->detectEnvironment(fn () => 'local');

    $this->seed(DatabaseSeeder::class);
    $workshop = devUser()->workshop;
    $first = demoCounts($workshop);
    $users = User::query()->count();

    $this->seed(DatabaseSeeder::class);

    expect(demoCounts($workshop))->toBe($first)
        ->and(User::query()->count())->toBe($users)
        ->and(Workshop::query()->count())->toBe(1)
        ->and($first)->toMatchArray(['services' => 4, 'parts' => 4, 'movements' => 4, 'customers' => 3, 'vehicles' => 4, 'bays' => 2]);
});

it('opens the demo stock through the ledger', function () {
    app()->detectEnvironment(fn () => 'local');

    $this->seed(DatabaseSeeder::class);

    $workshop = devUser()->workshop;
    $oil = app(CurrentWorkshop::class)->runAs($workshop, fn () => Part::query()->where('sku', 'OL-5W30')->firstOrFail());
    $entry = StockMovement::withoutWorkshopScope()->where('part_id', $oil->id)->sole();

    expect($entry->quantity->milli)->toBe(40_000);
});

it('restores the development password and reactivates the login when seeded again', function () {
    app()->detectEnvironment(fn () => 'local');
    $this->seed(DatabaseSeeder::class);
    devUser()->forceFill(['password' => 'outra-senha-1', 'deactivated_at' => now()])->save();

    $this->seed(DevUserSeeder::class);

    signInAsTesting();
    $this->post(route('login.store'), ['login' => 'matheus', 'password' => '123'])
        ->assertRedirect(route('dashboard'));
});
