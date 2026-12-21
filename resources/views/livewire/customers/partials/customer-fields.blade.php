{{-- Shared by the directory (new customer) and the profile (edit). $form is the Livewire form property name. --}}
@php($data = $this->{$form})

<form wire:submit="{{ $submit }}" class="space-y-5" novalidate>
    <fieldset>
        <legend class="field-label">Tipo</legend>
        <div class="grid grid-cols-2 gap-2">
            @foreach ($types as $value => $label)
                <label @class([
                    'flex cursor-pointer items-center justify-center rounded-xl border px-3 py-2.5 text-sm font-medium transition has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-brand-600',
                    'border-brand-400 bg-brand-50 text-brand-700 ring-4 ring-brand-100' => $data->type === $value,
                    'border-ink-200 text-ink-600 hover:bg-ink-50' => $data->type !== $value,
                ])>
                    <input type="radio" class="sr-only" value="{{ $value }}" wire:model.live="{{ $form }}.type">
                    {{ $label }}
                </label>
            @endforeach
        </div>
    </fieldset>

    <div>
        <label for="customer-name" class="field-label">{{ $data->type === 'company' ? 'Razão social ou nome fantasia' : 'Nome' }}</label>
        <input id="customer-name" type="text" wire:model="{{ $form }}.name" class="field-input" maxlength="120" autofocus @error($form.'.name') aria-invalid="true" aria-describedby="@errorId($form.'.name')" @enderror>
        @error($form.'.name') <p id="@errorId($form.'.name')" class="field-error">{{ $message }}</p> @enderror
    </div>

    <div class="grid gap-5 sm:grid-cols-2">
        <div>
            <label for="customer-document" class="field-label">{{ $data->type === 'company' ? 'CNPJ' : 'CPF' }} <span class="font-normal text-ink-500">(opcional)</span></label>
            <input id="customer-document" type="text" wire:model="{{ $form }}.document" class="field-input tabular-nums"
                   placeholder="{{ $data->type === 'company' ? '00.000.000/0000-00' : '000.000.000-00' }}" @error($form.'.document') aria-invalid="true" aria-describedby="@errorId($form.'.document')" @enderror>
            @error($form.'.document') <p id="@errorId($form.'.document')" class="field-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="customer-phone" class="field-label">Telefone</label>
            <input id="customer-phone" type="tel" wire:model="{{ $form }}.phone" class="field-input tabular-nums" placeholder="(11) 98765-4321" @error($form.'.phone') aria-invalid="true" aria-describedby="@errorId($form.'.phone')" @enderror>
            @error($form.'.phone') <p id="@errorId($form.'.phone')" class="field-error">{{ $message }}</p> @enderror
        </div>
    </div>

    <div>
        <label for="customer-email" class="field-label">E-mail <span class="font-normal text-ink-500">(opcional)</span></label>
        <input id="customer-email" type="email" wire:model="{{ $form }}.email" class="field-input" @error($form.'.email') aria-invalid="true" aria-describedby="@errorId($form.'.email')" @enderror>
        @error($form.'.email') <p id="@errorId($form.'.email')" class="field-error">{{ $message }}</p> @enderror
    </div>

    <fieldset>
        <legend class="field-label">Lembretes de revisão por</legend>
        <div class="grid grid-cols-2 gap-2">
            @foreach (\App\Enums\ContactChannel::options() as $value => $label)
                <label @class([
                    'flex cursor-pointer items-center justify-center rounded-xl border px-3 py-2.5 text-sm font-medium transition has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-brand-600',
                    'border-brand-400 bg-brand-50 text-brand-700 ring-4 ring-brand-100' => $data->preferredChannel === $value,
                    'border-ink-200 text-ink-600 hover:bg-ink-50' => $data->preferredChannel !== $value,
                ])>
                    <input type="radio" class="sr-only" value="{{ $value }}" wire:model.live="{{ $form }}.preferredChannel">
                    {{ $label }}
                </label>
            @endforeach
        </div>
        @if ($data->preferredChannel === 'whatsapp' && config('reminders.driver') !== 'notifica-api')
            <p class="mt-1.5 text-xs text-ink-500">WhatsApp ainda não está ligado nesta oficina: os lembretes seguem por e-mail.</p>
        @endif
        @error($form.'.preferredChannel') <p id="@errorId($form.'.preferredChannel')" class="field-error">{{ $message }}</p> @enderror
    </fieldset>

    <div>
        <label for="customer-notes" class="field-label">Observações <span class="font-normal text-ink-500">(opcional)</span></label>
        <textarea id="customer-notes" rows="2" wire:model="{{ $form }}.notes" class="field-input" @error($form.'.notes') aria-invalid="true" aria-describedby="@errorId($form.'.notes')" @enderror></textarea>
        @error($form.'.notes') <p id="@errorId($form.'.notes')" class="field-error">{{ $message }}</p> @enderror
    </div>

    <div class="flex justify-end gap-2 pt-2">
        <x-button variant="secondary" wire:click="closeModal">Cancelar</x-button>
        <x-button type="submit" wire:loading.attr="disabled" wire:target="{{ $submit }}">Salvar</x-button>
    </div>
</form>
