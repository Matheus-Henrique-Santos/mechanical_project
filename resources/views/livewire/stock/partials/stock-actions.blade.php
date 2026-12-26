{{-- Movements of one part, in the table and in the phone cards; each accessible name carries the part's code, and
     $size makes the buttons taller on a phone. --}}
@if ($part->active)
    <x-button variant="ghost" wire:click="open('entry', {{ $part->id }})" class="px-3 {{ $size }}">Entrada<span class="sr-only"> de {{ $part->sku }}</span></x-button>
@endif
<x-button variant="ghost" wire:click="open('exit', {{ $part->id }})" class="px-3 {{ $size }}">Saída<span class="sr-only"> de {{ $part->sku }}</span></x-button>
<x-button variant="ghost" wire:click="open('adjust', {{ $part->id }})" class="px-3 {{ $size }}">Ajustar<span class="sr-only"> {{ $part->sku }}</span></x-button>
<x-button variant="ghost" wire:click="open('history', {{ $part->id }})" class="px-3 {{ $size }}">Histórico<span class="sr-only"> de {{ $part->sku }}</span></x-button>
