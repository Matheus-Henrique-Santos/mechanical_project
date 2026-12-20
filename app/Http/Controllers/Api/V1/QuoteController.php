<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\QuoteRuleViolation;
use App\Http\Requests\Api\StoreQuoteRequest;
use App\Http\Resources\V1\QuoteResource;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Quote;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Quotes\QuoteBook;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuoteController extends ApiController
{
    private const RELATIONS = ['customer', 'vehicle', 'items'];

    public function show(Quote $quote): QuoteResource
    {
        return new QuoteResource($quote->load(self::RELATIONS));
    }

    /**
     * Creates a draft through the quote book, all or nothing: a line the book refuses
     * (inactive item, fraction of a unit, discount above the line) leaves no quote
     * behind and no number used. Sending it to the customer stays a human decision.
     */
    public function store(StoreQuoteRequest $request, QuoteBook $book): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array<int|string, array{type: string, id: int|string, quantity: int|float|string, discount_cents?: int|string|null}> $items */
        $items = $request->input('items');
        $notes = $request->validated('notes');

        $quote = DB::transaction(function () use ($request, $book, $actor, $items, $notes): Quote {
            $customer = Customer::query()->findOrFail($request->integer('customer_id'));
            $vehicle = Vehicle::query()->findOrFail($request->integer('vehicle_id'));

            try {
                $quote = $book->open($customer, $vehicle, (int) ($request->validated('valid_days') ?? 7), $actor, is_string($notes) ? $notes : null);
            } catch (QuoteRuleViolation $violation) {
                // Transferred to another customer after the request was validated.
                throw ValidationException::withMessages(['vehicle_id' => $violation->getMessage()]);
            }

            foreach ($items as $index => $item) {
                $quantity = Quantity::fromDecimal((string) $item['quantity']);
                $discount = Money::fromCents((int) ($item['discount_cents'] ?? 0));

                try {
                    $item['type'] === 'part'
                        ? $book->addPart($quote, Part::query()->findOrFail((int) $item['id']), $quantity, $discount)
                        : $book->addService($quote, Service::query()->findOrFail((int) $item['id']), $quantity, $discount);
                } catch (QuoteRuleViolation $violation) {
                    throw ValidationException::withMessages(["items.{$index}" => $violation->getMessage()]);
                }
            }

            if ($request->filled('discount_cents')) {
                try {
                    $book->setDiscount($quote, Money::fromCents($request->integer('discount_cents')));
                } catch (QuoteRuleViolation $violation) {
                    throw ValidationException::withMessages(['discount_cents' => $violation->getMessage()]);
                }
            }

            return $quote;
        });

        return (new QuoteResource($quote->load(self::RELATIONS)))
            ->response()
            ->setStatusCode(201)
            ->header('Location', route('api.v1.quotes.show', $quote));
    }
}
