<?php

namespace App\Aftercare;

use App\Models\ServiceReminder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The only writer of reminder_notifications: one row per reminder, channel and due
 * target, reserved before sending so the customer never hears twice about the same
 * thing. A message that failed for good frees its row for the next daily runs, up to
 * MAX_ATTEMPTS, so an outage delays the reminder instead of losing it.
 */
final class ReminderNotices
{
    public const MAX_ATTEMPTS = 5;

    /** Ends the due_key of a message sent to who no longer owns the car, followed by its id. */
    private const RETIRED = '#';

    /** The right to send this message, or null when it was already sent (or given up on). */
    public function reserve(ServiceReminder $reminder, string $channel, string $recipient): ?ReminderTicket
    {
        $key = ['service_reminder_id' => $reminder->id, 'channel' => $channel, 'due_key' => $reminder->dueKey()];

        $reserved = DB::table('reminder_notifications')->insertOrIgnore([
            ...$key,
            'workshop_id' => $reminder->workshop_id,
            'recipient' => $recipient,
            'sent_at' => now(),
        ]);

        if ($reserved === 0) {
            $reserved = DB::table('reminder_notifications')
                ->where($key)
                ->whereNotNull('failed_at')
                ->where('attempts', '<', self::MAX_ATTEMPTS)
                ->update(['failed_at' => null, 'attempts' => DB::raw('attempts + 1'), 'recipient' => $recipient, 'sent_at' => now()]);
        }

        $row = $reserved === 0 ? null : DB::table('reminder_notifications')->where($key)->first(['id', 'attempts']);

        return $row === null ? null : new ReminderTicket((int) $row->id, (int) $row->attempts);
    }

    /**
     * Asked right before sending. False for a job left over from an attempt that a later
     * daily run already replaced (queue:retry on an old failure); a retry of the current
     * attempt goes through and takes the failure mark off.
     */
    public function stillValid(ReminderTicket $ticket): bool
    {
        return $this->row($ticket)->update(['failed_at' => null]) > 0;
    }

    /** Called by the queue when every attempt of a message is spent, or the service refused it. */
    public function markFailed(ReminderTicket $ticket): void
    {
        if ($this->row($ticket)->update(['failed_at' => now()]) > 0) {
            Log::warning('Service reminder not delivered', ['reminder_notification' => $ticket->noticeId, 'attempt' => $ticket->attempt]);
        }
    }

    /**
     * The reminders now belong to another customer. What was sent stays recorded, with a
     * due target of its own: it no longer counts as "already told", and a message still in
     * the queue is not delivered to the previous owner.
     *
     * @param  array<int, int>  $reminderIds
     */
    public function retire(array $reminderIds): void
    {
        DB::table('reminder_notifications')
            ->whereIn('service_reminder_id', $reminderIds)
            ->where('due_key', 'not like', '%'.self::RETIRED.'%')
            ->update(['due_key' => DB::raw("due_key || '".self::RETIRED."' || id")]);
    }

    /**
     * The last message about each reminder, by reminder id.
     *
     * @param  Collection<int, ServiceReminder>  $reminders
     * @return array<int, ReminderNotice>
     */
    public function latestFor(Collection $reminders): array
    {
        $byId = $reminders->keyBy('id');
        $notices = [];

        foreach (DB::table('reminder_notifications')->whereIn('service_reminder_id', $byId->keys()->all())->where('due_key', 'not like', '%'.self::RETIRED.'%')->orderBy('sent_at')->orderBy('id')->get() as $row) {
            $id = (int) $row->service_reminder_id;
            $notices[$id] = ReminderNotice::fromRow($row, $byId->get($id)?->dueKey());
        }

        return $notices;
    }

    private function row(ReminderTicket $ticket): Builder
    {
        return DB::table('reminder_notifications')
            ->where('id', $ticket->noticeId)
            ->where('attempts', $ticket->attempt)
            ->where('due_key', 'not like', '%'.self::RETIRED.'%');
    }
}
