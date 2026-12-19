<?php

namespace App\Aftercare;

use App\Models\ServiceReminder;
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

    /** The id of the row reserved for this message, or null when it was already sent (or given up on). */
    public function reserve(ServiceReminder $reminder, string $channel, string $recipient): ?int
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

        return $reserved === 0 ? null : (int) DB::table('reminder_notifications')->where($key)->value('id');
    }

    /** Called by the queue when every attempt of a message is spent, or the service refused it. */
    public function markFailed(int $id): void
    {
        DB::table('reminder_notifications')->where('id', $id)->update(['failed_at' => now()]);

        Log::warning('Service reminder not delivered', ['reminder_notification' => $id]);
    }

    /**
     * The last message about each reminder, by reminder id.
     *
     * @param  list<int>  $reminderIds
     * @return array<int, ReminderNotice>
     */
    public function latestFor(array $reminderIds): array
    {
        $notices = [];

        foreach (DB::table('reminder_notifications')->whereIn('service_reminder_id', $reminderIds)->orderBy('sent_at')->orderBy('id')->get() as $row) {
            $notices[(int) $row->service_reminder_id] = ReminderNotice::fromRow($row);
        }

        return $notices;
    }
}
