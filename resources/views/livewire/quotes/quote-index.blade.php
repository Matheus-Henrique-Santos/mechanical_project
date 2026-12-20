<div>
    <x-page-header title="Orçamentos" description="Do rascunho ao envio: preços do catálogo, descontos e PDF para o cliente.">
        <x-slot:actions>
            <x-button wire:click="create">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                Novo orçamento
            </x-button>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 flex flex-wrap items-center gap-3">
        <div class="relative w-full max-w-md">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-ink-400" aria-hidden="true"><path stroke-linecap="round" d="M21 21l-4.3-4.3M11 18a7 7 0 100-14 7 7 0 000 14z" /></svg>
            <label for="quote-search" class="sr-only">Buscar orçamento</label>
            <input id="quote-search" type="search" wire:model.live.debounce.300ms="search" class="field-input pl-10" placeholder="Número, cliente, telefone ou placa">
        </div>
        <label for="quote-status" class="sr-only">Situação</label>
        <select id="quote-status" wire:model.live="status" class="field-input w-auto">
            <option value="">Todas as situações</option>
            @foreach ($statuses as $option)
                <option value="{{ $option->value }}">{{ $option->label() }}</option>
            @endforeach
        </select>
    </div>

    @if ($quotes->isEmpty())
        <section class="card flex flex-col items-center px-6 py-14 text-center">
            @if ($search !== '' || $status !== '')
                <h2 class="text-lg font-semibold text-ink-900">Nenhum orçamento encontrado</h2>
                <p class="mt-2 max-w-sm text-sm text-ink-500">Tente outro número, cliente, placa ou situação.</p>
            @else
                <h2 class="text-lg font-semibold text-ink-900">Nenhum orçamento ainda</h2>
                <p class="mt-2 max-w-sm text-sm text-ink-500">Escolha o cliente e o veículo, some peças e serviços do catálogo e gere o PDF.</p>
                <x-button wire:click="create" class="mt-6">Criar o primeiro orçamento</x-button>
            @endif
        </section>
    @else
        <ul class="card divide-y divide-ink-200/70 overflow-hidden">
            @foreach ($quotes as $quote)
                @php($state = $quote->effectiveStatus())
                <li wire:key="quote-{{ $quote->id }}">
                    <a href="{{ route('quotes.show', $quote) }}" class="flex flex-wrap items-center gap-4 px-5 py-4 transition hover:bg-ink-50">
                        <span class="grid h-10 min-w-16 shrink-0 place-items-center rounded-2xl bg-brand-50 px-2 font-mono text-xs font-semibold text-brand-700">{{ $quote->formattedNumber() }}</span>
                        <div class="min-w-0 flex-1" data-quote-customer>
                            <p class="truncate font-semibold text-ink-900">{{ $quote->customer->name }}</p>
                            <p class="truncate text-sm text-ink-500">
                                <span class="font-mono">{{ $quote->vehicle->licensePlate()->formatted() }}</span> · {{ $quote->vehicle->brand }} {{ $quote->vehicle->model }}
                                {{-- A line of its own on phones, where it used to be cut. --}}
                                <span class="block truncate sm:inline"><span class="hidden sm:inline">· </span>válido {{ $quote->isDraft() ? 'por' : 'até' }} {{ $quote->validityLabel() }}</span>
                            </p>
                        </div>
                        {{-- On phones status and total get a row of their own, under the customer, so the name is never cut to "A…". --}}
                        <div class="flex w-full items-center justify-between gap-4 pl-20 sm:w-auto sm:justify-end sm:pl-0">
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $state->badgeClasses() }}">{{ $state->label() }}</span>
                            <span class="text-right font-semibold text-ink-900 tabular-nums sm:w-28">{{ $quote->totals()->total()->format() }}</span>
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>

        <div class="mt-6">{{ $quotes->links('pagination.torque') }}</div>
    @endif

    @if ($showModal)
        <x-modal title="Novo orçamento">
            <form wire:submit="save" class="space-y-5" novalidate>
                <div>
                    <label for="quote-customer" class="field-label">Cliente</label>
                    @if ($customerId)
                        <div class="flex items-center justify-between gap-3 rounded-xl border border-brand-200 bg-brand-50 px-4 py-2.5 text-sm">
                            <span class="font-semibold text-brand-800">{{ $customerSearch }}</span>
                            <button type="button" wire:click="$set('customerId', null)" class="font-medium text-brand-700 hover:underline">Trocar</button>
                        </div>
                    @else
                        <input id="quote-customer" type="search" wire:model.live.debounce.300ms="customerSearch" class="field-input" placeholder="Nome, CPF/CNPJ ou placa" autofocus autocomplete="off" @error('customerId') aria-invalid="true" aria-describedby="@errorId('customerId')" @enderror>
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
                        <label for="quote-vehicle" class="field-label">Veículo</label>
                        @if ($vehicles->isEmpty())
                            <p class="text-sm text-ink-500">Este cliente ainda não tem veículo. <a href="{{ route('customers.show', $customerId) }}" class="font-medium text-brand-700 hover:underline">Cadastrar veículo</a></p>
                        @else
                            <select id="quote-vehicle" wire:model="vehicleId" class="field-input" @error('vehicleId') aria-invalid="true" aria-describedby="@errorId('vehicleId')" @enderror>
                                <option value="">Escolha…</option>
                                @foreach ($vehicles as $vehicle)
                                    <option value="{{ $vehicle->id }}">{{ $vehicle->licensePlate()->formatted() }} · {{ $vehicle->brand }} {{ $vehicle->model }}</option>
                                @endforeach
                            </select>
                        @endif
                        @error('vehicleId') <p id="@errorId('vehicleId')" class="field-error">{{ $message }}</p> @enderror
                    </div>
                @endif

                <div>
                    <label for="quote-valid-days" class="field-label">Validade (dias)</label>
                    <input id="quote-valid-days" type="number" min="1" max="90" wire:model="validDays" class="field-input w-32 tabular-nums" @error('validDays') aria-invalid="true" aria-describedby="@errorId('validDays')" @enderror>
                    @error('validDays') <p id="@errorId('validDays')" class="field-error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="quote-notes" class="field-label">Observações <span class="font-normal text-ink-500">(opcional, sai no PDF)</span></label>
                    <textarea id="quote-notes" rows="2" wire:model="notes" class="field-input" @error('notes') aria-invalid="true" aria-describedby="@errorId('notes')" @enderror></textarea>
                    @error('notes') <p id="@errorId('notes')" class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <x-button variant="secondary" wire:click="closeModal">Cancelar</x-button>
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="save">Criar rascunho</x-button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
