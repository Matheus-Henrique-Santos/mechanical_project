{{-- A reading lower than the last one: needs $mileageWarning and $confirmDecrease on the component. --}}
@if ($mileageWarning)
    <div role="alert" class="rounded-xl border border-accent-100 bg-accent-50 p-4 text-sm text-accent-700">
        <p>{{ $mileageWarning }}</p>
        <label class="mt-3 flex items-center gap-2 font-medium">
            <input type="checkbox" wire:model="confirmDecrease" class="size-4 rounded border-accent-500 text-accent-600 focus:ring-accent-100">
            Confirmo a quilometragem menor
        </label>
    </div>
@endif
