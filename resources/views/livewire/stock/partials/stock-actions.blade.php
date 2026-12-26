{{-- Movements of one part, in the table and in the phone cards; each accessible name carries the part's code. --}}
@if ($part->active)
    <x-button variant="ghost" wire:click="open('entry', {{ $part->id }})" class="px-3 py-1.5">Entrada<span class="sr-only"> de {{ $part->sku }}</span></x-button>
@endif
<x-button variant="ghost" wire:click="open('exit', {{ $part->id }})" class="px-3 py-1.5">Saída<span class="sr-only"> de {{ $part->sku }}</span></x-button>
<x-button variant="ghost" wire:click="open('adjust', {{ $part->id }})" class="px-3 py-1.5">Ajustar<span class="sr-only"> {{ $part->sku }}</span></x-button>
<x-button variant="ghost" wire:click="open('history', {{ $part->id }})" class="px-3 py-1.5">Histórico<span class="sr-only"> de {{ $part->sku }}</span></x-button>
