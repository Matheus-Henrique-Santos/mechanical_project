<?php

use App\Aftercare\ReminderDispatcher;
use App\Aftercare\ServiceAftercare;
use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderStatus;
use App\Jobs\SendNotificaMessage;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ServiceReminder;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Notifications\ServiceReminderDue;
use App\Payments\Cashier;
use App\ServiceOrders\ServiceOrderDesk;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    Carbon::setTestNow('2026-12-05 10:00');
});

/**
 * A workshop that delivered an oil change (revision every 6 months or 10.000 km)
 * to a car at 60.000 km: due on 05/06/2027 or at 70.000 km.
 *
 * @return array{workshop: Workshop, vehicle: Vehicle, reminder: ServiceReminder}
 */
function workshopWithRevision(string $name, ?string $email): array
{
    $workshop = Workshop::factory()->create(['name' => $name, 'phone' => '11987654321']);
    $advisor = User::factory()->for($workshop)->advisor()->create();
    Auth::login($advisor);

    $customer = Customer::factory()->for($workshop)->create(['name' => 'Rita Lopes', 'email' => $email]);
    $vehicle = Vehicle::factory()->for($customer)->create(['plate' => 'RIT4A21', 'brand' => 'Honda', 'model' => 'Fit', 'mileage' => 60_000]);
    $service = Service::factory()->for($workshop)->create(['name' => 'Troca de óleo', 'price' => Money::parse('120,00'), 'revision_months' => 6, 'revision_km' => 10_000]);

    $desk = app(ServiceOrderDesk::class);
    $order = $desk->openWalkIn($customer, $vehicle, null, $advisor);
    $desk->addService($order, $service, Quantity::fromMilli(1000));
    $desk->moveTo($order, ServiceOrderStatus::InProgress);
    $desk->moveTo($order, ServiceOrderStatus::Ready);
    app(Cashier::class)->receive($order, PaymentMethod::Pix, $order->totals()->total());
    $desk->moveTo($order, ServiceOrderStatus::Delivered);

    $reminder = ServiceReminder::withoutWorkshopScope()->where('workshop_id', $workshop->id)->sole();

    // The daily run is a console command: no one is signed in.
    Auth::logout();

    return ['workshop' => $workshop, 'vehicle' => $vehicle, 'reminder' => $reminder];
}

it('leaves reminders alone before they are due', function () {
    workshopWithRevision('Auto Center Lopes', 'rita@example.com');

    $this->artisan('reminders:send', ['--date' => '2027-06-04'])->assertSuccessful();

    Notification::assertNothingSent();
    expect(ServiceReminder::withoutWorkshopScope()->sole()->became_due_at)->toBeNull();
});

it('marks a reminder due on its date and e-mails the customer once, however often it runs', function () {
    ['reminder' => $reminder] = workshopWithRevision('Auto Center Lopes', 'rita@example.com');

    $this->artisan('reminders:send', ['--date' => '2027-06-05'])
        ->expectsOutputToContain('1 lembrete(s) vencido(s), 1 aviso(s) enfileirado(s) (e-mail ou WhatsApp).')
        ->assertSuccessful();
    $this->artisan('reminders:send', ['--date' => '2027-06-05'])->assertSuccessful();
    $this->artisan('reminders:send', ['--date' => '2027-06-12'])->assertSuccessful();

    Notification::assertSentOnDemandTimes(ServiceReminderDue::class, 1);
    Notification::assertSentOnDemand(ServiceReminderDue::class, function (ServiceReminderDue $notification, array $channels, object $notifiable): bool {
        $mail = $notification->toMail($notifiable);

        return $notifiable->routes['mail'] === 'rita@example.com'
            && $notification->vehicle === 'Honda Fit (RIT4A21)'
            && $notification->due === '05/06/2027 ou 70.000 km'
            && str_contains($mail->subject, 'Auto Center Lopes')
            && in_array('Agende pelo telefone (11) 98765-4321.', $mail->introLines, true);
    });

    expect($reminder->fresh()?->became_due_at)->not->toBeNull()
        ->and(DB::table('reminder_notifications')->count())->toBe(1);
});

it('marks a reminder due by the current mileage before its date', function () {
    ['vehicle' => $vehicle, 'reminder' => $reminder] = workshopWithRevision('Auto Center Lopes', 'rita@example.com');

    DB::table('vehicles')->where('id', $vehicle->id)->update(['mileage' => 69_999]);
    app(ReminderDispatcher::class)->run(Carbon::parse('2027-01-10'));
    Notification::assertNothingSent();

    DB::table('vehicles')->where('id', $vehicle->id)->update(['mileage' => 70_000]);
    $result = app(ReminderDispatcher::class)->run(Carbon::parse('2027-01-10'));

    expect($result)->toBe(['due' => 1, 'notified' => 1])
        ->and($reminder->fresh()?->became_due_at)->not->toBeNull();
    Notification::assertSentOnDemandTimes(ServiceReminderDue::class, 1);
});

