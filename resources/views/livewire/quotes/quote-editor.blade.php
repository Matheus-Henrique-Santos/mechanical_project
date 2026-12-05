<div>
    <a href="{{ route('quotes.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-500 hover:text-ink-800">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 18l-6-6 6-6" /></svg>
        Orçamentos
    </a>

    <x-page-header :title="'Orçamento '.$quote->formattedNumber()" :description="$quote->customer->name.' · '.$quote->vehicle->licensePlate()->formatted().' · '.$quote->vehicle->brand.' '.$quote->vehicle->model">
        <x-slot:actions>
            <span class="rounded-full px-3 py-1 text-sm font-semibold {{ $status->badgeClasses() }}">{{ $status->label() }}</span>
            <x-button variant="secondary" :href="route('quotes.pdf', $quote)" target="_blank">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3M6 20h12a2 2 0 002-2V8l-6-6H6a2 2 0 00-2 2v14a2 2 0 002 2z" /></svg>
                PDF
            </x-button>
            @if ($quote->isDraft())
                <x-button wire:click="send" wire:confirm="Enviar o orçamento? Depois disso os itens e valores não mudam mais.">Marcar como enviado</x-button>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-flash :status="$notice" :error="$problem" />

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
                                        <p class="text-xs text-ink-500">{{ $item->kind->label() }}</p>
                                    </td>
                                    <td class="px-3 py-3 text-right tabular-nums">{{ $item->quantity->format() }}</td>
                                    <td class="hidden px-3 py-3 text-right tabular-nums sm:table-cell">{{ $item->unit_price->format() }}</td>
                                    <td class="hidden px-3 py-3 text-right text-ink-500 tabular-nums sm:table-cell">{{ $item->discount->isZero() ? '—' : '-'.$item->discount->format() }}</td>
                                    <td class="px-5 py-3 text-right font-semibold text-ink-900 tabular-nums">{{ $item->net()->format() }}</td>
                                    @if ($quote->isDraft())
                                        <td class="px-3 py-3 text-right">
                                            <button type="button" wire:click="removeItem({{ $item->id }})" class="rounded-lg p-1.5 text-ink-400 transition hover:bg-danger-50 hover:text-danger-600" aria-label="Remover {{ $item->description }}">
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
                                    'cursor-pointer rounded-xl px-4 py-1.5 text-sm font-semibold transition',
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
                                <select id="catalog-id" wire:model="catalogId" class="field-input" @error('catalogId') aria-invalid="true" @enderror>
                                    <option value="">Escolha…</option>
                                    @foreach ($options as $option)
                                        <option value="{{ $option->id }}">
                                            {{ $kind === 'part' ? $option->sku.' · '.$option->name : $option->name }} — {{ $option->price->format() }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('catalogId') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-[8rem_10rem_auto] sm:items-end">
                            <div>
                                <label for="item-quantity" class="field-label">Quantidade</label>
                                <input id="item-quantity" type="text" inputmode="decimal" wire:model="quantity" class="field-input tabular-nums" @error('quantity') aria-invalid="true" @enderror>
                            </div>
                            <div>
                                <label for="item-discount" class="field-label">Desconto <span class="font-normal text-ink-400">(R$)</span></label>
                                <input id="item-discount" type="text" inputmode="decimal" wire:model="lineDiscount" class="field-input tabular-nums" placeholder="0,00" @error('lineDiscount') aria-invalid="true" @enderror>
                            </div>
                            <x-button type="submit" wire:loading.attr="disabled" wire:target="addItem">Adicionar</x-button>
                        </div>
                        @error('quantity') <p class="field-error">{{ $message }}</p> @enderror
                        @error('lineDiscount') <p class="field-error">{{ $message }}</p> @enderror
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
                        <div class="flex justify-between text-xs"><dt class="text-ink-400">já com descontos nos itens de</dt><dd class="text-ink-400 tabular-nums">{{ $totals->lineDiscounts->format() }}</dd></div>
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
                            <input id="quote-discount" type="text" inputmode="decimal" wire:model="discount" class="field-input tabular-nums" placeholder="0,00" @error('discount') aria-invalid="true" @enderror>
                        </div>
                        <x-button type="submit" variant="secondary">Aplicar</x-button>
                    </form>
                    @error('discount') <p class="field-error">{{ $message }}</p> @enderror
                @endif
            </section>

            <section class="card p-5 text-sm" aria-labelledby="details-title">
                <h2 id="details-title" class="font-semibold text-ink-900">Detalhes</h2>
                <dl class="mt-4 space-y-3">
                    <div>
                        <dt class="text-xs font-medium tracking-wide text-ink-400 uppercase">Validade</dt>
                        <dd class="mt-0.5 text-ink-800">{{ $quote->valid_until->format('d/m/Y') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium tracking-wide text-ink-400 uppercase">Quilometragem</dt>
                        <dd class="mt-0.5 text-ink-800 tabular-nums">{{ $quote->mileage !== null ? number_format($quote->mileage, 0, '', '.').' km' : 'Não informada' }}</dd>
                    </div>
                    @if ($quote->sent_at)
                        <div>
                            <dt class="text-xs font-medium tracking-wide text-ink-400 uppercase">Enviado em</dt>
                            <dd class="mt-0.5 text-ink-800">{{ $quote->sent_at->format('d/m/Y H:i') }}</dd>
                        </div>
                    @endif
                    @if ($quote->notes)
                        <div>
                            <dt class="text-xs font-medium tracking-wide text-ink-400 uppercase">Observações</dt>
                            <dd class="mt-0.5 whitespace-pre-line text-ink-800">{{ $quote->notes }}</dd>
                        </div>
                    @endif
                </dl>
            </section>
        </aside>
    </div>
</div>
