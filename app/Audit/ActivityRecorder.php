<?php

namespace App\Audit;

use App\Enums\AuditAction;
use App\Enums\AuditSubject;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Turns model events into activity log entries.
 *
 * Values are stored raw (as written to the database), only for the fields that
 * changed, and never for fields the model hides or excludes from auditing. The
 * entry belongs to the record's own workshop, which also covers writes made
 * outside a request (sign-up, the public quote approval, console commands).
 * Fields a model lists in `auditRedact()` are logged as changed without their value.
 */
final class ActivityRecorder
{
    public function __construct(private readonly AuthFactory $auth, private readonly AuditContext $context) {}

    public function created(Model $subject): void
    {
        $after = $this->redact($subject, $this->auditable($subject, $subject->getAttributes()));

        $this->record($subject, AuditAction::Created, ['after' => $after]);
    }

    public function updated(Model $subject): void
    {
        $changed = array_keys($this->auditable($subject, $subject->getChanges()));

        if ($changed === []) {
            return;
        }

        $before = [];
        $after = [];

        foreach ($changed as $field) {
            $before[$field] = $subject->getRawOriginal($field);
            $after[$field] = $subject->getAttributes()[$field] ?? null;
        }

        $this->record($subject, AuditAction::Updated, ['before' => $this->redact($subject, $before), 'after' => $this->redact($subject, $after)]);
    }

    public function deleted(Model $subject): void
    {
        $before = $this->redact($subject, $this->auditable($subject, $subject->getRawOriginal()));

        $this->record($subject, AuditAction::Deleted, ['before' => $before]);
    }

    public function restored(Model $subject): void
    {
        $this->record($subject, AuditAction::Restored, []);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function record(Model $subject, AuditAction $action, array $changes): void
    {
        $workshopId = $subject->getAttributes()['workshop_id'] ?? null;

        if ($workshopId === null) {
            return;
        }

        $actor = $this->auth->guard()->user();
        $actor = $actor instanceof User && $actor->workshop_id === (int) $workshopId ? $actor : null;

        $activity = new Activity;
        $activity->forceFill([
            'workshop_id' => (int) $workshopId,
            'user_id' => $actor?->id,
            // No member signed in: the context may still say who acted (the customer's link).
            'user_name' => $actor !== null ? $actor->name : $this->context->actor(),
            'action' => $action,
            'subject_type' => AuditSubject::of($subject),
            'subject_id' => (int) $subject->getKey(),
            'subject_label' => mb_substr($this->label($subject), 0, 200),
            'diff' => $changes,
        ]);

        // The workshop comes from the record itself, which already passed its own tenancy
        // checks (or, for members, is not workshop-scoped at all). Skipping model events here
        // only skips the "current workshop" guard, which would wrongly refuse platform-level
        // writes such as sign-up; immutability is enforced on update and delete, not create.
        Activity::withoutEvents(fn (): bool => $activity->save());
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function auditable(Model $subject, array $attributes): array
    {
        $excluded = [
            'id', 'workshop_id', 'created_at', 'updated_at', 'deleted_at',
            'password', 'remember_token',
            ...$subject->getHidden(),
            ...(method_exists($subject, 'auditExclude') ? $subject->auditExclude() : []),
        ];

        return array_diff_key($attributes, array_flip($excluded));
    }

    /**
     * Personal documents and the like: the log says they changed, never to what.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function redact(Model $subject, array $values): array
    {
        foreach (method_exists($subject, 'auditRedact') ? $subject->auditRedact() : [] as $field) {
            if (array_key_exists($field, $values) && $values[$field] !== null) {
                $values[$field] = Activity::REDACTED;
            }
        }

        return $values;
    }

    private function label(Model $subject): string
    {
        if (method_exists($subject, 'auditLabel')) {
            return (string) $subject->auditLabel();
        }

        $attributes = $subject->getAttributes();

        return (string) ($attributes['name'] ?? $attributes['code'] ?? '#'.$subject->getKey());
    }
}
