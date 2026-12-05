@php
    $period = $summary->period;
    $hours = fn (int $minutes): string => $minutes < 60 ? "{$minutes} min" : rtrim(rtrim(number_format($minutes / 60, 1, ',', '.'), '0'), ',').' h';
@endphp

<x-layouts.app title="Visão geral">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm font-medium text-ink-500"><span class="first-letter:uppercase">{{ $workshop->name }}</span> · {{ $period->label() }}</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Olá, {{ str($user->name)->before(' ') }}</h1>
        </div>

        <form method="GET" action="{{ route('dashboard') }}" class="flex flex-wrap items-end gap-2">
            <div>
                <label for="periodo" class="field-label">Período</label>
                <select id="periodo" name="periodo" class="field-input py-2">
                    <option value="mes" @selected($period->preset === 'mes')>Este mês</option>
                    <option value="anterior" @selected($period->preset === 'anterior')>Mês anterior</option>
                    <option value="personalizado" @selected($period->preset === 'personalizado')>Personalizado</option>
                </select>
            </div>
            <div>
                <label for="de" class="field-label">De <span class="font-normal text-ink-400">(personalizado)</span></label>
                <input id="de" type="date" name="de" value="{{ $period->from->toDateString() }}" class="field-input py-2">
            </div>
            <div>
                <label for="ate" class="field-label">Até</label>
                <input id="ate" type="date" name="ate" value="{{ $period->to->toDateString() }}" class="field-input py-2">
            </div>
            <x-button type="submit" variant="secondary">Aplicar</x-button>
        </form>
    </div>

    @if ($summary->showsMoney())
        <section aria-label="Indicadores do período" class="mt-8 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="card p-5">
                <p class="text-xs font-medium tracking-wide text-ink-400 uppercase">Recebido</p>
                <p class="mt-1 text-2xl font-semibold text-ink-900 tabular-nums">{{ $summary->received->format() }}</p>
                <p class="mt-1 text-xs text-ink-500">Pagamentos no período, estornos descontados</p>
            </div>
            <div class="card p-5">
                <p class="text-xs font-medium tracking-wide text-ink-400 uppercase">OS entregues</p>
                <p class="mt-1 text-2xl font-semibold text-ink-900 tabular-nums">{{ $summary->deliveredOrders }}</p>
                <p class="mt-1 text-xs text-ink-500">Somando {{ $summary->deliveredTotal?->format() }}</p>
            </div>
            <div class="card p-5">
                <p class="text-xs font-medium tracking-wide text-ink-400 uppercase">Ticket médio</p>
                <p class="mt-1 text-2xl font-semibold text-ink-900 tabular-nums">{{ $summary->averageTicket()?->format() ?? '—' }}</p>
                <p class="mt-1 text-xs text-ink-500">Por OS entregue</p>
            </div>
            <div class="card p-5">
                <p class="text-xs font-medium tracking-wide text-ink-400 uppercase">Margem de peças</p>
                <p @class(['mt-1 text-2xl font-semibold tabular-nums', 'text-danger-600' => ($summary->partsMargin()?->cents ?? 0) < 0, 'text-ink-900' => ($summary->partsMargin()?->cents ?? 0) >= 0])>{{ $summary->partsMargin()?->format() }}</p>
                <p class="mt-1 text-xs text-ink-500">
                    @if ($summary->partsMarginPercent() !== null)
                        {{ number_format($summary->partsMarginPercent(), 1, ',', '.') }}% sobre {{ $summary->partsRevenue?->format() }} vendidos, a custo médio da baixa
                    @else
                        Nenhuma peça entregue no período
                    @endif
                </p>
            </div>
        </section>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <section class="card p-6" aria-labelledby="top-services-title">
                <h2 id="top-services-title" class="font-semibold text-ink-900">Serviços mais vendidos</h2>
                <p class="mt-1 text-xs text-ink-500">Mão de obra das OS entregues, antes do desconto geral</p>
                @if ($summary->topServices === [])
                    <p class="mt-6 text-sm text-ink-500">Nenhum serviço entregue no período.</p>
                @else
                    <x-bar-chart class="mt-5" title="Serviços mais vendidos" value-header="Faturado"
                        :rows="array_map(fn (array $service): array => ['label' => $service['name'].' ('.$service['quantity'].'×)', 'value' => $service['revenue']->cents, 'display' => $service['revenue']->format()], $summary->topServices)" />
                @endif
            </section>

            <section class="card p-6" aria-labelledby="mechanics-title">
                <h2 id="mechanics-title" class="font-semibold text-ink-900">Produtividade por mecânico</h2>
                <p class="mt-1 text-xs text-ink-500">OS entregues e tempo padrão dos serviços feitos</p>
                @if ($summary->mechanics === [])
                    <p class="mt-6 text-sm text-ink-500">Nenhuma OS entregue com mecânico responsável no período.</p>
                @else
                    <x-bar-chart class="mt-5" title="Produtividade por mecânico" value-header="OS entregues e tempo padrão" tone="accent"
                        :rows="array_map(fn (array $mechanic): array => ['label' => $mechanic['name'], 'value' => $mechanic['minutes'], 'display' => $mechanic['orders'].' OS · '.$hours($mechanic['minutes'])], $summary->mechanics)" />
                @endif
            </section>
        </div>
    @else
        @php $mine = $summary->mechanics[0] ?? ['orders' => 0, 'minutes' => 0]; @endphp
        <section aria-label="Sua produtividade" class="mt-8 grid gap-4 sm:grid-cols-2">
            <div class="card p-5">
                <p class="text-xs font-medium tracking-wide text-ink-400 uppercase">Suas OS entregues</p>
                <p class="mt-1 text-2xl font-semibold text-ink-900 tabular-nums">{{ $mine['orders'] }}</p>
            </div>
            <div class="card p-5">
                <p class="text-xs font-medium tracking-wide text-ink-400 uppercase">Tempo padrão dos seus serviços</p>
                <p class="mt-1 text-2xl font-semibold text-ink-900 tabular-nums">{{ $hours($mine['minutes']) }}</p>
            </div>
        </section>
    @endif
</x-layouts.app>
