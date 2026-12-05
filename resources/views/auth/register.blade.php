<x-layouts.guest title="Cadastrar oficina">
    <h1 class="text-2xl font-semibold tracking-tight text-ink-900">Cadastre a sua oficina</h1>
    <p class="mt-2 text-sm text-ink-500">
        Já tem conta?
        <a href="{{ route('login') }}" class="font-semibold text-brand-600 hover:text-brand-700">Entrar</a>.
    </p>

    <form method="POST" action="{{ route('register.store') }}" class="mt-8 space-y-5" novalidate>
        @csrf

        <fieldset class="space-y-5">
            <legend class="text-xs font-semibold tracking-wide text-ink-500 uppercase">Oficina</legend>
            <x-input name="workshop_name" label="Nome da oficina" autocomplete="organization" autofocus required />
            <div class="grid gap-5 sm:grid-cols-2">
                <x-input name="cnpj" label="CNPJ (opcional)" inputmode="text" placeholder="00.000.000/0000-00" />
                <x-input name="phone" type="tel" label="Telefone (opcional)" autocomplete="tel" placeholder="(11) 98765-4321" />
            </div>
        </fieldset>

        <fieldset class="space-y-5 border-t border-ink-200/70 pt-5">
            <legend class="text-xs font-semibold tracking-wide text-ink-500 uppercase">Seus dados de acesso</legend>
            <x-input name="name" label="Seu nome" autocomplete="name" required />
            <x-input name="email" type="email" label="E-mail" autocomplete="email" required />
            <x-input name="password" type="password" label="Senha" autocomplete="new-password" required />
            <p class="-mt-3 text-xs text-ink-500">Mínimo de 8 caracteres, com letras e números.</p>
            <x-input name="password_confirmation" type="password" label="Confirme a senha" autocomplete="new-password" required />
        </fieldset>

        <x-button type="submit" class="w-full">Cadastrar oficina</x-button>
    </form>
</x-layouts.guest>
