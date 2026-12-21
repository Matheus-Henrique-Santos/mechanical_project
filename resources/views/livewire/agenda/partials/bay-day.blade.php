{{-- One bay on one day: its bookings plus the "Reservar" shortcut. Used by the week grid and the phone day view. --}}
@php($cell = $grid->get($bay->id.'|'.$day->format('Y-m-d'), collect()))
@php($past = $day->lt($today))
<ul class="flex flex-col gap-1.5">
    @foreach ($cell as $booking)
        <li wire:key="{{ $keyPrefix }}booking-{{ $booking->id }}">
            @php($order = $booking->serviceOrder)
            @if ($visible[$booking->id])
                <button type="button"
                        @if ($canManage) wire:click="editBooking({{ $booking->id }})" @else disabled @endif
                        @class([
                            'w-full rounded-xl border px-2.5 py-1.5 text-left transition',
                            'border-brand-200 bg-brand-50 hover:border-brand-300 hover:bg-brand-100' => $order !== null,
                            'border-accent-100 bg-accent-50 hover:border-accent-500/50' => $order === null,
                            'cursor-default' => ! $canManage,
                        ])>
                    <span class="block text-xs font-semibold text-ink-900 tabular-nums">{{ $booking->starts_at->format('H:i') }}–{{ $booking->ends_at->format('H:i') }}</span>
                    @if ($order)
                        <span class="block truncate text-xs font-medium text-brand-800">OS {{ $order->formattedNumber() }} · {{ $order->vehicle->licensePlate()->formatted() }}</span>
                    @endif
                    @if ($booking->notes)
                        <span class="block truncate text-xs text-ink-600">{{ $booking->notes }}</span>
                    @endif
                </button>
            @else
                <div class="rounded-xl border border-ink-200 bg-ink-100 px-2.5 py-1.5">
                    <span class="block text-xs font-semibold text-ink-600 tabular-nums">{{ $booking->starts_at->format('H:i') }}–{{ $booking->ends_at->format('H:i') }}</span>
                    <span class="block text-xs text-ink-500">Ocupado</span>
                </div>
            @endif
        </li>
    @endforeach
    @if ($cell->isEmpty() && $keyPrefix !== '' && ! ($canManage && $bay->active && ! $past))
        <li class="text-sm text-ink-500">Nenhuma reserva neste dia</li>
    @endif
    @if ($canManage && $bay->active && ! $past)
        <li>
            <button type="button" wire:click="newBooking({{ $bay->id }}, '{{ $day->format('Y-m-d') }}')"
                    class="flex w-full items-center justify-center gap-1 rounded-xl border border-dashed border-ink-300/80 px-2 py-1.5 text-xs font-medium text-ink-500 transition hover:border-brand-300 hover:bg-brand-50 hover:text-brand-700"
                    aria-label="Reservar {{ $bay->name }} em {{ $day->format('d/m') }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-3.5" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                Reservar
            </button>
        </li>
    @endif
</ul>
