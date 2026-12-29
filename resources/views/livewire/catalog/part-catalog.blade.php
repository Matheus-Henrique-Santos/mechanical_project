<div>
    <x-page-header title="Peças" description="Código, custo, preço de venda e estoque mínimo de cada peça.">
        @if ($canManage)
            <x-slot:actions>
                <x-button wire:click="create">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                    Nova peça
                </x-button>
            </x-slot:actions>
        @endif
    </x-page-header>

    <x-flash :status="$notice" :error="$problem" :turn="$feedbackTurn" />

    <div class="mb-6 flex flex-wrap items-center gap-4">
        <div class="relative w-full max-w-md">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-ink-400" aria-hidden="true"><path stroke-linecap="round" d="M21 21l-4.3-4.3M11 18a7 7 0 100-14 7 7 0 000 14z" /></svg>
            <label for="part-search" class="sr-only">Buscar peça</label>
            <input id="part-search" type="search" wire:model.live.debounce.300ms="search" class="field-input pl-10" placeholder="Código ou nome da peça">
        </div>
        <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-ink-600">
            <input type="checkbox" wire:model.live="showInactive" class="size-4 rounded border-ink-300 text-brand-600 focus:ring-brand-200">
            Mostrar desativadas
        </label>
    </div>

    @if ($parts->isEmpty())
        <section class="card flex flex-col items-center px-6 py-14 text-center">
            @if ($search !== '')
                <h2 class="text-lg font-semibold text-ink-900">Nenhuma peça encontrada</h2>
                <p class="mt-2 max-w-sm text-sm text-ink-500">Nada com "{{ $search }}" no código ou no nome.</p>
            @else
                <h2 class="text-lg font-semibold text-ink-900">Nenhuma peça no catálogo</h2>
                <p class="mt-2 max-w-sm text-sm text-ink-500">Cadastre filtros, pastilhas, óleo… com custo e preço para os orçamentos calcularem sozinhos.</p>
                @if ($canManage)
                    <x-button wire:click="create" class="mt-6">Cadastrar a primeira peça</x-button>
                @endif
            @endif
        </section>
    @else
        {{-- Phones get one card per part, desktops the table: no sideways scrolling to reach the actions. --}}
        <ul class="card divide-y divide-ink-200/70 overflow-hidden sm:hidden" role="list" aria-label="Peças">
            @foreach ($parts as $part)
                @php($percent = $part->marginPercent())
                <li wire:key="part-card-{{ $part->id }}" @class(['px-5 py-4', 'bg-ink-50/60 text-ink-500' => ! $part->active]) data-catalog-card>
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <span class="rounded-lg border border-ink-300 bg-white inline-block max-w-full px-2 py-0.5 font-mono text-xs font-semibold tracking-wider break-all text-ink-800">{{ $part->sku }}</span>
                            <p @class(['mt-1 font-semibold break-words', 'text-ink-900' => $part->active])>{{ $part->name }}</p>
                        </div>
                        <p @class(['shrink-0 text-right font-semibold tabular-nums', 'text-ink-900' => $part->active])>
                            <span class="sr-only">Preço </span>{{ $part->price->format() }}<span class="font-normal text-ink-500">/{{ $part->unit->abbreviation() }}</span>
                        </p>
                    </div>
                    <dl class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-500">
                        <div class="flex gap-1"><dt>Mínimo</dt><dd class="font-medium text-ink-700 tabular-nums">{{ $part->formattedMinimumStock() }}</dd></div>
                        @if ($showCosts)
                            <div class="flex gap-1"><dt>Custo</dt><dd class="font-medium text-ink-700 tabular-nums">{{ $part->cost->format() }}</dd></div>
                            <div class="flex items-center gap-1">
                                <dt>Margem</dt>
                                <dd @class([
                                    'rounded-full px-2 py-0.5 font-semibold tabular-nums',
                                    'bg-danger-50 text-danger-700' => $part->margin()->isNegative(),
                                    'bg-accent-50 text-accent-700' => ! $part->margin()->isNegative() && ($percent ?? 0) < 20,
                                    'bg-success-50 text-success-700' => ($percent ?? 0) >= 20,
                                ])>{{ $percent === null ? '—' : number_format($percent, 1, ',', '.').'%' }}</dd>
                            </div>
                        @endif
                    </dl>
                    @unless ($part->active)
                        <span class="mt-2 inline-block rounded-full bg-ink-200 px-2 py-0.5 text-xs font-medium text-ink-600">Desativada</span>
                    @endunless
                    @if ($canManage)
                        <div class="-mx-3 mt-2 flex flex-wrap gap-2">
                            @include('livewire.catalog.partials.item-actions', ['item' => $part, 'label' => $part->sku.' '.$part->name, 'size' => 'py-2.5'])
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>

        <div class="card hidden overflow-x-auto sm:block">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-ink-200/70 bg-ink-50 text-xs font-semibold tracking-wide text-ink-500 uppercase">
                    <tr>
                        <th scope="col" class="px-5 py-3">Peça</th>
                        <th scope="col" class="hidden px-5 py-3 md:table-cell">Mínimo</th>
                        @if ($showCosts)
                            <th scope="col" class="hidden px-5 py-3 text-right md:table-cell">Custo</th>
                        @endif
                        <th scope="col" class="px-5 py-3 text-right">Preço</th>
                        @if ($showCosts)
                            <th scope="col" class="px-5 py-3 text-right">Margem</th>
                        @endif
                        @if ($canManage)
                            <th scope="col" class="px-5 py-3"><span class="sr-only">Ações</span></th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-200/70">
                    @foreach ($parts as $part)
                        @php($percent = $part->marginPercent())
                        <tr wire:key="part-{{ $part->id }}" @class(['bg-ink-50/60 text-ink-500' => ! $part->active])>
                            <td class="px-5 py-3.5">
                                <span class="rounded-lg border border-ink-300 bg-white inline-block max-w-full px-2 py-0.5 font-mono text-xs font-semibold tracking-wider break-all text-ink-800">{{ $part->sku }}</span>
                                <p @class(['mt-1 font-semibold wrap-anywhere', 'text-ink-900' => $part->active])>{{ $part->name }}</p>
                                @unless ($part->active)
                                    <span class="mt-1 inline-block rounded-full bg-ink-200 px-2 py-0.5 text-xs font-medium text-ink-600">Desativada</span>
                                @endunless
                            </td>
                            <td class="hidden px-5 py-3.5 text-ink-600 tabular-nums md:table-cell">{{ $part->formattedMinimumStock() }}</td>
                            @if ($showCosts)
                                <td class="hidden px-5 py-3.5 text-right whitespace-nowrap text-ink-600 tabular-nums md:table-cell">{{ $part->cost->format() }}</td>
                            @endif
                            <td @class(['px-5 py-3.5 text-right font-semibold whitespace-nowrap tabular-nums', 'text-ink-900' => $part->active])>
                                {{ $part->price->format() }}<span class="font-normal text-ink-500">/{{ $part->unit->abbreviation() }}</span>
                            </td>
                            @if ($showCosts)
                                <td class="px-5 py-3.5 text-right">
                                    <span @class([
                                        'inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold tabular-nums',
                                        'bg-danger-50 text-danger-700' => $part->margin()->isNegative(),
                                        'bg-accent-50 text-accent-700' => ! $part->margin()->isNegative() && ($percent ?? 0) < 20,
                                        'bg-success-50 text-success-700' => ($percent ?? 0) >= 20,
                                    ])>{{ $percent === null ? '—' : number_format($percent, 1, ',', '.').'%' }}</span>
                                </td>
                            @endif
                            @if ($canManage)
                                <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                    @include('livewire.catalog.partials.item-actions', ['item' => $part, 'label' => $part->sku.' '.$part->name, 'size' => 'py-1.5'])
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-6">{{ $parts->links('pagination.torque') }}</div>
    @endif

    @if ($showModal)
        <x-modal :title="$form->part ? 'Editar peça' : 'Nova peça'">
            <form wire:submit="save" class="space-y-5" novalidate>
                <div class="grid gap-5 sm:grid-cols-[10rem_1fr]">
                    <div>
                        <label for="part-sku" class="field-label">Código (SKU)</label>
                        <input id="part-sku" type="text" wire:model="form.sku" class="field-input font-mono uppercase" maxlength="40" placeholder="OC-1234" autofocus @error('form.sku') aria-invalid="true" aria-describedby="@errorId('form.sku')" @enderror>
                        @error('form.sku') <p id="@errorId('form.sku')" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="part-name" class="field-label">Nome</label>
                        <input id="part-name" type="text" wire:model="form.name" class="field-input" maxlength="120" placeholder="Filtro de óleo" @error('form.name') aria-invalid="true" aria-describedby="@errorId('form.name')" @enderror>
                        @error('form.name') <p id="@errorId('form.name')" class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="part-cost" class="field-label">Custo</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-sm text-ink-500">R$</span>
                            <input id="part-cost" type="text" inputmode="decimal" wire:model.live.debounce.400ms="form.cost" class="field-input pl-10 tabular-nums" placeholder="0,00" @error('form.cost') aria-invalid="true" aria-describedby="@errorId('form.cost')" @enderror>
                        </div>
                        @error('form.cost') <p id="@errorId('form.cost')" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="part-price" class="field-label">Preço de venda</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-sm text-ink-500">R$</span>
                            <input id="part-price" type="text" inputmode="decimal" wire:model.live.debounce.400ms="form.price" class="field-input pl-10 tabular-nums" placeholder="0,00" @error('form.price') aria-invalid="true" aria-describedby="@errorId('form.price')" @enderror>
                        </div>
                        @error('form.price') <p id="@errorId('form.price')" class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                @if ($margin)
                    <p @class([
                        'rounded-xl px-4 py-2.5 text-sm font-medium',
                        'bg-danger-50 text-danger-700' => $margin->isNegative(),
                        'bg-success-50 text-success-700' => ! $margin->isNegative(),
                    ]) role="status">
                        {{ $margin->isNegative() ? 'Vendida abaixo do custo:' : 'Margem por unidade:' }} {{ $margin->format() }}
                    </p>
                @endif

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="part-unit" class="field-label">Unidade</label>
                        <select id="part-unit" wire:model.live="form.unit" class="field-input" @error('form.unit') aria-invalid="true" aria-describedby="@errorId('form.unit')" @enderror>
                            @foreach ($units as $value => $label)
                                <option value="{{ $value }}">{{ $label }} ({{ $value }})</option>
                            @endforeach
                        </select>
                        @error('form.unit') <p id="@errorId('form.unit')" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="part-minimum" class="field-label">Estoque mínimo</label>
                        <input id="part-minimum" type="text" inputmode="decimal" wire:model="form.minimumStock" class="field-input tabular-nums" placeholder="0" @error('form.minimumStock') aria-invalid="true" aria-describedby="@errorId('form.minimumStock')" @enderror>
                        @error('form.minimumStock') <p id="@errorId('form.minimumStock')" class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <x-button variant="secondary" wire:click="closeModal">Cancelar</x-button>
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="save">Salvar</x-button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
