<?php

namespace App\Livewire\Quotes;

use App\Enums\QuoteStatus;
use App\Exceptions\QuoteRuleViolation;
use App\Exceptions\ServiceOrderRuleViolation;
use App\Livewire\Concerns\ForgetsErrorsOfEditedFields;
use App\Livewire\Concerns\ShowsFeedback;
use App\Models\Part;
use App\Models\Quote;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Notifications\QuoteApprovalRequested;
use App\Quotes\QuoteBook;
use App\ServiceOrders\ServiceOrderDesk;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One quote: lines priced from the catalog, discounts and totals. Every change goes
 * through QuoteBook, which refuses anything once the quote has left draft.
 */
class QuoteEditor extends Component
{
    use ForgetsErrorsOfEditedFields, ShowsFeedback;

    #[Locked]
    public Quote $quote;

    public string $kind = 'service';

    public string $catalogSearch = '';

    public string $catalogId = '';

    public string $quantity = '1';

    public string $lineDiscount = '';

    public string $discount = '';

    public string $validDays = '';

    public function mount(): void
    {
        $this->validDays = (string) $this->quote->valid_days;
        $this->discount = $this->savedDiscount();
    }

    public function updatedKind(): void
    {
        $this->reset('catalogSearch', 'catalogId', 'quantity', 'lineDiscount');
        $this->resetErrorBag();
    }

    public function addItem(QuoteBook $book): void
    {
        Gate::authorize('manage-quotes');

        $quantity = Quantity::tryParse($this->quantity);
        $discount = trim($this->lineDiscount) === '' ? Money::zero() : Money::tryParse($this->lineDiscount);

        if ($this->catalogId === '' || ! ctype_digit($this->catalogId)) {
            $this->addError('catalogId', $this->kind === 'part' ? 'Escolha a peça.' : 'Escolha o serviço.');

            return;
        }

        if ($quantity === null) {
            $this->addError('quantity', 'Informe a quantidade como 1 ou 2,5.');

            return;
        }

        if ($discount === null) {
            $this->addError('lineDiscount', 'Informe o desconto como 10,00.');

            return;
        }

        try {
            $this->kind === 'part'
                ? $book->addPart($this->quote, Part::query()->findOrFail((int) $this->catalogId), $quantity, $discount)
                : $book->addService($this->quote, Service::query()->findOrFail((int) $this->catalogId), $quantity, $discount);
        } catch (QuoteRuleViolation $violation) {
            $this->addError(str_contains($violation->getMessage(), 'desconto') ? 'lineDiscount' : 'catalogId', $violation->getMessage());

            return;
        }

        $this->reset('catalogSearch', 'catalogId', 'quantity', 'lineDiscount');
        $this->say('Item adicionado.');
    }

    public function removeItem(QuoteBook $book, int $itemId): void
    {
        Gate::authorize('manage-quotes');

        $this->attempt(fn () => $book->removeItem($this->quote, $itemId), 'Item removido.');
    }

    public function applyDiscount(QuoteBook $book): void
    {
        Gate::authorize('manage-quotes');

        if ($this->saveDiscount($book)) {
            $this->say($this->quote->discount->isZero() ? 'Desconto retirado.' : 'Desconto aplicado.');
        }
    }

    public function changeValidity(QuoteBook $book): void
    {
        Gate::authorize('manage-quotes');

        if ($this->saveValidity($book)) {
            $this->say("Validade alterada: {$this->quote->validityLabel()}.");
        }
    }

    /**
     * Sent is what the customer answers, so they get the discount and the validity on
     * screen, also when they were typed and not saved with their own button.
     */
    public function send(QuoteBook $book): void
    {
        Gate::authorize('manage-quotes');

        if ($this->quote->isDraft()) {
            $discountSaved = trim($this->discount) === $this->savedDiscount() || $this->saveDiscount($book);
            $validitySaved = trim($this->validDays) === (string) $this->quote->valid_days || $this->saveValidity($book);

            if (! $discountSaved || ! $validitySaved) {
                $this->complain('O orçamento não foi enviado: '.implode(' ', $this->getErrorBag()->get($discountSaved ? 'validDays' : 'discount')));

                return;
            }
        }

        $this->attempt(fn () => $book->send($this->quote), 'Orçamento marcado como enviado. Os valores ficam fixos enquanto ele aguarda a resposta.');
    }

    /** Sent → draft, to fix something before the customer answers. Whoever opened the link sees it is being reviewed. */
    public function withdraw(QuoteBook $book): void
    {
        Gate::authorize('manage-quotes');

        $viewedAt = $this->quote->customer_viewed_at;

        $this->attempt(
            fn () => $book->withdraw($this->quote),
            'Orçamento de volta a rascunho. O link do cliente agora avisa que ele está em revisão; marque como enviado de novo quando terminar.'
                .($viewedAt !== null ? ' Avise o cliente: ele já tinha aberto o orçamento em '.$viewedAt->format('d/m \à\s H:i').'.' : ''),
        );

        // On a phone the notice is far above the button: telling the customer is the point of it.
        $this->noticeAsks = $viewedAt !== null && $this->problem === null;

        $this->validDays = (string) $this->quote->valid_days;
        $this->discount = $this->savedDiscount();
    }