it('waits for a snoozed reminder and tells the customer once more when it comes due again', function () {
    ['reminder' => $reminder] = workshopWithRevision('Auto Center Lopes', 'rita@example.com');
    $dispatcher = app(ReminderDispatcher::class);

    $dispatcher->run(Carbon::parse('2027-06-05'));
    app(ServiceAftercare::class)->snooze($reminder, 30, Carbon::parse('2027-06-06'));

    expect($dispatcher->run(Carbon::parse('2027-07-05')))->toBe(['due' => 0, 'notified' => 0])
        ->and($dispatcher->run(Carbon::parse('2027-07-06')))->toBe(['due' => 1, 'notified' => 1])
        ->and($dispatcher->run(Carbon::parse('2027-07-07')))->toBe(['due' => 1, 'notified' => 0]);

    Notification::assertSentOnDemandTimes(ServiceReminderDue::class, 2);
});

it('marks due without e-mail when the customer has none, and skips closed reminders', function () {
    ['reminder' => $silent] = workshopWithRevision('Oficina Sem E-mail', null);
    ['reminder' => $closed] = workshopWithRevision('Oficina Fechada', 'closed@example.com');
    DB::table('service_reminders')->where('id', $closed->id)->update(['status' => 'done', 'closed_at' => now()]);

    $result = app(ReminderDispatcher::class)->run(Carbon::parse('2027-06-05'));

    expect($result)->toBe(['due' => 1, 'notified' => 0])
        ->and($silent->fresh()?->became_due_at)->not->toBeNull();
    Notification::assertNothingSent();
});

it('runs across every workshop, each message signed by its own shop', function () {
    workshopWithRevision('Auto Center Lopes', 'rita@example.com');
    workshopWithRevision('Mecânica Bom Pistão', 'rita.outra@example.com');

    expect(app(ReminderDispatcher::class)->run(Carbon::parse('2027-06-05')))->toBe(['due' => 2, 'notified' => 2]);

    Notification::assertSentOnDemand(ServiceReminderDue::class, fn (ServiceReminderDue $n, array $c, object $to) => $to->routes['mail'] === 'rita.outra@example.com' && $n->workshopName === 'Mecânica Bom Pistão');
    Notification::assertSentOnDemand(ServiceReminderDue::class, fn (ServiceReminderDue $n, array $c, object $to) => $to->routes['mail'] === 'rita@example.com' && $n->workshopName === 'Auto Center Lopes');
});

it('refuses a malformed date', function () {
    $this->artisan('reminders:send', ['--date' => '05/06/2027'])->assertFailed();
});

it('is scheduled daily without overlapping', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'reminders:send'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('10 8 * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        // Captured for the failure log, not thrown away.
        ->and($event->output)->not->toBe($event->getDefaultOutput());
});

it('logs the result of each run, which the scheduler would otherwise drop', function () {
    workshopWithRevision('Auto Center Lopes', 'rita@example.com');
    Log::spy();

    $this->artisan('reminders:send', ['--date' => '2027-06-05'])->assertSuccessful();

    Log::shouldHaveReceived('info')->once()->with('reminders:send concluído', ['date' => '2027-06-05', 'due' => 1, 'notified' => 1]);
});

it('logs a failed scheduled run as an error, with what the command printed', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'reminders:send'));
    file_put_contents($event->output, "  Falha ao enviar\n");
    Log::spy();

    $event->exitCode = 1;
    $event->callAfterCallbacks(app());

    Log::shouldHaveReceived('error')->once()->with('reminders:send falhou', ['output' => 'Falha ao enviar']);
    @unlink($event->output);
});

it('e-mails a customer who prefers WhatsApp while notifica-api is not the driver', function () {
    ['reminder' => $reminder] = workshopWithRevision('Auto Center Lopes', 'rita@example.com');
    Customer::withoutGlobalScopes()->whereKey($reminder->customer_id)->update(['preferred_channel' => 'whatsapp', 'phone' => '11987650000']);

    app(ReminderDispatcher::class)->run(Carbon::parse('2027-06-05'));

    Notification::assertSentOnDemandTimes(ServiceReminderDue::class, 1);
    expect(DB::table('reminder_notifications')->value('channel'))->toBe('mail');
});

