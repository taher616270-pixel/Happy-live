<?php

namespace Modules\VoiceRooms\Domain\Services;

use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Repositories\RoomVisitorRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Support\SchemaProbe;

/**
 * Makes the backend the source of truth for room occupancy.
 *
 * The authoritative live participant list lives in UTD Stream. This
 * service reconciles the local room_visitors table (and rooms.is_live) against
 * that authoritative list, either in bulk from the ListRooms server API (see
 * Modules\VoiceRooms\Console\Commands\SyncRoomOccupancy) or per-event from the UTD Stream
 * participant webhooks (see Modules\VoiceRooms\Http\Controllers\Api\V1\UtdStreamWebhookController).
 *
 * Single source of truth = room_visitors with UNIQUE(room_id, user_id). All
 * writes go through RoomVisitorRepository (atomic insertOrIgnore / delete, each
 * wrapped in withDeadlockRetry) — mirroring Modules\VoiceRooms\Domain\Services\EnteranceRoomServices.
 */
class RoomOccupancyReconciler
{
    protected RoomVisitorRepository $visitorRepo;

    public function __construct(RoomVisitorRepository $visitorRepo)
    {
        $this->visitorRepo = $visitorRepo;
    }

    /**
     * Resolve a UTD Stream room_name to a local rooms row.
     *
     * The client uses the local rooms.id as the UTD Stream room name, so the
     * UTD Stream room_name equals rooms.id. Verified live against the UTD Stream
     * ListRooms API (room_name "9656" -> rooms.id 9656; that room's
     * owner_identity matched rooms.uid).
     */
    public function resolveRoom(?string $roomName): ?Room
    {
        // Exactly a rooms.id: (int) read "12abc" as room 12 and "012" as room
        // 12, but the engine treats those as different rooms.
        if ($roomName === null || !preg_match('/^[1-9][0-9]*$/D', $roomName)) {
            return null;
        }

        return Room::find((int) $roomName);
    }

    /**
     * Reconcile a single room's visitor rows against the authoritative set of
     * live participant identities (each identity is a users.id — see
     * UtdStreamController::token where identity = (string) $user->id).
     *
     * Adds rows for participants present in UTD Stream but missing locally, and
     * removes rows for visitors no longer present in UTD Stream. Idempotent.
     *
     * @param array<int|string> $participantIdentities
     */
    public function reconcileRoomVisitors(Room $room, array $participantIdentities): void
    {
        // Normalise to a unique set of positive integer user ids.
        $liveIds = [];
        foreach ($participantIdentities as $identity) {
            $id = (int) $identity;
            if ($id > 0) {
                $liveIds[$id] = true;
            }
        }
        $liveIds = array_keys($liveIds);

        $currentIds = $this->visitorRepo->getVisitorIds($room->id)->all();
        $currentIds = array_map('intval', $currentIds);

        $toAdd = array_diff($liveIds, $currentIds);
        $toRemove = array_diff($currentIds, $liveIds);

        foreach ($toAdd as $userId) {
            $this->visitorRepo->addVisitor($room->id, $userId);
        }

        foreach ($toRemove as $userId) {
            $this->visitorRepo->removeVisitor($room->id, $userId);
        }

        $this->syncIsLive($room, count($liveIds) > 0);
        // Old/new bridge: the room lists (popular/trend/quick-switch) still
        // filter on rooms.count_room_socket, which nothing wrote after the move
        // to the UTD Stream webhooks - keep it equal to the live participant set.
        $this->syncSocketCount($room, count($liveIds));
    }

    /**
     * Add a single participant (room_login equivalent). Used by the
     * participant_joined webhook for real-time reconciliation.
     */
    public function addParticipant(Room $room, int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        $this->visitorRepo->addVisitor($room->id, $userId);
        $this->syncIsLive($room, true);
        // Old/new bridge: keep the legacy list-filter column in step (see syncSocketCount).
        $this->syncSocketCount($room, $this->visitorRepo->getVisitorCount($room->id));
    }

    /**
     * Remove a single participant (room_logout equivalent). Used by the
     * participant_left webhook for real-time reconciliation.
     */
    public function removeParticipant(Room $room, int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        $this->visitorRepo->removeVisitor($room->id, $userId);

        $count = $this->visitorRepo->getVisitorCount($room->id);
        $this->syncIsLive($room, $count > 0);
        // Old/new bridge: keep the legacy list-filter column in step (see syncSocketCount).
        $this->syncSocketCount($room, $count);
    }

    /**
     * Mark a room as no longer live and drop all its visitor rows.
     *
     * Used when a room is no longer in the active UTD Stream set (full sync) or on
     * the room_finished webhook. Fixes stale is_live rows whose owner left
     * without a clean logout.
     */
    public function deactivateRoom(Room $room): void
    {
        $this->visitorRepo->clearAllVisitors($room->id);
        $this->setIsLive($room, false);
        // Old/new bridge: room gone from the engine -> hide it from the legacy lists.
        $this->syncSocketCount($room, 0);
    }

    /**
     * Old/new bridge: rooms.count_room_socket is the column every legacy room
     * list (popular / trend / quick-switch) filters on (!= 0), but nothing
     * updates it since presence moved to the UTD Stream webhooks + sync. Keep
     * it mirroring the live participant count so those lists keep working.
     */
    private function syncSocketCount(Room $room, int $count): void
    {
        // NOTE: read the RAW column — Room has a legacy getCountRoomSocketAttribute()
        // accessor that recomputes from the room_visitor CSV and would shadow the
        // real DB value here (explode(',', null) === [''] -> a phantom count of 1).
        if ((int) $room->getRawOriginal('count_room_socket') === $count) {
            return;
        }

        try {
            DB::table('rooms')->where('id', $room->id)->update(['count_room_socket' => $count]);
            $room->count_room_socket = $count;
        } catch (\Throwable $e) {
            Log::warning('Failed to update room count_room_socket during occupancy reconcile', [
                'room_id' => $room->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Keep rooms.is_live in step with whether the room currently has anyone in
     * it, but only for non-audio (live) rooms — audio rooms do not use is_live
     * for the live-rooms list (see EnteranceRoomServices::updateRoomCountFromAgora).
     */
    private function syncIsLive(Room $room, bool $alive): void
    {
        if (! SchemaProbe::hasColumn('rooms', 'is_live')) {
            return;
        }

        if ($room->type === 'audio') {
            return;
        }

        $this->setIsLive($room, $alive);
    }

    private function setIsLive(Room $room, bool $value): void
    {
        if (! SchemaProbe::hasColumn('rooms', 'is_live')) {
            return;
        }

        if ((bool) $room->is_live === $value) {
            return;
        }

        try {
            DB::table('rooms')->where('id', $room->id)->update(['is_live' => $value]);
            $room->is_live = $value;
        } catch (\Throwable $e) {
            Log::warning('Failed to update room is_live during occupancy reconcile', [
                'room_id' => $room->id,
                'value' => $value,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
