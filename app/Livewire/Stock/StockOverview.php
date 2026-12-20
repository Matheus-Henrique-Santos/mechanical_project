<?php

namespace App\Livewire\Stock;

use App\Exceptions\StockRuleViolation;
use App\Inventory\StockLedger;
use App\Livewire\Concerns\ForgetsErrorsOfEditedFields;
use App\Livewire\Concerns\ShowsFeedback;
use App\Models\Part;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Balances of every active part, and of those deactivated with pieces left, derived
 * from the stock ledger, with the counter actions: receive a purchase, take parts
 * out, adjust to a physical count.
 */
class StockOverview extends Component
{
    use ForgetsErrorsOfEditedFields, ShowsFeedback, WithPagination;

    private const MODES = ['entry', 'exit', 'adjust', 'history'];

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    #[Url(as: 'abaixo', except: false)]
    public bool $belowMinimum = false;

    /** Which modal is open: "entry", "exit", "adjust", "history" or null. */
    #[Locked]
    public ?string $modal = null;

    #[Locked]
    public ?int $partId = null;

    public string $quantity = '';

    public string $unitCost = '';

    public string $reason = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedBelowMinimum(): void
    {
        $this->resetPage();
    }

    public function open(string $mode, int $id): void
    {
        Gate::authorize('manage-stock');
        abort_unless(in_array($mode, self::MODES, true), 404);

        $part = Part::query()->withStock()->findOrFail($id);

        $this->resetErrorBag();
        $this->partId = $part->id;
        $this->modal = $mode;
        $this->reason = '';
        $this->unitCost = $mode === 'entry' ? $part->cost->toInput() : '';
        // Counting starts from what the books say; entries and exits from nothing.
        $this->quantity = $mode === 'adjust' ? $part->stockLevel()->balance->format() : '';
    }

    public function save(StockLedger $ledger): void
    {
        Gate::authorize('manage-stock');
        abort_unless(in_array($this->modal, ['entry', 'exit', 'adjust'], true), 404);

        $part = Part::query()->findOrFail($this->partId);
        $quantity = Quantity::tryParse($this->quantity);
        $unitCost = Money::tryParse($this->unitCost);
        /** @var User $actor */
        $actor = auth()->user();

        if ($quantity === null) {
            $this->addError('quantity', 'Informe a quantidade como 4 ou 2,5.');

            return;
        }

        if ($this->modal === 'entry' && ($unitCost === null || $unitCost->isNegative())) {
            $this->addError('unitCost', 'Informe o custo unitário, como 18,40.');

            return;
        }

        if ($this->modal !== 'entry' && trim($this->reason) === '') {
            $this->addError('reason', $this->modal === 'exit' ? 'Informe para onde a peça foi.' : 'Informe o motivo do ajuste.');

            return;
        }

        try {
            $message = match ($this->modal) {
                'entry' => $this->receive($ledger, $part, $quantity, $unitCost ?? Money::zero(), $actor),
                'exit' => $this->issue($ledger, $part, $quantity, $actor),
                default => $this->adjust($ledger, $part, $quantity, $actor),
            };
        } catch (StockRuleViolation $violation) {
            $this->addError('quantity', $violation->getMessage());

            return;
        }

        $this->closeModal();
        $this->say($message);
    }

    public function closeModal(): void
    {
        $this->modal = null;
        $this->partId = null;
        $this->reset('quantity', 'unitCost', 'reason');
        $this->resetErrorBag();
    }

    public function render(): View
    {
        $canManage = Gate::allows('manage-stock');

        $parts = Part::query()
            ->withStock()
            ->onTheShelf()
            ->search($this->search)
            // The minimum is for buying more: it says nothing about a part no longer sold.
            ->when($this->belowMinimum, fn ($query) => $query->belowMinimum()->where('parts.active', true))
            ->orderBy('parts.name')
            ->orderBy('parts.sku')
            ->paginate(20);

        return view('livewire.stock.stock-overview', [
            'parts' => $parts,
            'summary' => $this->summary(),
            'canManage' => $canManage,
            'current' => $this->modal !== null && $this->partId !== null ? Part::query()->withStock()->find($this->partId) : null,
            'history' => $this->modal === 'history' ? $this->history() : collect(),
        ]);
    }

    private function receive(StockLedger $ledger, Part $part, Quantity $quantity, Money $unitCost, User $actor): string
    {
        $ledger->receive($part, $quantity, $unitCost, $this->reason, $actor);

        return "Entrada de {$quantity->format()} {$part->unit->abbreviation()} de {$part->sku} registrada.";
    }

    private function issue(StockLedger $ledger, Part $part, Quantity $quantity, User $actor): string
    {
        $ledger->issue($part, $quantity, $this->reason, actor: $actor);

        return "Saída de {$quantity->format()} {$part->unit->abbreviation()} de {$part->sku} registrada.";
    }

    private function adjust(StockLedger $ledger, Part $part, Quantity $counted, User $actor): string
    {
        $movement = $ledger->adjustTo($part, $counted, $this->reason, $actor);

        return $movement === null
            ? "A contagem de {$part->sku} confere com o estoque: nada a ajustar."
            : "Estoque de {$part->sku} ajustado para {$counted->format()} {$part->unit->abbreviation()}.";
    }

    /**
     * Active parts below their minimum and the value of everything on the shelf, in one aggregate.
     *
     * @return array{below: int, value: Money}
     */
    private function summary(): array
    {
        $row = DB::query()
            ->fromSub(Part::query()->withStock()->onTheShelf(), 'stock')
            ->selectRaw('COALESCE(SUM(CASE WHEN stock.active AND stock.stock_balance < stock.minimum_stock THEN 1 ELSE 0 END), 0) AS below')
            ->selectRaw('COALESCE(SUM(ROUND(stock.stock_balance * COALESCE(stock.stock_average_cost, stock.cost))), 0) AS value')
            ->first();

        return [
            'below' => (int) ($row->below ?? 0),
            'value' => Money::fromCents((int) round((float) ($row->value ?? 0))),
        ];
    }

    /**
     * @return Collection<int, StockMovement>
     */
    private function history(): Collection
    {
        return StockMovement::query()
            ->where('part_id', $this->partId)
            ->with('user:id,name')
            ->latest('id')
            ->limit(15)
            ->get();
    }
}
