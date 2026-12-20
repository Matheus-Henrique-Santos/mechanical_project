<?php

namespace App\Livewire\ServiceOrders;

use App\Enums\ServiceOrderStatus;
use App\Exceptions\BookingRuleViolation;
use App\Exceptions\MileageWentBackwards;
use App\Exceptions\ServiceOrderRuleViolation;
use App\Exceptions\StockRuleViolation;
use App\Livewire\Concerns\ShowsFeedback;
use App\Livewire\ServiceOrders\Concerns\MovesServiceOrders;
use App\Models\Part;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Payments\Cashier;
use App\ServiceOrders\ServiceOrderDesk;
use App\Support\Quantity;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * One order: its lines and their stock situation, the mechanic in charge, the
 * timeline and the status buttons. Every change goes through ServiceOrderDesk.
 */
class ServiceOrderDetail extends Component
{
    use MovesServiceOrders, ShowsFeedback;

    /** The catalog picker lists this many at most: the search narrows it down. */
    public const CATALOG_OPTIONS = 50;

    #[Locked]
    public ServiceOrder $order;

    public string $mechanicId = '';

    public string $kind = 'service';

    public string $catalogId = '';

    public string $catalogSearch = '';

    public string $quantity = '1';

    public bool $showCancel = false;

    public string $cancelReason = '';

    public bool $showMileage = false;

    public string $mileage = '';

    public bool $confirmDecrease = false;

    public ?string $mileageWarning = null;

    public function mount(): void
    {
        Gate::authorize('view-service-order', $this->order);

        $this->mechanicId = (string) ($this->order->mechanic_id ?? '');
    }

    public function updatedKind(): void
    {
        $this->reset('catalogId', 'quantity', 'catalogSearch');
        $this->resetErrorBag();
    }

    public function updatedCatalogSearch(): void
    {
        $this->reset('catalogId');
    }

    public function move(ServiceOrderDesk $desk, string $target, bool $withBalance = false): void
    {
        $this->moveOrder($desk, $this->order, $target, $withBalance);
    }

    /** The payments card below changed what is owed: re-render the delivery buttons. */
    #[On('payment-recorded')]
    public function paymentRecorded(): void
    {
        $this->order->refresh();
    }

    public function assign(ServiceOrderDesk $desk): void
    {
        Gate::authorize('manage-service-orders');

        $mechanic = null;

        if ($this->mechanicId !== '') {
            $mechanic = ctype_digit($this->mechanicId)
                ? User::query()->where('workshop_id', $this->order->workshop_id)->find((int) $this->mechanicId)
                : null;

            if ($mechanic === null) {
                $this->complain(ServiceOrderRuleViolation::invalidMechanic()->getMessage());

                return;
            }
        }

        $this->attempt(fn () => $desk->assign($this->order, $mechanic), $mechanic !== null ? "OS entregue a {$mechanic->name}." : 'OS sem mecânico responsável.');
    }

    public function addItem(ServiceOrderDesk $desk): void
    {
        Gate::authorize('manage-service-orders');

        $quantity = Quantity::tryParse($this->quantity);

        if ($this->catalogId === '' || ! ctype_digit($this->catalogId)) {
            $this->addError('catalogId', $this->kind === 'part' ? 'Escolha a peça.' : 'Escolha o serviço.');

            return;
        }

        if ($quantity === null) {
            $this->addError('quantity', 'Informe a quantidade como 1 ou 2,5.');

            return;
        }

        $this->attempt(function () use ($desk, $quantity): void {
            if ($this->kind === 'part') {
                $desk->addPart($this->order, Part::query()->findOrFail((int) $this->catalogId), $quantity);
            } else {
                $desk->addService($this->order, Service::query()->findOrFail((int) $this->catalogId), $quantity);
            }
        }, 'Item adicionado.');

        $this->reset('catalogId', 'quantity', 'catalogSearch');
    }

    public function removeItem(ServiceOrderDesk $desk, int $itemId): void
    {
        Gate::authorize('manage-service-orders');

        $issued = $this->order->items->firstWhere('id', $itemId)?->isIssued() ?? false;

        /** @var User $user */
        $user = auth()->user();

        $this->attempt(fn () => $desk->removeItem($this->order, $itemId, $user), $issued ? 'Item removido e peça devolvida ao estoque.' : 'Item removido.');
    }

    public function openCancel(): void
    {
        Gate::authorize('manage-service-orders');

        $this->resetErrorBag();
        $this->cancelReason = '';
        $this->showCancel = true;
    }

