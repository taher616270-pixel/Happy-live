<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use App\Domain\Services\BanEnforcer;
use App\Helpers\Common;
use Modules\VoiceRooms\Support\RoomData;
use App\Models\Ban;
use App\Models\User;
use App\Services\BanGuard;
use App\Support\BanRestrictions;
use Modules\VoiceRooms\Support\Rooms\RoomPresence;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * What a ban does in the voice rooms and their engine: out of the rooms, off the seats, kept out of a room he was in, the room's list of who
 * may not write. The ban engine of the base ({@see BanEnforcer}) is general; it calls this through the handlers and hooks the rooms register
 * (RoomBans::register), so the base names no room, seat or chat.
 */
final class RoomBanEnforcement
{
    /** What the engine's PUT /rooms/:name/chat-bans accepts (src/utils/roomMetadataLimits.js): keep in step. */
    private const CHAT_BANS_MAX_ENTRIES = 200;
    private const CHAT_BANS_MAX_BYTES = 5000;

    public function __construct(private readonly BanEnforcer $enforcer)
    {
    }

    /** Where he is and the room-side half of taking him out: the voice rooms feature answers, a base without it answers 'nowhere'. */
    public function rooms(): RoomPresence
    {
        return app(RoomPresence::class);
    }

    /** A room as the callers hand it over: its id, or the model of the rooms feature (the base never reads it). */
    private static function roomIdOf(int|Model $room): int
    {
        return $room instanceof Model ? (int) $room->getKey() : $room;
    }

    /**
     * Who owns the room. A model the caller already holds says it itself (its uid); only a bare id is asked of the
     * port, which a base without the voice rooms answers 'nobody' - and then a live room's owner would be treated as
     * a stranger in his own room.
     */
    public function ownerOf(int|Model $room): ?int
    {
        if ($room instanceof Model && $room->getAttribute('uid') !== null) {
            return (int) $room->getAttribute('uid');
        }

        return $this->rooms()->ownerIdOf(self::roomIdOf($room));
    }

    /**
     * Writing inside a room cannot be refused by the server (the chat is a client-published
     * data-channel message), so the room carries the list of who may not write
     * (`_chat_bans` in the ROOM metadata, which only the engine writes) and the kit drops
     * that sender's chat on every receiver. Participant metadata would not do: every joiner can
     * rewrite his own. The list is rebuilt from our bans, never read back and patched, so a
     * repeat is harmless and two bans at once cannot lose each other.
     */
    public function flagChatBan(User $user): void
    {
        foreach ($this->roomsOf($user) as $roomId) {
            $this->enforcer->step('chat ban list', $user, fn () => $this->syncChatBans($roomId));
        }
    }

    /**
     * Write the room's `_chat_bans`: everybody in it (visitor, seat, or $alsoUserId who is
     * joining right now) holding an active writing ban, with the end of that ban or null.
     *
     * @throws \RuntimeException when the engine did not take it
     */
    public function syncChatBans(int|Model $room, ?int $alsoUserId = null): void
    {
        $roomId = self::roomIdOf($room);
        $ids = collect($this->rooms()->userIdsIn($roomId));
        if ($alsoUserId !== null) {
            $ids->push($alsoUserId);
        }

        $uids = User::query()->whereIn('id', $ids->filter()->unique()->values())->pluck('uid', 'id');
        $banned = [];

        Ban::query()->whereIn('uid', $uids->values())->where('type', 'restriction')
            ->where('restriction', \App\Support\BanRestrictions::roleKey('blocks_chat_write'))->active()->get()
            ->each(function (Ban $ban) use ($uids, &$banned) {
                $id = $uids->search($ban->uid);
                if ($id !== false) {
                    $banned[(string) $id] = $ban->endsAt()?->utc()->format('Y-m-d\TH:i:s\Z');
                }
            });

        $banned = $this->fitChatBans($banned, $roomId, $alsoUserId);

        $outcome = null;
        app(\Modules\VoiceRooms\Contracts\StreamEngine::class)->setChatBans((string) $roomId, $banned, $outcome);
        $this->enforcer->assertDelivered($outcome, 'chat ban list');
    }
    /**
     * The engine refuses a list over 200 entries or 5000 bytes, and a refusal drops EVERYBODY off the list.
     * So the list is trimmed here instead: the person joining first, then permanent bans, then the ones
     * ending last, until it fits. A room with that many writing bans at once is logged.
     *
     * @param  array<string, string|null>  $banned
     * @return array<string, string|null>
     */
    public function fitChatBans(array $banned, int $roomId, ?int $alsoUserId): array
    {
        $fits = fn (array $list) => count($list) <= self::CHAT_BANS_MAX_ENTRIES
            && strlen((string) json_encode($list === [] ? new \stdClass() : $list)) <= self::CHAT_BANS_MAX_BYTES;

        if ($fits($banned)) {
            return $banned;
        }

        $ids = array_keys($banned);
        usort($ids, function ($a, $b) use ($banned, $alsoUserId) {
            $rank = fn ($id) => (string) $id === (string) $alsoUserId ? 0 : ($banned[$id] === null ? 1 : 2);
            if ($rank($a) !== $rank($b)) {
                return $rank($a) <=> $rank($b);
            }

            return strcmp((string) $banned[$b], (string) $banned[$a]);
        });

        $kept = [];
        foreach ($ids as $id) {
            $try = $kept + [(string) $id => $banned[$id]];
            if (! $fits($try)) {
                break;
            }
            $kept = $try;
        }

        Log::warning('chat ban list trimmed to fit the engine bound', ['room_id' => $roomId, 'wanted' => count($banned), 'kept' => count($kept)]);

        return $kept;
    }

