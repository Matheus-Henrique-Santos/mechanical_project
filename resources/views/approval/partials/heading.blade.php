<div class="flex flex-wrap items-start justify-between gap-4">
    <div>
        <p class="text-sm font-semibold text-brand-600">Orçamento {{ $quote->formattedNumber() }}</p>
        <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">{{ $quote->vehicle->brand }} {{ $quote->vehicle->model }}</h1>
        <p class="mt-1 text-sm text-ink-500">
            {{ $quote->customer->name }} · placa {{ $quote->vehicle->licensePlate()->formatted() }}
            @if ($quote->mileage !== null)
                · {{ number_format($quote->mileage, 0, '', '.') }} km
            @endif
        </p>
    </div>
    <span class="rounded-full px-3 py-1 text-sm font-semibold {{ $badge }}">{{ $label }}</span>
</div>
