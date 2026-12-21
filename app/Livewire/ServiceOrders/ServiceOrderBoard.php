<?php

namespace App\Livewire\ServiceOrders;

use App\Enums\ServiceOrderStatus;
use App\Exceptions\MileageWentBackwards;
use App\Exceptions\ServiceOrderRuleViolation;
use App\Livewire\Concerns\ForgetsErrorsOfEditedFields;
use App\Livewire\Concerns\ShowsFeedback;
use App\Livewire\ServiceOrders\Concerns\MovesServiceOrders;
use App\Models\Customer;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\Vehicle;
use App\ServiceOrders\ServiceOrderDesk;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The yard: one column per status with the cars still in the shop, the cars handed
 * back today, the ones that left owing money, and the walk-in check-in modal. A
 * search also reaches the orders closed on other days.
 */
class ServiceOrderBoard extends Component
{
    use ForgetsErrorsOfEditedFields, MovesServiceOrders, ShowsFeedback;

    /** A search lists this many closed orders at most, newest first. */
    public const CLOSED_LIMIT = 20;

    /** Delivered orders still owing, oldest first. */
    public const OWING_LIMIT = 30;

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    public bool $showModal = false;

    public string $customerSearch = '';

    public ?int $customerId = null;

    public ?int $vehicleId = null;

    public string $complaint = '';

    public string $mileage = '';

    public bool $confirmDecrease = false;

    public ?string $mileageWarning = null;

    /** Within a request: the chosen car gives way to another (see updatingVehicleId). */
    private bool $carReplaced = false;

    public function move(ServiceOrderDesk $desk, int $orderId, string $target): void
    {
        $this->moveOrder($desk, $this->visibleOrder($orderId), $target);
    }

    public function create(): void
    {
        Gate::authorize('manage-service-orders');

        $this->reset('customerSearch', 'customerId', 'vehicleId', 'complaint', 'mileage', 'confirmDecrease', 'mileageWarning');
        $this->resetErrorBag();
        $this->showModal = true;
    }

    public function chooseCustomer(int $id): void
    {
        Gate::authorize('manage-service-orders');

        $customer = Customer::query()->with('vehicles')->findOrFail($id);
        $this->customerId = $customer->id;
        $this->customerSearch = $customer->name;
        $this->vehicleId = $customer->vehicles->count() === 1 ? $customer->vehicles->first()?->id : null;
        $this->resetErrorBag($this->vehicleId !== null ? ['customerId', 'vehicleId'] : 'customerId');
    }

    /**
     * Another car: the reading was of the previous one. Typed before any car was chosen, it stays.
     * Only noted here: typed before the change, the reading arrives in this same request, after the car.
     */
    public function updatingVehicleId(mixed $value): void
    {
        $this->carReplaced = $this->vehicleId !== null && $this->vehicleId !== (int) $value;
    }

    /** The warning and its confirmation were about another car or another reading. */
    public function updated(string $property): void
    {
        if ($property === 'customerId' || ($this->carReplaced && in_array($property, ['vehicleId', 'mileage'], true))) {
            $this->reset('mileage');
        }

        if (in_array($property, ['vehicleId', 'customerId', 'mileage'], true)) {
            $this->reset('confirmDecrease', 'mileageWarning');
        }
    }

    public function save(ServiceOrderDesk $desk): void
    {
        Gate::authorize('manage-service-orders');

        $this->validate([
            'customerId' => ['required', 'integer'],
            'vehicleId' => ['required', 'integer'],
            'mileage' => ['nullable', 'integer', 'between:0,2000000'],
            'complaint' => ['nullable', 'string', 'max:2000'],
        ], [
            'customerId.required' => 'Escolha o cliente.',
            'vehicleId.required' => 'Escolha o veículo.',
            'mileage.between' => 'Informe uma quilometragem de 0 a 2.000.000 km.',
            'mileage.*' => 'Informe a quilometragem em números inteiros.',
            'complaint.max' => 'Use no máximo :max caracteres.',
        ]);

        $customer = Customer::query()->findOrFail($this->customerId);
        $vehicle = Vehicle::query()->findOrFail($this->vehicleId);
        /** @var User $actor */
        $actor = auth()->user();

        try {
            $order = $desk->openWalkIn($customer, $vehicle, $this->complaint, $actor, trim($this->mileage) === '' ? null : (int) $this->mileage, $this->confirmDecrease);
        } catch (MileageWentBackwards $backwards) {
            $this->mileageWarning = $backwards->getMessage();

            return;
        } catch (ServiceOrderRuleViolation $violation) {
            $this->addError('vehicleId', $violation->getMessage());

            return;
        }

        $this->redirectRoute('service-orders.show', $order);
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetErrorBag();
    }

