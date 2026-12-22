<?php

namespace App\Providers;

use App\Agenda\BayAgenda;
use App\Api\WorkshopTokens;
use App\Audit\AuditContext;
use App\Documents\DocForgeRenderer;
use App\Documents\DocumentRenderer;
use App\Documents\DompdfRenderer;
use App\Enums\ServiceOrderStatus;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Scheduling\AgendaApiBayScheduler;
use App\Scheduling\BayScheduler;
use App\Scheduling\LocalBayScheduler;
use App\Support\Tracing\Tracing;
use App\Tenancy\CurrentWorkshop;
use Illuminate\Auth\Access\Response;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Scoped: reset at the start of every request and queued job, so a workshop never leaks into the next one.
        $this->app->scoped(CurrentWorkshop::class);
        $this->app->scoped(AuditContext::class);

        // Where the bay agenda lives (config/scheduling.php); without the service everything stays local.
        $this->app->bind(BayScheduler::class, fn ($app): BayScheduler => match (config('scheduling.driver')) {
            'local' => $app->make(LocalBayScheduler::class),
            'agenda-api' => new AgendaApiBayScheduler(
                $app->make(BayAgenda::class),
                (string) config('scheduling.agenda_api.url'),
                config('scheduling.agenda_api.key') !== null ? (string) config('scheduling.agenda_api.key') : null,
                (int) config('scheduling.agenda_api.timeout'),
                (int) config('scheduling.agenda_api.retries'),
            ),
            default => throw new InvalidArgumentException('SCHEDULING_DRIVER deve ser "local" ou "agenda-api".'),
        });

        // Who prints quotes and receipts (config/documents.php); without doc-forge dompdf does it in-process.
        $this->app->bind(DocumentRenderer::class, fn ($app): DocumentRenderer => match (config('documents.driver')) {
            'dompdf' => $app->make(DompdfRenderer::class),
            'doc-forge' => new DocForgeRenderer(
                (string) config('documents.doc_forge.url'),
                config('documents.doc_forge.key') !== null ? (string) config('documents.doc_forge.key') : null,
                config('documents.fallback') ? $app->make(DompdfRenderer::class) : null,
                (int) config('documents.doc_forge.timeout'),
                (int) config('documents.doc_forge.retries'),
                (int) config('documents.doc_forge.retry_sleep_ms'),
                (int) config('documents.doc_forge.budget') * 1000,
            ),
            default => throw new InvalidArgumentException('DOCUMENTS_DRIVER deve ser "dompdf" ou "doc-forge".'),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Fail loudly in development on lazy loading, unknown attributes and silently discarded fills.
        Model::shouldBeStrict(! $this->app->isProduction());

        // A command run (reminders:send, a scheduled task) is one trace: its log lines and the
        // jobs it queues share the trace_id. Long-running workers are left out: each job
        // brings the trace of whoever queued it. A command called from a request or a job
        // (Artisan::call) stays in the caller's trace.
        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if (! Tracing::active() && ! preg_match('/^(queue|schedule|horizon|octane|serve|pail|tinker)(:|$)/', (string) $event->command)) {
                Tracing::begin();
            }
        });

        // @errorId('form.name') → id of that field's error message (see FieldError).
        Blade::directive('errorId', fn (string $field): string => "<?php echo e(\\App\\Support\\FieldError::id({$field})); ?>");

        // Owners and advisors see who is on the team; only owners change it.
        Gate::define('view-team', fn (User $user): bool => $user->role->canViewTeam());
        Gate::define('manage-team', fn (User $user): bool => $user->role->canManageTeam());

        Gate::define('manage-customers', fn (User $user): bool => $user->role->canManageCustomers());
        Gate::define('manage-catalog', fn (User $user): bool => $user->role->canManageCatalog());
        Gate::define('manage-stock', fn (User $user): bool => $user->role->canManageStock());
        Gate::define('manage-quotes', fn (User $user): bool => $user->role->canManageQuotes());

        Gate::define('manage-schedule', fn (User $user): bool => $user->role->canManageSchedule());
        Gate::define('manage-workshop', fn (User $user): bool => $user->role->canManageWorkshop());
        Gate::define('view-audit-log', fn (User $user): bool => $user->role->canViewAuditLog());

        Gate::define('receive-payments', fn (User $user): bool => $user->role->canReceivePayments());
        Gate::define('deliver-with-balance', fn (User $user): bool => $user->role->canDeliverWithBalance());

        // API tokens act for the whole workshop: only owners issue and revoke them.
        Gate::define('manage-api-tokens', fn (User $user): bool => $user->role->canManageTeam());

        // Defence in depth: tokens are revoked when their owner is demoted or deactivated,
        // and a token whose owner no longer qualifies never authenticates anyway.
        Sanctum::authenticateAccessTokensUsing(fn (PersonalAccessToken $token, bool $isValid): bool => $isValid
            && $token->tokenable instanceof User
            && $token->tokenable->isActive()
            && $token->tokenable->isOwner());

        Gate::define('manage-service-orders', fn (User $user): bool => $user->role->canManageServiceOrders());

        // A mechanic only knows about the orders assigned to them: anything else is a 404, not a 403.
        Gate::define('view-service-order', function (User $user, ServiceOrder $order): Response {
            if ($user->role->canManageServiceOrders() || $order->isAssignedTo($user)) {
                return Response::allow();
            }

            return Response::denyAsNotFound();
        });

        // Mechanics move their own orders through the work; handing the car back is the front desk's.
        Gate::define('move-service-order', function (User $user, ServiceOrder $order, ServiceOrderStatus $target): bool {
            if ($user->role->canManageServiceOrders()) {
                return true;
            }

            return $order->isAssignedTo($user) && $target !== ServiceOrderStatus::Delivered;
        });

        Route::pattern('invitation', '[0-9]+');
        Route::pattern('customer', '[0-9]+');
        Route::pattern('member', '[0-9]+');
        Route::pattern('quote', '[0-9]+');
        Route::pattern('order', '[0-9]+');
        Route::pattern('payment', '[0-9]+');
        Route::pattern('apiToken', '[0-9]+');
        Route::pattern('vehicle', '[0-9]+');
        Route::pattern('serviceOrder', '[0-9]+');
        Route::model('order', ServiceOrder::class);

        // Users are not workshop-scoped (login needs them), so team routes bind
        // `{member}` to the current workshop explicitly: anyone else is a 404.
        Route::bind('member', fn (string $value): User => User::query()
            ->where('workshop_id', $this->app->make(CurrentWorkshop::class)->id())
            ->whereKey($value)
            ->firstOrFail());

        // Tokens are not workshop-scoped either: bind only those issued inside the workshop.
        Route::bind('apiToken', fn (string $value): PersonalAccessToken => WorkshopTokens::query($this->app->make(CurrentWorkshop::class)->id())
            ->whereKey($value)
            ->firstOrFail());

        // API: per token, so one noisy integration cannot starve the others of the same workshop.
        RateLimiter::for('api', function (Request $request): Limit {
            $token = $request->user()?->currentAccessToken();

            return Limit::perMinute(60)->by(
                $token instanceof PersonalAccessToken ? 'token:'.$token->getKey() : 'ip:'.$request->ip(),
            );
        });

        // Creating accounts is cheap for bots: a few sign ups per visitor and minute is plenty.
        RateLimiter::for('registration', fn (Request $request) => Limit::perMinute(3)->by((string) $request->ip()));

        // Public quote answers: a customer submits once; a few retries per minute is generous.
        RateLimiter::for('quote-approval', fn (Request $request) => Limit::perMinute(10)->by((string) $request->ip()));
    }
}
