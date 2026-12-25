<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Charisma;

use Illuminate\Support\Facades\Cache;
use Modules\VoiceRooms\Gifts\Events\RoomCharismaCredited;
use Modules\VoiceRooms\Charisma\RoomCharismaStore;

/**
 * The receivers of a gift in a room earned charisma: the per-room, per-receiver running totals live here (the backend is the only
 * writer, the client renders what the gift frame carries), and the new totals go back on the event for the frame.
 */
final class CreditRoomCharisma
{
    public function handle(RoomCharismaCredited $event): void
    {
        $mark = $event->onceKey === null ? null : 'charisma_once:' . $event->roomId . ':' . sha1($event->onceKey);

        // The same send run again (its transaction was a deadlock victim and the whole request was repeated): the counter already holds it, and
        // a Redis increment is not undone by the rollback. The totals the frame carries are read, not added to.
        if ($mark !== null && Cache::has($mark)) {
            $event->totals = RoomCharismaStore::totals($event->roomId, array_map('intval', array_keys($event->byReceiver)));

            return;
        }

        $event->totals = RoomCharismaStore::increment($event->roomId, $event->byReceiver);

        if ($mark !== null && $event->totals !== []) {
            Cache::put($mark, 1, 3600);
        }
    }
}
