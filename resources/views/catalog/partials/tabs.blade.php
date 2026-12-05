<nav class="mb-6 inline-flex rounded-2xl bg-ink-100 p-1" aria-label="Catálogo">
    @foreach (['catalog.services' => 'Serviços', 'catalog.parts' => 'Peças'] as $route => $label)
        @php($active = request()->routeIs($route))
        <a href="{{ route($route) }}"
           @if ($active) aria-current="page" @endif
           @class([
               'rounded-xl px-4 py-2 text-sm font-semibold transition',
               'bg-white text-brand-700 shadow-sm' => $active,
               'text-ink-600 hover:text-ink-900' => ! $active,
           ])>{{ $label }}</a>
    @endforeach
</nav>
