<?php

use App\Models\Invitation;
use App\Models\User;
use App\Models\Workshop;

beforeEach(function () {
    $this->workshop = Workshop::factory()->create();
    $this->owner = User::factory()->for($this->workshop)->owner()->create(['name' => 'Olga Dona']);
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create(['name' => 'Gil Consultor']);
    $this->mechanic = User::factory()->for($this->workshop)->mechanic()->create(['name' => 'Otto Mecânico']);
});

it('requires authentication for team pages', function () {
    $this->get(route('team.index'))->assertRedirect(route('login'));
    $this->post(route('team.invitations.store'), ['email' => 'x@example.com', 'role' => 'mechanic'])->assertRedirect(route('login'));
});

it('shows the team with management controls to owners', function () {
    $this->actingAs($this->owner)
        ->get(route('team.index'))
        ->assertOk()
        ->assertSeeInOrder(['Gil Consultor', 'Olga Dona', 'Otto Mecânico'])
        ->assertSee(route('team.invitations.store'), escape: false)
        ->assertSee(route('team.members.update', $this->mechanic), escape: false);
});

it('shows the team read-only to advisors', function () {
    $this->actingAs($this->advisor)
        ->get(route('team.index'))
        ->assertOk()
        ->assertSee('Olga Dona')
        ->assertSee('Proprietário')
        ->assertDontSee(route('team.invitations.store'), escape: false)
        ->assertDontSee(route('team.members.deactivate', $this->mechanic), escape: false);
});

it('forbids advisors from changing the team', function () {
    $invitation = Invitation::factory()->for($this->workshop)->create();
    $this->actingAs($this->advisor);

    $this->post(route('team.invitations.store'), ['email' => 'novo@example.com', 'role' => 'mechanic'])->assertForbidden();
    $this->delete(route('team.invitations.destroy', $invitation))->assertForbidden();
    $this->patch(route('team.members.update', $this->mechanic), ['role' => 'advisor'])->assertForbidden();
    $this->post(route('team.members.deactivate', $this->mechanic))->assertForbidden();

    expect($this->mechanic->fresh())
        ->role->value->toBe('mechanic')
        ->isActive()->toBeTrue()
        ->and(Invitation::withoutWorkshopScope()->whereKey($invitation->id)->exists())->toBeTrue();
});

it('forbids mechanics from every team page', function () {
    $this->actingAs($this->mechanic);

    $this->get(route('team.index'))->assertForbidden();
    $this->post(route('team.invitations.store'), ['email' => 'novo@example.com', 'role' => 'owner'])->assertForbidden();
    $this->patch(route('team.members.update', $this->mechanic), ['role' => 'owner'])->assertForbidden();

    expect($this->mechanic->fresh()->role->value)->toBe('mechanic')
        ->and(Invitation::withoutWorkshopScope()->count())->toBe(0);
});

it('only shows the team link to roles that can see the team', function () {
    $this->actingAs($this->advisor)->get(route('dashboard'))->assertSee(route('team.index'), escape: false);
    $this->actingAs($this->mechanic)->get(route('dashboard'))->assertDontSee(route('team.index'), escape: false);
});

it('never lists members or invitations of another workshop', function () {
    $other = Workshop::factory()->create();
    User::factory()->for($other)->owner()->create(['name' => 'Estranho Externo']);
    Invitation::factory()->for($other)->create(['email' => 'segredo@example.com']);

    $this->actingAs($this->owner)
        ->get(route('team.index'))
        ->assertOk()
        ->assertDontSee('Estranho Externo')
        ->assertDontSee('segredo@example.com');
});

it('treats members and invitations of another workshop as missing', function () {
    $other = Workshop::factory()->create();
    $stranger = User::factory()->for($other)->owner()->create();
    $foreignInvitation = Invitation::factory()->for($other)->create();

    $this->actingAs($this->owner);

    $this->patch(route('team.members.update', $stranger), ['role' => 'mechanic'])->assertNotFound();
    $this->post(route('team.members.deactivate', $stranger))->assertNotFound();
    $this->delete(route('team.invitations.destroy', $foreignInvitation))->assertNotFound();

    expect($stranger->fresh())
        ->role->value->toBe('owner')
        ->isActive()->toBeTrue()
        ->and(Invitation::withoutWorkshopScope()->whereKey($foreignInvitation->id)->exists())->toBeTrue();
});

it('asks before deactivating someone and offers no deactivate button on the owner\'s own row', function () {
    $this->actingAs($this->owner)
        ->get(route('team.index'))
        ->assertOk()
        ->assertSee(route('team.members.deactivate', $this->mechanic), escape: false)
        ->assertDontSee(route('team.members.deactivate', $this->owner), escape: false)
        ->assertSee('onsubmit="return confirm(', escape: false)
        ->assertSee('A pessoa perde o acesso na hora', escape: false)
        ->assertSee('aria-label="Desativar Otto Mecânico"', escape: false);
});
