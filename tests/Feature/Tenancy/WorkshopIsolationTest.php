<?php

use App\Models\User;
use App\Models\Workshop;
use App\Tenancy\CurrentWorkshop;
use App\Tenancy\Exceptions\TenancyViolation;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Note;

beforeEach(function () {
    Note::createTable();

    $this->workshopA = Workshop::factory()->create(['name' => 'Oficina A']);
    $this->workshopB = Workshop::factory()->create(['name' => 'Oficina B']);
    $this->userA = User::factory()->for($this->workshopA)->create();
    $this->userB = User::factory()->for($this->workshopB)->create();

    $tenancy = app(CurrentWorkshop::class);
    $this->noteA = $tenancy->runAs($this->workshopA, fn () => Note::create(['title' => 'Nota da A']));
    $this->noteB = $tenancy->runAs($this->workshopB, fn () => Note::create(['title' => 'Nota da B']));
});

it('fills workshop_id from the current tenant on create', function () {
    expect($this->noteA->workshop_id)->toBe($this->workshopA->id)
        ->and($this->noteB->workshop_id)->toBe($this->workshopB->id)
        ->and($this->noteA->workshop->is($this->workshopA))->toBeTrue();
});

it('only returns records of the authenticated user workshop', function () {
    $this->actingAs($this->userA);

    expect(Note::pluck('title')->all())->toBe(['Nota da A'])
        ->and(Note::find($this->noteB->id))->toBeNull()
        ->and(Note::count())->toBe(1);
});

it('cannot update or delete another workshop records through queries', function () {
    $this->actingAs($this->userA);

    expect(Note::whereKey($this->noteB->id)->update(['title' => 'invadido']))->toBe(0)
        ->and(Note::whereKey($this->noteB->id)->delete())->toBe(0)
        ->and(Note::withoutWorkshopScope()->find($this->noteB->id)?->title)->toBe('Nota da B');
});

it('answers 404 when route model binding points to another workshop record', function () {
    Route::middleware(['web', 'auth'])->get('/_test/notes/{note}', fn (Note $note) => $note->title);

    $this->actingAs($this->userA)->get("/_test/notes/{$this->noteA->id}")->assertOk()->assertSee('Nota da A');
    $this->actingAs($this->userA)->get("/_test/notes/{$this->noteB->id}")->assertNotFound();
});

it('fails closed when there is no workshop in context', function () {
    expect(app(CurrentWorkshop::class)->check())->toBeFalse()
        ->and(Note::count())->toBe(0)
        ->and(Note::withoutWorkshopScope()->count())->toBe(2);
});

it('refuses to create a record without a workshop in context', function () {
    Note::create(['title' => 'órfã']);
})->throws(TenancyViolation::class, 'without a current tenant');

it('refuses to create a record for another workshop', function () {
    $this->actingAs($this->userA);

    (new Note(['title' => 'intrusa']))->forceFill(['workshop_id' => $this->workshopB->id])->save();
})->throws(TenancyViolation::class, 'while acting as tenant');

it('never lets a record move to another workshop', function () {
    $this->actingAs($this->userA);

    $this->noteA->forceFill(['workshop_id' => $this->workshopB->id])->save();
})->throws(TenancyViolation::class, 'cannot be changed');

it('does not accept workshop_id through mass assignment', function () {
    $this->actingAs($this->userA);

    Note::create(['title' => 'x', 'workshop_id' => $this->workshopB->id]);
})->throws(MassAssignmentException::class);

it('restores the previous workshop after runAs, even when the callback throws', function () {
    $tenancy = app(CurrentWorkshop::class);
    $this->actingAs($this->userA);

    expect($tenancy->runAs($this->workshopB, fn () => Note::pluck('title')->all()))->toBe(['Nota da B'])
        ->and($tenancy->id())->toBe($this->workshopA->id);

    expect(fn () => $tenancy->runAs($this->workshopB, fn () => throw new RuntimeException('boom')))
        ->toThrow(RuntimeException::class);

    expect($tenancy->id())->toBe($this->workshopA->id)
        ->and($tenancy->get()?->is($this->workshopA))->toBeTrue();
});

it('never lets a user move to another workshop', function () {
    $this->userA->forceFill(['workshop_id' => $this->workshopB->id])->save();
})->throws(TenancyViolation::class);

it('does not accept workshop_id on users through mass assignment', function () {
    new User(['name' => 'x', 'email' => 'x@example.com', 'password' => 'secret123', 'workshop_id' => $this->workshopB->id]);
})->throws(MassAssignmentException::class);
