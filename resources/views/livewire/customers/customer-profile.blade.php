<div>
    <a href="{{ route('customers.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-500 hover:text-ink-800">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 18l-6-6 6-6" /></svg>
        Clientes
    </a>

    <x-page-header :title="$customer->name" :description="$customer->type->label()">
        @if ($canManage)
            <x-slot:actions>
                <x-button variant="secondary" wire:click="editCustomer">Editar cliente</x-button>
                <x-button wire:click="addVehicle">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                    Novo veículo
                </x-button>
            </x-slot:actions>
        @endif
    </x-page-header>

    <x-flash :status="$notice" :error="$problem" :turn="$feedbackTurn" />

    <div class="grid gap-6 lg:grid-cols-[18rem_1fr]">
        <section class="card h-fit p-5" aria-labelledby="contact-title">
            <h2 id="contact-title" class="text-sm font-semibold text-ink-900">Contato</h2>
            <dl class="mt-4 space-y-3 text-sm">
                <div>
                    <dt class="text-xs font-medium tracking-wide text-ink-500 uppercase">{{ $customer->type->documentLabel() }}</dt>
                    <dd class="mt-0.5 text-ink-800 tabular-nums">{{ $customer->formattedDocument() ?? 'Não informado' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium tracking-wide text-ink-500 uppercase">Telefone</dt>
                    <dd class="mt-0.5 text-ink-800 tabular-nums">{{ $customer->formattedPhone() ?? 'Não informado' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium tracking-wide text-ink-500 uppercase">E-mail</dt>
                    <dd class="mt-0.5 break-all text-ink-800">{{ $customer->email ?? 'Não informado' }}</dd>
                </div>
                @if ($customer->notes)
                    <div>
                        <dt class="text-xs font-medium tracking-wide text-ink-500 uppercase">Observações</dt>
                        <dd class="mt-0.5 whitespace-pre-line text-ink-800">{{ $customer->notes }}</dd>
                    </div>
                @endif
            </dl>
        </section>

        <section aria-labelledby="vehicles-title">
            <h2 id="vehicles-title" class="sr-only">Veículos</h2>

            @if ($vehicles->isEmpty())
                <div class="card flex flex-col items-center px-6 py-12 text-center">
                    <p class="font-semibold text-ink-900">Nenhum veículo cadastrado</p>
                    <p class="mt-1 text-sm text-ink-500">Cadastre o carro do cliente para abrir orçamentos e ordens de serviço.</p>
                </div>
            @else
                <ul class="grid gap-4 sm:grid-cols-2">
                    @foreach ($vehicles as $vehicle)
                        <li wire:key="vehicle-{{ $vehicle->id }}" class="card flex flex-col p-5">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="truncate font-semibold text-ink-900">{{ $vehicle->brand }} {{ $vehicle->model }}</p>
                                    <p class="text-sm text-ink-500">{{ collect([$vehicle->model_year, $vehicle->color])->filter()->implode(' · ') ?: 'Ano e cor não informados' }}</p>
                                </div>
                                {{-- Plate drawn like the real one: white with a blue top band for Mercosul. --}}
                                <span @class([
                                    'shrink-0 overflow-hidden rounded-lg border-2 border-ink-800 bg-white text-center font-mono text-sm font-bold tracking-widest text-ink-900',
                                ]) data-plate="{{ $vehicle->plate }}">
                                    @if ($vehicle->licensePlate()->isMercosul())
                                        <span class="block bg-brand-700 px-2 text-[0.55rem] leading-3 font-semibold tracking-[0.2em] text-white">BRASIL</span>
                                    @endif
                                    <span class="block px-2 py-0.5">{{ $vehicle->licensePlate()->formatted() }}</span>
                                </span>
                            </div>

                            <div class="mt-5">
                                <p class="text-xs font-medium tracking-wide text-ink-500 uppercase">Quilometragem</p>
                                <p class="mt-0.5 text-xl font-semibold text-ink-900 tabular-nums">
                                    {{ $vehicle->mileage !== null ? number_format($vehicle->mileage, 0, ',', '.').' km' : '—' }}
                                </p>
                                @if ($vehicle->mileage_recorded_at)
                                    <p class="mt-1 text-xs text-ink-500">Registrada em {{ $vehicle->mileage_recorded_at->timezone(config('app.timezone'))->format('d/m/Y') }}</p>
                                @endif
                            </div>

                            @if (isset($warranties[$vehicle->id]))
                                <div class="mt-5">
                                    <p class="text-xs font-medium tracking-wide text-ink-500 uppercase">Garantias vigentes</p>
                                    <ul class="mt-2 space-y-1.5">
                                        @foreach ($warranties[$vehicle->id] as $warranty)
                                            <li class="flex items-start justify-between gap-3 rounded-xl bg-success-50 px-3 py-2 text-sm">
                                                <span class="min-w-0 font-medium text-success-700">{{ $warranty->description }}</span>
                                                <span class="shrink-0 text-right text-xs text-success-700">{{ $warranty->warrantyLimit() }}<br><span class="text-ink-500">OS {{ str_pad((string) $warranty->getAttribute('order_number'), 6, '0', STR_PAD_LEFT) }}</span></span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            @if ($canManage)
                                <div class="mt-5 flex flex-wrap gap-1 border-t border-ink-100 pt-4">
                                    <x-button variant="ghost" wire:click="openMileage({{ $vehicle->id }})">Atualizar km</x-button>
                                    <x-button variant="ghost" wire:click="editVehicle({{ $vehicle->id }})">Editar</x-button>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($orders->isNotEmpty())
                <section class="card mt-6" aria-labelledby="orders-title">
                    <div class="border-b border-ink-200/70 px-5 py-3.5">
                        <h2 id="orders-title" class="text-sm font-semibold text-ink-900">Ordens de serviço</h2>
                        @if ($moreOrders)
                            <p class="mt-0.5 text-xs text-ink-500">As {{ \App\Livewire\Customers\CustomerProfile::ORDER_HISTORY }} mais recentes. <a href="{{ route('service-orders.index', ['busca' => $customer->document ?? $customer->name]) }}" class="font-medium text-brand-700 hover:underline">Buscar outras</a></p>
                        @endif
                    </div>
                    <ul class="divide-y divide-ink-200/70">
                        @foreach ($orders as $order)
                            <li wire:key="order-{{ $order->id }}">
                                <a href="{{ route('service-orders.show', $order) }}" class="flex flex-wrap items-center gap-3 px-5 py-3 text-sm transition hover:bg-ink-50">
                                    <span class="font-mono text-xs font-semibold text-ink-500">OS {{ $order->formattedNumber() }}</span>
                                    <span class="min-w-48 flex-1 truncate text-ink-800" data-order-vehicle>{{ $order->vehicle->brand }} {{ $order->vehicle->model }} · {{ $order->vehicle->licensePlate()->formatted() }}</span>
                                    <span class="text-ink-500 tabular-nums">{{ $order->created_at->format('d/m/Y') }}</span>
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $order->status->badgeClasses() }}">{{ $order->status->label() }}</span>
                                    @if ($showTotals)
                                        <span class="font-medium text-ink-900 tabular-nums">{{ $order->totals()->total()->format() }}</span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </section>
    </div>

    @if ($modal === 'customer')
        <x-modal title="Editar cliente">
            @include('livewire.customers.partials.customer-fields', ['form' => 'customerForm', 'submit' => 'saveCustomer'])
        </x-modal>
    @elseif ($modal === 'vehicle')
        <x-modal :title="$vehicleForm->vehicle ? 'Editar veículo' : 'Novo veículo'">
            <form wire:submit="saveVehicle" class="space-y-5" novalidate>
                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="vehicle-plate" class="field-label">Placa</label>
                        <input id="vehicle-plate" type="text" wire:model="vehicleForm.plate" class="field-input font-mono uppercase tracking-wider" placeholder="ABC1D23" maxlength="8" autofocus @error('vehicleForm.plate') aria-invalid="true" aria-describedby="@errorId('vehicleForm.plate')" @enderror>
                        @error('vehicleForm.plate') <p id="@errorId('vehicleForm.plate')" class="field-error">{{ $message }}{{ $transferable ? ' Se o carro mudou de dono, transfira abaixo.' : '' }}</p> @enderror
                    </div>
                    <div>
                        <label for="vehicle-year" class="field-label">Ano do modelo</label>
                        <input id="vehicle-year" type="number" wire:model="vehicleForm.modelYear" class="field-input tabular-nums" placeholder="2020" @error('vehicleForm.modelYear') aria-invalid="true" aria-describedby="@errorId('vehicleForm.modelYear')" @enderror>
                        @error('vehicleForm.modelYear') <p id="@errorId('vehicleForm.modelYear')" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="vehicle-brand" class="field-label">Marca</label>
                        <input id="vehicle-brand" type="text" wire:model="vehicleForm.brand" class="field-input" placeholder="Volkswagen" @error('vehicleForm.brand') aria-invalid="true" aria-describedby="@errorId('vehicleForm.brand')" @enderror>
                        @error('vehicleForm.brand') <p id="@errorId('vehicleForm.brand')" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="vehicle-model" class="field-label">Modelo</label>
                        <input id="vehicle-model" type="text" wire:model="vehicleForm.model" class="field-input" placeholder="Gol 1.6" @error('vehicleForm.model') aria-invalid="true" aria-describedby="@errorId('vehicleForm.model')" @enderror>
                        @error('vehicleForm.model') <p id="@errorId('vehicleForm.model')" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="vehicle-color" class="field-label">Cor <span class="font-normal text-ink-500">(opcional)</span></label>
                        <input id="vehicle-color" type="text" wire:model="vehicleForm.color" class="field-input" @error('vehicleForm.color') aria-invalid="true" aria-describedby="@errorId('vehicleForm.color')" @enderror>
                        @error('vehicleForm.color') <p id="@errorId('vehicleForm.color')" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    @if (! $vehicleForm->vehicle)
                        <div>
                            <label for="vehicle-mileage" class="field-label">Quilometragem atual</label>
                            <input id="vehicle-mileage" type="number" min="0" wire:model="vehicleForm.mileage" class="field-input tabular-nums" @error('vehicleForm.mileage') aria-invalid="true" aria-describedby="@errorId('vehicleForm.mileage')" @enderror>
                            @error('vehicleForm.mileage') <p id="@errorId('vehicleForm.mileage')" class="field-error">{{ $message }}</p> @enderror
                        </div>
                    @endif
                </div>

                @if ($transferable)
                    <section class="rounded-2xl border border-ink-200 bg-ink-50 p-4 text-sm" aria-labelledby="transfer-title">
                        <h3 id="transfer-title" class="font-semibold text-ink-900">O carro mudou de dono?</h3>
                        <p class="mt-1 text-ink-600">{{ $transferable->brand }} {{ $transferable->model }}, placa {{ $transferable->licensePlate()->formatted() }}, está com <a href="{{ route('customers.show', $transferable->customer) }}" class="font-medium text-brand-700 hover:underline">{{ $transferable->customer->name }}</a>. Ao transferir, a quilometragem, as garantias e os próximos lembretes vêm junto; os orçamentos e as ordens antigas continuam com quem pediu.</p>
                        @if ($transferProblem)
                            <p role="alert" class="mt-3 font-medium text-danger-700">{{ $transferProblem }}@if ($transferProblemLink) <a href="{{ $transferProblemLink[0] }}" class="whitespace-nowrap underline hover:text-danger-800">{{ $transferProblemLink[1] }}</a>@endif</p>
                        @endif
                        <x-button variant="secondary" class="mt-3 max-w-full" wire:click="transferVehicle" wire:loading.attr="disabled" wire:target="transferVehicle">
                            <span class="truncate">Transferir para {{ $customer->name }}</span>
                        </x-button>
                    </section>
                @endif

                <div class="flex justify-end gap-2 pt-2">
                    <x-button variant="secondary" wire:click="closeModal">Cancelar</x-button>
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="saveVehicle">Salvar</x-button>
                </div>
            </form>
        </x-modal>
    @elseif ($modal === 'mileage')
        <x-modal title="Atualizar quilometragem">
            <form wire:submit="saveMileage" class="space-y-5" novalidate>
                <div>
                    <label for="mileage" class="field-label">Quilometragem no hodômetro</label>
                    <div class="relative">
                        <input id="mileage" type="number" min="0" wire:model="mileage" class="field-input pr-12 tabular-nums" autofocus @error('mileage') aria-invalid="true" aria-describedby="@errorId('mileage')" @enderror>
                        <span class="pointer-events-none absolute inset-y-0 right-3.5 flex items-center text-sm text-ink-500">km</span>
                    </div>
                    @error('mileage') <p id="@errorId('mileage')" class="field-error">{{ $message }}</p> @enderror
                </div>

                @include('livewire.partials.mileage-warning')

                <div class="flex justify-end gap-2 pt-2">
                    <x-button variant="secondary" wire:click="closeModal">Cancelar</x-button>
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="saveMileage">Salvar</x-button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
