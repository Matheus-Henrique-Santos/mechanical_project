<?php

use App\Livewire\Customers\CustomerDirectory;
use App\Models\User;
use App\Models\Workshop;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->for(Workshop::factory())->advisor()->create());
});

it('forgets the error of a corrected field and keeps the others until the form is sent', function () {
    Livewire::test(CustomerDirectory::class)
        ->set('form.type', 'individual')
        ->set('form.document', '529.982.247-26')
        ->call('save')
        ->assertHasErrors(['form.name', 'form.document'])
        ->set('form.document', '529.982.247-25')
        ->assertHasNoErrors('form.document')
        ->assertHasErrors('form.name')
        // Another request of the page does not bring the corrected message back.
        ->call('$refresh')
        ->assertHasNoErrors('form.document')
        ->assertHasErrors('form.name');
});

it('shows the message again when the edited value is still wrong on send', function () {
    Livewire::test(CustomerDirectory::class)
        ->set('form.type', 'individual')
        ->set('form.name', 'Cliente')
        ->set('form.document', '529.982.247-26')
        ->call('save')
        ->assertHasErrors('form.document')
        ->set('form.document', '529.982.247-27')
        ->assertHasNoErrors('form.document')
        ->call('save')
        ->assertHasErrors('form.document');
});

it('forgets the CPF error when the customer becomes a company', function () {
    Livewire::test(CustomerDirectory::class)
        ->set('form.type', 'individual')
        ->set('form.document', '529.982.247-26')
        ->call('save')
        ->assertHasErrors('form.document')
        ->set('form.type', 'company')
        ->assertHasNoErrors('form.document')
        ->assertHasErrors('form.name');
});
