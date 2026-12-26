{{-- Why a part's balance needs a look, under the balance in the table and in the phone cards. --}}
@if (! $part->active)
    <span class="mt-1 block"><span class="rounded-full bg-ink-100 px-2 py-0.5 text-xs font-semibold text-ink-700">Fora do catálogo</span></span>
@elseif ($level->balance->isZero())
    <span class="mt-1 block"><span class="rounded-full bg-danger-50 px-2 py-0.5 text-xs font-semibold text-danger-700">Zerado</span></span>
@elseif ($below)
    <span class="mt-1 block"><span class="rounded-full bg-accent-50 px-2 py-0.5 text-xs font-semibold text-accent-700">Abaixo do mínimo</span></span>
@endif
