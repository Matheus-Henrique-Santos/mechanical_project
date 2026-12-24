<?php

use App\Http\Controllers\Auth\AcceptInvitationController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\QuoteApprovalController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\ServiceOrderController;
use App\Http\Controllers\Team\ApiTokenController;
use App\Http\Controllers\Team\InvitationController;
use App\Http\Controllers\Team\MemberController;
use App\Http\Controllers\Team\TeamController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/painel');

Route::middleware('guest')->group(function () {
    Route::get('/cadastro', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/cadastro', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:registration')
        ->name('register.store');

    Route::get('/entrar', [SessionController::class, 'create'])->name('login');
    Route::post('/entrar', [SessionController::class, 'store'])->name('login.store');

    // Links from invitation e-mails: temporary signed URLs, single use.
    Route::middleware('signed')->group(function () {
        Route::get('/convites/{invitation}', [AcceptInvitationController::class, 'show'])->name('invitations.accept');
        Route::post('/convites/{invitation}', [AcceptInvitationController::class, 'store'])
            ->middleware('throttle:registration')
            ->name('invitations.accept.store');
    });
});

// The customer's answer to a quote: no login, the signed link is the credential
// (checked in the controller, which shows a link past its date as expired).
Route::get('/orcamento/{quote}', [QuoteApprovalController::class, 'show'])->name('quotes.approval.show');
Route::post('/orcamento/{quote}', [QuoteApprovalController::class, 'store'])
    ->middleware('throttle:quote-approval')
    ->name('quotes.approval.store');
// Sent by the page itself once it is shown: link previews (WhatsApp, e-mail scanners) run no script.
Route::post('/orcamento/{quote}/visto', [QuoteApprovalController::class, 'viewed'])
    ->middleware('throttle:quote-approval')
    ->name('quotes.approval.viewed');

Route::middleware('auth')->group(function () {
    Route::post('/sair', [SessionController::class, 'destroy'])->name('logout');

    Route::get('/painel', DashboardController::class)->name('dashboard');

    Route::get('/clientes', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('/clientes/{customer}', [CustomerController::class, 'show'])->name('customers.show');

    Route::redirect('/catalogo', '/catalogo/servicos');
    Route::get('/catalogo/servicos', [CatalogController::class, 'services'])->name('catalog.services');
    Route::get('/catalogo/pecas', [CatalogController::class, 'parts'])->name('catalog.parts');

    Route::view('/estoque', 'stock.index')->name('stock.index');

    // Everyone works from the yard; mechanics only see the orders assigned to them.
    Route::get('/ordens', [ServiceOrderController::class, 'index'])->name('service-orders.index');
    Route::get('/ordens/{order}', [ServiceOrderController::class, 'show'])->name('service-orders.show');

    // Everyone reads the agenda; booking and managing bays is checked in the component.
    Route::view('/agenda', 'agenda.index')->name('agenda.index');

    // Money at the counter: owners and advisors.
    Route::middleware('can:receive-payments')->group(function () {
        Route::get('/caixa', [PaymentController::class, 'cash'])->name('payments.cash');
        Route::get('/recebimentos/{payment}/recibo', [PaymentController::class, 'receipt'])->name('payments.receipt');
    });

    // Revision reminders: whoever talks to the customers (owners and advisors).
    Route::view('/lembretes', 'reminders.index')->middleware('can:manage-quotes')->name('reminders.index');

    Route::middleware('can:manage-quotes')->prefix('orcamentos')->name('quotes.')->group(function () {
        Route::get('/', [QuoteController::class, 'index'])->name('index');
        Route::get('/{quote}', [QuoteController::class, 'show'])->name('show');
        Route::get('/{quote}/pdf', [QuoteController::class, 'pdf'])->name('pdf');
    });

    // Who changed what: the owner's view of the activity log.
    Route::view('/auditoria', 'audit.index')->middleware('can:view-audit-log')->name('audit.index');

    Route::get('/equipe', TeamController::class)->middleware('can:view-team')->name('team.index');

    Route::middleware('can:manage-team')->prefix('equipe')->name('team.')->group(function () {
        Route::post('/convites', [InvitationController::class, 'store'])->name('invitations.store');
        Route::delete('/convites/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');
        Route::patch('/membros/{member}', [MemberController::class, 'update'])->name('members.update');
        Route::post('/membros/{member}/desativar', [MemberController::class, 'deactivate'])->name('members.deactivate');
        Route::post('/membros/{member}/reativar', [MemberController::class, 'reactivate'])->name('members.reactivate');
    });

    // Tokens for integrations with /api/v1: owners only.
    Route::middleware('can:manage-api-tokens')->prefix('equipe/tokens')->name('team.tokens.')->group(function () {
        Route::get('/', [ApiTokenController::class, 'index'])->name('index');
        Route::post('/', [ApiTokenController::class, 'store'])->name('store');
        Route::delete('/{apiToken}', [ApiTokenController::class, 'destroy'])->name('destroy');
    });
});
