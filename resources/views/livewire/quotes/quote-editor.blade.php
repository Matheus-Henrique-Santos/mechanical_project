<div>
    <a href="{{ route('quotes.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-500 hover:text-ink-800">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 18l-6-6 6-6" /></svg>
        Orçamentos
    </a>

    <x-page-header :title="'Orçamento '.$quote->formattedNumber()" :description="$quote->customer->name.' · '.$quote->vehicle->licensePlate()->formatted().' · '.$quote->vehicle->brand.' '.$quote->vehicle->model">
        <x-slot:actions>
            <span class="rounded-full px-3 py-1 text-sm font-semibold {{ $status->badgeClasses() }}">{{ $quote->isPartiallyApproved() ? 'Aprovado em parte' : $status->label() }}</span>
            <x-button variant="secondary" :href="route('quotes.pdf', $quote)" target="_blank">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3M6 20h12a2 2 0 002-2V8l-6-6H6a2 2 0 00-2 2v14a2 2 0 002 2z" /></svg>
                PDF
            </x-button>
            @if ($quote->isDraft())
                <x-button wire:click="send" wire:confirm="Enviar o orçamento? Depois disso os itens, os valores e a validade só mudam se você retirar o orçamento para revisão.">Marcar como enviado</x-button>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-flash :status="$notice" :error="$problem" :turn="$feedbackTurn" :asks="$noticeAsks" />

    <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
        <div class="space-y-6">
            <section class="card overflow-x-auto" aria-labelledby="items-title">
                <h2 id="items-title" class="border-b border-ink-200/70 px-5 py-3.5 text-sm font-semibold text-ink-900">Itens</h2>
                @if ($quote->items->isEmpty())
                    <p class="px-5 py-10 text-center text-sm text-ink-500">Nenhum item ainda. Adicione peças e serviços do catálogo abaixo.</p>
                @else
                    <table class="w-full text-left text-sm">
                        <thead class="bg-ink-50 text-xs font-semibold tracking-wide text-ink-500 uppercase">
                            <tr>
                                <th scope="col" class="px-5 py-2.5">Item</th>
                                <th scope="col" class="px-3 py-2.5 text-right">Qtd.</th>
                                <th scope="col" class="hidden px-3 py-2.5 text-right sm:table-cell">Unitário</th>
                                <th scope="col" class="hidden px-3 py-2.5 text-right sm:table-cell">Desconto</th>
                                <th scope="col" class="px-5 py-2.5 text-right">Total</th>
                                @if ($quote->isDraft())
                                    <th scope="col" class="px-3 py-2.5"><span class="sr-only">Ações</span></th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-200/70">
                            @foreach ($quote->items as $item)
                                <tr wire:key="item-{{ $item->id }}">
                                    <td class="px-5 py-3">
                                        <p class="font-medium text-ink-900">{{ $item->description }}</p>
                                        <p class="text-xs text-ink-500">
                                            {{ $item->kind->label() }}
                                            @if ($item->approved !== null)
                                                <span @class([
                                                    'ml-1 rounded-full px-2 py-0.5 font-semibold',
                                                    'bg-success-50 text-success-700' => $item->approved,
                                                    'bg-danger-50 text-danger-700' => ! $item->approved,
                                                ])>{{ $item->approved ? 'Aprovado' : 'Recusado' }}</span>
                                            @endif
                                        </p>
                                    </td>
                                    <td class="px-3 py-3 text-right tabular-nums">{{ $item->quantity->format() }}</td>
                                    <td class="hidden px-3 py-3 text-right tabular-nums sm:table-cell">{{ $item->unit_price->format() }}</td>
                                    <td class="hidden px-3 py-3 text-right text-ink-500 tabular-nums sm:table-cell">{{ $item->discount->isZero() ? '—' : '-'.$item->discount->format() }}</td>
                                    <td class="px-5 py-3 text-right font-semibold text-ink-900 tabular-nums">{{ $item->net()->format() }}</td>
                                    @if ($quote->isDraft())
                                        <td class="px-3 py-3 text-right">
                                            <button type="button" wire:click="removeItem({{ $item->id }})" wire:confirm="Remover &quot;{{ $item->description }}&quot; do orçamento?" class="rounded-lg p-1.5 text-ink-500 transition hover:bg-danger-50 hover:text-danger-600" aria-label="Remover {{ $item->description }}">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" /></svg>
                                            </button>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            @if ($quote->isDraft())
                <section class="card p-5" aria-labelledby="add-title">
                    <h2 id="add-title" class="text-sm font-semibold text-ink-900">Adicionar item</h2>
                    <form wire:submit="addItem" class="mt-4 space-y-4" novalidate>
                        <div class="inline-flex rounded-2xl bg-ink-100 p-1" role="radiogroup" aria-label="Tipo de item">
                            @foreach (['service' => 'Serviço', 'part' => 'Peça'] as $value => $label)
                                <label @class([
                                    'cursor-pointer rounded-xl px-4 py-1.5 text-sm font-semibold transition has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-brand-600',
                                    'bg-white text-brand-700 shadow-sm' => $kind === $value,
                                    'text-ink-600 hover:text-ink-900' => $kind !== $value,
                                ])>
                                    <input type="radio" class="sr-only" value="{{ $value }}" wire:model.live="kind">{{ $label }}
                                </label>
                            @endforeach
                        </div>

                        <div class="grid gap-4 sm:grid-cols-[1fr_1fr]">
                            <div>
                                <label for="catalog-search" class="field-label">Buscar no catálogo</label>
                                <input id="catalog-search" type="search" wire:model.live.debounce.300ms="catalogSearch" class="field-input" placeholder="{{ $kind === 'part' ? 'Código ou nome da peça' : 'Nome do serviço' }}">
                            </div>
                            <div>
                                <label for="catalog-id" class="field-label">{{ $kind === 'part' ? 'Peça' : 'Serviço' }}</label>
                                <select id="catalog-id" wire:model="catalogId" class="field-input" @error('catalogId') aria-invalid="true" aria-describedby="@errorId('catalogId')" @enderror>
                                    <option value="">Escolha…</option>
                                    @foreach ($options as $option)
                                        <option value="{{ $option->id }}">
                                            {{ $kind === 'part' ? $option->sku.' · '.$option->name : $option->name }} — {{ $option->price->format() }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('catalogId') <p id="@errorId('catalogId')" class="field-error">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-[8rem_10rem_auto] sm:items-end">
                            <div>
                                <label for="item-quantity" class="field-label">Quantidade</label>
                                <input id="item-quantity" type="text" inputmode="decimal" wire:model="quantity" class="field-input tabular-nums" @error('quantity') aria-invalid="true" aria-describedby="@errorId('quantity')" @enderror>
                            </div>
                            <div>
                                <label for="item-discount" class="field-label">Desconto <span class="font-normal text-ink-500">(R$)</span></label>
                                <input id="item-discount" type="text" inputmode="decimal" wire:model="lineDiscount" class="field-input tabular-nums" placeholder="0,00" @error('lineDiscount') aria-invalid="true" aria-describedby="@errorId('lineDiscount')" @enderror>
                            </div>
                            <x-button type="submit" wire:loading.attr="disabled" wire:target="addItem">Adicionar</x-button>
                        </div>
                        @error('quantity') <p id="@errorId('quantity')" class="field-error">{{ $message }}</p> @enderror
                        @error('lineDiscount') <p id="@errorId('lineDiscount')" class="field-error">{{ $message }}</p> @enderror
                    </form>
                </section>
            @endif
        </div>

        <aside class="space-y-6">
            <section class="card p-5" aria-labelledby="totals-title">
                <h2 id="totals-title" class="text-sm font-semibold text-ink-900">Totais</h2>
                <dl class="mt-4 space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-ink-500">Serviços</dt><dd class="tabular-nums">{{ $totals->services->format() }}</dd></div>
                    <div class="flex justify-between"><dt class="text-ink-500">Peças</dt><dd class="tabular-nums">{{ $totals->parts->format() }}</dd></div>
                    @unless ($totals->lineDiscounts->isZero())
                        <div class="flex justify-between text-xs"><dt class="text-ink-500">já com descontos nos itens de</dt><dd class="text-ink-500 tabular-nums">{{ $totals->lineDiscounts->format() }}</dd></div>
                    @endunless
                    @unless ($totals->discount->isZero())
                        <div class="flex justify-between"><dt class="text-ink-500">Desconto no orçamento</dt><dd class="text-danger-700 tabular-nums">-{{ $totals->discount->format() }}</dd></div>
                    @endunless
                    <div class="flex justify-between border-t border-ink-200 pt-3 text-base font-semibold text-ink-900"><dt>Total</dt><dd class="tabular-nums">{{ $totals->total()->format() }}</dd></div>
                </dl>

                @if ($quote->isDraft())
                    <form wire:submit="applyDiscount" class="mt-5 flex items-end gap-2" novalidate>
                        <div class="flex-1">
                            <label for="quote-discount" class="field-label">Desconto no orçamento (R$)</label>
                            <input id="quote-discount" type="text" inputmode="decimal" wire:model="discount" class="field-input tabular-nums" placeholder="0,00" @error('discount') aria-invalid="true" aria-describedby="@errorId('discount')" @enderror>
                        </div>
                        <x-button type="submit" variant="secondary">Aplicar</x-button>
                    </form>
                    @error('discount') <p id="@errorId('discount')" class="field-error">{{ $message }}</p> @enderror

                    <form wire:submit="changeValidity" class="mt-4 flex items-end gap-2" novalidate>
                        <div class="flex-1">
                            <label for="quote-valid-days" class="field-label">Validade em dias, a partir do envio</label>
                            <input id="quote-valid-days" type="number" min="1" max="{{ \App\Quotes\QuoteBook::MAX_VALID_DAYS }}" wire:model="validDays" class="field-input tabular-nums" @error('validDays') aria-invalid="true" aria-describedby="@errorId('validDays')" @enderror>
                        </div>
                        <x-button type="submit" variant="secondary">Alterar</x-button>
                    </form>
                    @error('validDays') <p id="@errorId('validDays')" class="field-error">{{ $message }}</p> @enderror
                @endif
            </section>

            @if ($redoable)
                <section class="card p-5 text-sm" aria-labelledby="redo-title">
                    <h2 id="redo-title" class="font-semibold text-ink-900">
                        {{ match ($status) {
                            \App\Enums\QuoteStatus::Expired => 'Orçamento vencido',
                            \App\Enums\QuoteStatus::Rejected => 'Orçamento recusado',
                            default => 'Ordem de serviço cancelada',
                        } }}
                    </h2>
                    <p class="mt-1 text-ink-500">Crie um rascunho novo com os mesmos itens, aos preços atuais do catálogo. Este orçamento continua no histórico.</p>
                    <x-button wire:click="redo" wire:loading.attr="disabled" wire:target="redo" class="mt-3 w-full">Refazer orçamento</x-button>
                </section>
            @endif

            @if ($approvalUrl)
                <section class="card p-5 text-sm" aria-labelledby="approval-title" x-data="{ copied: false }">
                    <h2 id="approval-title" class="font-semibold text-ink-900">Aprovação do cliente</h2>
                    <p class="mt-1 text-ink-500">O cliente abre o link, aprova ou recusa item a item e a oficina recebe a resposta por e-mail. Vale até {{ $quote->valid_until->format('d/m/Y') }}.</p>

                    <label for="approval-url" class="field-label mt-4">Link do orçamento</label>
                    <div class="flex gap-2">
                        <input id="approval-url" type="text" readonly value="{{ $approvalUrl }}" class="field-input min-w-0 flex-1 bg-ink-50 text-xs text-ink-600" x-ref="url" x-on:focus="$el.select()">
                        <x-button variant="secondary" class="shrink-0" x-on:click="navigator.clipboard.writeText($refs.url.value).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                            <span x-show="! copied">Copiar</span>
                            <span x-show="copied" x-cloak>Copiado!</span>
                        </x-button>
                    </div>

                    <div class="mt-3 grid gap-2">
                        @if ($whatsappUrl)
                            <x-button variant="secondary" :href="$whatsappUrl" target="_blank" rel="noopener">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.4-4 8-9 8a9.9 9.9 0 01-4.3-.9L3 20l1.4-3.7A7.4 7.4 0 013 12c0-4.4 4-8 9-8s9 3.6 9 8z" /></svg>
                                Enviar pelo WhatsApp
                            </x-button>
                        @endif
                        @if ($quote->customer->email)
                            <x-button variant="secondary" wire:click="emailLink" wire:loading.attr="disabled" wire:target="emailLink">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.9 5.3a2 2 0 002.2 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>
                                Enviar por e-mail
                            </x-button>
                        @endif
                    </div>

                    <div class="mt-4 border-t border-ink-100 pt-4">
                        <p class="text-ink-500">
                            @if ($quote->customer_viewed_at)
                                O cliente abriu o link em {{ $quote->customer_viewed_at->format('d/m/Y \à\s H:i') }}.
                            @else
                                O cliente ainda não abriu o link.
                            @endif
                        </p>
                        <x-button variant="ghost" class="mt-2 w-full" wire:click="withdraw" wire:loading.attr="disabled" wire:target="withdraw"
                            wire:confirm="Retirar o orçamento para revisão? Ele volta a rascunho, o link do cliente deixa de aceitar resposta e a validade conta de novo no próximo envio.{{ $quote->customer_viewed_at ? ' O cliente já abriu o orçamento em '.$quote->customer_viewed_at->format('d/m \à\s H:i').': avise-o de que os valores podem mudar.' : '' }}">
                            Retirar para revisão
                        </x-button>
                    </div>
                </section>
            @endif

            @if ($approvedTotals)
                <section class="card p-5 text-sm" aria-labelledby="answer-title">
                    <h2 id="answer-title" class="font-semibold text-ink-900">Resposta do cliente</h2>
                    @if ($status === \App\Enums\QuoteStatus::Approved)
                        <div class="mt-4 rounded-2xl border border-success-100 bg-success-50 p-4">
                            @if ($serviceOrder)
                                <p class="text-success-700">Virou a <span class="font-semibold">OS {{ $serviceOrder->formattedNumber() }}</span> · {{ $serviceOrder->status->label() }}</p>
                                <x-button variant="secondary" :href="route('service-orders.show', $serviceOrder)" class="mt-3 w-full">Ver ordem de serviço</x-button>
                            @else
                                <p class="text-success-700">Aprovado pelo cliente. Abra a OS com os itens aprovados para o carro entrar no pátio.</p>
                                <x-button wire:click="openServiceOrder" wire:loading.attr="disabled" wire:target="openServiceOrder" class="mt-3 w-full">Abrir ordem de serviço</x-button>
                            @endif
                        </div>
                    @endif
                    <dl class="mt-4 space-y-3">
                        <div class="flex justify-between text-base font-semibold text-ink-900">
                            <dt>Total aprovado</dt><dd class="tabular-nums">{{ $approvedTotals->total()->format() }}</dd>
                        </div>
                        @unless ($approvedTotals->discount->isZero())
                            <div class="flex justify-between text-xs"><dt class="text-ink-500">desconto proporcional aos itens aprovados</dt><dd class="text-ink-500 tabular-nums">-{{ $approvedTotals->discount->format() }}</dd></div>
                        @endunless
                        <div>
                            <dt class="text-xs font-medium tracking-wide text-ink-500 uppercase">Respondido em</dt>
                            <dd class="mt-0.5 text-ink-800">{{ $quote->decided_at?->format('d/m/Y H:i') }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wide text-ink-500 uppercase">Endereço IP</dt>
                            <dd class="mt-0.5 font-mono text-xs text-ink-800">{{ $quote->decided_ip ?? 'Não registrado' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wide text-ink-500 uppercase">Navegador</dt>
                            <dd class="mt-0.5 text-xs break-words text-ink-800">{{ $quote->decided_user_agent ?? 'Não registrado' }}</dd>
                        </div>
                    </dl>
                </section>
            @endif

            <section class="card p-5 text-sm" aria-labelledby="details-title">
                <h2 id="details-title" class="font-semibold text-ink-900">Detalhes</h2>
                <dl class="mt-4 space-y-3">
                    <div>
                        <dt class="text-xs font-medium tracking-wide text-ink-500 uppercase">Validade</dt>
                        <dd class="mt-0.5 text-ink-800">{{ $quote->validityLabel() }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium tracking-wide text-ink-500 uppercase">Quilometragem</dt>
                        <dd class="mt-0.5 text-ink-800 tabular-nums">{{ $quote->mileage !== null ? number_format($quote->mileage, 0, '', '.').' km' : 'Não informada' }}</dd>
                    </div>
                    @if ($quote->sent_at)
                        <div>
                            <dt class="text-xs font-medium tracking-wide text-ink-500 uppercase">Enviado em</dt>
                            <dd class="mt-0.5 text-ink-800">{{ $quote->sent_at->format('d/m/Y H:i') }}</dd>
                        </div>
                    @endif
                    @if ($quote->notes)
                        <div>
                            <dt class="text-xs font-medium tracking-wide text-ink-500 uppercase">Observações</dt>
                            <dd class="mt-0.5 whitespace-pre-line text-ink-800">{{ $quote->notes }}</dd>
                        </div>
                    @endif
                </dl>
            </section>
        </aside>
    </div>
</div>