    /**
     * participant_joined from the engine: someone may arrive holding a media token minted before his ban
     * (he was not in the room when the ban landed, so no kick found him). Whatever stops him is applied
     * the moment he shows up: out of the room again for an account / device / room-entry ban, onto the
     * room's chat-ban list for a writing ban. Cheap on the common path: one cached ban snapshot read.
     */
    public function onJoined(int|Model $room, User $user): void
    {
        $bans = app(BanGuard::class)->activeAccountBans((string) $user->uid);
        if ($bans === []) {
            return;
        }
        $roomId = self::roomIdOf($room);
        $types = array_map(fn (array $b) => $b['type'] === 'restriction' ? 'restriction:' . $b['restriction'] : $b['type'], $bans);
        $own = $this->ownerOf($room) === (int) $user->id;

        $full = array_intersect(['normal', 'device'], $types) !== [];
        if (($full && ! $own) || (in_array('restriction:' . \App\Support\BanRestrictions::roleKey('blocks_room_entry'), $types, true) && ! $own)) {
            // For as long as the ban that sent him away lasts, not forever: the engine row would outlive it.
            $this->banFromRoom($user, $room, $this->latestEnd($bans, $full));
            $this->enforcer->step('remove visitor', $user, fn () => $this->rooms()->removeVisitor((int) $user->id, $roomId));
            $this->kick($user, $roomId, $user->id);

            return;
        }

        if (in_array('restriction:' . \App\Support\BanRestrictions::roleKey('blocks_chat_write'), $types, true)) {
            $this->enforcer->step('chat ban list', $user, fn () => $this->syncChatBans($roomId, $user->id));
        }
    }

    /**
     * When the bans that bar him from a room end: the latest end among them, or null when one is permanent.
     *
     * @param  array<int, array<string, mixed>>  $bans  active snapshots
     */
    public function latestEnd(array $bans, bool $fullOnly): ?Carbon
    {
        $latest = null;
        foreach ($bans as $ban) {
            $counts = $fullOnly
                ? in_array($ban['type'], ['normal', 'device'], true)
                : ($ban['type'] === 'restriction' && $ban['restriction'] === \App\Support\BanRestrictions::roleKey('blocks_room_entry'));
            if (! $counts && ! ($ban['type'] === 'restriction' && $ban['restriction'] === \App\Support\BanRestrictions::roleKey('blocks_room_entry'))) {
                continue;
            }
            if (($ban['expires_at_iso'] ?? null) === null) {
                return null;
            }
            $end = Carbon::parse($ban['expires_at_iso']);
            $latest = $latest === null || $end->greaterThan($latest) ? $end : $latest;
        }

        return $latest;
    }

    public function dropFromSeats(User $user): void
    {
        foreach ($this->rooms()->seatRoomIds((int) $user->id) as $roomId) {
            // Stop the audio first: a freed seat with a live publisher still speaks.
            $this->enforcer->step('forbid stream', $user, function () use ($user, $roomId) {
                $outcome = null;
                app(\Modules\VoiceRooms\Contracts\StreamEngine::class)->forbidStream((string) $roomId, (string) $user->id, $outcome);
                $this->enforcer->assertDelivered($outcome, 'forbid stream');
            });
            $this->enforcer->step('free seat', $user, fn () => $this->rooms()->freeSeat((int) $user->id, $roomId));
        }
    }

