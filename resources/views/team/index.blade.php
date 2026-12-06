<x-layouts.app title="Equipe">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm font-medium text-ink-500">{{ auth()->user()->workshop->name }}</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Equipe</h1>
        </div>
        <div class="flex flex-wrap items-center gap-4">
            <p class="text-sm text-ink-500">{{ $members->where('deactivated_at', null)->count() }} {{ $members->where('deactivated_at', null)->count() === 1 ? 'pessoa' : 'pessoas' }} com acesso</p>
            @can('manage-api-tokens')
                <x-button :href="route('team.tokens.index')" variant="secondary" class="py-2">Tokens de API</x-button>
            @endcan
        </div>
    </div>

    @error('team')
        <div role="alert" class="mt-6 rounded-xl border border-danger-100 bg-danger-50 px-4 py-3 text-sm font-medium text-danger-700">{{ $message }}</div>
    @enderror

    <div class="mt-8 grid gap-6 lg:grid-cols-[1fr_20rem]">
        <section class="card overflow-hidden" aria-labelledby="members-title">
            <h2 id="members-title" class="border-b border-ink-200/70 px-5 py-4 text-sm font-semibold text-ink-900">Membros</h2>

            <ul class="divide-y divide-ink-200/70">
                @foreach ($members as $member)
                    <li @class(['flex flex-wrap items-center gap-4 px-5 py-4', 'bg-ink-50/70' => ! $member->isActive()])>
                        <span @class([
                            'grid size-10 shrink-0 place-items-center rounded-full text-sm font-semibold',
                            'bg-brand-100 text-brand-700' => $member->isActive(),
                            'bg-ink-200 text-ink-500' => ! $member->isActive(),
                        ]) aria-hidden="true">{{ str($member->name)->explode(' ')->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode('') }}</span>

                        <div class="min-w-0 flex-1">
                            <p @class(['truncate text-sm font-semibold', 'text-ink-900' => $member->isActive(), 'text-ink-500' => ! $member->isActive()])>
                                {{ $member->name }}
                                @if ($member->is(auth()->user()))<span class="font-normal text-ink-500">(você)</span>@endif
                            </p>
                            <p class="truncate text-xs text-ink-500">{{ $member->email }}</p>
                        </div>

                        @if (! $member->isActive())
                            <span class="inline-flex items-center rounded-full bg-danger-50 px-2.5 py-0.5 text-xs font-semibold text-danger-700 ring-1 ring-danger-100 ring-inset">Desativado</span>
                        @endif

                        @if ($canManage)
                            <form action="{{ route('team.members.update', $member) }}" method="post" class="flex items-center gap-2">
                                @csrf
                                @method('PATCH')
                                <select name="role" aria-label="Papel de {{ $member->name }}" class="field-input w-auto py-2">
                                    @foreach ($roles as $value => $label)
                                        <option value="{{ $value }}" @selected($member->role->value === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <x-button type="submit" variant="secondary" class="py-2">Salvar</x-button>
                            </form>

                            @if ($member->is(auth()->user()))
                                {{-- No "Desativar" on your own row: it would sign you out of the workshop. --}}
                            @elseif ($member->isActive())
                                <form action="{{ route('team.members.deactivate', $member) }}" method="post"
                                      onsubmit="return confirm(@js("Desativar {$member->name}? A pessoa perde o acesso na hora; o histórico de OS continua."))">
                                    @csrf
                                    <x-button type="submit" variant="danger-ghost" class="py-2" aria-label="Desativar {{ $member->name }}">Desativar</x-button>
                                </form>
                            @else
                                <form action="{{ route('team.members.reactivate', $member) }}" method="post">
                                    @csrf
                                    <x-button type="submit" variant="ghost" class="py-2" aria-label="Reativar {{ $member->name }}">Reativar</x-button>
                                </form>
                            @endif
                        @else
                            <x-role-badge :role="$member->role" />
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>

        <div class="space-y-6">
            @if ($canManage)
                <section class="card p-5" aria-labelledby="invite-title">
                    <h2 id="invite-title" class="text-sm font-semibold text-ink-900">Convidar pessoa</h2>
                    <p class="mt-1 text-xs text-ink-500">O convite chega por e-mail, vale {{ \App\Models\Invitation::VALID_FOR_DAYS }} dias e só pode ser usado uma vez.</p>

                    <form action="{{ route('team.invitations.store') }}" method="post" class="mt-5 space-y-4" novalidate>
                        @csrf
                        <x-input name="email" type="email" label="E-mail" autocomplete="off" />
                        <div>
                            <label for="role" class="field-label">Papel</label>
                            <select id="role" name="role" class="field-input" @error('role') aria-invalid="true" aria-describedby="@errorId('role')" @enderror>
                                @foreach ($roles as $value => $label)
                                    <option value="{{ $value }}" @selected(old('role', 'mechanic') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('role') <p id="@errorId('role')" class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <x-button type="submit" class="w-full">Enviar convite</x-button>
                    </form>
                </section>
            @endif

            <section class="card p-5" aria-labelledby="invitations-title">
                <h2 id="invitations-title" class="text-sm font-semibold text-ink-900">Convites pendentes</h2>

                @forelse ($invitations as $invitation)
                    <div class="mt-4 flex items-start justify-between gap-3 rounded-xl bg-ink-50 p-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-ink-900">{{ $invitation->email }}</p>
                            <p class="mt-0.5 text-xs text-ink-500">
                                {{ $invitation->role->label() }} · expira {{ $invitation->expires_at->format('d/m H:i') }}
                                @if ($invitation->invitedBy) · por {{ $invitation->invitedBy->name }} @endif
                            </p>
                        </div>
                        @if ($canManage)
                            <form action="{{ route('team.invitations.destroy', $invitation) }}" method="post"
                                  onsubmit="return confirm(@js("Cancelar o convite de {$invitation->email}? O link enviado deixa de funcionar."))">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded-lg px-2 py-1 text-xs font-semibold text-danger-700 hover:bg-danger-50 focus-visible:ring-4 focus-visible:ring-danger-100 focus-visible:outline-none" aria-label="Cancelar convite de {{ $invitation->email }}">Cancelar</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="mt-3 text-sm text-ink-500">Nenhum convite pendente.</p>
                @endforelse
            </section>
        </div>
    </div>
</x-layouts.app>