    /** Approved quote → service order with the approved lines. Opening twice lands on the same order. */
    public function openServiceOrder(ServiceOrderDesk $desk): void
    {
        Gate::authorize('manage-service-orders');

        /** @var User $actor */
        $actor = auth()->user();

        try {
            $order = $desk->openFromQuote($this->quote, $actor);
        } catch (ServiceOrderRuleViolation $violation) {
            $this->complain($violation->getMessage());

            return;
        }

        $this->redirectRoute('service-orders.show', $order);
    }

    /** Expired, rejected or with its order cancelled → a new draft with the same lines at today's prices. */
    public function redo(QuoteBook $book): void
    {
        Gate::authorize('manage-quotes');

        /** @var User $actor */
        $actor = auth()->user();

        try {
            $redone = $book->redo($this->quote, $actor);
        } catch (QuoteRuleViolation $violation) {
            $this->complain($violation->getMessage());

            return;
        }

        session()->flash('status', "Rascunho criado a partir do orçamento {$this->quote->formattedNumber()}, com os preços atuais do catálogo. Confira antes de enviar.");

        if ($redone->leftOut !== []) {
            session()->flash('error', 'Ficou de fora por não estar mais disponível no catálogo: '.implode(', ', $redone->leftOut).'.');
        }

        $this->redirectRoute('quotes.show', $redone->quote);
    }

    /** E-mails the customer the signed link to answer; only while the quote waits for an answer. */
    public function emailLink(): void
    {
        Gate::authorize('manage-quotes');

        $this->quote->loadMissing(['customer', 'vehicle', 'workshop']);

        if ($this->quote->effectiveStatus() !== QuoteStatus::Sent) {
            $this->complain('Este orçamento não está aguardando resposta do cliente.');

            return;
        }

        if ($this->quote->customer->email === null) {
            $this->complain('O cliente não tem e-mail cadastrado.');

            return;
        }

        Notification::route('mail', $this->quote->customer->email)->notify(new QuoteApprovalRequested(
            workshopName: $this->quote->workshop->name,
            quoteNumber: $this->quote->formattedNumber(),
            vehicle: trim($this->quote->vehicle->brand.' '.$this->quote->vehicle->model.' '.$this->quote->vehicle->licensePlate()->formatted()),
            total: $this->quote->totals()->total()->format(),
            validUntil: $this->quote->valid_until->format('d/m/Y'),
            approvalUrl: $this->quote->approvalUrl(),
        ));

        $this->say("Link enviado para {$this->quote->customer->email}.");
    }

    public function render(): View
    {
        $this->quote->loadMissing(['customer', 'vehicle', 'items']);

        $status = $this->quote->effectiveStatus();
        $approvalUrl = $status === QuoteStatus::Sent ? $this->quote->approvalUrl() : null;

        $options = collect();

        if ($this->quote->isDraft()) {
            $options = $this->kind === 'part'
                ? Part::query()->where('active', true)->search($this->catalogSearch)->orderBy('name')->limit(30)->get()
                : Service::query()->where('active', true)->search($this->catalogSearch)->orderBy('name')->limit(30)->get();
        }

        return view('livewire.quotes.quote-editor', [
            'totals' => $this->quote->totals(),
            'approvedTotals' => $this->quote->isAnswered() ? $this->quote->approvedTotals() : null,
            'serviceOrder' => $status === QuoteStatus::Approved ? ServiceOrder::query()->where('quote_id', $this->quote->id)->first() : null,
            'status' => $status,
            'redoable' => Gate::allows('manage-quotes') && $this->quote->canBeRedone(),
            'options' => $options,
            'approvalUrl' => $approvalUrl,
            'whatsappUrl' => $approvalUrl !== null && $this->quote->customer->phone !== null
                ? 'https://wa.me/55'.$this->quote->customer->phone.'?text='.rawurlencode("Olá! Segue o orçamento {$this->quote->formattedNumber()} do seu {$this->quote->vehicle->brand} {$this->quote->vehicle->model}. Confira e aprove os itens por aqui: {$approvalUrl}")
                : null,
        ]);
    }

    private function savedDiscount(): string
    {
        return $this->quote->discount->isZero() ? '' : $this->quote->discount->toInput();
    }

    private function saveDiscount(QuoteBook $book): bool
    {
        $discount = trim($this->discount) === '' ? Money::zero() : Money::tryParse($this->discount);

        if ($discount === null) {
            $this->addError('discount', 'Informe o desconto como 50,00.');

            return false;
        }

        try {
            $book->setDiscount($this->quote, $discount);
        } catch (QuoteRuleViolation $violation) {
            $this->addError('discount', $violation->getMessage());

            return false;
        }

        $this->resetErrorBag('discount');

        return true;
    }

    private function saveValidity(QuoteBook $book): bool
    {
        try {
            // Anything that is not a whole number is out of range too.
            $book->setValidity($this->quote, (int) filter_var($this->validDays, FILTER_VALIDATE_INT));
        } catch (QuoteRuleViolation $violation) {
            $this->addError('validDays', $violation->getMessage());

            return false;
        }

        $this->resetErrorBag('validDays');

        return true;
    }

    private function attempt(callable $change, string $success): void
    {
        try {
            $change();
        } catch (QuoteRuleViolation $violation) {
            $this->complain($violation->getMessage());

            return;
        }

        $this->say($success);
    }
}
