<div>
    <x-page-header title="Lembretes de revisão" description="Carros que devem voltar à oficina, por data ou quilometragem — o que vier primeiro." />

    <x-flash :status="$notice" :error="$problem" :turn="$feedbackTurn" />

    <div class="mb-6 inline-flex rounded-xl border border-ink-200 bg-white p-1 text-sm font-medium" role="group" aria-label="Quais lembretes mostrar">
        @foreach (['proximos' => 'Próximos 30 dias', 'vencidos' => 'Vencidos', 'todos' => 'Todos pendentes'] as $value => $label)
            <button type="button" wire:click="$set('window', '{{ $value }}')" aria-pressed="{{ $window === $value ? 'true' : 'false' }}" @class([
                'rounded-lg px-3.5 py-1.5 transition',
                'bg-brand-600 text-white shadow-sm' => $window === $value,
                'text-ink-600 hover:bg-ink-100' => $window !== $value,
            ])>{{ $label }}</button>
        @endforeach
    </div>

    @if ($reminders->isEmpty())
        <section class="card flex flex-col items-center px-6 py-14 text-center">
            <h2 class="text-lg font-semibold text-ink-900">Nenhum lembrete por aqui</h2>
            <p class="mt-2 max-w-sm text-sm text-ink-500">Cadastre o intervalo de revisão nos serviços do catálogo: ao entregar o carro, o lembrete é criado sozinho.</p>
        </section>
    @else
        <ul class="space-y-3">
            @foreach ($reminders as $reminder)
                @php
                    $due = $reminder->isDue($today, $reminder->vehicle->mileage);
                    $daysLeft = $reminder->due_on ? (int) $today->diffInDays($reminder->due_on, false) : null;
                    $kmLeft = $reminder->kmLeft($reminder->vehicle->mileage);
                    $snoozed = $reminder->snoozed_until && $reminder->snoozed_until->toDateString() > $today->toDateString();
                @endphp
                <li wire:key="reminder-{{ $reminder->id }}" class="card flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="font-semibold text-ink-900">{{ $reminder->reason }}</p>
                            @if ($snoozed)
                                <span class="rounded-full bg-ink-100 px-2 py-0.5 text-xs font-medium text-ink-600">Adiado até {{ $reminder->snoozed_until->format('d/m/Y') }}</span>
                            @elseif ($due)
                                <span class="rounded-full bg-danger-50 px-2 py-0.5 text-xs font-semibold text-danger-700">Vencido</span>
                            @else
                                <span class="rounded-full bg-accent-50 px-2 py-0.5 text-xs font-semibold text-accent-700">
                                    {{ collect([
                                        $daysLeft !== null ? ($daysLeft === 1 ? 'falta 1 dia' : "faltam {$daysLeft} dias") : null,
                                        $kmLeft !== null ? 'faltam '.number_format($kmLeft, 0, ',', '.').' km' : null,
                                    ])->filter()->implode(' · ') ?: 'Em breve' }}
                                </span>
                            @endif
                        </div>
                        <p class="mt-1 text-sm text-ink-600">
                            <a href="{{ route('customers.show', $reminder->customer) }}" class="font-medium text-brand-700 hover:underline">{{ $reminder->customer->name }}</a>
                            · {{ $reminder->vehicle->brand }} {{ $reminder->vehicle->model }}
                            <span class="font-mono text-xs font-semibold tracking-wider text-ink-800">{{ $reminder->vehicle->licensePlate()->formatted() }}</span>
                        </p>
                        <p class="mt-1 text-xs text-ink-500">
                            Previsto para {{ $reminder->dueDescription() }}
                            @if ($reminder->vehicle->mileage !== null)
                                · hodômetro em {{ number_format($reminder->vehicle->mileage, 0, ',', '.') }} km
                            @endif
                            · OS {{ $reminder->serviceOrder->formattedNumber() }}
                        </p>
                        @if ($notice = $notices[$reminder->id] ?? null)
                            <p @class(['mt-1 text-xs', 'font-medium text-danger-700' => $notice->failed, 'text-ink-500' => ! $notice->failed])>{{ $notice->description() }}</p>
                        @endif
                        @if (! $reminder->customer->email)
                            <p class="mt-1 text-xs font-medium text-accent-700">Cliente sem e-mail: avise por telefone{{ $reminder->customer->phone ? ' ('.$reminder->customer->formattedPhone().')' : '' }}.</p>
                        @endif
                    </div>
                    <div class="flex shrink-0 flex-wrap gap-1">
                        <x-button variant="secondary" wire:click="complete({{ $reminder->id }})" class="px-3 py-1.5">Concluir</x-button>
                        <x-button variant="ghost" wire:click="openSnooze({{ $reminder->id }})" class="px-3 py-1.5">Adiar</x-button>
                        <x-button variant="ghost" wire:click="dismiss({{ $reminder->id }})" wire:confirm="Dispensar este lembrete? O cliente não será mais avisado." class="px-3 py-1.5">Dispensar</x-button>
                    </div>
                </li>
            @endforeach
        </ul>

        <div class="mt-6">{{ $reminders->links('pagination.torque') }}</div>
    @endif

    @if ($snoozingId !== null)
        <x-modal title="Adiar lembrete" close="closeSnooze">
            <form wire:submit="snooze" class="space-y-5">
                <fieldset>
                    <legend class="field-label">Lembrar de novo daqui a</legend>
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach ($snoozeOptions as $days)
                            <label @class([
                                'flex cursor-pointer items-center justify-center rounded-xl border px-3 py-2.5 text-sm font-semibold transition has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-brand-600',
                                'border-brand-600 bg-brand-50 text-brand-700' => $snoozeDays === $days,
                                'border-ink-200 text-ink-700 hover:bg-ink-50' => $snoozeDays !== $days,
                            ])>
                                <input type="radio" wire:model.live="snoozeDays" value="{{ $days }}" class="sr-only">
                                {{ $days }} dias
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <p class="text-xs text-ink-500">Até lá ele não aparece como vencido, mesmo que a quilometragem passe. O cliente recebe um novo aviso quando vencer de novo.</p>
                <div class="flex justify-end gap-2">
                    <x-button variant="secondary" wire:click="closeSnooze">Cancelar</x-button>
                    <x-button type="submit">Adiar</x-button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
