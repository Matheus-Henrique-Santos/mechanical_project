<div>
    <x-page-header title="Ordens de serviço" description="O pátio da oficina: cada carro na etapa em que está, do check-in à entrega.">
        <x-slot:actions>
            @can('manage-service-orders')
                <x-button wire:click="create">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                    Nova OS avulsa
                </x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <x-flash :status="$notice" :error="$problem" :turn="$feedbackTurn" />

    <div class="relative mb-6 max-w-md">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-ink-400" aria-hidden="true"><path stroke-linecap="round" d="M21 21l-4.3-4.3M11 18a7 7 0 100-14 7 7 0 000 14z" /></svg>
        <label for="order-search" class="sr-only">Buscar ordem de serviço</label>
        <input id="order-search" type="search" wire:model.live.debounce.300ms="search" class="field-input pl-10" placeholder="Número, cliente, telefone ou placa">
    </div>

    @if ($searching && $columns->isEmpty() && $owing->isEmpty() && $closed->isEmpty())
        <section class="card flex flex-col items-center px-6 py-14 text-center">
            <h2 class="text-lg font-semibold text-ink-900">Nenhuma OS encontrada</h2>
            <p class="mt-2 max-w-sm text-sm text-ink-500">Busque pelo número da OS, pelo nome, telefone ou CPF/CNPJ do cliente, ou pela placa.</p>
        </section>
    @endif

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        @foreach ($columns as $column)
            @php($status = $column['status'])
            <section class="flex min-h-48 flex-col rounded-(--radius-card) bg-ink-100/60 p-3" aria-labelledby="column-{{ $status->value }}">
                <header class="mb-3 flex items-center justify-between px-1">
                    <h2 id="column-{{ $status->value }}" class="flex items-center gap-2 text-sm font-semibold text-ink-800">
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $status->badgeClasses() }}">{{ $status->label() }}</span>
                    </h2>
                    <span class="text-xs font-semibold text-ink-500 tabular-nums" aria-label="{{ $column['orders']->count() }} ordens">{{ $column['orders']->count() }}</span>
                </header>

                <ul class="flex flex-1 flex-col gap-3">
                    @forelse ($column['orders'] as $order)
                        <li wire:key="order-{{ $order->id }}" class="card p-4">
                            <a href="{{ route('service-orders.show', $order) }}" class="group block">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="rounded-lg bg-brand-50 px-2 py-0.5 font-mono text-xs font-semibold text-brand-700">OS {{ $order->formattedNumber() }}</span>
                                    <span class="font-mono text-xs font-semibold text-ink-700">{{ $order->vehicle->licensePlate()->formatted() }}</span>
                                </div>
                                <p class="mt-2 truncate font-semibold text-ink-900 group-hover:text-brand-700">{{ $order->vehicle->brand }} {{ $order->vehicle->model }}</p>
                                <p class="truncate text-sm text-ink-500">{{ $order->customer->name }}</p>
                            </a>

                            <div class="mt-3 flex items-center justify-between gap-2 text-xs">
                                @if ($order->mechanic)
                                    <span class="inline-flex min-w-0 items-center gap-1.5 text-ink-600">
                                        <span class="grid size-6 shrink-0 place-items-center rounded-full bg-ink-800 text-[0.65rem] font-semibold text-white" aria-hidden="true">{{ mb_strtoupper(mb_substr($order->mechanic->name, 0, 1)) }}</span>
                                        <span class="truncate">{{ $order->mechanic->name }}</span>
                                    </span>
                                @else
                                    <span class="text-accent-700">Sem mecânico</span>
                                @endif
                                @if ($order->pendingParts() > 0)
                                    <span class="shrink-0 rounded-full bg-accent-50 px-2 py-0.5 font-semibold text-accent-700">{{ $order->pendingParts() }} peça(s) pendente(s)</span>
                                @endif
                            </div>

                            @if ($moves[$order->id] !== [])
                                <div class="mt-3 flex flex-wrap gap-2 border-t border-ink-200/70 pt-3">
                                    @foreach ($moves[$order->id] as $target)
                                        <button type="button"
                                                wire:click="move({{ $order->id }}, '{{ $target->value }}')"
                                                wire:loading.attr="disabled"
                                                @if ($target === \App\Enums\ServiceOrderStatus::Delivered) wire:confirm="Entregar o veículo {{ $order->vehicle->licensePlate()->formatted() }} ao cliente?{{ $order->missesOdometerReading() ? ' O hodômetro não foi lido nesta visita: a garantia e o próximo lembrete vão contar da última leitura. Para informar, abra a OS.' : '' }}" @endif
                                                @class([
                                                    'rounded-xl px-3 py-1.5 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-4 disabled:opacity-60',
                                                    'bg-brand-600 text-white hover:bg-brand-700 focus-visible:ring-brand-200' => $loop->first,
                                                    'border border-ink-200 bg-white text-ink-700 hover:bg-ink-50 focus-visible:ring-ink-200' => ! $loop->first,
                                                ])>{{ $target->actionLabel($order->status) }}</button>
                                    @endforeach
                                </div>
                            @endif
                        </li>
                    @empty
                        <li class="grid flex-1 place-items-center rounded-2xl border border-dashed border-ink-300/80 px-4 py-8 text-center text-sm text-ink-500">Nenhum carro aqui</li>
                    @endforelse
                </ul>
            </section>
        @endforeach
    </div>

    @if ($owing->isNotEmpty())
        <section @class(['card', 'mt-8' => $columns->isNotEmpty()]) aria-labelledby="owing-title">
            <div class="border-b border-ink-200/70 px-5 py-3.5">
                <h2 id="owing-title" class="text-sm font-semibold text-ink-900">Entregues com saldo a receber</h2>
                @if ($moreOwing)
                    <p class="mt-0.5 text-xs text-ink-500">Mostrando as {{ \App\Livewire\ServiceOrders\ServiceOrderBoard::OWING_LIMIT }} mais antigas: busque para achar as demais.</p>
                @endif
            </div>
            <ul class="divide-y divide-ink-200/70">
                @foreach ($owing as ['order' => $order, 'balance' => $balance])
                    <li wire:key="owing-{{ $order->id }}">
                        <a href="{{ route('service-orders.show', $order) }}" class="flex flex-wrap items-center gap-3 px-5 py-3 text-sm transition hover:bg-ink-50">
                            <span class="font-mono text-xs font-semibold text-ink-500">OS {{ $order->formattedNumber() }}</span>
                            <span class="font-mono text-xs font-semibold text-ink-700">{{ $order->vehicle->licensePlate()->formatted() }}</span>
                            <span class="min-w-28 flex-1 truncate text-ink-800">{{ $order->customer->name }}</span>
                            <span class="text-ink-500 tabular-nums">Entregue em {{ $order->delivered_at?->format('d/m/Y') }}</span>
                            <span class="rounded-full bg-accent-50 px-2.5 py-0.5 text-xs font-semibold text-accent-700 tabular-nums">A receber {{ $balance->format() }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($closed->isNotEmpty())
        <section @class(['card', 'mt-8' => $columns->isNotEmpty() || $owing->isNotEmpty()]) aria-labelledby="closed-title">
            <div class="border-b border-ink-200/70 px-5 py-3.5">
                <h2 id="closed-title" class="text-sm font-semibold text-ink-900">{{ $searching ? 'Entregues e canceladas' : 'Entregues hoje' }}</h2>
                @if ($moreClosed)
                    <p class="mt-0.5 text-xs text-ink-500">Mostrando as {{ \App\Livewire\ServiceOrders\ServiceOrderBoard::CLOSED_LIMIT }} mais recentes: detalhe a busca para achar as demais.</p>
                @endif
            </div>
            <ul class="divide-y divide-ink-200/70">
                @foreach ($closed as $order)
                    <li wire:key="closed-{{ $order->id }}">
                        <a href="{{ route('service-orders.show', $order) }}" class="flex flex-wrap items-center gap-3 px-5 py-3 text-sm transition hover:bg-ink-50">
                            <span class="font-mono text-xs font-semibold text-ink-500">OS {{ $order->formattedNumber() }}</span>
                            <span class="font-mono text-xs font-semibold text-ink-700">{{ $order->vehicle->licensePlate()->formatted() }}</span>
                            <span class="min-w-28 flex-1 truncate text-ink-800">{{ $order->customer->name }}</span>
                            @if ($searching)
                                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $order->status->badgeClasses() }}">{{ $order->status->label() }}</span>
                                <span class="text-ink-500 tabular-nums">{{ ($order->cancelled_at ?? $order->delivered_at)?->format('d/m/Y') }}</span>
                            @else
                                <span class="text-ink-500 tabular-nums">{{ $order->delivered_at?->format('H:i') }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($showModal)
        <x-modal title="Nova OS avulsa">
            <form wire:submit="save" class="space-y-5" novalidate>
                <p class="text-sm text-ink-500">Para carros que chegaram sem orçamento. Quem já aprovou um orçamento ganha a OS direto dele.</p>

                <div>
                    <label for="order-customer" class="field-label">Cliente</label>
                    @if ($customerId)
                        <div class="flex items-center justify-between gap-3 rounded-xl border border-brand-200 bg-brand-50 px-4 py-2.5 text-sm">
                            <span class="font-semibold text-brand-800">{{ $customerSearch }}</span>
                            <button type="button" wire:click="$set('customerId', null)" class="font-medium text-brand-700 hover:underline">Trocar</button>
                        </div>
                    @else
                        <input id="order-customer" type="search" wire:model.live.debounce.300ms="customerSearch" class="field-input" placeholder="Nome, CPF/CNPJ ou placa" autofocus autocomplete="off" @error('customerId') aria-invalid="true" aria-describedby="@errorId('customerId')" @enderror>
                        @if ($customers->isNotEmpty())
                            <ul class="mt-2 divide-y divide-ink-200/70 overflow-hidden rounded-xl border border-ink-200">
                                @foreach ($customers as $customer)
                                    <li wire:key="pick-{{ $customer->id }}">
                                        <button type="button" wire:click="chooseCustomer({{ $customer->id }})" class="w-full px-4 py-2.5 text-left text-sm transition hover:bg-ink-50">
                                            <span class="font-semibold text-ink-900">{{ $customer->name }}</span>
                                            @if ($customer->formattedDocument()) <span class="text-ink-500">· {{ $customer->formattedDocument() }}</span> @endif
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        @elseif (mb_strlen(trim($customerSearch)) >= 2)
                            <p class="mt-2 text-sm text-ink-500">Nenhum cliente encontrado. <a href="{{ route('customers.index') }}" class="font-medium text-brand-700 hover:underline">Cadastrar cliente</a></p>
                        @endif
                    @endif
                    @error('customerId') <p id="@errorId('customerId')" class="field-error">{{ $message }}</p> @enderror
                </div>

                @if ($customerId)
                    <div>
                        <label for="order-vehicle" class="field-label">Veículo</label>
                        @if ($vehicles->isEmpty())
                            <p class="text-sm text-ink-500">Este cliente ainda não tem veículo. <a href="{{ route('customers.show', $customerId) }}" class="font-medium text-brand-700 hover:underline">Cadastrar veículo</a></p>
                        @else
                            <select id="order-vehicle" wire:model.live="vehicleId" class="field-input" @error('vehicleId') aria-invalid="true" aria-describedby="@errorId('vehicleId')" @enderror>
                                <option value="">Escolha…</option>
                                @foreach ($vehicles as $vehicle)
                                    <option value="{{ $vehicle->id }}">{{ $vehicle->licensePlate()->formatted() }} · {{ $vehicle->brand }} {{ $vehicle->model }}</option>
                                @endforeach
                            </select>
                        @endif
                        @error('vehicleId') <p id="@errorId('vehicleId')" class="field-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="order-mileage" class="field-label">Quilometragem na entrada <span class="font-normal text-ink-500">(opcional)</span></label>
                        <div class="relative">
                            <input id="order-mileage" type="number" min="0" wire:model="mileage" class="field-input pr-12 tabular-nums" @error('mileage') aria-invalid="true" aria-describedby="@errorId('mileage') order-mileage-hint" @else aria-describedby="order-mileage-hint" @enderror>
                            <span class="pointer-events-none absolute inset-y-0 right-3.5 flex items-center text-sm text-ink-500">km</span>
                        </div>
                        @error('mileage') <p id="@errorId('mileage')" class="field-error">{{ $message }}</p> @enderror
                        @php($chosen = $vehicles->firstWhere('id', $vehicleId))
                        <p id="order-mileage-hint" class="mt-1 text-xs text-ink-500">{{ $chosen?->mileage !== null ? 'Última leitura: '.number_format($chosen->mileage, 0, ',', '.').' km. ' : '' }}A garantia e o próximo lembrete de revisão contam daqui.</p>
                    </div>

                    @include('livewire.partials.mileage-warning')
                @endif

                <div>
                    <label for="order-complaint" class="field-label">Relato do cliente <span class="font-normal text-ink-500">(opcional)</span></label>
                    <textarea id="order-complaint" rows="3" wire:model="complaint" class="field-input" placeholder="Ex.: barulho na suspensão ao passar em lombada" @error('complaint') aria-invalid="true" aria-describedby="@errorId('complaint')" @enderror></textarea>
                    @error('complaint') <p id="@errorId('complaint')" class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <x-button variant="secondary" wire:click="closeModal">Cancelar</x-button>
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="save">Abrir OS</x-button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
