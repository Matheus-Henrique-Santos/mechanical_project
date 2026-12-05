<?php

use App\Enums\WorkshopRole;

it('lets only owners manage the team', function (WorkshopRole $role, bool $view, bool $manage) {
    expect($role->canViewTeam())->toBe($view)
        ->and($role->canManageTeam())->toBe($manage);
})->with([
    'owner' => [WorkshopRole::Owner, true, true],
    'advisor' => [WorkshopRole::Advisor, true, false],
    'mechanic' => [WorkshopRole::Mechanic, false, false],
]);

it('lets mechanics read customers but not change them', function () {
    expect(WorkshopRole::Owner->canManageCustomers())->toBeTrue()
        ->and(WorkshopRole::Advisor->canManageCustomers())->toBeTrue()
        ->and(WorkshopRole::Mechanic->canManageCustomers())->toBeFalse();
});

it('lets mechanics read the catalog but not price it', function () {
    expect(WorkshopRole::Owner->canManageCatalog())->toBeTrue()
        ->and(WorkshopRole::Advisor->canManageCatalog())->toBeTrue()
        ->and(WorkshopRole::Mechanic->canManageCatalog())->toBeFalse();
});

it('lets mechanics see balances but not move stock by hand', function () {
    expect(WorkshopRole::Owner->canManageStock())->toBeTrue()
        ->and(WorkshopRole::Advisor->canManageStock())->toBeTrue()
        ->and(WorkshopRole::Mechanic->canManageStock())->toBeFalse();
});

it('keeps quotes with owners and advisors', function () {
    expect(WorkshopRole::Owner->canManageQuotes())->toBeTrue()
        ->and(WorkshopRole::Advisor->canManageQuotes())->toBeTrue()
        ->and(WorkshopRole::Mechanic->canManageQuotes())->toBeFalse();
});

it('lets mechanics read the agenda and only owners change opening hours', function () {
    expect(WorkshopRole::Owner->canManageSchedule())->toBeTrue()
        ->and(WorkshopRole::Advisor->canManageSchedule())->toBeTrue()
        ->and(WorkshopRole::Mechanic->canManageSchedule())->toBeFalse()
        ->and(WorkshopRole::Owner->canManageWorkshop())->toBeTrue()
        ->and(WorkshopRole::Advisor->canManageWorkshop())->toBeFalse()
        ->and(WorkshopRole::Mechanic->canManageWorkshop())->toBeFalse();
});

it('exposes labelled options for forms', function () {
    expect(WorkshopRole::options())->toBe([
        'owner' => 'Proprietário',
        'advisor' => 'Consultor técnico',
        'mechanic' => 'Mecânico',
    ]);
});
