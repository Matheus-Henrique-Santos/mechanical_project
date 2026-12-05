{{-- Shared by the directory (new customer) and the profile (edit). $form is the Livewire form property name. --}}
@php($data = $this->{$form})

<form wire:submit="{{ $submit }}" class="space-y-5" novalidate>
    <fieldset>
        <legend class="field-label">Tipo</legend>
        <div class="grid grid-cols-2 gap-2">
            @foreach ($types as $value => $label)
                <label @class([
                    'flex cursor-pointer items-center justify-center rounded-xl border px-3 py-2.5 text-sm font-medium transition',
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
        <input id="customer-name" type="text" wire:model="{{ $form }}.name" class="field-input" maxlength="120" autofocus @error($form.'.name') aria-invalid="true" @enderror>
        @error($form.'.name') <p class="field-error">{{ $message }}</p> @enderror
    </div>

    <div class="grid gap-5 sm:grid-cols-2">
        <div>
            <label for="customer-document" class="field-label">{{ $data->type === 'company' ? 'CNPJ' : 'CPF' }} <span class="font-normal text-ink-400">(opcional)</span></label>
            <input id="customer-document" type="text" wire:model="{{ $form }}.document" class="field-input tabular-nums"
                   placeholder="{{ $data->type === 'company' ? '00.000.000/0000-00' : '000.000.000-00' }}" @error($form.'.document') aria-invalid="true" @enderror>
            @error($form.'.document') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="customer-phone" class="field-label">Telefone</label>
            <input id="customer-phone" type="tel" wire:model="{{ $form }}.phone" class="field-input tabular-nums" placeholder="(11) 98765-4321" @error($form.'.phone') aria-invalid="true" @enderror>
            @error($form.'.phone') <p class="field-error">{{ $message }}</p> @enderror
        </div>
    </div>

    <div>
        <label for="customer-email" class="field-label">E-mail <span class="font-normal text-ink-400">(opcional)</span></label>
        <input id="customer-email" type="email" wire:model="{{ $form }}.email" class="field-input" @error($form.'.email') aria-invalid="true" @enderror>
        @error($form.'.email') <p class="field-error">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="customer-notes" class="field-label">Observações <span class="font-normal text-ink-400">(opcional)</span></label>
        <textarea id="customer-notes" rows="2" wire:model="{{ $form }}.notes" class="field-input" @error($form.'.notes') aria-invalid="true" @enderror></textarea>
        @error($form.'.notes') <p class="field-error">{{ $message }}</p> @enderror
    </div>

    <div class="flex justify-end gap-2 pt-2">
        <x-button variant="secondary" wire:click="closeModal">Cancelar</x-button>
        <x-button type="submit" wire:loading.attr="disabled" wire:target="{{ $submit }}">Salvar</x-button>
    </div>
</form>
