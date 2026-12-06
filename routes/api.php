<?php

use App\Enums\ApiAbility;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\QuoteController;
use App\Http\Controllers\Api\V1\ServiceOrderController;
use App\Http\Controllers\Api\V1\VehicleController;
use App\Http\Controllers\Webhooks\AgendaWebhookController;
use Illuminate\Support\Facades\Route;

/*
| Public API v1, documented in docs/openapi.json (a test keeps both in sync).
| Every route needs a token with the listed ability; tokens belong to an owner and
| the workshop scope still applies, so another workshop's record is always a 404.
*/

$ability = fn (ApiAbility $ability): string => 'abilities:'.$ability->value;

Route::prefix('v1')->name('api.v1.')->middleware(['auth:sanctum', 'throttle:api'])->group(function () use ($ability) {
    Route::middleware($ability(ApiAbility::CustomersRead))->group(function () {
        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
    });

    Route::middleware($ability(ApiAbility::VehiclesRead))->group(function () {
        Route::get('/vehicles', [VehicleController::class, 'index'])->name('vehicles.index');
        Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show'])->name('vehicles.show');
    });

    Route::middleware($ability(ApiAbility::OrdersRead))->group(function () {
        Route::get('/service-orders', [ServiceOrderController::class, 'index'])->name('service-orders.index');
        Route::get('/service-orders/{serviceOrder}', [ServiceOrderController::class, 'show'])->name('service-orders.show');
    });

    Route::get('/quotes/{quote}', [QuoteController::class, 'show'])
        ->middleware($ability(ApiAbility::QuotesRead))
        ->name('quotes.show');

    Route::post('/quotes', [QuoteController::class, 'store'])
        ->middleware($ability(ApiAbility::QuotesWrite))
        ->name('quotes.store');
});

// Signed (HMAC) deliveries of the external agenda; 404 unless SCHEDULING_DRIVER=agenda-api.
Route::post('/webhooks/agenda', AgendaWebhookController::class)
    ->middleware('throttle:60,1')
    ->name('webhooks.agenda');
