<x-layouts.app title="Visão geral">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm font-medium text-ink-500"><span class="first-letter:uppercase">{{ $workshop->name }}</span> · <span class="inline-block first-letter:uppercase">{{ $month }}</span></p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Olá, {{ str($user->name)->before(' ') }}</h1>
        </div>
    </div>

    <section class="card mt-8 flex flex-col items-center px-6 py-14 text-center">
        <span class="grid size-14 place-items-center rounded-2xl bg-brand-50 text-brand-600">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-7" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l1.5-4.5A2 2 0 018.4 7h7.2a2 2 0 011.9 1.5L19 13M5 13h14M5 13v4a1 1 0 001 1h1a1 1 0 001-1v-1h8v1a1 1 0 001 1h1a1 1 0 001-1v-4M7.5 15.5h.01M16.5 15.5h.01" />
            </svg>
        </span>
        <h2 class="mt-5 text-lg font-semibold text-ink-900">Seu painel está pronto</h2>
        <p class="mt-2 max-w-md text-sm text-ink-500">
            Assim que a oficina tiver clientes, orçamentos e ordens de serviço, aqui aparecem os carros no pátio, o faturamento do mês e as peças abaixo do mínimo.
        </p>
    </section>
</x-layouts.app>
