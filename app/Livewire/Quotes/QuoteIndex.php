<?php

namespace App\Livewire\Quotes;

use App\Enums\QuoteStatus;
use App\Exceptions\QuoteRuleViolation;
use App\Livewire\Concerns\ForgetsErrorsOfEditedFields;
use App\Models\Customer;
use App\Models\Quote;
use App\Models\User;
use App\Models\Vehicle;
use App\Quotes\QuoteBook;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Quotes of the workshop, newest first, and the "new quote" modal: pick the
 * customer, then one of their vehicles.
 */
class QuoteIndex extends Component
{
    use ForgetsErrorsOfEditedFields, WithPagination;

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    #[Url(as: 'situacao', except: '')]
    public string $status = '';

    public bool $showModal = false;

    public string $customerSearch = '';

    public ?int $customerId = null;

    public ?int $vehicleId = null;

    public string $validDays = '7';

    public string $notes = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        Gate::authorize('manage-quotes');

        $this->reset('customerSearch', 'customerId', 'vehicleId', 'validDays', 'notes');
        $this->resetErrorBag();
        $this->showModal = true;
    }

    public function chooseCustomer(int $id): void
    {
        Gate::authorize('manage-quotes');

        $customer = Customer::query()->with('vehicles')->findOrFail($id);
        $this->customerId = $customer->id;
        $this->customerSearch = $customer->name;
        // One car is the common case: pick it right away.
        $this->vehicleId = $customer->vehicles->count() === 1 ? $customer->vehicles->first()?->id : null;
    }

    public function save(QuoteBook $book): void
    {
        Gate::authorize('manage-quotes');

        $this->validate([
            'customerId' => ['required', 'integer'],
            'vehicleId' => ['required', 'integer'],
            'validDays' => ['required', 'integer', 'between:1,90'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'customerId.required' => 'Escolha o cliente.',
            'vehicleId.required' => 'Escolha o veículo.',
            'validDays.*' => 'Informe a validade em dias (de 1 a 90).',
            'notes.max' => 'Use no máximo :max caracteres.',
        ]);

        $customer = Customer::query()->findOrFail($this->customerId);
        $vehicle = Vehicle::query()->findOrFail($this->vehicleId);
        /** @var User $actor */
        $actor = auth()->user();

        try {
            $quote = $book->open($customer, $vehicle, (int) $this->validDays, $actor, $this->notes);
        } catch (QuoteRuleViolation $violation) {
            $this->addError('vehicleId', $violation->getMessage());

            return;
        }

        $this->redirectRoute('quotes.show', $quote);
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetErrorBag();
    }

    public function render(): View
    {
        $today = Carbon::today();

        $quotes = Quote::query()
            ->with(['customer', 'vehicle', 'items'])
            ->search($this->search)
            ->when($this->status !== '', fn (Builder $query) => match ($this->status) {
                QuoteStatus::Expired->value => $query->where('status', QuoteStatus::Sent)->whereDate('valid_until', '<', $today),
                QuoteStatus::Sent->value => $query->where('status', QuoteStatus::Sent)->whereDate('valid_until', '>=', $today),
                default => $query->where('status', QuoteStatus::tryFrom($this->status) ?? QuoteStatus::Draft),
            })
            ->latest('number')
            ->paginate(20);

        $customers = $this->showModal && $this->customerId === null && mb_strlen(trim($this->customerSearch)) >= 2
            ? Customer::query()->search($this->customerSearch)->orderBy('name')->limit(8)->get()
            : collect();

        return view('livewire.quotes.quote-index', [
            'quotes' => $quotes,
            'statuses' => QuoteStatus::cases(),
            'customers' => $customers,
            'vehicles' => $this->customerId !== null
                ? Vehicle::query()->where('customer_id', $this->customerId)->orderBy('plate')->get()
                : collect(),
        ]);
    }
}