    public function render(): View
    {
        /** @var User $user */
        $user = auth()->user();

        $orders = ServiceOrder::query()
            ->visibleTo($user)
            ->with(['customer', 'vehicle', 'mechanic', 'items'])
            ->whereIn('status', ServiceOrderStatus::active())
            ->search($this->search)
            ->orderBy('number')
            ->get();

        $searching = trim($this->search) !== '';

        $owing = $user->can('receive-payments')
            ? ServiceOrder::query()
                ->deliveredWithBalance()
                ->search($this->search)
                ->with(['customer', 'vehicle', 'items'])
                ->withSum('payments', 'amount')
                ->orderBy('delivered_at')
                ->limit(self::OWING_LIMIT + 1)
                ->get()
            : new Collection;

        $closed = ServiceOrder::query()
            ->visibleTo($user)
            ->with(['customer', 'vehicle'])
            ->search($this->search)
            ->when($searching, fn (Builder $query) => $query->whereKeyNot($owing->take(self::OWING_LIMIT)->modelKeys()))
            ->when(
                $searching,
                fn (Builder $query) => $query->whereIn('status', [ServiceOrderStatus::Delivered, ServiceOrderStatus::Cancelled])->orderByDesc('number')->limit(self::CLOSED_LIMIT + 1),
                fn (Builder $query) => $query->where('status', ServiceOrderStatus::Delivered)->where('delivered_at', '>=', Carbon::today())->latest('delivered_at'),
            )
            ->get();

        $customers = $this->showModal && $this->customerId === null && mb_strlen(trim($this->customerSearch)) >= 2
            ? Customer::query()->search($this->customerSearch)->orderBy('name')->limit(8)->get()
            : collect();

        return view('livewire.service-orders.service-order-board', [
            'columns' => collect(ServiceOrderStatus::active())->map(fn (ServiceOrderStatus $status): array => [
                'status' => $status,
                'orders' => $orders->filter(fn (ServiceOrder $order): bool => $order->status === $status)->values(),
            ])
                // Searching: four empty columns would push what was found off a phone's screen.
                ->reject(fn (array $column): bool => $searching && $column['orders']->isEmpty()),
            'moves' => $orders->mapWithKeys(fn (ServiceOrder $order): array => [$order->id => $this->movesFor($order)]),
            'searching' => $searching,
            'closed' => $searching ? $closed->take(self::CLOSED_LIMIT) : $closed,
            'moreClosed' => $searching && $closed->count() > self::CLOSED_LIMIT,
            'owing' => $owing->take(self::OWING_LIMIT)->map(fn (ServiceOrder $order): array => [
                'order' => $order,
                'balance' => $order->totals()->total()->subtract(Money::fromCents((int) $order->getAttribute('payments_sum_amount'))),
            ]),
            'moreOwing' => $owing->count() > self::OWING_LIMIT,
            'customers' => $customers,
            'vehicles' => $this->customerId !== null
                ? Vehicle::query()->where('customer_id', $this->customerId)->orderBy('plate')->get()
                : collect(),
        ]);
    }

    private function visibleOrder(int $id): ServiceOrder
    {
        /** @var User $user */
        $user = auth()->user();

        return ServiceOrder::query()->visibleTo($user)->findOrFail($id);
    }
}
