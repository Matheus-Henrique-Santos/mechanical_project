<?php

use App\Aftercare\ReminderNotices;
use App\Enums\ServiceOrderStatus;
use App\Livewire\Aftercare\ReminderBoard;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ServiceReminder;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\ServiceOrders\ServiceOrderDesk;
use App\Support\Quantity;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/**
 * The reminder goes through the real queue: a database job, the worker, the mailer.
 * Nothing listens on port 1, which is what a mail server that is down looks like.
 */
beforeEach(function () {
    Carbon::setTestNow('2026-12-05 10:00');
    config(['queue.default' => 'database', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

    $workshop = Workshop::factory()->create();
    $this->advisor = User::factory()->for($workshop)->advisor()->create();
    $this->actingAs($this->advisor);

    $customer = Customer::factory()->for($workshop)->create(['email' => 'rita@example.com']);
    $vehicle = Vehicle::factory()->for($customer)->create(['mileage' => 60_000]);
    $desk = app(ServiceOrderDesk::class);
    $order = $desk->openWalkIn($customer, $vehicle, null, $this->advisor);
    $desk->addService($order, Service::factory()->for($workshop)->create(['revision_months' => 6]), Quantity::fromMilli(1000));
    $desk->moveTo($order, ServiceOrderStatus::InProgress);
    $desk->moveTo($order, ServiceOrderStatus::Ready);
    $desk->moveTo($order, ServiceOrderStatus::Delivered, withBalance: true);

    Carbon::setTestNow('2027-06-05 08:10');
});

function mailServer(bool $up): void
{
    config(['mail.default' => $up ? 'array' : 'smtp']);
    app(MailManager::class)->forgetMailers();
}

/** Works the queue through every retry of the day. */
function workTheQueueForSixHours(): void
{
    foreach (range(1, 8) as $_) {
        Artisan::call('queue:work', ['--once' => true, '--tries' => 3, '--backoff' => 10, '--sleep' => 0]);
        Carbon::setTestNow(Carbon::now()->addHours(3));
    }
}

function sentMails(): int
{
    return app(MailManager::class)->mailer('array')->getSymfonyTransport()->messages()->count();
}

it('sends the reminder after a short outage of the mail server, in the same day', function () {
    mailServer(up: false);
    $this->artisan('reminders:send')->assertSuccessful();

    // More failures than the worker's own --tries would forgive.
    foreach (range(1, 4) as $_) {
        Artisan::call('queue:work', ['--once' => true, '--tries' => 3, '--sleep' => 0]);
        Carbon::setTestNow(Carbon::now()->addHour());
    }

    expect(DB::table('jobs')->count())->toBe(1)
        ->and(DB::table('reminder_notifications')->sole()->failed_at)->toBeNull();

    mailServer(up: true);
    Artisan::call('queue:work', ['--once' => true, '--sleep' => 0]);

    expect(DB::table('jobs')->count())->toBe(0)->and(sentMails())->toBe(1);
});

it('tries again on the next daily run when the whole day failed, and sends it once', function () {
    mailServer(up: false);
    $this->artisan('reminders:send')->assertSuccessful();
    workTheQueueForSixHours();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('reminder_notifications')->sole())->failed_at->not->toBeNull()->attempts->toEqual(1);

    Livewire::test(ReminderBoard::class)->assertSee('O aviso por e-mail de 05/06/2027 não saiu');

    Carbon::setTestNow('2027-06-07 08:10');
    mailServer(up: true);
    $this->artisan('reminders:send')->assertSuccessful();
    $this->artisan('reminders:send')->assertSuccessful();

    expect(DB::table('jobs')->count())->toBe(1);
    workTheQueueForSixHours();

    expect(sentMails())->toBe(1)
        ->and(DB::table('reminder_notifications')->sole())->failed_at->toBeNull()->attempts->toEqual(2);

    Livewire::test(ReminderBoard::class)->assertSee('Aviso enviado por e-mail em 07/06/2027.');
});

it('gives up after a few days and asks the shop to call', function () {
    mailServer(up: false);
    $this->artisan('reminders:send')->assertSuccessful();
    DB::table('jobs')->delete();
    DB::table('reminder_notifications')->update(['failed_at' => now(), 'attempts' => ReminderNotices::MAX_ATTEMPTS]);

    Carbon::setTestNow('2027-06-12 08:10');
    $this->artisan('reminders:send')->assertSuccessful();

    expect(DB::table('jobs')->count())->toBe(0);
    Livewire::test(ReminderBoard::class)->assertSee('avise o cliente por telefone');
});

it('frees the reminder for another day when notifica-api refuses the message', function () {
    config(['reminders.driver' => 'notifica-api', 'reminders.notifica_api.url' => 'https://notifica.test', 'reminders.notifica_api.key' => 'nt_test']);
    Http::fake(['notifica.test/*' => Http::response(['error' => 'unknown template'], 422)]);

    $this->artisan('reminders:send')->assertSuccessful();
    Artisan::call('queue:work', ['--once' => true, '--sleep' => 0]);

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('reminder_notifications')->sole()->failed_at)->not->toBeNull();
});

it('sends once when the failed job is run again by hand', function () {
    mailServer(up: false);
    $this->artisan('reminders:send')->assertSuccessful();
    workTheQueueForSixHours();
    expect(DB::table('failed_jobs')->count())->toBe(1);

    // The operator retries the failure: it goes out, and the next daily run has nothing to send.
    $failed = DB::table('failed_jobs')->sole();
    mailServer(up: true);
    Artisan::call('queue:retry', ['id' => [$failed->uuid]]);
    Artisan::call('queue:work', ['--once' => true, '--sleep' => 0]);
    expect(sentMails())->toBe(1);

    Carbon::setTestNow('2027-06-08 08:10');
    $this->artisan('reminders:send')->assertSuccessful();
    expect(DB::table('jobs')->count())->toBe(0);
});

it('drops an old failed job once a later daily run took its place', function () {
    mailServer(up: false);
    $this->artisan('reminders:send')->assertSuccessful();
    workTheQueueForSixHours();
    $failed = DB::table('failed_jobs')->sole();

    Carbon::setTestNow('2027-06-08 08:10');
    mailServer(up: true);
    $this->artisan('reminders:send')->assertSuccessful();
    Artisan::call('queue:work', ['--once' => true, '--sleep' => 0]);
    expect(sentMails())->toBe(1);

    Artisan::call('queue:retry', ['id' => [$failed->uuid]]);
    Artisan::call('queue:work', ['--once' => true, '--sleep' => 0]);

    expect(sentMails())->toBe(1)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('reminder_notifications')->sole()->failed_at)->toBeNull();
});

it('promises no new attempt for a reminder snoozed after the failure', function () {
    mailServer(up: false);
    $this->artisan('reminders:send')->assertSuccessful();
    workTheQueueForSixHours();

    Livewire::test(ReminderBoard::class)
        ->assertSee('próxima rotina diária')
        ->call('openSnooze', ServiceReminder::sole()->id)
        ->set('snoozeDays', 15)
        ->call('snooze')
        ->set('window', 'todos')
        ->assertSee('não saiu')
        ->assertDontSee('próxima rotina diária');
});
