{{-- Editar / Desativar of a catalog item (service or part), in the table and in the phone cards. The item's name goes into each button's accessible name: a list of "Editar" buttons says nothing to a screen reader. --}}
<x-button variant="ghost" wire:click="edit({{ $item->id }})" class="px-3 py-1.5">Editar<span class="sr-only"> {{ $item->name }}</span></x-button>
<x-button :variant="$item->active ? 'danger-ghost' : 'ghost'" wire:click="toggleActive({{ $item->id }})" class="px-3 py-1.5">{{ $item->active ? 'Desativar' : 'Reativar' }}<span class="sr-only"> {{ $item->name }}</span></x-button>
