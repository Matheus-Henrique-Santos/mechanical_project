<?php

namespace App\Livewire\Customers;

use App\Enums\CustomerType;
use App\Livewire\Concerns\ForgetsErrorsOfEditedFields;
use App\Livewire\Concerns\ShowsFeedback;
use App\Livewire\Forms\CustomerForm;
use App\Models\Customer;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The front desk's customer list: search by name, CPF/CNPJ or plate, register new
 * customers in a modal. Queries go through the workshop scope, so only this shop's
 * customers ever show up.
 */
class CustomerDirectory extends Component
{
    use ForgetsErrorsOfEditedFields, ShowsFeedback, WithPagination;

    public CustomerForm $form;

    public bool $showModal = false;

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    /** "O CPF informado não é válido." makes no sense under a CNPJ label. */
    public function updated(string $property): void
    {
        if ($property === 'form.type') {
            $this->resetErrorBag('form.document');
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        Gate::authorize('manage-customers');

        $this->form->blank();
        $this->showModal = true;
    }

    public function save(): void
    {
        Gate::authorize('manage-customers');

        $customer = $this->form->persist();

        $this->closeModal();
        $this->redirectRoute('customers.show', $customer);
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->form->blank();
    }

    public function render(): View
    {
        return view('livewire.customers.customer-directory', [
            'customers' => Customer::query()
                ->search($this->search)
                ->with(['vehicles' => fn ($query) => $query->orderBy('plate')])
                ->orderBy('name')
                ->paginate(15),
            'types' => CustomerType::options(),
            'canManage' => Gate::allows('manage-customers'),
        ]);
    }
}
