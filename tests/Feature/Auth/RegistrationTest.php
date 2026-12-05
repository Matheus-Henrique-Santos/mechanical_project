<?php

use App\Actions\RegisterWorkshop;
use App\Enums\WorkshopRole;
use App\Models\User;
use App\Models\Workshop;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;

function registration(array $overrides = []): array
{
    return array_merge([
        'workshop_name' => 'Auto Center Lima',
        'cnpj' => '',
        'phone' => '',
        'name' => 'Ana Lima',
        'email' => 'ana@example.com',
        'password' => 'senha-forte-123',
        'password_confirmation' => 'senha-forte-123',
    ], $overrides);
}

it('renders the sign up page', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertViewIs('auth.register')
        ->assertSee(route('register.store'), escape: false);
});

it('creates the workshop and its owner, then signs the owner in', function () {
    $this->post(route('register.store'), registration(['workshop_name' => '  Auto Center Lima ']))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasNoErrors();

    $workshop = Workshop::sole();
    $owner = User::sole();

    expect($workshop->name)->toBe('Auto Center Lima')
        ->and($workshop->slug)->toBe('auto-center-lima')
        ->and($workshop->cnpj)->toBeNull()
        ->and($workshop->phone)->toBeNull()
        ->and($owner->workshop_id)->toBe($workshop->id)
        ->and($owner->role)->toBe(WorkshopRole::Owner);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Auto Center Lima')
        ->assertSee('Proprietário');
});

it('stores CNPJ and phone normalized', function () {
    $this->post(route('register.store'), registration(['cnpj' => '11.222.333/0001-81', 'phone' => '(11) 98765-4321']))
        ->assertSessionHasNoErrors();

    expect(Workshop::sole())
        ->cnpj->toBe('11222333000181')
        ->phone->toBe('11987654321')
        ->formattedCnpj()->toBe('11.222.333/0001-81');
});

it('accepts the alphanumeric CNPJ format', function () {
    $this->post(route('register.store'), registration(['cnpj' => '12.abc.345/01de-35']))
        ->assertSessionHasNoErrors();

    expect(Workshop::sole()->cnpj)->toBe('12ABC34501DE35');
});

it('rejects a CNPJ that is already registered, however it is typed', function () {
    Workshop::factory()->create(['cnpj' => '11222333000181']);

    $this->post(route('register.store'), registration(['cnpj' => '11.222.333/0001-81']))
        ->assertSessionHasErrors(['cnpj' => 'Já existe uma oficina cadastrada com este CNPJ.']);

    expect(User::count())->toBe(0)->and(Workshop::count())->toBe(1);
});

it('gives workshops with the same name distinct slugs', function () {
    Workshop::factory()->create(['name' => 'Auto Center Lima']);

    $this->post(route('register.store'), registration())->assertSessionHasNoErrors();

    expect(Workshop::pluck('slug')->sort()->values()->all())->toBe(['auto-center-lima', 'auto-center-lima-2']);
});

it('ignores a workshop or role smuggled into the form', function () {
    $victim = Workshop::factory()->create();

    $this->post(route('register.store'), registration(['workshop_id' => $victim->id, 'role' => WorkshopRole::Mechanic->value]))
        ->assertSessionHasNoErrors();

    expect(User::sole())
        ->workshop_id->not->toBe($victim->id)
        ->role->toBe(WorkshopRole::Owner)
        ->and($victim->users()->count())->toBe(0);
});

it('does not leave a workshop behind when the owner cannot be created', function () {
    User::factory()->create(['email' => 'ana@example.com']);
    $before = Workshop::count();

    // Bypasses the form validation on purpose: the transaction is the last line of defence.
    expect(fn () => app(RegisterWorkshop::class)->handle('Oficina Fantasma', null, null, 'Ana', 'ana@example.com', 'senha-forte-123'))
        ->toThrow(UniqueConstraintViolationException::class);

    expect(Workshop::count())->toBe($before);
});

it('creates the account with a hashed password and signs the user in', function () {
    Event::fake([Registered::class]);

    $this->post(route('register.store'), registration(['name' => '  Ana Lima ', 'email' => ' ANA@Example.com']))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    $user = User::sole();

    expect($user->name)->toBe('Ana Lima')
        ->and($user->email)->toBe('ana@example.com')
        ->and($user->password)->not->toBe('senha-forte-123')
        ->and(Hash::check('senha-forte-123', $user->password))->toBeTrue();

    $this->assertAuthenticatedAs($user);
    Event::assertDispatched(Registered::class, fn (Registered $event) => $event->user->is($user));
});

it('ignores fields that are not part of the form', function () {
    $this->post(route('register.store'), registration(['email_verified_at' => now()->toDateTimeString(), 'id' => 999]))
        ->assertSessionHasNoErrors();

    expect(User::sole())
        ->email_verified_at->toBeNull()
        ->id->not->toBe(999);
});

it('rejects invalid sign ups without creating anything', function (array $overrides, string $field) {
    $this->from(route('register'))
        ->post(route('register.store'), registration($overrides))
        ->assertRedirect(route('register'))
        ->assertSessionHasErrors($field);

    expect(User::count())->toBe(0)->and(Workshop::count())->toBe(0);
    $this->assertGuest();
})->with([
    'missing workshop name' => [['workshop_name' => ''], 'workshop_name'],
    'invalid CNPJ' => [['cnpj' => '11.222.333/0001-00'], 'cnpj'],
    'phone without area code' => [['phone' => '98765-4321'], 'phone'],
    'missing name' => [['name' => ''], 'name'],
    'blank name' => [['name' => '   '], 'name'],
    'invalid e-mail' => [['email' => 'ana@'], 'email'],
    'short password' => [['password' => 'curta12', 'password_confirmation' => 'curta12'], 'password'],
    'password without numbers' => [['password' => 'somenteletras', 'password_confirmation' => 'somenteletras'], 'password'],
    'password without letters' => [['password' => '1234567890', 'password_confirmation' => '1234567890'], 'password'],
    'password longer than bcrypt accepts' => [['password' => str_repeat('a1', 37), 'password_confirmation' => str_repeat('a1', 37)], 'password'],
    'password mismatch' => [['password_confirmation' => 'outra-senha-123'], 'password'],
]);

it('explains the password rules in Portuguese', function (string $password, string $message) {
    $this->post(route('register.store'), registration(['password' => $password, 'password_confirmation' => $password]))
        ->assertSessionHasErrors(['password' => $message]);
})->with([
    ['curta12', 'A senha precisa ter pelo menos 8 caracteres.'],
    ['somenteletras', 'A senha precisa ter pelo menos um número.'],
    ['1234567890', 'A senha precisa ter pelo menos uma letra.'],
]);

it('rejects an e-mail that is already registered, whatever its case', function () {
    User::factory()->create(['email' => 'ana@example.com']);

    $this->post(route('register.store'), registration(['email' => ' ANA@example.com ']))
        ->assertSessionHasErrors(['email' => 'Já existe uma conta com este e-mail.']);

    expect(User::count())->toBe(1);
});

it('throttles repeated sign ups from the same visitor', function () {
    foreach (range(1, 3) as $attempt) {
        $this->post(route('register.store'), registration(['email' => "ana{$attempt}@example.com"]));
        auth()->logout();
    }

    $this->post(route('register.store'), registration(['email' => 'ana4@example.com']))->assertTooManyRequests();

    expect(User::count())->toBe(3);
});
