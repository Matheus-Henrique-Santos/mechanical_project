<div>
    <x-page-header title="Estoque" description="Saldos somados das movimentações — nenhuma linha é editada ou apagada." />

    <x-flash :status="$notice" :error="$problem" :turn="$feedbackTurn" />

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <button type="button" wire:click="$toggle('belowMinimum')" @class([
            'card flex items-center gap-4 p-5 text-left transition hover:ring-4',
            'ring-4 ring-accent-100' => $belowMinimum,
            'hover:ring-ink-100' => ! $belowMinimum,
        ]) aria-pressed="{{ $belowMinimum ? 'true' : 'false' }}">
            <span @class([
                'grid size-11 shrink-0 place-items-center rounded-2xl',
                'bg-accent-50 text-accent-700' => $summary['below'] > 0,
                'bg-success-50 text-success-700' => $summary['below'] === 0,
            ]) aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z" /></svg>
            </span>
            <span>
                <span class="block text-2xl font-semibold text-ink-900 tabular-nums">{{ $summary['below'] }}</span>
                <span class="text-sm text-ink-500">{{ $summary['below'] === 1 ? 'peça abaixo do mínimo' : 'peças abaixo do mínimo' }}{{ $belowMinimum ? ' · filtrando' : '' }}</span>
            </span>
        </button>

        @if ($canManage)
            <div class="card flex items-center gap-4 p-5">
                <span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-brand-50 text-brand-700" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.7 0-3 .9-3 2s1.3 2 3 2 3 .9 3 2-1.3 2-3 2m0-8c1.1 0 2.1.4 2.6 1M12 8V7m0 1v8m0 0v1m0-1c-1.1 0-2.1-.4-2.6-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                </span>
                <span>
                    <span class="block text-2xl font-semibold text-ink-900 tabular-nums">{{ $summary['value']->format() }}</span>
                    <span class="text-sm text-ink-500">em estoque, ao custo médio</span>
                </span>
            </div>
        @endif
    </div>

    <div class="relative mb-6 max-w-md">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-ink-400" aria-hidden="true"><path stroke-linecap="round" d="M21 21l-4.3-4.3M11 18a7 7 0 100-14 7 7 0 000 14z" /></svg>
        <label for="stock-search" class="sr-only">Buscar peça</label>
        <input id="stock-search" type="search" wire:model.live.debounce.300ms="search" class="field-input pl-10" placeholder="Código ou nome da peça">
    </div>

    @if ($parts->isEmpty())
        <section class="card flex flex-col items-center px-6 py-14 text-center">
            @if ($belowMinimum && $search === '')
                <h2 class="text-lg font-semibold text-ink-900">Nada abaixo do mínimo</h2>
                <p class="mt-2 max-w-sm text-sm text-ink-500">Todas as peças ativas estão com saldo igual ou acima do estoque mínimo.</p>
            @elseif ($search !== '')
                <h2 class="text-lg font-semibold text-ink-900">Nenhuma peça encontrada</h2>
                <p class="mt-2 max-w-sm text-sm text-ink-500">Nada com "{{ $search }}" no código ou no nome.</p>
            @else
                <h2 class="text-lg font-semibold text-ink-900">Nenhuma peça ativa</h2>
                <p class="mt-2 max-w-sm text-sm text-ink-500">Cadastre as peças no catálogo para controlar o estoque delas aqui.</p>
                <x-button :href="route('catalog.parts')" class="mt-6">Ir para o catálogo de peças</x-button>
            @endif
        </section>
    @else
        {{-- One card per part until the content area fits the whole table (56rem, measured on the container, not the
             viewport, since the sidebar takes 16rem from 1024px up): phones, tablets and narrow laptop windows never
             scroll sideways to reach the movements. --}}
        <div class="@container">
            <ul class="card divide-y divide-ink-200/70 overflow-hidden @4xl:hidden" role="list" aria-label="Saldos das peças">
                @foreach ($parts as $part)
                    @php($level = $part->stockLevel())
                    @php($below = $part->isBelowMinimum($level))
                    <li wire:key="stock-card-{{ $part->id }}" class="px-5 py-4" data-stock-card="{{ $part->sku }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <span class="rounded-lg border border-ink-300 bg-white inline-block max-w-full px-2 py-0.5 font-mono text-xs font-semibold tracking-wider break-all text-ink-800">{{ $part->sku }}</span>
                                <p class="mt-1 font-semibold break-words text-ink-900">{{ $part->name }}</p>
                            </div>
                            <div class="shrink-0 text-right">
                                <p class="font-semibold whitespace-nowrap text-ink-900 tabular-nums" data-stock-balance><span class="sr-only">Saldo </span>{{ $level->balance->format() }} {{ $part->unit->abbreviation() }}</p>
                                @include('livewire.stock.partials.stock-badge', ['part' => $part, 'level' => $level, 'below' => $below])
                            </div>
                        </div>
                        <dl class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-500">
                            <div class="flex gap-1"><dt>Mínimo</dt><dd class="font-medium text-ink-700 tabular-nums">{{ $part->formattedMinimumStock() }}</dd></div>
                            @if ($canManage)
                                <div class="flex gap-1"><dt>Custo médio</dt><dd class="font-medium text-ink-700 tabular-nums">{{ $level->averageCost->format() }}</dd></div>
                            @endif
                        </dl>
                        @if ($canManage)
                            <div class="-mx-3 mt-2 grid grid-cols-2 gap-1">
                                @include('livewire.stock.partials.stock-actions', ['part' => $part, 'size' => 'py-2.5'])
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>

            <div class="card hidden overflow-x-auto @4xl:block" data-stock-table>
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-ink-200/70 bg-ink-50 text-xs font-semibold tracking-wide text-ink-500 uppercase">
                        <tr>
                            <th scope="col" class="px-5 py-3">Peça</th>
                            <th scope="col" class="px-5 py-3 text-right">Saldo</th>
                            <th scope="col" class="px-5 py-3 text-right">Mínimo</th>
                            @if ($canManage)
                                <th scope="col" class="px-5 py-3 text-right">Custo médio</th>
                                <th scope="col" class="px-5 py-3"><span class="sr-only">Ações</span></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-200/70">
                        @foreach ($parts as $part)
                            @php($level = $part->stockLevel())
                            @php($below = $part->isBelowMinimum($level))
                            <tr wire:key="stock-{{ $part->id }}">
                                <td class="px-5 py-3.5">
                                    <span class="rounded-lg border border-ink-300 bg-white inline-block max-w-full px-2 py-0.5 font-mono text-xs font-semibold tracking-wider break-all text-ink-800">{{ $part->sku }}</span>
                                    <p class="mt-1 font-semibold wrap-anywhere text-ink-900">{{ $part->name }}</p>
                                </td>
                                <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                    <span class="font-semibold text-ink-900 tabular-nums">{{ $level->balance->format() }} {{ $part->unit->abbreviation() }}</span>
                                    @include('livewire.stock.partials.stock-badge', ['part' => $part, 'level' => $level, 'below' => $below])
                                </td>
                                <td class="px-5 py-3.5 text-right text-ink-600 tabular-nums">{{ $part->formattedMinimumStock() }}</td>
                                @if ($canManage)
                                    <td class="px-5 py-3.5 text-right text-ink-600 tabular-nums">{{ $level->averageCost->format() }}</td>
                                    <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                        @include('livewire.stock.partials.stock-actions', ['part' => $part, 'size' => 'py-1.5'])
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mt-6">{{ $parts->links('pagination.torque') }}</div>
    @endif

    @if ($modal && $current)
        @php($level = $current->stockLevel())
        @php($titles = ['entry' => 'Entrada de', 'exit' => 'Saída de', 'adjust' => 'Ajustar', 'history' => 'Histórico de'])
        <x-modal :title="$titles[$modal].' '.$current->sku">
            <p class="-mt-2 mb-5 text-sm text-ink-500">
                {{ $current->name }} · saldo atual <span class="font-semibold text-ink-800 tabular-nums">{{ $level->balance->format() }} {{ $current->unit->abbreviation() }}</span>
                · custo médio <span class="tabular-nums">{{ $level->averageCost->format() }}</span>
            </p>

            @if ($modal === 'history')
                @if ($history->isEmpty())
                    <p class="rounded-xl bg-ink-50 px-4 py-6 text-center text-sm text-ink-500">Nenhuma movimentação ainda.</p>
                @else
                    <ol class="max-h-96 divide-y divide-ink-200/70 overflow-y-auto">
                        @foreach ($history as $movement)
                            <li class="flex items-start justify-between gap-4 py-3 text-sm">
                                <div class="min-w-0">
                                    <p class="font-semibold text-ink-900">{{ $movement->type->label() }}</p>
                                    <p class="truncate text-ink-500">
                                        {{ $movement->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}
                                        @if ($movement->user) · {{ $movement->user->name }} @endif
                                        @if ($movement->reason) · {{ $movement->reason }} @endif
                                    </p>
                                </div>
                                <div class="shrink-0 text-right">
                                    <p @class([
                                        'font-semibold tabular-nums',
                                        'text-success-700' => ! $movement->quantity->isNegative(),
                                        'text-danger-700' => $movement->quantity->isNegative(),
                                    ])>{{ $movement->quantity->isNegative() ? '' : '+' }}{{ $movement->quantity->format() }} {{ $current->unit->abbreviation() }}</p>
                                    <p class="text-xs text-ink-500 tabular-nums">{{ $movement->unit_cost->format() }}/{{ $current->unit->abbreviation() }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
                <div class="flex justify-end pt-4">
                    <x-button variant="secondary" wire:click="closeModal">Fechar</x-button>
                </div>
            @else
                <form wire:submit="save" class="space-y-5" novalidate>
                    <div @class(['grid gap-5', 'sm:grid-cols-2' => $modal === 'entry'])>
                        <div>
                            <label for="stock-quantity" class="field-label">{{ $modal === 'adjust' ? 'Quantidade contada' : 'Quantidade' }} ({{ $current->unit->abbreviation() }})</label>
                            <input id="stock-quantity" type="text" inputmode="decimal" wire:model="quantity" class="field-input tabular-nums" placeholder="{{ $current->unit->allowsFractions() ? '2,5' : '4' }}" autofocus @error('quantity') aria-invalid="true" aria-describedby="@errorId('quantity')" @enderror>
                            @error('quantity') <p id="@errorId('quantity')" class="field-error">{{ $message }}</p> @enderror
                        </div>
                        @if ($modal === 'entry')
                            <div>
                                <label for="stock-unit-cost" class="field-label">Custo unitário</label>
                                <div class="relative">
                                    <span class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-sm text-ink-500">R$</span>
                                    <input id="stock-unit-cost" type="text" inputmode="decimal" wire:model="unitCost" class="field-input pl-10 tabular-nums" @error('unitCost') aria-invalid="true" aria-describedby="@errorId('unitCost')" @enderror>
                                </div>
                                @error('unitCost') <p id="@errorId('unitCost')" class="field-error">{{ $message }}</p> @enderror
                            </div>
                        @endif
                    </div>

                    <div>
                        <label for="stock-reason" class="field-label">
                            {{ match ($modal) { 'entry' => 'Nota fiscal ou fornecedor', 'exit' => 'Destino', default => 'Motivo' } }}
                            @if ($modal === 'entry') <span class="font-normal text-ink-500">(opcional)</span> @endif
                        </label>
                        <input id="stock-reason" type="text" wire:model="reason" class="field-input" maxlength="200"
                               placeholder="{{ match ($modal) { 'entry' => 'NF 12345 · Distribuidora Centro', 'exit' => 'Venda no balcão, avaria…', default => 'Inventário mensal' } }}" @error('reason') aria-invalid="true" aria-describedby="@errorId('reason')" @enderror>
                        @error('reason') <p id="@errorId('reason')" class="field-error">{{ $message }}</p> @enderror
                    </div>

                    @if ($modal === 'entry')
                        <p class="rounded-xl bg-brand-50 px-4 py-2.5 text-sm text-brand-800">O custo médio é recalculado e o custo do catálogo passa a ser o desta compra.</p>
                    @endif

                    <div class="flex justify-end gap-2 pt-2">
                        <x-button variant="secondary" wire:click="closeModal">Cancelar</x-button>
                        <x-button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $modal === 'adjust' ? 'Ajustar' : 'Registrar' }}</x-button>
                    </div>
                </form>
            @endif
        </x-modal>
    @endif
</div>
