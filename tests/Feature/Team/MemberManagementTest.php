<?php

use App\Actions\Team\ChangeMemberRole;
use App\Actions\Team\DeactivateMember;
use App\Enums\WorkshopRole;
use App\Exceptions\TeamRuleViolation;
use App\Models\User;
use App\Models\Workshop;
use Illuminate\Database\Eloquent\MassAssignmentException;

beforeEach(function () {
    $this->workshop = Workshop::factory()->create();
    $this->owner = User::factory()->for($this->workshop)->owner()->create(['name' => 'Olga Dona']);
    $this->mechanic = User::factory()->for($this->workshop)->mechanic()->create(['name' => 'Otto Mecânico']);
});

it('lets an owner change a member role', function () {
    $this->actingAs($this->owner)
        ->patch(route('team.members.update', $this->mechanic), ['role' => 'advisor'])
        ->assertRedirect(route('team.index'))
        ->assertSessionHas('status', 'Otto Mecânico agora é Consultor técnico.');

    expect($this->mechanic->fresh()->role)->toBe(WorkshopRole::Advisor);
});

it('validates the new role', function () {
    $this->actingAs($this->owner)
        ->patch(route('team.members.update', $this->mechanic), ['role' => 'superuser'])
        ->assertSessionHasErrors('role');

    expect($this->mechanic->fresh()->role)->toBe(WorkshopRole::Mechanic);
});

it('lets an owner deactivate and reactivate a member without deleting them', function () {
    $this->actingAs($this->owner)
        ->post(route('team.members.deactivate', $this->mechanic))
        ->assertRedirect(route('team.index'))
        ->assertSessionHas('status', 'Otto Mecânico não tem mais acesso à oficina.');

    expect($this->mechanic->fresh())
        ->isActive()->toBeFalse()
        ->remember_token->toBeNull();

    $this->get(route('team.index'))->assertSee('Desativado')->assertSee(route('team.members.reactivate', $this->mechanic), escape: false);

    $this->post(route('team.members.reactivate', $this->mechanic))
        ->assertSessionHas('status', 'Otto Mecânico voltou a ter acesso à oficina.');

    expect($this->mechanic->fresh()->isActive())->toBeTrue();
});

it('does not let the last owner step down or leave', function () {
    $this->actingAs($this->owner);

    $this->patch(route('team.members.update', $this->owner), ['role' => 'advisor'])
        ->assertRedirect(route('team.index'))
        ->assertSessionHasErrors(['team' => 'A oficina precisa de pelo menos um proprietário ativo. Promova outra pessoa antes.']);

    $this->post(route('team.members.deactivate', $this->owner))->assertSessionHasErrors('team');

    expect($this->owner->fresh())
        ->role->toBe(WorkshopRole::Owner)
        ->isActive()->toBeTrue();
    $this->assertAuthenticatedAs($this->owner);
});

it('lets an owner step down once another owner exists', function () {
    $this->actingAs($this->owner);

    $this->patch(route('team.members.update', $this->mechanic), ['role' => 'owner'])->assertSessionHasNoErrors();
    $this->patch(route('team.members.update', $this->owner), ['role' => 'advisor'])->assertSessionHasNoErrors();

    expect($this->owner->fresh()->role)->toBe(WorkshopRole::Advisor)
        ->and($this->mechanic->fresh()->role)->toBe(WorkshopRole::Owner);
});

it('signs out an owner who deactivates themselves', function () {
    User::factory()->for($this->workshop)->owner()->create();

    $this->actingAs($this->owner)
        ->post(route('team.members.deactivate', $this->owner))
        ->assertRedirect(route('login'));

    $this->assertGuest();
    expect($this->owner->fresh()->isActive())->toBeFalse();
});

it('does not count a deactivated owner as the one that remains', function () {
    User::factory()->for($this->workshop)->owner()->deactivated()->create();

    expect(fn () => app(DeactivateMember::class)->handle($this->owner))->toThrow(TeamRuleViolation::class)
        ->and(fn () => app(ChangeMemberRole::class)->handle($this->owner, WorkshopRole::Advisor))->toThrow(TeamRuleViolation::class);
});

it('counts owners per workshop', function () {
    $otherWorkshop = Workshop::factory()->create();
    User::factory()->for($otherWorkshop)->owner()->create();

    expect(fn () => app(DeactivateMember::class)->handle($this->owner))->toThrow(TeamRuleViolation::class)
        ->and(fn () => app(ChangeMemberRole::class)->handle($this->owner, WorkshopRole::Mechanic))->toThrow(TeamRuleViolation::class);

    expect($this->owner->fresh()->role)->toBe(WorkshopRole::Owner);
});

it('keeps role out of mass assignment', function () {
    $user = new User(['name' => 'X', 'email' => 'x@example.com', 'password' => 'secret-123']);

    expect($user->isFillable('role'))->toBeFalse()
        ->and(fn () => new User(['role' => 'owner']))->toThrow(MassAssignmentException::class);
});
