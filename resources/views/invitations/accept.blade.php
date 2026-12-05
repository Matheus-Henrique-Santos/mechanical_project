<x-layouts.guest title="Aceitar convite">
    <p class="text-sm font-semibold text-brand-600">{{ $invitation->workshop->name }}</p>
    <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Entre para a equipe</h1>
    <p class="mt-2 text-sm text-ink-500">
        Você foi convidado(a) como <x-role-badge :role="$invitation->role" />. Crie a sua senha para começar.
    </p>

    <form action="{{ $action }}" method="POST" class="mt-8 space-y-5" novalidate>
        @csrf

        <div>
            <label for="invited-email" class="field-label">E-mail</label>
            <input id="invited-email" type="email" value="{{ $invitation->email }}" class="field-input bg-ink-50 text-ink-500" disabled>
        </div>
        <x-input name="name" label="Seu nome" autocomplete="name" autofocus required />
        <x-input name="password" type="password" label="Senha" autocomplete="new-password" required />
        <p class="-mt-3 text-xs text-ink-500">Mínimo de 8 caracteres, com letras e números.</p>
        <x-input name="password_confirmation" type="password" label="Confirme a senha" autocomplete="new-password" required />

        <x-button type="submit" class="w-full">Aceitar convite</x-button>
    </form>
</x-layouts.guest>
