<?php

use App\Actions\Team\ChangeMemberRole;
use App\Actions\Team\DeactivateMember;
use App\Actions\Team\IssueApiToken;
use App\Enums\ApiAbility;
use App\Enums\WorkshopRole;
use App\Models\User;
use App\Models\Workshop;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function () {
    $this->workshop = Workshop::factory()->create();
    $this->owner = User::factory()->for($this->workshop)->owner()->create(['name' => 'Olga Dona']);
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
    $this->mechanic = User::factory()->for($this->workshop)->mechanic()->create();
});

it('lets an owner issue a token and shows the secret only once', function () {
    Carbon::setTestNow('2026-12-05 15:00');

    $response = $this->actingAs($this->owner)->post(route('team.tokens.store'), [
        'name' => 'Site de agendamento',
        'abilities' => ['vehicles:read', 'orders:read'],
        'expires_in_days' => 90,
    ]);

    $response->assertRedirect(route('team.tokens.index'))->assertSessionHas('plainTextToken');

    $plain = session('plainTextToken');
    $token = PersonalAccessToken::query()->sole();

    // Sanctum puts the token id before the secret: "12|tq_...".
    expect(explode('|', $plain)[1])->toStartWith('tq_')
        ->and($token->name)->toBe('Site de agendamento')
        ->and($token->abilities)->toBe(['vehicles:read', 'orders:read'])
        ->and($token->expires_at?->toDateString())->toBe('2027-03-05')
        ->and($token->tokenable_id)->toBe($this->owner->id)
        // Only the hash is stored.
        ->and($token->token)->not->toContain(explode('|', $plain)[1]);

    // The page right after creating shows the secret; any later visit does not.
    $this->get(route('team.tokens.index'))->assertOk()->assertSee($plain);

    $this->get(route('team.tokens.index'))
        ->assertOk()
        ->assertSee('Site de agendamento')
        ->assertSee('Ler veículos (busca por placa)')
        ->assertDontSee(explode('|', $plain)[1]);
});

it('requires a name and at least one known ability', function () {
    $this->actingAs($this->owner)
        ->post(route('team.tokens.store'), ['name' => '', 'abilities' => ['*']])
        ->assertSessionHasErrors(['name', 'abilities.0']);

    $this->actingAs($this->owner)
        ->post(route('team.tokens.store'), ['name' => 'Sem permissão'])
        ->assertSessionHasErrors('abilities');

    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('keeps the token screen to owners', function (string $role) {
    $member = $this->{$role};

    $this->actingAs($member)->get(route('team.tokens.index'))->assertForbidden();
    $this->actingAs($member)->post(route('team.tokens.store'), ['name' => 'x', 'abilities' => ['orders:read']])->assertForbidden();

    expect(PersonalAccessToken::query()->count())->toBe(0);
})->with(['advisor', 'mechanic']);

it('links the token screen from the team page for owners only', function () {
    $this->actingAs($this->owner)->get(route('team.index'))->assertSee(route('team.tokens.index'));
    $this->actingAs($this->advisor)->get(route('team.index'))->assertDontSee(route('team.tokens.index'));
});

it('revokes a token of the workshop and 404s on tokens of another one', function () {
    $mine = $this->owner->createToken('Planilha', ['customers:read'])->accessToken;

    $otherOwner = User::factory()->for(Workshop::factory())->owner()->create();
    $theirs = $otherOwner->createToken('Deles', ['customers:read'])->accessToken;

    $this->actingAs($this->owner)
        ->get(route('team.tokens.index'))
        ->assertSee('Planilha')
        ->assertDontSee('Deles');

    $this->delete(route('team.tokens.destroy', $theirs))->assertNotFound();
    $this->delete(route('team.tokens.destroy', $mine))
        ->assertRedirect(route('team.tokens.index'))
        ->assertSessionHas('status', 'Token "Planilha" revogado.');

    expect(PersonalAccessToken::query()->pluck('id')->all())->toBe([$theirs->id]);
});

it('revokes every token of an owner who is demoted or deactivated', function () {
    $second = User::factory()->for($this->workshop)->owner()->create();
    $third = User::factory()->for($this->workshop)->owner()->create();
    $this->owner->createToken('A', ['orders:read']);
    $second->createToken('B', ['orders:read']);
    $third->createToken('C', ['orders:read']);

    app(ChangeMemberRole::class)->handle($this->owner, WorkshopRole::Advisor);
    app(DeactivateMember::class)->handle($second);

    expect($this->owner->tokens()->count())->toBe(0)
        ->and($second->tokens()->count())->toBe(0)
        ->and($third->tokens()->count())->toBe(1);
});

it('never issues tokens to someone who is not an active owner', function () {
    expect(fn () => app(IssueApiToken::class)->handle($this->advisor, 'x', [ApiAbility::OrdersRead]))
        ->toThrow(InvalidArgumentException::class);

    $inactive = User::factory()->for($this->workshop)->owner()->deactivated()->create();

    expect(fn () => app(IssueApiToken::class)->handle($inactive, 'x', [ApiAbility::OrdersRead]))
        ->toThrow(InvalidArgumentException::class);
});

it('issues tokens from the command line for owners', function () {
    $this->artisan('api:token', ['email' => $this->owner->email, '--ability' => ['quotes:write'], '--plain' => true])
        ->expectsOutputToContain('tq_')
        ->assertSuccessful();

    expect(PersonalAccessToken::query()->sole()->abilities)->toBe(['quotes:write']);

    $this->artisan('api:token', ['email' => $this->advisor->email, '--ability' => ['quotes:write']])
        ->expectsOutputToContain('Nenhum proprietário ativo')
        ->assertFailed();

    $this->artisan('api:token', ['email' => $this->owner->email, '--ability' => ['*']])->assertExitCode(2);
});
