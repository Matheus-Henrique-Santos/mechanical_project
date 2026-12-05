<?php

use App\Actions\Team\DeactivateMember;
use App\Models\User;
use App\Models\Workshop;

beforeEach(function () {
    $this->workshop = Workshop::factory()->create();
    $this->owner = User::factory()->for($this->workshop)->owner()->create();
    $this->mechanic = User::factory()->for($this->workshop)->mechanic()->create(['email' => 'otto@example.com']);
});

it('does not let a deactivated member sign in, with the same message as wrong credentials', function () {
    app(DeactivateMember::class)->handle($this->mechanic);

    $this->post(route('login.store'), ['email' => 'otto@example.com', 'password' => 'password'])
        ->assertSessionHasErrors(['login' => 'Usuário, e-mail ou senha incorretos.']);

    $this->assertGuest();
});

it('ends the session of a member deactivated while signed in', function () {
    $this->actingAs($this->mechanic)->get(route('dashboard'))->assertOk();

    $this->mechanic->forceFill(['deactivated_at' => now()])->save();

    $this->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['login' => 'Seu acesso a esta oficina foi desativado.']);

    $this->assertGuest();
});

it('lets a reactivated member sign in again', function () {
    $deactivated = User::factory()->for($this->workshop)->mechanic()->deactivated()->create(['email' => 'volta@example.com']);

    $this->actingAs($this->owner)->post(route('team.members.reactivate', $deactivated));
    auth()->logout();

    $this->post(route('login.store'), ['email' => 'volta@example.com', 'password' => 'password'])
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($deactivated->fresh());
});

it('deactivating twice is harmless', function () {
    $first = app(DeactivateMember::class)->handle($this->mechanic)->deactivated_at;

    $this->travel(5)->minutes();

    expect(app(DeactivateMember::class)->handle($this->mechanic->fresh())->deactivated_at->equalTo($first))->toBeTrue();
});
