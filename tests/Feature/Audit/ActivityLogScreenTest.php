<?php

use App\Livewire\Audit\ActivityLog;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Service;
use App\Models\User;
use App\Models\Workshop;
use App\Support\Money;
use App\Tenancy\CurrentWorkshop;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->workshop = Workshop::factory()->create();
    $this->owner = User::factory()->for($this->workshop)->owner()->create(['name' => 'Olga Dona']);
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create(['name' => 'Gil Consultor']);
});

it('sends guests to the login page', function () {
    $this->get(route('audit.index'))->assertRedirect(route('login'));
});

it('is only open to owners', function (string $role) {
    $user = User::factory()->for($this->workshop)->{$role}()->create();

    $this->actingAs($user)->get(route('audit.index'))->assertForbidden();
    $this->actingAs($user)->get(route('dashboard'))->assertDontSee(route('audit.index'), escape: false);
    Livewire::actingAs($user)->test(ActivityLog::class)->assertForbidden();
})->with(['advisor', 'mechanic']);

it('lists who changed what, newest first, with the fields before and after', function () {
    $this->actingAs($this->owner);
    $part = Part::factory()->for($this->workshop)->create(['sku' => 'PST-01', 'name' => 'Pastilha', 'price' => Money::parse('10,00')]);
    $part->update(['price' => Money::parse('12,50')]);

    $this->get(route('audit.index'))
        ->assertOk()
        ->assertSeeLivewire(ActivityLog::class)
        ->assertSeeInOrder(['alterou', 'peça', 'PST-01 — Pastilha', 'Preço:', 'R$ 10,00', '→ R$ 12,50', 'criou', 'peça'])
        ->assertSee('Olga Dona')
        ->assertSee(route('audit.index'), escape: false);
});

it('filters by member, kind of record and period', function () {
    $this->actingAs($this->owner);
    Service::factory()->for($this->workshop)->create(['name' => 'Serviço da Olga']);

    $this->actingAs($this->advisor);
    Customer::factory()->for($this->workshop)->create(['name' => 'Cliente do Gil']);

    // An entry from last month, written without a signed-in member.
    auth()->logout();
    $old = app(CurrentWorkshop::class)->runAs($this->workshop, fn () => Service::factory()->for($this->workshop)->create());
    DB::table('activity_log')->insert([
        'workshop_id' => $this->workshop->id,
        'action' => 'created',
        'subject_type' => 'service',
        'subject_id' => $old->id,
        'subject_label' => 'Serviço de novembro',
        'diff' => '{}',
        'created_at' => Carbon::parse('2026-11-10 15:00:00'),
    ]);

    $screen = Livewire::actingAs($this->owner)->test(ActivityLog::class);

    $screen->set('member', (string) $this->advisor->id)
        ->assertSee('Cliente do Gil')->assertDontSee('Serviço da Olga');

    $screen->set('member', '')->set('subject', 'service')
        ->assertSee('Serviço da Olga')->assertDontSee('Cliente do Gil');

    $screen->set('subject', '')->set('member', 'sistema')
        ->assertSee('Serviço de novembro')->assertDontSee('Cliente do Gil');

    $screen->set('member', '')->set('from', '2026-11-01')->set('until', '2026-11-30')
        ->assertSee('Serviço de novembro')->assertDontSee('Serviço da Olga');

    $screen->set('until', 'não é data')->call('clearFilters')
        ->assertSet('from', '')->assertSee('Serviço da Olga');
});
