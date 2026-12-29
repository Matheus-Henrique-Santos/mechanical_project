<div>
    <x-page-header title="Serviços" description="Mão de obra que a oficina cobra, com o tempo padrão de cada serviço.">
        @if ($canManage)
            <x-slot:actions>
                <x-button wire:click="create">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                    Novo serviço
                </x-button>
            </x-slot:actions>
        @endif
    </x-page-header>

    <x-flash :status="$notice" :error="$problem" :turn="$feedbackTurn" />

    <div class="mb-6 flex flex-wrap items-center gap-4">
        <div class="relative w-full max-w-md">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-ink-400" aria-hidden="true"><path stroke-linecap="round" d="M21 21l-4.3-4.3M11 18a7 7 0 100-14 7 7 0 000 14z" /></svg>
            <label for="service-search" class="sr-only">Buscar serviço</label>
            <input id="service-search" type="search" wire:model.live.debounce.300ms="search" class="field-input pl-10" placeholder="Nome do serviço">
        </div>
        <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-ink-600">
            <input type="checkbox" wire:model.live="showInactive" class="size-4 rounded border-ink-300 text-brand-600 focus:ring-brand-200">
            Mostrar desativados
        </label>
    </div>

    @if ($services->isEmpty())
        <section class="card flex flex-col items-center px-6 py-14 text-center">
            @if ($search !== '')
                <h2 class="text-lg font-semibold text-ink-900">Nenhum serviço encontrado</h2>
                <p class="mt-2 max-w-sm text-sm text-ink-500">Nada com "{{ $search }}" no nome.</p>
            @else
                <h2 class="text-lg font-semibold text-ink-900">Nenhum serviço no catálogo</h2>
                <p class="mt-2 max-w-sm text-sm text-ink-500">Cadastre alinhamento, troca de óleo, revisão de freios… Os orçamentos puxam preço e tempo daqui.</p>
                @if ($canManage)
                    <x-button wire:click="create" class="mt-6">Cadastrar o primeiro serviço</x-button>
                @endif
            @endif
        </section>
    @else
        {{-- Phones get one card per service, desktops the table: no sideways scrolling to reach the actions. --}}
        <ul class="card divide-y divide-ink-200/70 overflow-hidden sm:hidden" role="list" aria-label="Serviços">
            @foreach ($services as $service)
                <li wire:key="service-card-{{ $service->id }}" @class(['px-5 py-4', 'bg-ink-50/60 text-ink-500' => ! $service->active]) data-catalog-card>
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p @class(['font-semibold break-words', 'text-ink-900' => $service->active])>{{ $service->name }}</p>
                            <p class="text-xs text-ink-500">Tempo padrão {{ $service->formattedDuration() }}</p>
                        </div>
                        <p @class(['shrink-0 font-semibold tabular-nums', 'text-ink-900' => $service->active])><span class="sr-only">Preço </span>{{ $service->price->format() }}</p>
                    </div>
                    @if ($service->warrantyTerms() || $service->revisionTerms() || ! $service->active)
                        <p class="mt-2 flex flex-wrap gap-1.5 text-xs">
                            @if ($service->warrantyTerms())
                                <span class="rounded-full bg-success-50 px-2 py-0.5 font-medium text-success-700">Garantia {{ $service->warrantyTerms() }}</span>
                            @endif
                            @if ($service->revisionTerms())
                                <span class="rounded-full bg-brand-50 px-2 py-0.5 font-medium text-brand-700">Revisão a cada {{ $service->revisionTerms() }}</span>
                            @endif
                            @unless ($service->active)
                                <span class="rounded-full bg-ink-200 px-2 py-0.5 font-medium text-ink-600">Desativado</span>
                            @endunless
                        </p>
                    @endif
                    @if ($canManage)
                        <div class="-mx-3 mt-2 flex flex-wrap gap-2">
                            @include('livewire.catalog.partials.item-actions', ['item' => $service, 'label' => $service->name, 'size' => 'py-2.5'])
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>

        <div class="card hidden overflow-x-auto sm:block">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-ink-200/70 bg-ink-50 text-xs font-semibold tracking-wide text-ink-500 uppercase">
                    <tr>
                        <th scope="col" class="px-5 py-3">Serviço</th>
                        <th scope="col" class="px-5 py-3">Tempo padrão</th>
                        <th scope="col" class="px-5 py-3 text-right">Preço</th>
                        @if ($canManage)
                            <th scope="col" class="px-5 py-3"><span class="sr-only">Ações</span></th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-200/70">
                    @foreach ($services as $service)
                        <tr wire:key="service-{{ $service->id }}" @class(['bg-ink-50/60 text-ink-500' => ! $service->active])>
                            <td class="px-5 py-3.5">
                                <p @class(['font-semibold wrap-anywhere', 'text-ink-900' => $service->active])>{{ $service->name }}</p>
                                @if ($service->warrantyTerms() || $service->revisionTerms())
                                    <p class="mt-1 flex flex-wrap gap-1.5 text-xs">
                                        @if ($service->warrantyTerms())
                                            <span class="rounded-full bg-success-50 px-2 py-0.5 font-medium text-success-700">Garantia {{ $service->warrantyTerms() }}</span>
                                        @endif
                                        @if ($service->revisionTerms())
                                            <span class="rounded-full bg-brand-50 px-2 py-0.5 font-medium text-brand-700">Revisão a cada {{ $service->revisionTerms() }}</span>
                                        @endif
                                    </p>
                                @endif
                                @unless ($service->active)
                                    <span class="mt-1 inline-block rounded-full bg-ink-200 px-2 py-0.5 text-xs font-medium text-ink-600">Desativado</span>
                                @endunless
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-ink-600">{{ $service->formattedDuration() }}</td>
                            <td @class(['px-5 py-3.5 text-right font-semibold whitespace-nowrap tabular-nums', 'text-ink-900' => $service->active])>{{ $service->price->format() }}</td>
                            @if ($canManage)
                                <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                    @include('livewire.catalog.partials.item-actions', ['item' => $service, 'label' => $service->name, 'size' => 'py-1.5'])
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-6">{{ $services->links('pagination.torque') }}</div>
    @endif

    @if ($showModal)
        <x-modal :title="$form->service ? 'Editar serviço' : 'Novo serviço'">
            <form wire:submit="save" class="space-y-5" novalidate>
                <div>
                    <label for="service-name" class="field-label">Nome</label>
                    <input id="service-name" type="text" wire:model="form.name" class="field-input" maxlength="120" placeholder="Alinhamento e balanceamento" autofocus @error('form.name') aria-invalid="true" aria-describedby="@errorId('form.name')" @enderror>
                    @error('form.name') <p id="@errorId('form.name')" class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="service-price" class="field-label">Preço</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-sm text-ink-500">R$</span>
                            <input id="service-price" type="text" inputmode="decimal" wire:model="form.price" class="field-input pl-10 tabular-nums" placeholder="0,00" @error('form.price') aria-invalid="true" aria-describedby="@errorId('form.price')" @enderror>
                        </div>
                        @error('form.price') <p id="@errorId('form.price')" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="service-minutes" class="field-label">Tempo padrão (minutos)</label>
                        <input id="service-minutes" type="number" min="1" max="6000" step="5" wire:model="form.minutes" class="field-input tabular-nums" @error('form.minutes') aria-invalid="true" aria-describedby="@errorId('form.minutes')" @enderror>
                        @error('form.minutes') <p id="@errorId('form.minutes')" class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <fieldset class="rounded-2xl border border-ink-200/70 p-4">
                    <legend class="px-1 text-sm font-semibold text-ink-800">Garantia e revisão <span class="font-normal text-ink-500">(opcional)</span></legend>
                    <p class="mb-4 text-xs text-ink-500">Contadas a partir da entrega do carro, o que vier primeiro. A revisão gera um lembrete para o cliente voltar.</p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach ([
                            'warrantyDays' => ['Garantia (dias)', '90'],
                            'warrantyKm' => ['Garantia (km)', '5000'],
                            'revisionMonths' => ['Revisão a cada (meses)', '6'],
                            'revisionKm' => ['Revisão a cada (km)', '10000'],
                        ] as $field => [$label, $placeholder])
                            <div>
                                <label for="service-{{ $field }}" class="field-label">{{ $label }}</label>
                                <input id="service-{{ $field }}" type="number" min="1" wire:model="form.{{ $field }}" class="field-input tabular-nums" placeholder="{{ $placeholder }}" @error('form.'.$field) aria-invalid="true" aria-describedby="@errorId('form.'.$field)" @enderror>
                                @error('form.'.$field) <p id="@errorId('form.'.$field)" class="field-error">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>
                </fieldset>

                <div class="flex justify-end gap-2 pt-2">
                    <x-button variant="secondary" wire:click="closeModal">Cancelar</x-button>
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="save">Salvar</x-button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