    /**
     * Room-entry ban: the engine refuses him back into a room he was in (a room-scoped engine
     * ban, enforced at the token mint and at the joined webhook), so the media token he still
     * holds cannot walk him back in. Rooms he was not in are covered by our token endpoint
     * refusing the mint; a project-wide engine ban would also shut his own room.
     */
    public function banFromRoom(User $user, int|Model $room, ?\DateTimeInterface $until): void
    {
        $roomId = self::roomIdOf($room);
        if ($this->ownerOf($room) === (int) $user->id) {
            return;
        }
        $seconds = $until === null ? null : max(1, $until->getTimestamp() - now()->timestamp);

        $this->enforcer->step('engine room ban', $user, function () use ($user, $roomId, $seconds) {
            $outcome = null;
            app(\Modules\VoiceRooms\Contracts\StreamEngine::class)->banUser((string) $user->id, (string) $roomId, null, $seconds, $outcome);
            $this->enforcer->assertDelivered($outcome, 'engine room ban');
            $this->rememberRoomBan($user, $roomId);
        });
    }

    /**
     * Which rooms carry a room-scoped engine ban for him. The engine's unban without a room clears
     * every row of an identity, so lifting an ACCOUNT ban would also lift a room-entry ban still
     * standing; this is what lets us put those back. A cache entry (redis in production): losing it
     * costs the engine-side hardening only, the token endpoint still refuses the rooms.
     */
    public function rememberRoomBan(User $user, int $roomId): void
    {
        $key = 'ban_room_scoped_' . $user->id;
        $rooms = (array) Cache::get($key, []);
        $rooms[$roomId] = true;
        Cache::put($key, $rooms, now()->addDays(60));
    }

    public function reapplyRoomBans(User $user): void
    {
        $entry = \App\Support\BanRestrictions::roleKey('blocks_room_entry');
        $ban = $entry === null ? null : $this->enforcer->activeBan($user, 'restriction', $entry);
        if ($ban === null) {
            return;
        }
        $until = ($ban['expires_at_iso'] ?? null) === null ? null : Carbon::parse($ban['expires_at_iso']);

        // The rooms come from what the database remembers (rooms he entered in the last hour, the ones a
        // live media token can still rejoin) plus the cache; a cache flush alone loses nothing.
        $roomIds = collect($this->rooms()->enteredRoomIdsSince((int) $user->id, now()->subHour()))
            ->merge(array_keys((array) Cache::get('ban_room_scoped_' . $user->id, [])))
            ->filter()->unique()->values();

        // Only rooms that still exist (a cache entry can outlive its room).
        foreach ($roomIds as $roomId) {
            if ($this->rooms()->ownerIdOf((int) $roomId) !== null) {
                $this->banFromRoom($user, (int) $roomId, $until);
            }
        }
    }

    /** @param  array<string, mixed>|null  $ban */
    public function keepOutOfRooms(User $user, ?array $ban): void
    {
        $until = ($ban['expires_at_iso'] ?? null) === null ? null : Carbon::parse($ban['expires_at_iso']);

        foreach ($this->roomsOf($user) as $roomId) {
            $this->banFromRoom($user, $roomId, $until);
        }

        $this->removeFromRooms($user, closeOwn: false, skipOwn: true);
    }

    public function removeFromRooms(User $user, bool $closeOwn, bool $skipOwn = false): void
    {
        // A full ban closes every room he owns, live or not: guests sit in a room whose owner is away.
        foreach ($this->roomsOf($user, everyOwnRoom: $closeOwn) as $roomId) {
            if ($skipOwn && $this->rooms()->ownerIdOf($roomId) === (int) $user->id) {
                continue;
            }
            $this->leaveRoom($user, $roomId, $closeOwn);
        }
    }

    public function leaveRoom(User $user, int $roomId, bool $closeOwn): void
    {
        $this->enforcer->step('free seat', $user, fn () => $this->rooms()->freeSeat((int) $user->id, $roomId));

        if ($closeOwn && $this->rooms()->ownerIdOf($roomId) === (int) $user->id) {
            // His own room: nobody is left running a room its owner may not use.
            $others = $this->rooms()->visitorIdsOf($roomId, (int) $user->id);
            $this->enforcer->step('close own room', $user, fn () => $this->rooms()->closeRoom($roomId));
            foreach ($others as $otherId) {
                $this->kick($user, $roomId, (int) $otherId);
            }
        }

        $this->enforcer->step('remove visitor', $user, fn () => $this->rooms()->removeVisitor((int) $user->id, $roomId));
        $this->enforcer->step('close the door', $user, fn () => \Modules\VoiceRooms\Support\RoomDoor::putOut($roomId, (int) $user->id));
        $this->kick($user, $roomId, $user->id);
    }

