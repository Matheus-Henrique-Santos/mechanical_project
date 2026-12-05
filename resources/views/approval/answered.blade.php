<x-layouts.public :title="'Orçamento '.$quote->formattedNumber()" :workshop="$quote->workshop">
    @php($partial = $quote->isPartiallyApproved())

    @include('approval.partials.heading', [
        'badge' => $quote->status->badgeClasses(),
        'label' => $partial ? 'Aprovado em parte' : $quote->status->label(),
    ])

    @if (session('status'))
        <div role="status" class="mt-6 rounded-xl border border-success-100 bg-success-50 px-4 py-3 text-sm font-medium text-success-700">{{ session('status') }}</div>
    @endif

    <div class="card mt-6 flex items-start gap-4 p-5">
        <span @class([
            'grid size-11 shrink-0 place-items-center rounded-2xl',
            'bg-success-50 text-success-600' => $quote->status === \App\Enums\QuoteStatus::Approved,
            'bg-danger-50 text-danger-600' => $quote->status !== \App\Enums\QuoteStatus::Approved,
        ])>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-6" aria-hidden="true">
                @if ($quote->status === \App\Enums\QuoteStatus::Approved)
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                @else
                    <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" />
                @endif
            </svg>
        </span>
        <div>
            <p class="font-semibold text-ink-900">
                {{ $quote->status === \App\Enums\QuoteStatus::Approved ? 'Resposta recebida. A oficina já foi avisada.' : 'Orçamento recusado. A oficina já foi avisada.' }}
            </p>
            <p class="mt-1 text-sm text-ink-500">Respondido em {{ $quote->decided_at?->format('d/m/Y') }} às {{ $quote->decided_at?->format('H:i') }}. Para mudar algo, fale com a oficina.</p>
        </div>
    </div>

    <section class="card mt-6 overflow-hidden" aria-labelledby="items-title">
        <h2 id="items-title" class="border-b border-ink-200/70 px-5 py-3.5 text-sm font-semibold text-ink-900">Itens</h2>
        <ul class="divide-y divide-ink-200/70">
            @foreach ($quote->items as $item)
                <li class="flex items-center justify-between gap-4 px-5 py-3 text-sm">
                    <div class="min-w-0">
                        <p @class(['font-medium', 'text-ink-900' => $item->approved, 'text-ink-400 line-through' => ! $item->approved])>{{ $item->description }}</p>
                        <p class="text-xs {{ $item->approved ? 'text-success-700' : 'text-danger-700' }}">{{ $item->approved ? 'Aprovado' : 'Recusado' }}</p>
                    </div>
                    <p @class(['tabular-nums', 'font-semibold text-ink-900' => $item->approved, 'text-ink-400' => ! $item->approved])>{{ $item->net()->format() }}</p>
                </li>
            @endforeach
        </ul>
        <dl class="space-y-2 border-t border-ink-200 bg-ink-50 px-5 py-4 text-sm">
            @unless ($totals->discount->isZero())
                <div class="flex justify-between"><dt class="text-ink-500">Desconto da oficina</dt><dd class="text-danger-700 tabular-nums">-{{ $totals->discount->format() }}</dd></div>
            @endunless
            <div class="flex justify-between text-base font-semibold text-ink-900"><dt>Total aprovado</dt><dd class="tabular-nums">{{ $totals->total()->format() }}</dd></div>
        </dl>
    </section>
</x-layouts.public>
