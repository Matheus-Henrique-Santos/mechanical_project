<?php

namespace App\Http\Controllers;

use App\Audit\AuditContext;
use App\Enums\QuoteStatus;
use App\Exceptions\QuoteRuleViolation;
use App\Models\Quote;
use App\Quotes\QuoteAnswerNotifier;
use App\Quotes\QuoteBook;
use App\Tenancy\CurrentWorkshop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * The customer's side of a quote, reached through the signed link the shop
 * shares. No login: the signature is the credential and it only opens this
 * quote. A tampered link is a 403; a link past its date (or a quote past its
 * validity) shows the quote as expired instead of a bare error.
 */
class QuoteApprovalController extends Controller
{
    public function __construct(private readonly CurrentWorkshop $tenant) {}

    public function show(Request $request, int $quote): Response
    {
        $model = $this->resolve($request, $quote);

        return $this->tenant->runAs($model->workshop, function () use ($request, $model): Response {
            $model->load(['items', 'customer', 'vehicle']);

            if ($model->isDraft()) {
                return response()->view('approval.withdrawn', ['quote' => $model]);
            }

            if ($model->isAnswered()) {
                return response()->view('approval.answered', ['quote' => $model, 'totals' => $model->approvedTotals()]);
            }

            if ($this->expired($request, $model)) {
                return response()->view('approval.expired', ['quote' => $model], 410);
            }

            return response()->view('approval.show', [
                'quote' => $model,
                'totals' => $model->totals(),
                'action' => $request->fullUrl(),
                'viewedUrl' => auth()->check() ? null : URL::temporarySignedRoute(
                    'quotes.approval.viewed',
                    $model->valid_until->copy()->endOfDay(),
                    ['quote' => $model->id],
                ),
            ]);
        });
    }

    /** The page of a quote waiting for an answer was shown to someone without a login. */
    public function viewed(Request $request, int $quote): Response
    {
        $model = $this->resolve($request, $quote);

        $this->tenant->runAs($model->workshop, function () use ($request, $model): void {
            if (! $model->isAnswered() && ! $this->expired($request, $model)) {
                $this->noteFirstView($model);
            }
        });

        return response()->noContent();
    }

    public function store(Request $request, int $quote, QuoteBook $book, QuoteAnswerNotifier $notifier, AuditContext $audit): RedirectResponse|Response
    {
        $model = $this->resolve($request, $quote);

        $validated = $request->validate([
            'items' => ['required', 'array'],
            'items.*' => ['required', 'in:approve,reject'],
        ], [
            'items.required' => 'Responda os itens do orçamento.',
            'items.*.in' => 'Escolha aprovar ou recusar em cada item.',
        ]);

        /** @var array<int|string, string> $items */
        $items = $validated['items'];
        $answers = [];

        foreach ($items as $itemId => $answer) {
            $answers[(int) $itemId] = $answer === 'approve';
        }

        return $this->tenant->runAs($model->workshop, function () use ($request, $model, $answers, $book, $notifier, $audit): RedirectResponse|Response {
            if ($model->isDraft()) {
                return response()->view('approval.withdrawn', ['quote' => $model->load(['customer', 'vehicle']), 'refusedAnswer' => true], 409);
            }

            if (! $model->isAnswered() && $this->expired($request, $model)) {
                return response()->view('approval.expired', ['quote' => $model->load(['customer', 'vehicle'])], 410);
            }

            try {
                $answered = $audit->as(
                    AuditContext::CUSTOMER_LINK,
                    fn (): bool => $book->answer($model, $answers, $request->ip(), $request->userAgent()),
                );
            } catch (QuoteRuleViolation $violation) {
                return redirect()->to($request->fullUrl())->withErrors(['items' => $violation->getMessage()]);
            }

            if ($answered) {
                $notifier->notify($model);
            }

            return redirect()->to($request->fullUrl())->with('status', 'Resposta registrada. Obrigado!');
        });
    }

    /**
     * Only sent or answered quotes have a link; a draft is not the customer's business yet,
     * unless it was sent and the shop withdrew it to review: then the link says so.
     */
    private function resolve(Request $request, int $id): Quote
    {
        abort_unless(URL::hasCorrectSignature($request), 403);

        $quote = Quote::withoutWorkshopScope()->with('workshop')->findOrFail($id);

        abort_if($quote->isDraft() && $quote->withdrawn_at === null, 404);

        return $quote;
    }

    /**
     * When the customer first saw the quote, which the shop is warned about before
     * withdrawing it. Told by the page's own script, so a link preview does not count, nor
     * does someone of the shop checking the link from their own session.
     */
    private function noteFirstView(Quote $quote): void
    {
        if ($quote->customer_viewed_at !== null || auth()->check()) {
            return;
        }

        // A plain update: opening a link is not a change to the quote for the activity log.
        $now = Carbon::now();
        $noted = Quote::withoutWorkshopScope()
            ->whereKey($quote->id)
            ->where('status', QuoteStatus::Sent)
            ->whereNull('customer_viewed_at')
            ->toBase()
            ->update(['customer_viewed_at' => $now]);

        if ($noted === 1) {
            $quote->customer_viewed_at = $now;
        }
    }

    private function expired(Request $request, Quote $quote): bool
    {
        return ! URL::signatureHasNotExpired($request)
            || $quote->effectiveStatus() === QuoteStatus::Expired;
    }
}
