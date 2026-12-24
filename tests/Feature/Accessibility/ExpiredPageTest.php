<?php

use App\Models\User;
use App\Models\Workshop;

it('has the notice in Portuguese for a page that expired while open, last in the page', function () {
    $owner = User::factory()->for(Workshop::factory())->owner()->create();

    $this->actingAs($owner)->get(route('catalog.services'))
        ->assertOk()
        ->assertSee('<div id="session-expired" role="alert" hidden', false)
        ->assertSee('Esta página expirou.')
        ->assertSeeInOrder(['</main>', 'id="session-expired"'], false);
});
