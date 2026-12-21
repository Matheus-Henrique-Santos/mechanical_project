<section class="card p-5 text-sm" aria-labelledby="payments-title">
    <div class="flex items-center justify-between gap-3">
        <h2 id="payments-title" class="font-semibold text-ink-900">Recebimentos</h2>
        @if ($balance->cents > 0)
            <x-button variant="primary" class="px-3 py-1.5" wire:click="openReceive">Receber</x-button>
        @endif
    </div>

    <div class="mt-3">
        <x-flash :status="$notice" :error="$problem" :turn="$feedbackTurn" />
    </div>

    <dl class="mt-1 space-y-2">
        <div class="flex justify-between"><dt class="text-ink-500">Total da OS</dt><dd class="tabular-nums">{{ $total->format() }}</dd></div>
        <div class="flex justify-between"><dt class="text-ink-500">Recebido</dt><dd class="tabular-nums">{{ $paid->format() }}</dd></div>
        <div @class([
            'flex items-center justify-between rounded-xl px-3 py-2 font-semibold',
            'bg-accent-50 text-accent-700' => $balance->cents > 0,
            'bg-success-50 text-success-700' => $balance->cents <= 0,
        ])>
            <dt>{{ $balance->cents > 0 ? 'A receber' : 'Quitada' }}</dt>
            <dd class="tabular-nums">{{ $balance->cents > 0 ? $balance->format() : '✓' }}</dd>
        </div>
    </dl>

    @if ($payments->isNotEmpty())
        <ul class="mt-4 divide-y divide-ink-200/70 border-t border-ink-200/70">
            @foreach ($payments as $payment)
                <li class="flex items-start justify-between gap-3 py-3" wire:key="payment-{{ $payment->id }}">
                    <div class="min-w-0">
                        <p @class(['font-medium tabular-nums', 'text-danger-700' => $payment->isRefund(), 'text-ink-900' => ! $payment->isRefund()])>
                            {{ $payment->amount->format() }}
                            @if ($payment->isFullyRefunded())
                                <span class="ml-1 rounded-full bg-ink-100 px-2 py-0.5 text-xs font-semibold text-ink-500">Estornado</span>
                            @elseif ($payment->isPartiallyRefunded())
                                <span class="ml-1 rounded-full bg-ink-100 px-2 py-0.5 text-xs font-semibold text-ink-500">Estorno parcial de {{ $payment->refunded()->format() }}</span>
                            @endif
                        </p>
                        <p class="text-xs text-ink-500">
                            {{ $payment->isRefund() ? 'Estorno · ' : '' }}{{ $payment->description() }} · {{ $payment->received_at->format('d/m H:i') }}{{ $payment->receiver ? ' · '.$payment->receiver->name : '' }}
                        </p>
                        @if ($payment->reason)
                            <p class="mt-0.5 text-xs text-ink-500 italic">“{{ $payment->reason }}”</p>
                        @endif
                    </div>
                    <div class="flex shrink-0 items-center gap-1">
                        @unless ($payment->isRefund())
                            <a href="{{ route('payments.receipt', $payment) }}" target="_blank" class="rounded-lg px-2 py-1 text-xs font-semibold text-brand-700 transition hover:bg-brand-50" aria-label="Recibo {{ $payment->receiptNumber() }}">Recibo</a>
                            @if ($payment->refundable()->cents > 0)
                                <button type="button" wire:click="openRefund({{ $payment->id }})" class="rounded-lg px-2 py-1 text-xs font-semibold text-danger-700 transition hover:bg-danger-50" aria-label="Estornar {{ $payment->receiptNumber() }}">Estornar</button>
                            @endif
                        @endunless
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($modal === 'receive')
        <x-modal title="Receber pagamento">
            <p class="-mt-2 mb-5 text-sm text-ink-500">OS {{ $order->formattedNumber() }} · a receber <span class="font-semibold text-ink-800 tabular-nums">{{ $balance->format() }}</span></p>
            <form wire:submit="receive" class="space-y-4" novalidate>
                <fieldset @error('method') aria-describedby="@errorId('method')" @enderror>
                    <legend class="field-label">Forma de pagamento</legend>
                    <div class="mt-1 grid grid-cols-2 gap-2 sm:grid-cols-3">
                        @foreach ($methods as $value => $label)
                            <label @class([
                                'flex cursor-pointer items-center justify-center rounded-xl border px-3 py-2 text-center text-sm font-medium transition has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-brand-600',
                                'border-brand-600 bg-brand-50 text-brand-700' => $method === $value,
                                'border-ink-200 text-ink-700 hover:bg-ink-50' => $method !== $value,
                            ])>
                                <input type="radio" wire:model.live="method" value="{{ $value }}" class="sr-only">
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                    @error('method') <p id="@errorId('method')" class="field-error">{{ $message }}</p> @enderror
                </fieldset>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="payment-amount" class="field-label">Valor (R$)</label>
                        <input id="payment-amount" type="text" inputmode="decimal" wire:model="amount" class="field-input tabular-nums" autofocus @error('amount') aria-invalid="true" aria-describedby="@errorId('amount')" @enderror>
                        @error('amount') <p id="@errorId('amount')" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    @if ($method === 'credit')
                        <div>
                            <label for="payment-installments" class="field-label">Parcelas</label>
                            <select id="payment-installments" wire:model="installments" class="field-input">
                                @foreach (range(1, \App\Enums\PaymentMethod::MAX_INSTALLMENTS) as $count)
                                    <option value="{{ $count }}">{{ $count }}x</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <x-button variant="secondary" wire:click="closeModal">Cancelar</x-button>
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="receive">Confirmar recebimento</x-button>
                </div>
            </form>
        </x-modal>
    @endif

    @if ($modal === 'refund' && $refunding)
        <x-modal title="Estornar recebimento">
            <p class="-mt-2 mb-5 text-sm text-ink-500">{{ $refunding->receiptNumber() }} · {{ $refunding->amount->format() }} em {{ $refunding->description() }}@if ($refunding->isPartiallyRefunded()) · já estornado {{ $refunding->refunded()->format() }}, resta <span class="font-semibold text-ink-800 tabular-nums">{{ $refunding->refundable()->format() }}</span>@endif. O valor estornado volta a ficar em aberto na OS e sai do caixa de hoje.</p>
            <form wire:submit="refund" class="space-y-4" novalidate>
                <div>
                    <label for="refund-amount" class="field-label">Valor a estornar (R$)</label>
                    <input id="refund-amount" type="text" inputmode="decimal" wire:model="refundAmount" class="field-input tabular-nums" aria-describedby="refund-amount-hint @error('refundAmount') @errorId('refundAmount') @enderror" @error('refundAmount') aria-invalid="true" @enderror>
                    <p id="refund-amount-hint" class="mt-1 text-xs text-ink-500">Até {{ $refunding->refundable()->format() }}. Um valor menor é um estorno parcial.</p>
                    @error('refundAmount') <p id="@errorId('refundAmount')" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="refund-reason" class="field-label">Motivo</label>
                    <input id="refund-reason" type="text" wire:model="reason" maxlength="200" class="field-input" placeholder="Ex.: cobrado em duplicidade" @error('reason') aria-invalid="true" aria-describedby="@errorId('reason')" @enderror>
                    @error('reason') <p id="@errorId('reason')" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <x-button variant="secondary" wire:click="closeModal">Cancelar</x-button>
                    <x-button type="submit" variant="danger" wire:loading.attr="disabled" wire:target="refund">Estornar</x-button>
                </div>
            </form>
        </x-modal>
    @endif
</section>
