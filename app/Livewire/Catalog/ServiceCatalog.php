<?php

namespace App\Livewire\Catalog;

use App\Livewire\Concerns\ForgetsErrorsOfEditedFields;
use App\Livewire\Concerns\ShowsFeedback;
use App\Livewire\Forms\ServiceForm;
use App\Models\Service;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The labour price list. Services are deactivated, never deleted, because quotes and
 * service orders keep pointing at them.
 */
class ServiceCatalog extends Component
{
    use ForgetsErrorsOfEditedFields, ShowsFeedback, WithPagination;

    public ServiceForm $form;

    public bool $showModal = false;

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    #[Url(as: 'inativos', except: false)]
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

        $this->form->edit(Service::query()->findOrFail($id));
        $this->showModal = true;
    }

    public function save(): void
    {
        Gate::authorize('manage-catalog');

        $isNew = $this->form->service === null;
        $service = $this->form->persist();

        $this->closeModal();
        $this->say($isNew ? "Serviço \"{$service->name}\" adicionado ao catálogo." : "Serviço \"{$service->name}\" atualizado.");
    }

    public function toggleActive(int $id): void
    {
        Gate::authorize('manage-catalog');

        $service = Service::query()->findOrFail($id);
        $service->active = ! $service->active;
        $service->save();

        $this->say($service->active
            ? "Serviço \"{$service->name}\" reativado."
            : "Serviço \"{$service->name}\" desativado: some dos novos orçamentos, mas continua no histórico.");
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->form->blank();
    }

    public function render(): View
    {
        return view('livewire.catalog.service-catalog', [
            'services' => Service::query()
                ->search($this->search)
                ->unless($this->showInactive, fn ($query) => $query->where('active', true))
                ->orderByDesc('active')
                ->orderBy('name')
                ->paginate(20),
            'canManage' => Gate::allows('manage-catalog'),
        ]);
    }
}