    public function openMileage(): void
    {
        Gate::authorize('manage-service-orders');

        $this->closeModal();
        $this->showMileage = true;
    }

    /** A confirmation is about the reading on screen: another number asks again. */
    public function updatedMileage(): void
    {
        $this->reset('confirmDecrease', 'mileageWarning');
    }

    public function saveMileage(ServiceOrderDesk $desk): void
    {
        Gate::authorize('manage-service-orders');

        $this->validate(
            ['mileage' => ['required', 'integer', 'between:0,2000000']],
            [
                'mileage.between' => 'Informe uma quilometragem de 0 a 2.000.000 km.',
                'mileage.*' => 'Informe a quilometragem em números inteiros.',
            ],
        );

        try {
            $desk->recordMileage($this->order, (int) $this->mileage, $this->confirmDecrease);
        } catch (MileageWentBackwards $backwards) {
            $this->mileageWarning = $backwards->getMessage();

            return;
        } catch (ServiceOrderRuleViolation $violation) {
            $this->closeModal();
            $this->complain($violation->getMessage());

            return;
        }

        $this->closeModal();
        $this->say('Quilometragem registrada: '.number_format((int) $this->order->mileage, 0, ',', '.').' km.');
    }

    public function closeModal(): void
    {
        $this->showCancel = false;
        $this->cancelReason = '';
        $this->reset('showMileage', 'mileage', 'confirmDecrease', 'mileageWarning');
        $this->resetErrorBag();
    }

    public function cancelOrder(ServiceOrderDesk $desk): void
    {
        Gate::authorize('manage-service-orders');

        $this->validate(
            ['cancelReason' => ['required', 'string', 'max:500']],
            [
                'cancelReason.required' => 'Informe o motivo do cancelamento.',
                'cancelReason.max' => 'O motivo pode ter até 500 caracteres.',
            ],
        );

        /** @var User $user */
        $user = auth()->user();
        $this->showCancel = false;
        $this->attempt(fn () => $desk->cancel($this->order, $this->cancelReason, $user), 'Ordem cancelada. As peças voltaram ao estoque e os boxes reservados foram liberados.');
        $this->cancelReason = '';
        $this->order->refresh();
    }

    public function render(): View
    {
        $this->order->loadMissing(['customer', 'vehicle', 'mechanic', 'items', 'quote']);

        /** @var User $user */
        $user = auth()->user();
        $manages = $user->can('manage-service-orders');
        $editable = $manages && $this->order->status === ServiceOrderStatus::Open;

        return view('livewire.service-orders.service-order-detail', [
            'totals' => $this->order->totals(),
            'balance' => $user->can('receive-payments') ? app(Cashier::class)->balanceOf($this->order) : null,
            'moves' => $this->movesFor($this->order),
            'manages' => $manages,
            'editable' => $editable,
            // Lines can still come off while the car is in the yard; issued parts go back to the shelf.
            'removable' => $manages && $this->order->status->cancellable(),
            'cancellable' => $manages && $this->order->status->cancellable(),
            // Until delivery: the reading the warranties and the next revision will count from.
            'readsMileage' => $manages && ! in_array($this->order->status, [ServiceOrderStatus::Delivered, ServiceOrderStatus::Cancelled], true),
            'mileageOutdated' => $this->order->vehicle->mileage_recorded_at === null
                || $this->order->vehicle->mileage_recorded_at->lt($this->order->created_at->copy()->startOfDay()),
            'members' => $manages && ! in_array($this->order->status, [ServiceOrderStatus::Delivered, ServiceOrderStatus::Cancelled], true)
                ? User::query()->where('workshop_id', $this->order->workshop_id)->whereNull('deactivated_at')->orderBy('name')->get()
                : collect(),
            'options' => match (true) {
                ! $editable => collect(),
                $this->kind === 'part' => Part::query()->where('active', true)->search($this->catalogSearch)->orderBy('name')->limit(self::CATALOG_OPTIONS + 1)->get(),
                default => Service::query()->where('active', true)->search($this->catalogSearch)->orderBy('name')->limit(self::CATALOG_OPTIONS + 1)->get(),
            },
        ]);
    }

    private function attempt(callable $change, string $success): void
    {
        try {
            $change();
        } catch (ServiceOrderRuleViolation|BookingRuleViolation|StockRuleViolation $violation) {
            $this->complain($violation->getMessage());

            return;
        }

        $this->say($success);
        // The payments card is a component of its own: it only re-reads the order when told.
        $this->dispatch('order-changed');
    }
}