    public function kick(User $actor, int $roomId, int $identity): void
    {
        $this->enforcer->step('engine kick', $actor, function () use ($roomId, $identity) {
            $outcome = null;
            app(\Modules\VoiceRooms\Contracts\StreamEngine::class)->kickUser((string) $roomId, (string) $identity, $outcome);
            $this->enforcer->assertDelivered($outcome, 'engine kick');
        });
    }

    /**
     * Every room this user is in (the voice rooms feature answers; see {@see RoomPresence::roomIdsOf}).
     *
     * @return list<int>
     */
    public function roomsOf(User $user, bool $everyOwnRoom = false): array
    {
        return $this->rooms()->roomIdsOf((int) $user->id, (int) $user->now_room_uid, $everyOwnRoom);
    }

    /** what lifting a room-entry ban undoes in the engine (registered by the rooms as the `lifted` handler of their room-entry restriction) */
    public function liftedRoomEntry(User $user): void
    {
        // The engine's DELETE without a room clears every ban row of this identity, so it is only
        // safe once no account / device ban and no other room-entry ban stands.
        $entry = \App\Support\BanRestrictions::roleKey('blocks_room_entry');
        if ($entry !== null
            && ! $this->enforcer->activeBan($user, 'normal') && ! $this->enforcer->activeBan($user, 'device')
            && ! $this->enforcer->activeBan($user, 'restriction', $entry)) {
            $this->enforcer->step('engine room unban', $user, function () use ($user) {
                $outcome = null;
                app(\Modules\VoiceRooms\Contracts\StreamEngine::class)->unbanUser((string) $user->id, null, $outcome);
                $this->enforcer->assertDelivered($outcome, 'engine room unban');
            });
            Cache::forget('ban_room_scoped_' . $user->id);
        }
    }

    /**
     * The panel's ban, right after it was committed: out of every room he is in at once, a room-entry ban on each, and the
     * ban-device command to the rooms of a full ban. Answers the warnings of the steps that could not be done right now.
     *
     * @param array<string,mixed> $ctx
     * @return list<string>
     */
    public function afterPanelBan(User $user, array $ctx): array
    {
        $warnings = [];
        $presence = $this->rooms();
        $currentRoomId = $presence->currentRoomId((int) $user->id, (int) $user->now_room_uid);
        $roomIds = $presence->visitingRoomIds((int) $user->id, $currentRoomId);

        // "No entering rooms" takes effect at once: out of every room they are
        // in. Their own open room is "opening a room", which
        // leaves a running room alone.
        if (($roomEntry = BanRestrictions::roleKey('blocks_room_entry')) !== null && in_array($roomEntry, $ctx['restrictions'], true)) {
            foreach (array_filter($roomIds, fn (int $roomId) => $presence->ownerIdOf($roomId) !== (int) $user->id) as $roomId) {
                try {
                    $presence->removeVisitor((int) $user->id, $roomId);
                    \Modules\VoiceRooms\Support\RoomDoor::putOut($roomId, (int) $user->id);
                    $outcome = null;
                    app(\Modules\VoiceRooms\Contracts\StreamEngine::class)->kickUser((string) $roomId, (string) $user->id, $outcome);
                    $this->banFromRoom($user, $roomId, $ctx['expires_at']);
                    // 404: the engine has no such participant, so they are already out.
                    if (!$outcome['delivered'] && $outcome['status'] !== 404) {
                        throw new \RuntimeException('engine kick not delivered: ' . $outcome['reason'] . ' ' . $outcome['status']);
                    }
                } catch (\Throwable $e) {
                    Log::warning('ban: removing the user from a room failed', ['user_id' => $user->id, 'room_id' => $roomId, 'error' => $e->getMessage()]);
                    $warnings[] = __('Could not remove the user from room :room right now. The ban is in force: they are refused the next time they join a room.', ['room' => $roomId]);
                }
                if ($roomId === $currentRoomId) {
                    User::whereKey($user->id)->update(['now_room_uid' => 0]);
                }
            }
        }

        foreach ($ctx['new_full_ban'] ? $roomIds : [] as $roomId) {
            RoomData::sendToStream_4('SendCustomCommand', $roomId, $user->id, $user->id, json_encode([
                'messageContent' => [
                    'message' => 'banDevice',
                    'userId' => $user->id,
                    'reason_ar' => $ctx['reason_ar'],
                    'reason_en' => $ctx['reason_en'],
                    'duration' => $ctx['duration'],
                ],
            ]));
        }

        return $warnings;
    }
}
