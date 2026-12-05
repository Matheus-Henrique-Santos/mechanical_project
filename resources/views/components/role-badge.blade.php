@props(['role'])

@php
    $styles = [
        'owner' => 'bg-brand-50 text-brand-700 ring-brand-200',
        'advisor' => 'bg-accent-50 text-accent-700 ring-accent-100',
        'mechanic' => 'bg-ink-100 text-ink-700 ring-ink-200',
    ];
@endphp

<span {{ $attributes->class(['inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset', $styles[$role->value]]) }}>
    {{ $role->label() }}
</span>
