{{-- Pagination of every list. Inside Livewire the wire:click handlers take over; without JavaScript the links still work. --}}
@if ($paginator->hasPages())
    @php($pageName = $paginator->getPageName())
    @php($box = 'inline-flex min-h-10 min-w-10 items-center justify-center rounded-xl px-3 text-sm font-medium transition')
    @php($link = $box.' border border-ink-200 bg-white text-ink-700 hover:bg-ink-50 focus-visible:ring-4 focus-visible:ring-brand-200 focus-visible:outline-none')
    <nav class="flex flex-wrap items-center justify-between gap-3" aria-label="Paginação">
        <p class="text-sm text-ink-500">
            Mostrando {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} de {{ $paginator->total() }}
        </p>
        <ul class="flex flex-wrap items-center gap-1.5">
            <li>
                @if ($paginator->onFirstPage())
                    <span aria-disabled="true" class="{{ $box }} text-ink-500">Anterior</span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $link }}"
                       wire:click.prevent="previousPage('{{ $pageName }}')">Anterior</a>
                @endif
            </li>
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span aria-hidden="true" class="px-1 text-ink-500">{{ $element }}</span></li>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li wire:key="paginator-{{ $pageName }}-{{ $page }}">
                            @if ($page == $paginator->currentPage())
                                <span aria-current="page" class="{{ $box }} bg-brand-600 text-white">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" aria-label="Página {{ $page }}" class="{{ $link }}"
                                   wire:click.prevent="gotoPage({{ $page }}, '{{ $pageName }}')">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach
            <li>
                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $link }}"
                       wire:click.prevent="nextPage('{{ $pageName }}')">Próxima</a>
                @else
                    <span aria-disabled="true" class="{{ $box }} text-ink-500">Próxima</span>
                @endif
            </li>
        </ul>
    </nav>
@endif
