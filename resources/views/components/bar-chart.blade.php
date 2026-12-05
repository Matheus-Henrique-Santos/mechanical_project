@props([
    'title',
    // list<array{label: string, value: int, display: string}>
    'rows' => [],
    'valueHeader' => 'Valor',
    'tone' => 'brand',
])

@php
    $max = max([1, ...array_map(fn (array $row): int => $row['value'], $rows)]);
    $fill = ['brand' => 'fill-brand-500', 'accent' => 'fill-accent-500', 'success' => 'fill-success-500'][$tone] ?? 'fill-brand-500';
@endphp

{{-- Bars drawn on the server (no chart library); the table says the same to screen readers. --}}
<figure {{ $attributes->class('space-y-4') }}>
    @foreach ($rows as $row)
        <div aria-hidden="true">
            <div class="flex items-baseline justify-between gap-3 text-sm">
                <span class="truncate font-medium text-ink-800">{{ $row['label'] }}</span>
                <span class="shrink-0 font-semibold text-ink-900 tabular-nums">{{ $row['display'] }}</span>
            </div>
            <svg viewBox="0 0 100 4" preserveAspectRatio="none" class="mt-1.5 h-2.5 w-full overflow-hidden rounded-full">
                <rect x="0" y="0" width="100" height="4" class="fill-ink-100" />
                <rect x="0" y="0" width="{{ max(1, round($row['value'] / $max * 100, 2)) }}" height="4" class="{{ $fill }}" />
            </svg>
        </div>
    @endforeach
    <table class="sr-only">
        <caption>{{ $title }}</caption>
        <thead><tr><th scope="col">Item</th><th scope="col">{{ $valueHeader }}</th></tr></thead>
        <tbody>
            @foreach ($rows as $row)
                <tr><th scope="row">{{ $row['label'] }}</th><td>{{ $row['display'] }}</td></tr>
            @endforeach
        </tbody>
    </table>
</figure>
