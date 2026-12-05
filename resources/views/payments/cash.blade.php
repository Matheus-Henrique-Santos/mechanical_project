<x-layouts.app title="Caixa">
    @php($previous = $cash->day->subDay())
    @php($next = $cash->day->addDay())

    <x-page-header title="Caixa do dia" :description="ucfirst($cash->day->locale('pt_BR')->translatedFormat('l, d \d\e F \d\e Y'))">
        <x-slot:actions>
            <x-button variant="secondary" :href="route('payments.cash', ['dia' => $previous->format('Y-m-d')])" aria-label="Dia anterior">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 18l-6-6 6-6" /></svg>
            </x-button>
            <form method="GET" action="{{ route('payments.cash') }}" class="flex items-center gap-2">
                <label for="cash-day" class="sr-only">Dia</label>
                <input id="cash-day" type="date" name="dia" value="{{ $cash->day->format('Y-m-d') }}" max="{{ $today->format('Y-m-d') }}" class="field-input py-2" onchange="this.form.submit()">
            </form>
            @if ($next->lte($today))
                <x-button variant="secondary" :href="route('payments.cash', ['dia' => $next->format('Y-m-d')])" aria-label="Próximo dia">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 18l6-6-6-6" /></svg>
                </x-button>
            @endif
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-4 sm:grid-cols-3">
        <div class="card p-5">
            <p class="text-xs font-medium tracking-wide text-ink-400 uppercase">Recebido</p>
            <p class="mt-1 text-2xl font-semibold text-ink-900 tabular-nums">{{ $cash->received->format() }}</p>
        </div>
        <div class="card p-5">
            <p class="text-xs font-medium tracking-wide text-ink-400 uppercase">Estornos</p>
            <p @class(['mt-1 text-2xl font-semibold tabular-nums', 'text-danger-700' => ! $cash->refunded->isZero(), 'text-ink-900' => $cash->refunded->isZero()])>{{ $cash->refunded->isZero() ? 'R$ 0,00' : '-'.$cash->refunded->format() }}</p>
        </div>
        <div class="rounded-(--radius-card) bg-brand-600 p-5 text-white shadow-(--shadow-card)">
            <p class="text-xs font-medium tracking-wide text-brand-100 uppercase">Saldo do dia</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $cash->net()->format() }}</p>
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-[20rem_1fr]">
        <section class="card p-5 text-sm" aria-labelledby="methods-title">
            <h2 id="methods-title" class="font-semibold text-ink-900">Por forma de pagamento</h2>
            <dl class="mt-4 space-y-2.5">
                @foreach (\App\Enums\PaymentMethod::cases() as $method)
                    @php($line = $cash->byMethod[$method->value])
                    <div class="flex items-center justify-between gap-3" data-method="{{ $method->value }}">
                        <dt class="text-ink-600">{{ $method->label() }} <span class="text-xs text-ink-400">({{ $line['count'] }})</span></dt>
                        <dd class="font-medium text-ink-900 tabular-nums">{{ $line['total']->format() }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <section class="card overflow-x-auto" aria-labelledby="entries-title">
            <h2 id="entries-title" class="border-b border-ink-200/70 px-5 py-3.5 text-sm font-semibold text-ink-900">Movimentos</h2>
            @if ($cash->payments->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-ink-500">Nenhum recebimento neste dia.</p>
            @else
                <table class="w-full text-left text-sm">
                    <thead class="bg-ink-50 text-xs font-semibold tracking-wide text-ink-500 uppercase">
                        <tr>
                            <th scope="col" class="px-5 py-2.5">Hora</th>
                            <th scope="col" class="px-3 py-2.5">OS / cliente</th>
                            <th scope="col" class="hidden px-3 py-2.5 sm:table-cell">Forma</th>
                            <th scope="col" class="px-5 py-2.5 text-right">Valor</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-200/70">
                        @foreach ($cash->payments as $payment)
                            <tr>
                                <td class="px-5 py-3 text-ink-500 tabular-nums">{{ $payment->received_at->format('H:i') }}</td>
                                <td class="px-3 py-3">
                                    <a href="{{ route('service-orders.show', $payment->serviceOrder) }}" class="font-medium text-brand-700 hover:underline">OS {{ $payment->serviceOrder->formattedNumber() }}</a>
                                    <p class="text-xs text-ink-500">{{ $payment->serviceOrder->customer->name }}{{ $payment->receiver ? ' · por '.$payment->receiver->name : '' }}</p>
                                </td>
                                <td class="hidden px-3 py-3 text-ink-700 sm:table-cell">{{ $payment->isRefund() ? 'Estorno · ' : '' }}{{ $payment->description() }}</td>
                                <td @class(['px-5 py-3 text-right font-medium tabular-nums', 'text-danger-700' => $payment->isRefund(), 'text-ink-900' => ! $payment->isRefund()])>{{ $payment->amount->format() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
</x-layouts.app>
