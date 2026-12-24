<x-layouts.public :title="'Orçamento '.$quote->formattedNumber()" :workshop="$quote->workshop">
    @include('approval.partials.heading', [
        'badge' => 'bg-brand-50 text-brand-700',
        'label' => 'Aguardando sua resposta',
    ])

    <p class="mt-6 text-sm text-ink-600">
        Confira os itens e marque o que você aprova. Os itens recusados não serão feitos nem cobrados.
        Este orçamento vale até <strong class="font-semibold text-ink-900">{{ $quote->valid_until->format('d/m/Y') }}</strong>.
    </p>

    @error('items')
        <div role="alert" class="mt-6 rounded-xl border border-danger-100 bg-danger-50 px-4 py-3 text-sm font-medium text-danger-700">{{ $message }}</div>
    @enderror

    <form action="{{ $action }}" method="POST" class="mt-6 space-y-6" data-quote-answer>
        @csrf

        <ul class="space-y-3">
            @foreach ($quote->items as $item)
                <li class="card p-4 sm:p-5" data-line data-cents="{{ $item->net()->cents }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-medium text-ink-900">{{ $item->description }}</p>
                            <p class="mt-0.5 text-xs text-ink-500">
                                {{ $item->kind->label() }} · {{ $item->quantity->format() }} × {{ $item->unit_price->format() }}
                                @unless ($item->discount->isZero())
                                    · desconto de {{ $item->discount->format() }}
                                @endunless
                            </p>
                        </div>
                        <p class="text-right font-semibold text-ink-900 tabular-nums">{{ $item->net()->format() }}</p>
                    </div>

                    <fieldset class="mt-4">
                        <legend class="sr-only">Resposta para {{ $item->description }}</legend>
                        <div class="grid grid-cols-2 gap-2 sm:inline-grid sm:w-80">
                            <label class="cursor-pointer rounded-xl border border-ink-200 px-3 py-2 text-center text-sm font-semibold text-ink-600 transition has-checked:border-success-600 has-checked:bg-success-50 has-checked:text-success-700 has-focus-visible:ring-4 has-focus-visible:ring-success-100">
                                <input type="radio" class="sr-only" name="items[{{ $item->id }}]" value="approve" @checked(old("items.{$item->id}", 'approve') === 'approve')>
                                Aprovar
                            </label>
                            <label class="cursor-pointer rounded-xl border border-ink-200 px-3 py-2 text-center text-sm font-semibold text-ink-600 transition has-checked:border-danger-600 has-checked:bg-danger-50 has-checked:text-danger-700 has-focus-visible:ring-4 has-focus-visible:ring-danger-100">
                                <input type="radio" class="sr-only" name="items[{{ $item->id }}]" value="reject" @checked(old("items.{$item->id}") === 'reject')>
                                Recusar
                            </label>
                        </div>
                    </fieldset>
                </li>
            @endforeach
        </ul>

        <section class="card p-5" aria-labelledby="totals-title">
            <h2 id="totals-title" class="text-sm font-semibold text-ink-900">Resumo</h2>
            <dl class="mt-4 space-y-2 text-sm">
                <div class="flex justify-between"><dt class="text-ink-500">Itens</dt><dd class="tabular-nums">{{ $totals->subtotal()->format() }}</dd></div>
                @unless ($totals->discount->isZero())
                    <div class="flex justify-between">
                        <dt class="text-ink-500">Desconto da oficina <span class="text-xs text-ink-500">(proporcional aos itens aprovados)</span></dt>
                        <dd class="text-danger-700 tabular-nums">-{{ $totals->discount->format() }}</dd>
                    </div>
                @endunless
                <div class="flex justify-between border-t border-ink-200 pt-3 text-base font-semibold text-ink-900">
                    <dt>Total do orçamento</dt><dd class="tabular-nums">{{ $totals->total()->format() }}</dd>
                </div>
                <div class="hidden justify-between text-base font-semibold text-success-700" data-approved-row>
                    <dt>Total aprovado</dt>
                    <dd class="tabular-nums" data-approved-total data-subtotal="{{ $totals->subtotal()->cents }}" data-discount="{{ $totals->discount->cents }}"></dd>
                </div>
            </dl>

            <p class="mt-5 text-xs text-ink-500">
                Ao enviar, registramos a data, o horário e o endereço de onde a resposta foi dada. Depois de enviada, ela não pode ser alterada.
            </p>
            <x-button type="submit" class="mt-4 w-full sm:w-auto">Enviar resposta</x-button>
        </section>
    </form>

    <script>
        (() => {
            const form = document.querySelector('[data-quote-answer]');
            const output = form?.querySelector('[data-approved-total]');
            if (!form || !output) return;

            const subtotal = Number(output.dataset.subtotal);
            const discount = Number(output.dataset.discount);
            const money = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

            const update = () => {
                let approved = 0;
                form.querySelectorAll('[data-line]').forEach((line) => {
                    if (line.querySelector('input[value="approve"]:checked')) approved += Number(line.dataset.cents);
                });
                // Same rule as the server: the discount follows the approved share of the subtotal.
                const share = subtotal === 0 ? 0 : Math.round((discount * approved) / subtotal);
                output.textContent = money.format((approved - share) / 100);
                output.parentElement.classList.replace('hidden', 'flex');
            };

            form.addEventListener('change', update);
            update();
        })();
    </script>
    @if ($viewedUrl)
        <script>
            fetch(@js($viewedUrl), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': @js(csrf_token()), Accept: 'application/json' },
                credentials: 'same-origin',
                keepalive: true,
            }).catch(() => {});
        </script>
    @endif
</x-layouts.public>
