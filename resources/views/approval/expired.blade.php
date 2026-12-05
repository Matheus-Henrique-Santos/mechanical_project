<x-layouts.public :title="'Orçamento '.$quote->formattedNumber()" :workshop="$quote->workshop">
    @include('approval.partials.heading', [
        'badge' => \App\Enums\QuoteStatus::Expired->badgeClasses(),
        'label' => \App\Enums\QuoteStatus::Expired->label(),
    ])

    <div class="card mt-8 p-6 text-center sm:p-10">
        <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-accent-50 text-accent-600">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-6" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l2.5 2.5M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
        </span>
        <h2 class="mt-5 text-lg font-semibold text-ink-900">Este orçamento venceu em {{ $quote->valid_until->format('d/m/Y') }}</h2>
        <p class="mx-auto mt-2 max-w-md text-sm text-ink-500">
            Preços de peças e serviços mudam com o tempo. Peça à oficina um orçamento atualizado.
        </p>
        @if ($quote->workshop->formattedPhone())
            <x-button variant="secondary" :href="'tel:+55'.$quote->workshop->phone" class="mt-6">Ligar para {{ $quote->workshop->formattedPhone() }}</x-button>
        @endif
    </div>
</x-layouts.public>
