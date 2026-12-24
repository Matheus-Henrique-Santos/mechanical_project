<x-layouts.public :title="'Orçamento '.$quote->formattedNumber()" :workshop="$quote->workshop">
    @include('approval.partials.heading', [
        'badge' => \App\Enums\QuoteStatus::Draft->badgeClasses(),
        'label' => 'Em revisão',
    ])

    <div class="card mt-8 p-6 text-center sm:p-10">
        <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-brand-50 text-brand-600">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-6" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z" />
            </svg>
        </span>
        <h2 class="mt-5 text-lg font-semibold text-ink-900">A oficina está revisando este orçamento</h2>
        <p class="mx-auto mt-2 max-w-md text-sm text-ink-500" @if ($refusedAnswer ?? false) role="alert" @endif>
            @if ($refusedAnswer ?? false)
                Sua resposta não foi registrada.
            @endif
            Os valores podem mudar e, por enquanto, ele não aceita resposta. Se ainda precisar do serviço, fale com a oficina.
        </p>
        @if ($quote->workshop->formattedPhone())
            <x-button variant="secondary" :href="'tel:+55'.$quote->workshop->phone" class="mt-6">Ligar para {{ $quote->workshop->formattedPhone() }}</x-button>
        @endif
    </div>
</x-layouts.public>
