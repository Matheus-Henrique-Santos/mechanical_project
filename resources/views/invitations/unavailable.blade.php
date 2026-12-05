<x-layouts.guest title="Convite indisponível">
    <span class="grid size-12 place-items-center rounded-2xl bg-accent-50 text-accent-600">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-6" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z" />
        </svg>
    </span>
    <h1 class="mt-5 text-2xl font-semibold tracking-tight text-ink-900">Convite indisponível</h1>
    <p class="mt-2 text-sm text-ink-500">{{ $reason ?? 'Este convite expirou ou já foi usado. Peça um novo convite ao proprietário da oficina.' }}</p>
    <x-button :href="route('login')" variant="secondary" class="mt-8 w-full">Ir para o login</x-button>
</x-layouts.guest>
