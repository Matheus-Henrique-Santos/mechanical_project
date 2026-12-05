<?php

namespace App\Livewire\ServiceOrders;

use App\Enums\ServiceOrderStatus;
use App\Exceptions\ServiceOrderRuleViolation;
use App\Livewire\Concerns\ShowsFeedback;
use App\Livewire\ServiceOrders\Concerns\MovesServiceOrders;
use App\Models\Customer;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\Vehicle;
use App\ServiceOrders\ServiceOrderDesk;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The yard: one column per status with the cars still in the shop, the cars
 * handed back today, and the walk-in check-in modal.
 */
class ServiceOrderBoard extends Component
{
    use MovesServiceOrders, ShowsFeedback;

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    public bool $showModal = false;

    public string $customerSearch = '';

    public ?int $customerId = null;

    public ?int $vehicleId = null;

    public string $complaint = '';

    public function move(ServiceOrderDesk $desk, int $orderId, string $target): void
    {
        $this->moveOrder($desk, $this->visibleOrder($orderId), $target);
    }

    public function create(): void
    {
        Gate::authorize('manage-service-orders');

        $this->reset('customerSearch', 'customerId', 'vehicleId', 'complaint');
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
    }

    public function save(ServiceOrderDesk $desk): void
    {
        Gate::authorize('manage-service-orders');

        $this->validate([
            'customerId' => ['required', 'integer'],
            'vehicleId' => ['required', 'integer'],
            'complaint' => ['nullable', 'string', 'max:2000'],
        ], [
            'customerId.required' => 'Escolha o cliente.',
            'vehicleId.required' => 'Escolha o veículo.',
            'complaint.max' => 'Use no máximo :max caracteres.',
        ]);

        $customer = Customer::query()->findOrFail($this->customerId);
        $vehicle = Vehicle::query()->findOrFail($this->vehicleId);
        /** @var User $actor */
        $actor = auth()->user();

        try {
            $order = $desk->openWalkIn($customer, $vehicle, $this->complaint, $actor);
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

        $delivered = ServiceOrder::query()
            ->visibleTo($user)
            ->with(['customer', 'vehicle'])
            ->where('status', ServiceOrderStatus::Delivered)
            ->where('delivered_at', '>=', Carbon::today())
            ->search($this->search)
            ->latest('delivered_at')
            ->get();

        $customers = $this->showModal && $this->customerId === null && mb_strlen(trim($this->customerSearch)) >= 2
            ? Customer::query()->search($this->customerSearch)->orderBy('name')->limit(8)->get()
            : collect();

        return view('livewire.service-orders.service-order-board', [
            'columns' => collect(ServiceOrderStatus::active())->map(fn (ServiceOrderStatus $status): array => [
                'status' => $status,
                'orders' => $orders->filter(fn (ServiceOrder $order): bool => $order->status === $status)->values(),
            ]),
            'moves' => $orders->mapWithKeys(fn (ServiceOrder $order): array => [$order->id => $this->movesFor($order)]),
            'delivered' => $delivered,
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
