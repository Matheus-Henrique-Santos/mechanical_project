<div>
    <a href="{{ route('service-orders.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-500 hover:text-ink-800">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 18l-6-6 6-6" /></svg>
        Ordens de serviço
    </a>

    <x-page-header :title="'OS '.$order->formattedNumber()" :description="$order->customer->name.' · '.$order->vehicle->licensePlate()->formatted().' · '.$order->vehicle->brand.' '.$order->vehicle->model">
        <x-slot:actions>
            <span class="rounded-full px-3 py-1 text-sm font-semibold {{ $order->status->badgeClasses() }}">{{ $order->status->label() }}</span>
            @foreach ($moves as $target)
                @if ($target === \App\Enums\ServiceOrderStatus::Delivered && $balance !== null && $balance->cents > 0 && auth()->user()->can('deliver-with-balance'))
                    <x-button variant="secondary" wire:click="move('{{ $target->value }}', true)" wire:loading.attr="disabled" wire:confirm="Ainda há {{ $balance->format() }} a receber. Entregar o veículo mesmo assim? O saldo continua em aberto na OS.{{ $readsMileage && $mileageOutdated ? ' O hodômetro não foi lido nesta visita: a garantia e o próximo lembrete vão contar da última leitura.' : '' }}">Entregar com saldo</x-button>
                @elseif ($target === \App\Enums\ServiceOrderStatus::Delivered)
                    <x-button :variant="$loop->first ? 'primary' : 'secondary'" wire:click="move('{{ $target->value }}')" wire:loading.attr="disabled" wire:confirm="Entregar o veículo ao cliente? A OS não muda mais depois disso.{{ $readsMileage && $mileageOutdated ? ' O hodômetro não foi lido nesta visita: a garantia e o próximo lembrete vão contar da última leitura.' : '' }}">{{ $target->actionLabel($order->status) }}</x-button>
                @else
                    <x-button :variant="$loop->first ? 'primary' : 'secondary'" wire:click="move('{{ $target->value }}')" wire:loading.attr="disabled">{{ $target->actionLabel($order->status) }}</x-button>
                @endif
            @endforeach
            @if ($cancellable)
                <x-button variant="danger-ghost" wire:click="openCancel">Cancelar ordem</x-button>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-flash :status="$notice" :error="$problem" :turn="$feedbackTurn" />

    @if ($order->status === \App\Enums\ServiceOrderStatus::Cancelled)
        <section class="card mb-6 border-danger-100 bg-danger-50/60 p-5 text-sm" aria-labelledby="cancelled-title">
            <h2 id="cancelled-title" class="font-semibold text-danger-700">Ordem cancelada em {{ $order->cancelled_at?->format('d/m/Y H:i') }}</h2>
            <p class="mt-1 whitespace-pre-line text-ink-800">{{ $order->cancellation_reason }}</p>
        </section>
    @endif

    @if ($showCancel)
        <x-modal title="Cancelar OS {{ $order->formattedNumber() }}">
            <form wire:submit="cancelOrder" class="space-y-5" novalidate>
                <p class="text-sm text-ink-600">As peças já baixadas voltam ao estoque e os boxes reservados daqui para frente são liberados. Se o cliente pagou algo, estorne antes. A ordem não pode ser reaberta.</p>
                <div>
                    <label for="cancel-reason" class="field-label">Motivo</label>
                    <textarea id="cancel-reason" wire:model="cancelReason" rows="3" maxlength="500" class="field-input" autofocus @error('cancelReason') aria-invalid="true" aria-describedby="@errorId('cancelReason')" @enderror></textarea>
                    @error('cancelReason') <p id="@errorId('cancelReason')" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <x-button type="button" variant="secondary" wire:click="closeModal">Voltar</x-button>
                    <x-button type="submit" variant="danger" wire:loading.attr="disabled" wire:target="cancelOrder">Cancelar ordem</x-button>
                </div>
            </form>
        </x-modal>
    @endif

    @if ($showMileage)
        <x-modal title="Quilometragem na entrada">
            <form wire:submit="saveMileage" class="space-y-5" novalidate>
                <div>
                    <label for="mileage" class="field-label">Quilometragem no hodômetro</label>
                    <div class="relative">
                        <input id="mileage" type="number" min="0" wire:model="mileage" class="field-input pr-12 tabular-nums" autofocus @error('mileage') aria-invalid="true" aria-describedby="@errorId('mileage') mileage-hint" @else aria-describedby="mileage-hint" @enderror>
                        <span class="pointer-events-none absolute inset-y-0 right-3.5 flex items-center text-sm text-ink-500">km</span>
                    </div>
                    @error('mileage') <p id="@errorId('mileage')" class="field-error">{{ $message }}</p> @enderror
                    <p id="mileage-hint" class="mt-1 text-xs text-ink-500">{{ $order->vehicle->mileage !== null ? 'Última leitura: '.number_format($order->vehicle->mileage, 0, ',', '.').' km. ' : '' }}A leitura também vai para a ficha do veículo.</p>
                </div>

                @include('livewire.partials.mileage-warning')

                <div class="flex justify-end gap-2 pt-2">
                    <x-button variant="secondary" wire:click="closeModal">Cancelar</x-button>
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="saveMileage">Salvar</x-button>
                </div>
            </form>
        </x-modal>
    @endif

    <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
        <div class="space-y-6">
            @if ($order->complaint)
                <section class="card p-5" aria-labelledby="complaint-title">
                    <h2 id="complaint-title" class="text-xs font-medium tracking-wide text-ink-500 uppercase">Relato do cliente</h2>
                    <p class="mt-1.5 text-sm whitespace-pre-line text-ink-800">{{ $order->complaint }}</p>
                </section>
            @endif

            <section class="card overflow-x-auto" aria-labelledby="items-title">
                <h2 id="items-title" class="border-b border-ink-200/70 px-5 py-3.5 text-sm font-semibold text-ink-900">Itens</h2>
                @if ($order->items->isEmpty())
                    <p class="px-5 py-10 text-center text-sm text-ink-500">Nenhum item ainda.{{ $editable ? ' Adicione peças e serviços do catálogo abaixo.' : '' }}</p>
                @else
                    <table class="w-full text-left text-sm">
                        <thead class="bg-ink-50 text-xs font-semibold tracking-wide text-ink-500 uppercase">
                            <tr>
                                <th scope="col" class="px-5 py-2.5">Item</th>
                                <th scope="col" class="px-3 py-2.5 text-right">Qtd.</th>
                                <th scope="col" class="hidden px-3 py-2.5 text-right sm:table-cell">Unitário</th>
                                <th scope="col" class="px-5 py-2.5 text-right">Total</th>
                                @if ($removable)
                                    <th scope="col" class="px-3 py-2.5"><span class="sr-only">Ações</span></th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-200/70">
                            @foreach ($order->items as $item)
                                <tr wire:key="item-{{ $item->id }}">
                                    <td class="px-5 py-3">
                                        <p class="font-medium text-ink-900">{{ $item->description }}</p>
                                        <p class="text-xs text-ink-500">
                                            {{ $item->kind->label() }}
                                            @if ($item->kind === \App\Enums\QuoteItemKind::Part)
                                                <span @class([
                                                    'ml-1 rounded-full px-2 py-0.5 font-semibold',
                                                    'bg-success-50 text-success-700' => $item->isIssued(),
                                                    'bg-accent-50 text-accent-700' => ! $item->isIssued(),
                                                ])>{{ $item->isIssued() ? 'Baixada do estoque' : 'Aguardando baixa' }}</span>
                                            @endif
                                        </p>
                                    </td>
                                    <td class="px-3 py-3 text-right tabular-nums">{{ $item->quantity->format() }}</td>
                                    <td class="hidden px-3 py-3 text-right tabular-nums sm:table-cell">{{ $item->unit_price->format() }}</td>
                                    <td class="px-5 py-3 text-right font-medium text-ink-900 tabular-nums">{{ $item->net()->format() }}</td>
                                    @if ($removable)
                                        <td class="px-3 py-3 text-right">
                                            <button type="button" wire:click="removeItem({{ $item->id }})" wire:confirm="Remover &quot;{{ $item->description }}&quot; da ordem de serviço?{{ $item->isIssued() ? ' A peça volta para o estoque.' : '' }}" class="rounded-lg p-1.5 text-ink-500 transition hover:bg-danger-50 hover:text-danger-700" aria-label="Remover {{ $item->description }}">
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

            @if ($editable)
                <section class="card p-5" aria-labelledby="add-title">
                    <h2 id="add-title" class="font-semibold text-ink-900">Adicionar item</h2>
                    <form wire:submit="addItem" class="mt-4 grid gap-4 sm:grid-cols-[9rem_1fr_7rem_auto] sm:items-end" novalidate>
                        <div>
                            <label for="item-kind" class="field-label">Tipo</label>
                            <select id="item-kind" wire:model.live="kind" class="field-input">
                                <option value="service">Serviço</option>
                                <option value="part">Peça</option>
                            </select>
                        </div>
                        <div>
                            <label for="item-catalog" class="field-label">{{ $kind === 'part' ? 'Peça' : 'Serviço' }}</label>
                            <label for="item-catalog-search" class="sr-only">Buscar {{ $kind === 'part' ? 'peça por nome ou SKU' : 'serviço por nome' }}</label>
                            <input id="item-catalog-search" type="search" wire:model.live.debounce.300ms="catalogSearch" placeholder="{{ $kind === 'part' ? 'Buscar por nome ou SKU' : 'Buscar por nome' }}" class="field-input mb-2" autocomplete="off">
                            <select id="item-catalog" wire:model="catalogId" class="field-input" @error('catalogId') aria-invalid="true" aria-describedby="@errorId('catalogId')" @enderror>
                                <option value="">{{ $options->isEmpty() ? 'Nada encontrado' : 'Escolha…' }}</option>
                                @foreach ($options->take(\App\Livewire\ServiceOrders\ServiceOrderDetail::CATALOG_OPTIONS) as $option)
                                    <option value="{{ $option->id }}">{{ $option->name }}{{ $kind === 'part' ? ' ('.$option->sku.')' : '' }} · {{ $option->price->format() }}</option>
                                @endforeach
                            </select>
                            @if ($options->count() > \App\Livewire\ServiceOrders\ServiceOrderDetail::CATALOG_OPTIONS)
                                <p class="mt-1 text-xs text-ink-500">Mostrando os {{ \App\Livewire\ServiceOrders\ServiceOrderDetail::CATALOG_OPTIONS }} primeiros: busque para achar os demais.</p>
                            @endif
                            @error('catalogId') <p id="@errorId('catalogId')" class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="item-quantity" class="field-label">Qtd.</label>
                            <input id="item-quantity" type="text" inputmode="decimal" wire:model="quantity" class="field-input tabular-nums" @error('quantity') aria-invalid="true" aria-describedby="@errorId('quantity')" @enderror>
                            @error('quantity') <p id="@errorId('quantity')" class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <x-button type="submit" wire:loading.attr="disabled" wire:target="addItem">Adicionar</x-button>
                    </form>
                </section>
            @endif
        </div>

        <aside class="space-y-6">
            <section class="card p-5 text-sm" aria-labelledby="mechanic-title">
                <h2 id="mechanic-title" class="font-semibold text-ink-900">Mecânico responsável</h2>
                @if ($members->isNotEmpty())
                    <form wire:submit="assign" class="mt-4 space-y-3">
                        <label for="order-mechanic" class="sr-only">Mecânico responsável</label>
                        <select id="order-mechanic" wire:model="mechanicId" class="field-input">
                            <option value="">Ninguém ainda</option>
                            @foreach ($members as $member)
                                <option value="{{ $member->id }}">{{ $member->name }} · {{ $member->role->label() }}</option>
                            @endforeach
                        </select>
                        <x-button type="submit" variant="secondary" class="w-full" wire:loading.attr="disabled" wire:target="assign">Salvar responsável</x-button>
                    </form>
                @else
                    <p class="mt-3 text-ink-800">{{ $order->mechanic?->name ?? 'Ninguém ainda' }}</p>
                @endif
            </section>

            <section class="card p-5 text-sm" aria-labelledby="totals-title">
                <h2 id="totals-title" class="font-semibold text-ink-900">Valores</h2>
                <dl class="mt-4 space-y-2">
                    <div class="flex justify-between"><dt class="text-ink-500">Peças</dt><dd class="tabular-nums">{{ $totals->parts->format() }}</dd></div>
                    <div class="flex justify-between"><dt class="text-ink-500">Serviços</dt><dd class="tabular-nums">{{ $totals->services->format() }}</dd></div>
                    @unless ($totals->discount->isZero())
                        <div class="flex justify-between"><dt class="text-ink-500">Desconto</dt><dd class="tabular-nums">-{{ $totals->discount->format() }}</dd></div>
                    @endunless
                    <div class="flex justify-between border-t border-ink-200/70 pt-2 text-base font-semibold text-ink-900"><dt>Total</dt><dd class="tabular-nums">{{ $totals->total()->format() }}</dd></div>
                </dl>
            </section>

            @if ($balance !== null)
                <livewire:service-orders.service-order-payments :order="$order" :key="'payments-'.$order->id" />
            @endif

            <section class="card p-5 text-sm" aria-labelledby="timeline-title">
                <h2 id="timeline-title" class="font-semibold text-ink-900">Linha do tempo</h2>
                <ol class="mt-4 space-y-3">
                    @foreach ([
                        ['Aberta', $order->created_at],
                        ['Serviço iniciado', $order->started_at],
                        ['Pronta', $order->ready_at],
                        ...($order->cancelled_at ? [['Cancelada', $order->cancelled_at]] : [['Entregue', $order->delivered_at]]),
                    ] as [$label, $moment])
                        <li class="flex items-center gap-3">
                            <span @class(['size-2.5 shrink-0 rounded-full', 'bg-brand-600' => $moment, 'bg-ink-200' => ! $moment]) aria-hidden="true"></span>
                            <span @class(['flex-1', 'text-ink-800' => $moment, 'text-ink-500' => ! $moment])>{{ $label }}</span>
                            <span class="text-ink-500 tabular-nums">{{ $moment?->format('d/m H:i') ?? '—' }}</span>
                        </li>
                    @endforeach
                </ol>
                <dl class="mt-5 space-y-3 border-t border-ink-200/70 pt-4">
                    <div>
                        <dt class="text-xs font-medium tracking-wide text-ink-500 uppercase">Quilometragem na entrada</dt>
                        <dd class="mt-0.5 flex items-center justify-between gap-3 text-ink-800 tabular-nums">
                            {{ $order->mileage !== null ? number_format($order->mileage, 0, '', '.').' km' : 'Não informada' }}
                            @if ($readsMileage)
                                <button type="button" wire:click="openMileage" class="font-medium text-brand-700 hover:underline">Informar leitura</button>
                            @endif
                        </dd>
                        @if ($readsMileage && $mileageOutdated)
                            <dd class="mt-2 rounded-xl bg-accent-50 px-3 py-2 text-xs text-accent-700">O hodômetro não foi lido nesta visita. Informe antes de entregar: a garantia e o próximo lembrete de revisão contam dele.</dd>
                        @endif
                    </div>
                    <div>
                        <dt class="text-xs font-medium tracking-wide text-ink-500 uppercase">Origem</dt>
                        <dd class="mt-0.5 text-ink-800">
                            @if ($order->quote && $manages)
                                <a href="{{ route('quotes.show', $order->quote) }}" class="font-medium text-brand-700 hover:underline">Orçamento {{ $order->quote->formattedNumber() }}</a>
                            @elseif ($order->quote)
                                Orçamento {{ $order->quote->formattedNumber() }}
                            @else
                                Avulsa (sem orçamento)
                            @endif
                        </dd>
                    </div>
                </dl>
            </section>
        </aside>
    </div>
</div>
