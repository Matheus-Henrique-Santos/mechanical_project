/**
 * Takes a field's error message away as soon as the field is corrected, without waiting for
 * the form to be sent again.
 *
 * "Corrected" is decided when the field is left (change event), so the message can still be
 * read while typing, and only for a value the browser accepts (required, min, pattern…) that
 * is not empty: going back to "Escolha…" or erasing the value is not a correction. The server
 * has the last word when the form is sent. The message keeps its space on the page; collapsing
 * it would move the buttons away from a click that is already under way.
 *
 * Fields whose messages are about each other share data-error-group="name" (the end of a slot
 * fixes "o fim deve ser depois do início" under the start): changing one of them takes away the
 * messages of the others too, when their own value is acceptable.
 *
 * Livewire forms: the component forgets the error of the edited field on its next request
 * (App\Livewire\Concerns\ForgetsErrorsOfEditedFields), so it does not come back with the HTML
 * of another action of the page.
 */
(() => {
    const root = document;

    const acceptable = (field) =>
        typeof field.checkValidity === 'function' &&
        field.checkValidity() &&
        !(typeof field.value === 'string' && field.value.trim() === '');

    const forget = (field) => {
        if (field.getAttribute('aria-invalid') !== 'true' || !acceptable(field)) return;

        field.removeAttribute('aria-invalid');

        const others = (field.getAttribute('aria-describedby') ?? '').split(/\s+/).filter((id) => {
            if (id === '') return false;
            const message = root.getElementById(id);
            if (!message?.classList.contains('field-error')) return true;
            message.toggleAttribute('data-corrected', true);
            return false;
        });

        if (others.length > 0) field.setAttribute('aria-describedby', others.join(' '));
        else field.removeAttribute('aria-describedby');
    };

    root.addEventListener('change', ({ target: field }) => {
        if (!(field instanceof HTMLElement) || !acceptable(field)) return;

        forget(field);

        const group = field.dataset.errorGroup;
        if (!group) return;

        const scope = field.form ?? field.closest('[role="dialog"]') ?? root;
        scope.querySelectorAll('[data-error-group]').forEach((other) => {
            if (other !== field && other.dataset.errorGroup === group) forget(other);
        });
    });
})();
