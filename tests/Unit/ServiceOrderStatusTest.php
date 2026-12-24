<?php

use App\Enums\ServiceOrderStatus;
use App\Enums\WorkshopRole;

it('moves only along the yard', function (ServiceOrderStatus $from, ServiceOrderStatus $to, bool $allowed) {
    expect($from->canMoveTo($to))->toBe($allowed);
})->with([
    'open → in progress' => [ServiceOrderStatus::Open, ServiceOrderStatus::InProgress, true],
    'open → ready' => [ServiceOrderStatus::Open, ServiceOrderStatus::Ready, false],
    'open → delivered' => [ServiceOrderStatus::Open, ServiceOrderStatus::Delivered, false],
    'in progress → waiting parts' => [ServiceOrderStatus::InProgress, ServiceOrderStatus::WaitingParts, true],
    'in progress → ready' => [ServiceOrderStatus::InProgress, ServiceOrderStatus::Ready, true],
    'in progress → delivered' => [ServiceOrderStatus::InProgress, ServiceOrderStatus::Delivered, false],
    'waiting parts → in progress' => [ServiceOrderStatus::WaitingParts, ServiceOrderStatus::InProgress, true],
    'waiting parts → ready' => [ServiceOrderStatus::WaitingParts, ServiceOrderStatus::Ready, false],
    'ready → in progress (rework)' => [ServiceOrderStatus::Ready, ServiceOrderStatus::InProgress, true],
    'ready → delivered' => [ServiceOrderStatus::Ready, ServiceOrderStatus::Delivered, true],
    'delivered → in progress' => [ServiceOrderStatus::Delivered, ServiceOrderStatus::InProgress, false],
]);

it('never goes back to open nor leaves delivered', function () {
    foreach (ServiceOrderStatus::cases() as $status) {
        expect($status->canMoveTo(ServiceOrderStatus::Open))->toBeFalse();
    }

    expect(ServiceOrderStatus::Delivered->transitions())->toBe([]);
});

it('lets only owners and advisors run the front desk of service orders', function () {
    expect(WorkshopRole::Owner->canManageServiceOrders())->toBeTrue()
        ->and(WorkshopRole::Advisor->canManageServiceOrders())->toBeTrue()
        ->and(WorkshopRole::Mechanic->canManageServiceOrders())->toBeFalse();
});

it('offers finishing before waiting for a part on an order in progress', function () {
    expect(ServiceOrderStatus::InProgress->transitions())->toBe([ServiceOrderStatus::Ready, ServiceOrderStatus::WaitingParts])
        ->and(ServiceOrderStatus::Ready->actionLabel(ServiceOrderStatus::InProgress))->toBe('Marcar como pronta');
});
