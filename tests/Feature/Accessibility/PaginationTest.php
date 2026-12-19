<?php

use App\Livewire\Customers\CustomerDirectory;
use App\Models\Customer;
use App\Models\User;
use App\Models\Workshop;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

it('pages a list in Portuguese', function () {
    $workshop = Workshop::factory()->create();
    Customer::factory()->for($workshop)->count(16)->create();
    $this->actingAs(User::factory()->for($workshop)->advisor()->create());

    Livewire::test(CustomerDirectory::class)
        ->assertSeeHtml('aria-label="Paginação"')
        ->assertSee('Mostrando 1–15 de 16')
        ->assertSee('Próxima')
        ->assertDontSee('Showing')
        ->call('nextPage')
        ->assertSee('Mostrando 16–16 de 16')
        ->assertSeeHtml('aria-current="page"');
});

it('never falls back to the pagination of the framework, in English and without styles here', function () {
    $fallbacks = collect(File::allFiles(resource_path('views')))
        ->filter(fn ($file) => str_contains($file->getContents(), '->links()'))
        ->map(fn ($file) => $file->getRelativePathname())
        ->values()->all();

    expect($fallbacks)->toBe([]);
});
