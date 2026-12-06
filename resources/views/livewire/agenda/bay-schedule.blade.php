<div>
    @php
        $sunday = $monday->addDays(6);
        $range = $monday->month === $sunday->month
            ? $monday->format('d').' a '.$sunday->locale('pt_BR')->translatedFormat('d \d\e F \d\e Y')
            : $monday->locale('pt_BR')->translatedFormat('d \d\e F').' a '.$sunday->locale('pt_BR')->translatedFormat('d \d\e F \d\e Y');
        $canManage = auth()->user()->can('manage-schedule');
    @endphp

    <x-page-header title="Agenda dos boxes" :description="'Expediente: '.$hours->describe().'. Reservas de 15 em 15 minutos, sem sobreposição no mesmo box.'">
        <x-slot:actions>
            @can('manage-workshop')
                <x-button variant="secondary" wire:click="editHours">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" d="M12 7v5l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    Expediente
                </x-button>
            @endcan
            @if ($canManage)
                <x-button variant="secondary" wire:click="manageBays">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" /></svg>
                    Boxes
                </x-button>
                @if ($bays->isNotEmpty())
                    <x-button wire:click="newBooking">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                        Nova reserva
                    </x-button>
                @endif
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-flash :status="$notice" :error="$problem" />

    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-1 rounded-2xl border border-ink-200 bg-white p-1 shadow-sm">
            <button type="button" wire:click="$set('week', '{{ $monday->subWeek()->format('Y-m-d') }}')" class="rounded-xl p-2 text-ink-600 transition hover:bg-ink-100 hover:text-ink-900" aria-label="Semana anterior">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 18l-6-6 6-6" /></svg>
            </button>
            <button type="button" wire:click="$set('week', '')" class="rounded-xl px-3 py-1.5 text-sm font-semibold text-ink-700 transition hover:bg-ink-100">Hoje</button>
            <button type="button" wire:click="$set('week', '{{ $monday->addWeek()->format('Y-m-d') }}')" class="rounded-xl p-2 text-ink-600 transition hover:bg-ink-100 hover:text-ink-900" aria-label="Próxima semana">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 6l6 6-6 6" /></svg>
            </button>
        </div>
        <h2 class="text-base font-semibold text-ink-900" aria-live="polite">{{ $range }}</h2>
    </div>

    @if ($bays->isEmpty())
        <div class="card grid place-items-center px-6 py-14 text-center">
            <div class="grid size-12 place-items-center rounded-2xl bg-brand-50 text-brand-700">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
            </div>
            <p class="mt-4 font-semibold text-ink-900">Nenhum box cadastrado</p>
            <p class="mt-1 max-w-sm text-sm text-ink-500">Cadastre os boxes e elevadores da oficina para começar a reservar horários para os carros.</p>
            @if ($canManage)
                <x-button class="mt-5" wire:click="manageBays">Cadastrar boxes</x-button>
            @endif
        </div>
    @elseif ($weekDays->isEmpty())
        <div class="card px-6 py-10 text-center text-sm text-ink-500">A oficina não abre nesta semana.</div>
    @else
        <div class="card overflow-x-auto">
            <table class="w-full min-w-[56rem] table-fixed border-collapse text-sm">
                <caption class="sr-only">Reservas por box e dia, {{ $range }}</caption>
                <thead>
                    <tr class="border-b border-ink-200/70">
                        <th scope="col" class="sticky left-0 z-10 w-40 bg-white px-4 py-3 text-left text-xs font-semibold tracking-wide text-ink-500 uppercase">Box</th>
                        @foreach ($weekDays as $day)
                            @php($isToday = $day->isSameDay($today))
                            <th scope="col" class="px-2 py-3 text-left">
                                <span @class(['inline-flex items-baseline gap-1.5 rounded-xl px-2.5 py-1', 'bg-brand-600 text-white' => $isToday, 'text-ink-700' => ! $isToday])>
                                    <span class="text-xs font-semibold uppercase">{{ mb_substr(\App\Agenda\OpeningHours::DAY_NAMES[$day->dayOfWeekIso], 0, 3) }}</span>
                                    <span class="font-semibold tabular-nums">{{ $day->format('d/m') }}</span>
                                </span>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-200/70">
                    @foreach ($bays as $bay)
                        <tr wire:key="bay-{{ $bay->id }}" class="align-top">
                            <th scope="row" class="sticky left-0 z-10 bg-white px-4 py-3 text-left">
                                <span class="block truncate font-semibold text-ink-900">{{ $bay->name }}</span>
                                <span class="text-xs font-medium text-ink-500">{{ $bay->kind->label() }}@unless ($bay->active) · desativado @endunless</span>
                            </th>
                            @foreach ($weekDays as $day)
                                @php($cell = $grid->get($bay->id.'|'.$day->format('Y-m-d'), collect()))
                                @php($past = $day->lt($today))
                                <td @class(['px-2 py-2', 'bg-ink-50/70' => $past])>
                                    <ul class="flex flex-col gap-1.5">
                                        @foreach ($cell as $booking)
                                            <li wire:key="booking-{{ $booking->id }}">
                                                @php($order = $booking->serviceOrder)
                                                @if ($visible[$booking->id])
                                                    <button type="button"
                                                            @if ($canManage) wire:click="editBooking({{ $booking->id }})" @else disabled @endif
                                                            @class([
                                                                'w-full rounded-xl border px-2.5 py-1.5 text-left transition',
                                                                'border-brand-200 bg-brand-50 hover:border-brand-300 hover:bg-brand-100' => $order !== null,
                                                                'border-accent-100 bg-accent-50 hover:border-accent-500/50' => $order === null,
                                                                'cursor-default' => ! $canManage,
                                                            ])>
                                                        <span class="block text-xs font-semibold text-ink-900 tabular-nums">{{ $booking->starts_at->format('H:i') }}–{{ $booking->ends_at->format('H:i') }}</span>
                                                        @if ($order)
                                                            <span class="block truncate text-xs font-medium text-brand-800">OS {{ $order->formattedNumber() }} · {{ $order->vehicle->licensePlate()->formatted() }}</span>
                                                        @endif
                                                        @if ($booking->notes)
                                                            <span class="block truncate text-xs text-ink-600">{{ $booking->notes }}</span>
                                                        @endif
                                                    </button>
                                                @else
                                                    <div class="rounded-xl border border-ink-200 bg-ink-100 px-2.5 py-1.5">
                                                        <span class="block text-xs font-semibold text-ink-600 tabular-nums">{{ $booking->starts_at->format('H:i') }}–{{ $booking->ends_at->format('H:i') }}</span>
                                                        <span class="block text-xs text-ink-500">Ocupado</span>
                                                    </div>
                                                @endif
                                            </li>
                                        @endforeach
                                        @if ($canManage && $bay->active && ! $past)
                                            <li>
                                                <button type="button" wire:click="newBooking({{ $bay->id }}, '{{ $day->format('Y-m-d') }}')"
                                                        class="flex w-full items-center justify-center gap-1 rounded-xl border border-dashed border-ink-300/80 px-2 py-1.5 text-xs font-medium text-ink-500 transition hover:border-brand-300 hover:bg-brand-50 hover:text-brand-700"
                                                        aria-label="Reservar {{ $bay->name }} em {{ $day->format('d/m') }}">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-3.5" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                                                    Reservar
                                                </button>
                                            </li>
                                        @endif
                                    </ul>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-3 flex flex-wrap items-center gap-4 text-xs text-ink-500">
            <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded border border-brand-200 bg-brand-50"></span> Com ordem de serviço</span>
            <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded border border-accent-100 bg-accent-50"></span> Sem ordem (encaixe, avaliação)</span>
            <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded border border-ink-200 bg-ink-100"></span> Ocupado</span>
        </p>
    @endif

    @if ($showBooking)
        <x-modal :title="$bookingId ? 'Editar reserva' : 'Nova reserva'">
            <form wire:submit="saveBooking" class="space-y-5" novalidate>
                <div>
                    <label for="booking-bay" class="field-label">Box</label>
                    <select id="booking-bay" wire:model="bayId" class="field-input" @error('bayId') aria-invalid="true" aria-describedby="@errorId('bayId')" @enderror>
                        <option value="">Escolha…</option>
                        @foreach ($bays->where('active', true) as $bay)
                            <option value="{{ $bay->id }}">{{ $bay->name }} · {{ $bay->kind->label() }}</option>
                        @endforeach
                    </select>
                    @error('bayId') <p id="@errorId('bayId')" class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <label for="booking-date" class="field-label">Data</label>
                        <input id="booking-date" type="date" wire:model="date" class="field-input" @error('date') aria-invalid="true" aria-describedby="@errorId('date')" @enderror>
                        @error('date') <p id="@errorId('date')" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="booking-start" class="field-label">Início</label>
                        <input id="booking-start" type="time" step="900" min="{{ $hours->opens }}" max="{{ $hours->closes }}" wire:model="startTime" class="field-input" @error('startTime') aria-invalid="true" aria-describedby="@errorId('startTime')" @enderror>
                    </div>
                    <div>
                        <label for="booking-end" class="field-label">Fim</label>
                        <input id="booking-end" type="time" step="900" min="{{ $hours->opens }}" max="{{ $hours->closes }}" wire:model="endTime" class="field-input" @error('endTime') aria-invalid="true" aria-describedby="@errorId('endTime')" @enderror>
                    </div>
                </div>
                @error('startTime') <p id="@errorId('startTime')" class="field-error -mt-3">{{ $message }}</p> @enderror
                @error('endTime') <p id="@errorId('endTime')" class="field-error -mt-3">{{ $message }}</p> @enderror

                <div>
                    <label for="booking-order" class="field-label">Ordem de serviço <span class="font-normal text-ink-500">(opcional)</span></label>
                    <label for="booking-order-search" class="sr-only">Buscar OS por número, cliente ou placa</label>
                    <input id="booking-order-search" type="search" wire:model.live.debounce.300ms="orderSearch" placeholder="Buscar por número, cliente ou placa" class="field-input mb-2" autocomplete="off">
                    <select id="booking-order" wire:model="orderId" class="field-input">
                        <option value="">Sem ordem de serviço</option>
                        @foreach ($orders as $order)
                            <option value="{{ $order->id }}">OS {{ $order->formattedNumber() }} · {{ $order->vehicle->licensePlate()->formatted() }} · {{ $order->vehicle->brand }} {{ $order->vehicle->model }}</option>
                        @endforeach
                    </select>
                    @if ($moreOrders)
                        <p class="mt-1 text-xs text-ink-500">Mostrando as {{ \App\Livewire\Agenda\BaySchedule::ORDER_OPTIONS }} mais recentes: busque para achar as demais.</p>
                    @endif
                </div>

                <div>
                    <label for="booking-notes" class="field-label">Observação <span class="font-normal text-ink-500">(opcional)</span></label>
                    <input id="booking-notes" type="text" wire:model="notes" maxlength="200" class="field-input" placeholder="Ex.: alinhamento e balanceamento" @error('notes') aria-invalid="true" aria-describedby="@errorId('notes')" @enderror>
                    @error('notes') <p id="@errorId('notes')" class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
                    <div>
                        @if ($bookingId)
                            <x-button variant="danger" wire:click="cancelBooking" wire:confirm="Cancelar esta reserva? O horário fica livre para outro carro.">Cancelar reserva</x-button>
                        @endif
                    </div>
                    <div class="flex gap-2">
                        <x-button variant="secondary" wire:click="closeModal">Fechar</x-button>
                        <x-button type="submit" wire:loading.attr="disabled" wire:target="saveBooking">{{ $bookingId ? 'Salvar' : 'Reservar' }}</x-button>
                    </div>
                </div>
            </form>
        </x-modal>
    @endif

    @if ($showBays)
        <x-modal title="Boxes e elevadores">
            @error('bays') <p role="alert" class="mb-4 rounded-xl border border-danger-100 bg-danger-50 px-4 py-3 text-sm font-medium text-danger-700">{{ $message }}</p> @enderror

            @if ($allBays->isNotEmpty())
                <ul class="mb-6 divide-y divide-ink-200/70 overflow-hidden rounded-xl border border-ink-200">
                    @foreach ($allBays as $bay)
                        <li wire:key="manage-bay-{{ $bay->id }}" class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm">
                            <span class="min-w-0">
                                <span @class(['block truncate font-semibold', 'text-ink-900' => $bay->active, 'text-ink-500 line-through' => ! $bay->active])>{{ $bay->name }}</span>
                                <span class="text-xs text-ink-500">{{ $bay->kind->label() }}@unless ($bay->active) · desativado @endunless</span>
                            </span>
                            <span class="flex shrink-0 gap-1">
                                <button type="button" wire:click="editBay({{ $bay->id }})" class="rounded-lg px-2.5 py-1 text-xs font-semibold text-brand-700 hover:bg-brand-50">Editar</button>
                                <button type="button" wire:click="toggleBay({{ $bay->id }})" class="rounded-lg px-2.5 py-1 text-xs font-semibold {{ $bay->active ? 'text-danger-700 hover:bg-danger-50' : 'text-success-700 hover:bg-success-50' }}">{{ $bay->active ? 'Desativar' : 'Reativar' }}</button>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif

            <form wire:submit="saveBay" class="space-y-4" novalidate>
                <h3 class="text-sm font-semibold text-ink-900">{{ $editingBayId ? 'Editar box' : 'Novo box' }}</h3>
                <div class="grid gap-4 sm:grid-cols-[1fr_10rem]">
                    <div>
                        <label for="bay-name" class="field-label">Nome</label>
                        <input id="bay-name" type="text" wire:model="bayName" maxlength="60" class="field-input" placeholder="Ex.: Elevador 1" autofocus @error('bayName') aria-invalid="true" aria-describedby="@errorId('bayName')" @enderror>
                        @error('bayName') <p id="@errorId('bayName')" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="bay-kind" class="field-label">Tipo</label>
                        <select id="bay-kind" wire:model="bayKind" class="field-input">
                            @foreach (\App\Enums\BayKind::options() as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="flex justify-end gap-2">
                    @if ($editingBayId)
                        <x-button variant="secondary" wire:click="$set('editingBayId', null)">Cancelar edição</x-button>
                    @endif
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="saveBay">{{ $editingBayId ? 'Salvar box' : 'Adicionar box' }}</x-button>
                </div>
            </form>
        </x-modal>
    @endif

    @if ($showHours)
        <x-modal title="Expediente da oficina">
            <form wire:submit="saveHours" class="space-y-5" novalidate>
                <fieldset @error('days') aria-describedby="@errorId('days')" @enderror>
                    <legend class="field-label">Dias de funcionamento</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach (\App\Agenda\OpeningHours::DAY_NAMES as $number => $name)
                            <label wire:key="day-{{ $number }}" class="cursor-pointer">
                                <input type="checkbox" wire:model="days" value="{{ $number }}" class="peer sr-only">
                                <span class="inline-block rounded-xl border border-ink-200 bg-white px-3 py-1.5 text-sm font-medium text-ink-700 transition peer-checked:border-brand-600 peer-checked:bg-brand-600 peer-checked:text-white peer-focus-visible:ring-4 peer-focus-visible:ring-brand-200">{{ $name }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('days') <p id="@errorId('days')" class="field-error">{{ $message }}</p> @enderror
                </fieldset>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="hours-opens" class="field-label">Abre às</label>
                        <input id="hours-opens" type="time" step="900" wire:model="opens" class="field-input" @error('opens') aria-invalid="true" aria-describedby="@errorId('opens')" @enderror>
                        @error('opens') <p id="@errorId('opens')" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="hours-closes" class="field-label">Fecha às</label>
                        <input id="hours-closes" type="time" step="900" wire:model="closes" class="field-input" @error('closes') aria-invalid="true" aria-describedby="@errorId('closes')" @enderror>
                        @error('closes') <p id="@errorId('closes')" class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <p class="text-xs text-ink-500">Reservas já feitas fora do novo expediente continuam na agenda; as novas seguem o horário atualizado.</p>

                <div class="flex justify-end gap-2 pt-2">
                    <x-button variant="secondary" wire:click="closeModal">Cancelar</x-button>
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="saveHours">Salvar expediente</x-button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
