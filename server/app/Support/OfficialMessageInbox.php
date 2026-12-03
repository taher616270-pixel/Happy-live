<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\OfficialMessage;
use App\Services\Notifications\NotificationTypes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The notifications inbox of a user (official_messages rows), in ONE place so the list, the unread badge and the read/open endpoints
 * cannot disagree on what the user can see.
 *
 *   the rows addressed to the user (user_id = him) or to everybody (user_id = 0).
 *
 * What the user did with a message is one row of official_message_reads (read_at / opened_at), which the panel counts per message.
 */
final class OfficialMessageInbox
{
    /** a read-all marks at most this many unread messages in one call (the newest first); the app calls again if it wants more */
    private const READ_ALL_LIMIT = 1000;

    /** the messages $userId can see; $type null = every type */
    public static function visible(Builder $query, int $userId, ?int $type): Builder
    {
        return NotificationTypes::hideLockedFrom($query, $userId)->whereIn('user_id', [0, $userId])->when($type !== null, fn (Builder $q) => $q->where('type', $type));
    }

    /**
     * Put read_at / opened_at on the models of a page (is_read, read_at, opened_at are what the resource prints).
     *
     * @param iterable<OfficialMessage> $messages
     */
    public static function attachReadState(iterable $messages, int $userId): void
    {
        $ids = [];
        foreach ($messages as $m) {
            $ids[] = (int) $m->id;
        }
        $reads = $ids === [] ? collect() : DB::table('official_message_reads')
            ->where('user_id', $userId)->whereIn('official_message_id', $ids)->get(['official_message_id', 'read_at', 'opened_at'])->keyBy('official_message_id');

        $seen = self::legacySeenUntil($userId);
        foreach ($messages as $m) {
            $row = $reads->get((int) $m->id);
            $legacy = $row === null && $seen !== null && (string) $m->getRawOriginal('created_at') <= $seen ? $seen : null;
            $m->setAttribute('read_at', $row->read_at ?? $legacy);
            $m->setAttribute('opened_at', $row->opened_at ?? null);
        }
    }

    /**
     * The user read (and, when $opened, opened) one message. False = he cannot see that message (nothing is written).
     * A second call never moves the first time.
     */
    public static function mark(int $userId, int $messageId, bool $opened): bool
    {
        $visible = self::visible(OfficialMessage::query()->whereKey($messageId), $userId, null)->exists();
        if (! $visible) {
            return false;
        }
        self::upsert($userId, [$messageId], $opened);

        return true;
    }

    /** the messages $userId can see and has not read: what the list marks unread, what the badge counts and what read_all marks */
    public static function unread(int $userId, ?int $type): Builder
    {
        $seen = self::legacySeenUntil($userId);

        return self::visible(OfficialMessage::query(), $userId, $type)
            ->when($seen !== null, fn (Builder $q) => $q->where('official_messages.created_at', '>', $seen))
            ->whereNotExists(function ($q) use ($userId) {
                $q->select(DB::raw(1))->from('official_message_reads')
                    ->whereColumn('official_message_reads.official_message_id', 'official_messages.id')
                    ->where('official_message_reads.user_id', $userId)
                    ->whereNotNull('official_message_reads.read_at');
            });
    }

    /** Before the per-message read state existed the app moved one "seen until" moment per user (user_counters system_message); what is older than it was seen. It no longer moves. */
    private static function legacySeenUntil(int $userId): ?string
    {
        $date = DB::table('user_counters')->where('user_id', $userId)->where('type', 'system_message')->value('date');

        return $date === null ? null : (string) $date;
    }

    /** the unread badge: exactly the rows the list shows unread (read_all clears it) */
    public static function unreadCount(int $userId, ?int $type): int
    {
        return self::unread($userId, $type)->count();
    }

    /** every unread message of the user (of one $type, or all) is read; returns how many it marked */
    public static function markAllRead(int $userId, ?int $type): int
    {
        $ids = self::unread($userId, $type)
            ->orderByDesc('official_messages.id')->limit(self::READ_ALL_LIMIT)->pluck('official_messages.id')->map(fn ($id) => (int) $id)->all();

        foreach (array_chunk($ids, 200) as $chunk) {
            self::upsert($userId, $chunk, false);
        }

        return count($ids);
    }

    /**
     * Store a notification of $row for $userId, or, when he already has a row of the same event (kind) from the same sender written at or after
     * $since, make that row the new notification instead of adding a second one: its text, picture and data are the new ones, its date
     * (created_at, what the list sorts by) is now, and his read mark of it is taken away, so it is unread again.
     *
     * The check and the write are ONE step per recipient. His users row is locked first and the lock lasts to the commit (to the caller's commit
     * when the call is inside a transaction), so two sends of the same moment queue there and the second finds the first's row; the lookup is a
     * locking read, so it sees that row whatever snapshot a surrounding transaction holds.
     *
     * @param array<string,mixed> $row the columns of the new row (kind and from_user_id included, the latter may be null)
     * @return array{id:int, replaced:bool, was_read:bool} was_read: the replaced row had counted as read (a new row never has)
     */
    public static function replaceOrStore(int $userId, array $row, \DateTimeInterface $since): array
    {
        return DB::transaction(function () use ($userId, $row, $since): array {
            DB::table('users')->where('id', $userId)->lockForUpdate()->value('id');

            $found = DB::table('official_messages')
                ->where('user_id', $userId)->where('type', $row['type'])->where('kind', $row['kind'])->where('from_user_id', $row['from_user_id'])
                ->where('created_at', '>=', $since)
                ->orderByDesc('created_at')->orderByDesc('id')
                ->lockForUpdate()->first(['id', 'created_at']);

            if ($found === null) {
                return ['id' => (int) DB::table('official_messages')->insertGetId($row), 'replaced' => false, 'was_read' => false];
            }

            $wasRead = self::countedRead($userId, (int) $found->id, (string) $found->created_at);
            // the new notification is the row: what it does not carry is cleared too, or the old picture/type/data would outlive its text
            $new = $row + ['notification_type' => null, 'data' => null];
            unset($new['user_id']);
            DB::table('official_messages')->where('id', $found->id)->update($new);
            DB::table('official_message_reads')->where('official_message_id', $found->id)->where('user_id', $userId)->delete();

            return ['id' => (int) $found->id, 'replaced' => true, 'was_read' => $wasRead];
        }, 3);
    }

    /** the row is not in unread() for the reasons of the reader: he read it, or it is older than the old "seen until" moment */
    private static function countedRead(int $userId, int $messageId, string $createdAt): bool
    {
        $seen = self::legacySeenUntil($userId);

        return ($seen !== null && $createdAt <= $seen)
            || DB::table('official_message_reads')->where('user_id', $userId)->where('official_message_id', $messageId)->whereNotNull('read_at')->exists();
    }

    /** @param list<int> $messageIds */
    private static function upsert(int $userId, array $messageIds, bool $opened): void
    {
        if ($messageIds === []) {
            return;
        }
        $now = now()->toDateTimeString();
        $bindings = [];
        foreach ($messageIds as $id) {
            array_push($bindings, $id, $userId, $now, $opened ? $now : null);
        }
        DB::statement(
            'INSERT INTO official_message_reads (official_message_id, user_id, read_at, opened_at) VALUES ' . implode(', ', array_fill(0, count($messageIds), '(?, ?, ?, ?)'))
            . ' ON DUPLICATE KEY UPDATE read_at = COALESCE(read_at, VALUES(read_at)), opened_at = COALESCE(opened_at, VALUES(opened_at))',
            $bindings
        );
    }
}
