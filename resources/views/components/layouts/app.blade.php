@props(['title'])

<!DOCTYPE html>
<html lang="pt-BR" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full">
    @php
        $navigation = [
            ['label' => 'Visão geral', 'route' => 'dashboard', 'icon' => 'M3 12l9-9 9 9M5 10v10h4v-6h6v6h4V10'],
            ['label' => 'Ordens de serviço', 'route' => 'service-orders.*', 'href' => 'service-orders.index', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4'],
            ['label' => 'Agenda', 'route' => 'agenda.index', 'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
            ['label' => 'Clientes', 'route' => 'customers.*', 'href' => 'customers.index', 'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'],
            ['label' => 'Catálogo', 'route' => 'catalog.*', 'href' => 'catalog.services', 'icon' => 'M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z'],
            ['label' => 'Estoque', 'route' => 'stock.index', 'icon' => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4'],
        ];

        if (auth()->user()->can('manage-quotes')) {
            $navigation[] = ['label' => 'Orçamentos', 'route' => 'quotes.*', 'href' => 'quotes.index', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.6a1 1 0 01.7.3l5.4 5.4a1 1 0 01.3.7V19a2 2 0 01-2 2z'];
            $navigation[] = ['label' => 'Lembretes', 'route' => 'reminders.index', 'icon' => 'M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 00-4-5.7V5a2 2 0 10-4 0v.3A6 6 0 006 11v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9'];
        }

        if (auth()->user()->can('receive-payments')) {
            $navigation[] = ['label' => 'Caixa', 'route' => 'payments.cash', 'icon' => 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z'];
        }

        if (auth()->user()->can('view-audit-log')) {
            $navigation[] = ['label' => 'Auditoria', 'route' => 'audit.index', 'icon' => 'M9 12l2 2 4-4m5.6-4.1A12 12 0 0112 3a12 12 0 01-8.6 2.9A12 12 0 003 9c0 5.6 3.8 10.3 9 11.6 5.2-1.3 9-6 9-11.6 0-1-.1-2.1-.4-3.1z'];
        }

        if (auth()->user()->can('view-team')) {
            $navigation[] = ['label' => 'Equipe', 'route' => 'team.index', 'icon' => 'M17 20h5v-2a4 4 0 00-5-3.9M9 20H4v-2a4 4 0 015-3.9m8-6.1a3 3 0 11-6 0 3 3 0 016 0zM7 9a2 2 0 11-4 0 2 2 0 014 0zm14 0a2 2 0 11-4 0 2 2 0 014 0z'];
        }
    @endphp

    <div class="lg:grid lg:min-h-screen lg:grid-cols-[16rem_1fr]">
        <aside class="hidden border-r border-ink-200/70 bg-white px-4 py-6 lg:flex lg:flex-col">
            <a href="{{ route('dashboard') }}" class="px-2"><x-logo class="text-ink-900" /></a>

            <nav class="mt-10 flex-1 space-y-1" aria-label="Principal">
                @foreach ($navigation as $item)
                    @php($active = request()->routeIs($item['route']))
                    <a href="{{ route($item['href'] ?? $item['route']) }}"
                       @if ($active) aria-current="page" @endif
                       @class([
                           'flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition',
                           'bg-brand-50 text-brand-700' => $active,
                           'text-ink-600 hover:bg-ink-50 hover:text-ink-900' => ! $active,
                       ])>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                        </svg>
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>

            <div class="rounded-2xl bg-ink-50 p-3">
                <p class="truncate text-xs font-semibold tracking-wide text-brand-700 uppercase">{{ auth()->user()->workshop->name }}</p>
                <p class="mt-1 truncate text-sm font-semibold text-ink-900">{{ auth()->user()->name }}</p>
                <p class="truncate text-xs text-ink-500">{{ auth()->user()->role->label() }} · {{ auth()->user()->email }}</p>
                <form method="POST" action="{{ route('logout') }}" class="mt-3">
                    @csrf
                    <x-button type="submit" variant="secondary" class="w-full">Sair</x-button>
                </form>
            </div>
        </aside>

        <div class="min-w-0">
            <header class="flex items-center justify-between border-b border-ink-200/70 bg-white px-4 py-3 lg:hidden">
                <a href="{{ route('dashboard') }}"><x-logo class="text-ink-900" /></a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <x-button type="submit" variant="ghost">Sair</x-button>
                </form>
            </header>
            <nav id="mobile-nav" class="flex gap-1 overflow-x-auto border-b border-ink-200/70 bg-white px-4 py-2 lg:hidden" aria-label="Principal (celular)">
                @foreach ($navigation as $item)
                    @php($active = request()->routeIs($item['route']))
                    <a href="{{ route($item['href'] ?? $item['route']) }}"
                       @if ($active) aria-current="page" @endif
                       @class([
                           'shrink-0 rounded-full px-3 py-1.5 text-sm font-medium transition',
                           'bg-brand-50 text-brand-700' => $active,
                           'text-ink-600 hover:bg-ink-100' => ! $active,
                       ])>{{ $item['label'] }}</a>
                @endforeach
            </nav>
            <script>
                // The tab strip scrolls sideways: bring the current page's tab into view.
                document.querySelector('#mobile-nav [aria-current="page"]')?.scrollIntoView({ block: 'nearest', inline: 'center' });
            </script>

            <main class="mx-auto max-w-6xl px-4 py-8 sm:px-8">
                {{-- After a redirect; what a Livewire action says stays inside its component. --}}
                <x-flash :status="session('status')" :error="session('error')" />

                {{ $slot }}
            </main>
        </div>
    </div>
    {{-- Shown by resources/js/session-expired.js when a Livewire action gets a 419 (session or page
         out of date). Last in the page, so it never comes before the page's own content. --}}
    <div id="session-expired" role="alert" hidden class="fixed inset-x-0 top-0 z-50 flex flex-wrap items-center justify-center gap-x-5 gap-y-3 border-b border-danger-100 bg-danger-50 px-4 py-3 text-sm text-danger-700 shadow-sm [&[hidden]]:hidden">
        <p class="max-w-prose"><strong>Esta página expirou.</strong> Ela ficou aberta por muito tempo ou o sistema foi atualizado, e a última ação não foi feita. Recarregue para continuar.</p>
        <x-button>Recarregar</x-button>
    </div>
</body>
</html>
