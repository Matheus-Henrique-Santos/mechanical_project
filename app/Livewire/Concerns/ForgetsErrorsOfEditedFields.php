<?php

namespace App\Livewire\Concerns;

/**
 * Livewire keeps the validation errors between requests. The browser already hides the message
 * of a field once it is corrected (resources/js/form-errors.js); without this, any other action
 * of the page would bring it back for a value that was already changed. The action that sends
 * the form validates again, so a value that is still wrong gets its message back.
 *
 * Some messages are about a pair of fields, not one: "o fim deve ser depois do início" sits under
 * the start, and may be fixed by changing the end. A component lists those groups in
 * relatedErrorFields(); editing one field of a group forgets the errors of the others too, as long
 * as they are filled (an empty one keeps its "Informe…"). In the page the fields of a group share
 * a data-error-group attribute, for the browser to do the same.
 *
 * Trait hook (updated + trait name), so it runs next to the component's own updated().
 */
trait ForgetsErrorsOfEditedFields
{
    public function updatedForgetsErrorsOfEditedFields(string $property): void
    {
        $this->resetErrorBag([$property, "{$property}.*"]);

        foreach ($this->relatedErrorFields() as $group) {
            if (! in_array($property, $group, true)) {
                continue;
            }

            foreach ($group as $other) {
                $value = data_get($this, $other);

                if ($other !== $property && $value !== null && $value !== '' && $value !== []) {
                    $this->resetErrorBag([$other, "{$other}.*"]);
                }
            }
        }
    }

    /**
     * Groups of fields whose messages are about each other.
     *
     * @return list<list<string>>
     */
    protected function relatedErrorFields(): array
    {
        return [];
    }
}