it('sends WhatsApp through notifica-api once, after commit, to a customer who prefers it', function () {
    config(['reminders.driver' => 'notifica-api']);
    Bus::fake([SendNotificaMessage::class]);
    ['reminder' => $reminder] = workshopWithRevision('Auto Center Lopes', null);
    Customer::withoutGlobalScopes()->whereKey($reminder->customer_id)->update(['preferred_channel' => 'whatsapp', 'phone' => '11987650000']);

    app(ReminderDispatcher::class)->run(Carbon::parse('2027-06-05'));
    app(ReminderDispatcher::class)->run(Carbon::parse('2027-06-05'));

    Bus::assertDispatchedTimes(SendNotificaMessage::class, 1);
    Bus::assertDispatched(SendNotificaMessage::class, fn (SendNotificaMessage $job) => $job->payload['channel'] === 'whatsapp'
        && $job->payload['to'] === '+5511987650000'
        && $job->payload['template'] === 'service_reminder'
        && $job->payload['data']['vehicle'] === 'Honda Fit (RIT4A21)'
        && str_starts_with($job->payload['dedupe_key'], "service-reminder:{$reminder->id}:"));
    Notification::assertNothingSent();
    expect(DB::table('reminder_notifications')->sole())->channel->toBe('whatsapp')->recipient->toBe('+5511987650000');
});

it('falls back to e-mail through notifica-api when the preferred phone is not a mobile', function () {
    config(['reminders.driver' => 'notifica-api']);
    Bus::fake([SendNotificaMessage::class]);
    ['reminder' => $reminder] = workshopWithRevision('Auto Center Lopes', 'rita@example.com');
    Customer::withoutGlobalScopes()->whereKey($reminder->customer_id)->update(['preferred_channel' => 'whatsapp', 'phone' => '1133334444']);

    app(ReminderDispatcher::class)->run(Carbon::parse('2027-06-05'));

    Bus::assertDispatched(SendNotificaMessage::class, fn (SendNotificaMessage $job) => $job->payload['channel'] === 'email' && $job->payload['to'] === 'rita@example.com');
});

it('posts to notifica-api with the key and idempotency key, retrying 5xx and failing on 4xx', function () {
    config(['reminders.notifica_api.url' => 'https://notifica.test', 'reminders.notifica_api.key' => 'nt_test']);
    $payload = ['channel' => 'whatsapp', 'to' => '+5511987650000', 'template' => 'service_reminder', 'data' => ['vehicle' => 'Fit'], 'dedupe_key' => 'service-reminder:1:x:whatsapp'];

    Http::fake(['notifica.test/*' => Http::sequence()->push(['error' => 'down'], 503)->push(['id' => 'm1'], 202)->push(['error' => 'bad'], 422)]);

    $job = (new SendNotificaMessage($payload))->withFakeQueueInteractions();
    expect(fn () => $job->handle())->toThrow(RuntimeException::class, '503');

    $job->handle();
    Http::assertSent(fn ($request) => $request->url() === 'https://notifica.test/v1/messages'
        && $request->hasHeader('Authorization', 'Bearer nt_test')
        && $request->hasHeader('Idempotency-Key', 'service-reminder:1:x:whatsapp')
        && $request['channel'] === 'whatsapp');
    $job->assertNotFailed();

    $job->handle();
    $job->assertFailed();
});

it('puts the message back on the queue when notifica-api asks to wait', function (int $status, array $headers, int $delay) {
    Carbon::setTestNow('2027-06-05 10:00:00');
    config(['reminders.notifica_api.url' => 'https://notifica.test', 'reminders.notifica_api.key' => 'nt_test']);
    $payload = ['channel' => 'email', 'to' => 'rita@example.com', 'template' => 'service_reminder', 'data' => [], 'dedupe_key' => 'service-reminder:1:x:email'];

    Http::fake(['notifica.test/*' => Http::response(['error' => 'slow down'], $status, $headers)]);

    $job = (new SendNotificaMessage($payload))->withFakeQueueInteractions();
    $job->handle();

    $job->assertNotFailed();
    $job->assertReleased(delay: $delay);
})->with([
    '429 with seconds' => [429, ['Retry-After' => '120'], 120],
    '429 with an http date' => [429, ['Retry-After' => 'Sat, 05 Jun 2027 13:05:00 GMT'], 300],
    '429 asking for a day is capped at an hour' => [429, ['Retry-After' => '86400'], 3600],
    '408 without the header uses the backoff' => [408, [], 10],
]);
