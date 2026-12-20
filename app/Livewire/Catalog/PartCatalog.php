<?php

namespace App\Livewire\Catalog;

use App\Enums\PartUnit;
use App\Livewire\Concerns\ForgetsErrorsOfEditedFields;
use App\Livewire\Concerns\ShowsFeedback;
use App\Livewire\Forms\PartForm;
use App\Models\Part;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Parts with cost, price and margin. Mechanics look parts up by SKU or name to know
 * what to ask for, but costs and margins stay with owners and advisors.
 */
class PartCatalog extends Component
{
    use ForgetsErrorsOfEditedFields, ShowsFeedback, WithPagination;

    public PartForm $form;

    public bool $showModal = false;

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    #[Url(as: 'inativas', except: false)]
    public bool $showInactive = false;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedShowInactive(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        Gate::authorize('manage-catalog');

        $this->form->blank();
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        Gate::authorize('manage-catalog');

        $this->form->edit(Part::query()->findOrFail($id));
        $this->showModal = true;
    }

    public function save(): void
    {
        Gate::authorize('manage-catalog');

        $isNew = $this->form->part === null;
        $part = $this->form->persist();

        $this->closeModal();
        $this->say($isNew ? "Peça {$part->sku} adicionada ao catálogo." : "Peça {$part->sku} atualizada.");
    }

    public function toggleActive(int $id): void
    {
        Gate::authorize('manage-catalog');

        $part = Part::query()->findOrFail($id);
        $part->active = ! $part->active;
        $part->save();

        $this->say($part->active
            ? "Peça {$part->sku} reativada."
            : "Peça {$part->sku} desativada: some dos novos orçamentos, mas continua no histórico.");
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->form->blank();
    }

    public function render(): View
    {
        $canManage = Gate::allows('manage-catalog');

        return view('livewire.catalog.part-catalog', [
            'parts' => Part::query()
                ->search($this->search)
                ->unless($this->showInactive, fn ($query) => $query->where('active', true))
                ->orderByDesc('active')
                ->orderBy('name')
                ->orderBy('sku')
                ->paginate(20),
            'units' => PartUnit::options(),
            'canManage' => $canManage,
            // Costs and margins are business data: mechanics only see what the customer pays.
            'showCosts' => $canManage,
            'margin' => $this->showModal ? $this->form->previewMargin() : null,
        ]);
    }
}
