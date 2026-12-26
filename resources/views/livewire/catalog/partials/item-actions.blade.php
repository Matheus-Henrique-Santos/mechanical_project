{{-- Editar / Desativar of a catalog item (service or part), in the table and in the phone cards. $label goes into each
     button's accessible name (a list of "Editar" buttons says nothing to a screen reader); $size is taller on a phone. --}}
<x-button variant="ghost" wire:click="edit({{ $item->id }})" class="px-3 {{ $size }}">Editar<span class="sr-only"> {{ $label }}</span></x-button>
<x-button :variant="$item->active ? 'danger-ghost' : 'ghost'" wire:click="toggleActive({{ $item->id }})" class="px-3 {{ $size }}">{{ $item->active ? 'Desativar' : 'Reativar' }}<span class="sr-only"> {{ $label }}</span></x-button>
