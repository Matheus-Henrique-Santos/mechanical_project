<div>
    <x-page-header title="Auditoria" description="Quem criou, alterou ou excluiu cada registro da oficina, com o antes e o depois. O histórico não pode ser editado." />

    <div class="card mb-6 grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
        <div>
            <label for="audit-member" class="field-label">Quem</label>
            <select id="audit-member" wire:model.live="member" class="field-input py-2">
                <option value="">Todos</option>
                @foreach ($members as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
                <option value="cliente">{{ \App\Audit\AuditContext::CUSTOMER_LINK }}</option>
                <option value="sistema">Sistema</option>
            </select>
        </div>
        <div>
            <label for="audit-subject" class="field-label">Registro</label>
            <select id="audit-subject" wire:model.live="subject" class="field-input py-2">
                <option value="">Todos</option>
                @foreach ($subjects as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="audit-from" class="field-label">De</label>
            <input id="audit-from" type="date" wire:model.live="from" class="field-input py-2">
        </div>
        <div>
            <label for="audit-until" class="field-label">Até</label>
            <input id="audit-until" type="date" wire:model.live="until" class="field-input py-2">
        </div>
        <x-button variant="secondary" wire:click="clearFilters">Limpar filtros</x-button>
    </div>

    @if ($activities->isEmpty())
        <section class="card flex flex-col items-center px-6 py-14 text-center">
            <h2 class="text-lg font-semibold text-ink-900">Nenhuma atividade encontrada</h2>
            <p class="mt-2 max-w-sm text-sm text-ink-500">Ajuste os filtros: cada cadastro, alteração e exclusão aparece aqui.</p>
        </section>
    @else
        <ul class="space-y-3">
            @foreach ($activities as $activity)
                @php($fields = $activity->changedFields())
                <li wire:key="activity-{{ $activity->id }}" class="card p-5">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        {{-- The record's label may be a 40-character code and a name with no space to break at. --}}
                        <p class="min-w-0 text-sm wrap-anywhere text-ink-800">
                            <span class="font-semibold text-ink-900">{{ $activity->actorName() }}</span>
                            <span @class([
                                'mx-1 rounded-full px-2 py-0.5 text-xs font-semibold',
                                'bg-success-50 text-success-700' => $activity->action === \App\Enums\AuditAction::Created,
                                'bg-brand-50 text-brand-700' => $activity->action === \App\Enums\AuditAction::Updated,
                                'bg-danger-50 text-danger-700' => $activity->action === \App\Enums\AuditAction::Deleted,
                                'bg-ink-100 text-ink-700' => $activity->action === \App\Enums\AuditAction::Restored,
                            ])>{{ mb_strtolower($activity->action->label()) }}</span>
                            {{ mb_strtolower($activity->subject_type->label()) }}
                            <span class="font-medium text-ink-900">{{ $activity->subject_label }}</span>
                        </p>
                        <time class="text-xs text-ink-500 tabular-nums" datetime="{{ $activity->created_at->toIso8601String() }}">{{ $activity->created_at->format('d/m/Y H:i') }}</time>
                    </div>
                    @if ($fields !== [])
                        {{-- Collapsed on phones (long diffs push the next entries far down), open from sm up. --}}
                        <details class="mt-3" x-data x-init="$el.open = window.matchMedia('(min-width: 640px)').matches">
                        <summary class="cursor-pointer text-xs font-semibold text-brand-700 hover:text-brand-800">{{ count($fields) }} {{ count($fields) === 1 ? 'campo' : 'campos' }}</summary>
                        <dl class="mt-2 grid gap-x-6 gap-y-1.5 text-sm sm:grid-cols-2">
                            @foreach ($fields as $field)
                                <div class="flex min-w-0 gap-2">
                                    <dt class="shrink-0 text-ink-500">{{ $field['field'] }}:</dt>
                                    <dd class="min-w-0 break-words text-ink-800 sm:truncate">
                                        @if ($activity->action === \App\Enums\AuditAction::Updated)
                                            <span class="text-ink-500 line-through">{{ $field['before'] }}</span> → {{ $field['after'] }}
                                        @elseif ($activity->action === \App\Enums\AuditAction::Deleted)
                                            {{ $field['before'] }}
                                        @else
                                            {{ $field['after'] }}
                                        @endif
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                        </details>
                    @endif
                </li>
            @endforeach
        </ul>

        <div class="mt-6">{{ $activities->links('pagination.torque') }}</div>
    @endif
</div>
