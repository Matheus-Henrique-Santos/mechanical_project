<x-layouts.app title="Tokens de API">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm font-medium text-ink-500">
                <a href="{{ route('team.index') }}" class="hover:text-ink-800">Equipe</a> / Integrações
            </p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Tokens de API</h1>
        </div>
        <p class="max-w-md text-sm text-ink-500">Sistemas e scripts acessam <code class="rounded bg-ink-100 px-1 py-0.5 text-xs">/api/v1</code> com um token. Cada token só vê esta oficina e só faz o que as permissões dele permitem.</p>
    </div>

    <div class="mt-6">
        <x-flash />
    </div>

    @if (session('plainTextToken'))
        <div role="alert" class="mb-6 rounded-xl border border-accent-100 bg-accent-50 px-4 py-4 text-sm text-ink-800">
            <p class="font-semibold">Copie o token agora: ele não será exibido de novo.</p>
            <p class="mt-1 text-ink-600">Envie no cabeçalho <code class="text-xs">Authorization: Bearer &lt;token&gt;</code>.</p>
            <code class="mt-3 block overflow-x-auto rounded-lg bg-white px-3 py-2 font-mono text-xs text-ink-900 ring-1 ring-ink-200 ring-inset" data-token>{{ session('plainTextToken') }}</code>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-[1fr_22rem]">
        <section class="card overflow-hidden" aria-labelledby="tokens-title">
            <h2 id="tokens-title" class="border-b border-ink-200/70 px-5 py-4 text-sm font-semibold text-ink-900">Tokens ativos</h2>

            @if ($tokens->isEmpty())
                <p class="px-5 py-6 text-sm text-ink-500">Nenhum token emitido. Crie um para ligar o Torque a outro sistema (site de agendamento, planilha, ERP).</p>
            @else
                <ul class="divide-y divide-ink-200/70">
                    @foreach ($tokens as $token)
                        <li class="flex flex-wrap items-start gap-4 px-5 py-4">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-semibold text-ink-900">{{ $token->name }}</p>
                                <p class="mt-0.5 text-xs text-ink-500">
                                    por {{ $token->tokenable?->name ?? '—' }}
                                    · criado {{ $token->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y') }}
                                    · último uso {{ $token->last_used_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i') ?? 'nunca' }}
                                    · {{ $token->expires_at ? 'expira '.$token->expires_at->timezone('America/Sao_Paulo')->format('d/m/Y') : 'não expira' }}
                                </p>
                                <ul class="mt-2 flex flex-wrap gap-1.5" aria-label="Permissões">
                                    @foreach (\App\Enums\ApiAbility::labels($token->abilities ?? []) as $label)
                                        <li class="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-700 ring-1 ring-brand-100 ring-inset">{{ $label }}</li>
                                    @endforeach
                                </ul>
                            </div>
                            <form action="{{ route('team.tokens.destroy', $token) }}" method="post" onsubmit="return confirm('Revogar este token? As integrações que o usam param na hora.')">
                                @csrf
                                @method('DELETE')
                                <x-button type="submit" variant="ghost" class="py-2 text-danger-600 hover:bg-danger-50 hover:text-danger-700">Revogar</x-button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="card p-5" aria-labelledby="new-token-title">
            <h2 id="new-token-title" class="text-sm font-semibold text-ink-900">Novo token</h2>

            <form action="{{ route('team.tokens.store') }}" method="post" class="mt-5 space-y-4" novalidate>
                @csrf
                <x-input name="name" label="Nome da integração" maxlength="60" autocomplete="off" placeholder="Ex.: site de agendamento" />

                <fieldset @error('abilities') aria-invalid="true" aria-describedby="abilities-error" @enderror>
                    <legend class="field-label">Permissões</legend>
                    <div class="mt-2 space-y-2">
                        @foreach ($abilities as $value => $label)
                            <label class="flex items-start gap-2 text-sm text-ink-700">
                                <input type="checkbox" name="abilities[]" value="{{ $value }}" class="mt-0.5 size-4 rounded border-ink-300 text-brand-600" @checked(in_array($value, old('abilities', []), true))>
                                <span>{{ $label }} <span class="text-xs text-ink-500">({{ $value }})</span></span>
                            </label>
                        @endforeach
                    </div>
                    @error('abilities') <p id="abilities-error" class="field-error">{{ $message }}</p> @enderror
                    @error('abilities.*') <p class="field-error">{{ $message }}</p> @enderror
                </fieldset>

                <div>
                    <label for="expires_in_days" class="field-label">Validade</label>
                    <select id="expires_in_days" name="expires_in_days" class="field-input" @error('expires_in_days') aria-invalid="true" aria-describedby="@errorId('expires_in_days')" @enderror>
                        <option value="">Não expira</option>
                        @foreach ($expiryOptions as $days)
                            <option value="{{ $days }}" @selected((string) old('expires_in_days', '90') === (string) $days)>{{ $days }} dias</option>
                        @endforeach
                    </select>
                    @error('expires_in_days') <p id="@errorId('expires_in_days')" class="field-error">{{ $message }}</p> @enderror
                </div>

                <x-button type="submit" class="w-full">Criar token</x-button>
            </form>
        </section>
    </div>
</x-layouts.app>
