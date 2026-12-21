<div>
    <x-page-header title="Clientes" description="Quem traz carro para a oficina — e os carros de cada um.">
        @if ($canManage)
            <x-slot:actions>
                <x-button wire:click="create">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                    Novo cliente
                </x-button>
            </x-slot:actions>
        @endif
    </x-page-header>

    <x-flash :status="$notice" :error="$problem" :turn="$feedbackTurn" />

    <div class="relative mb-6 max-w-md">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-ink-400" aria-hidden="true"><path stroke-linecap="round" d="M21 21l-4.3-4.3M11 18a7 7 0 100-14 7 7 0 000 14z" /></svg>
        <label for="customer-search" class="sr-only">Buscar cliente</label>
        <input id="customer-search" type="search" wire:model.live.debounce.300ms="search" class="field-input pl-10" placeholder="Nome, CPF/CNPJ ou placa">
    </div>

    @if ($customers->isEmpty())
        <section class="card flex flex-col items-center px-6 py-14 text-center">
            @if ($search !== '')
                <h2 class="text-lg font-semibold text-ink-900">Nenhum cliente encontrado</h2>
                <p class="mt-2 max-w-sm text-sm text-ink-500">Nada com "{{ $search }}" no nome, no documento ou na placa.</p>
            @else
                <h2 class="text-lg font-semibold text-ink-900">Nenhum cliente ainda</h2>
                <p class="mt-2 max-w-sm text-sm text-ink-500">Cadastre os clientes e os veículos deles para abrir orçamentos e ordens de serviço.</p>
                @if ($canManage)
                    <x-button wire:click="create" class="mt-6">Cadastrar o primeiro cliente</x-button>
                @endif
            @endif
        </section>
    @else
        <ul class="card divide-y divide-ink-200/70 overflow-hidden">
            @foreach ($customers as $customer)
                <li wire:key="customer-{{ $customer->id }}">
                    <a href="{{ route('customers.show', $customer) }}" class="flex flex-wrap items-center gap-4 px-5 py-4 transition hover:bg-ink-50">
                        <span class="grid size-10 shrink-0 place-items-center rounded-2xl bg-brand-50 text-sm font-semibold text-brand-700" aria-hidden="true">
                            {{ mb_strtoupper(mb_substr($customer->name, 0, 1)) }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-semibold text-ink-900">{{ $customer->name }}</p>
                            <p class="truncate text-sm text-ink-500">
                                {{ $customer->type->label() }}
                                @if ($customer->formattedDocument()) · {{ $customer->formattedDocument() }} @endif
                                @if ($customer->formattedPhone()) · {{ $customer->formattedPhone() }} @endif
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            @forelse ($customer->vehicles as $vehicle)
                                <span class="rounded-lg border border-ink-300 bg-white px-2 py-0.5 font-mono text-xs font-semibold tracking-wider text-ink-800">{{ $vehicle->licensePlate()->formatted() }}</span>
                            @empty
                                <span class="text-xs text-ink-500">Sem veículos</span>
                            @endforelse
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>

        <div class="mt-6">{{ $customers->links('pagination.torque') }}</div>
    @endif

    @if ($showModal)
        <x-modal title="Novo cliente">
            @include('livewire.customers.partials.customer-fields', ['form' => 'form', 'submit' => 'save'])
        </x-modal>
    @endif
</div>
