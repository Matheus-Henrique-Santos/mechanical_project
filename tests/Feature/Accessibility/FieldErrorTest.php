<?php

use App\Livewire\Catalog\ServiceCatalog;
use App\Models\User;
use App\Models\Workshop;
use App\Support\FieldError;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

it('builds a stable DOM id for a field error', function (string $field, string $id) {
    expect(FieldError::id($field))->toBe($id);
})->with([
    ['form.name', 'error-form-name'],
    ['startTime', 'error-startTime'],
    ['items.0.quantity', 'error-items-0-quantity'],
    ['abilities.*', 'error-abilities'],
    ['...', 'error-field'],
]);

it('points the invalid input at its error message', function () {
    $this->actingAs(User::factory()->for(Workshop::factory())->advisor()->create());

    Livewire::test(ServiceCatalog::class)
        ->call('create')
        ->set('form.name', '')
        ->call('save')
        ->assertHasErrors('form.name')
        ->assertSeeHtml('aria-invalid="true" aria-describedby="error-form-name"')
        ->assertSeeHtml('<p id="error-form-name" class="field-error">');
});

it('gives every error a field points at an element with that id in the same view', function () {
    $missing = [];

    foreach (File::allFiles(resource_path('views')) as $view) {
        $source = $view->getContents();

        preg_match_all('/aria-describedby="@errorId\(([^)]*)\)"/', $source, $described);
        preg_match_all('/id="@errorId\(([^)]*)\)"/', $source, $declared);

        foreach (array_diff(array_unique($described[1]), $declared[1]) as $field) {
            $missing[] = $view->getRelativePathname().': '.$field;
        }
    }

    expect($missing)->toBe([]);
});
