<?php

namespace Modules\VoiceRooms\Console\Commands;

use Modules\VoiceRooms\Domain\Services\RoomOccupancyReconciler;
use Modules\VoiceRooms\Domain\Services\SeatMirrorProbe;
use Modules\VoiceRooms\Entities\RoomMicrophone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * MEASURE how far our `room_microphones` mirror has drifted from the engine's
 * authoritative seat state. WRITES NOTHING.
 *
 * The engine team confirmed their `room_seats` is the source of truth, that
 * the stage is derived rather than a table, and that they win any
 * disagreement. Mirroring is the right answer — but `room_microphones` is read
 * today by MONEY paths (SendGiftService::pkTeamsFromRoomMics splits PK gift
 * teams from it; LuckyEngine positions gift receivers from it) on five live
 * deployments, so the size of the drift has to be known before a single row is
 * written.
 *
 * WHY THIS IS A COMMAND AND NOT A WEBHOOK HOOK
 *
 * The obvious place to compare was the deferred `seat_*` / `stage_*` webhook
 * branch. That is the wrong place, for two reasons that have nothing to do
 * with taste:
 *
 *  1. Volume. #196 measured 94 deferred events/day, and a network call per
 *     event would add load to a path that is not ours to slow down.
 *  2. Blast radius. The webhook must answer 200 no matter what — the engine
 *     retries any non-2xx into a dead-letter queue. A probe living inside that
 *     handler is one uncaught throw away from turning a measurement into
 *     dropped events.
 *
 * Running on the scheduler instead removes both problems by construction:
 * nothing the probe does can touch the webhook's response, and the rate is a
 * schedule rather than whatever the engine happens to send.
 *
 * OFF BY DEFAULT. It reports nothing anywhere until UTD_STREAM_SEAT_PROBE is
 * turned on, so it can ship to all five deployments and be enabled on one.
 */
class ProbeSeatMirror extends Command
{

    protected $signature = 'rooms:probe-seat-mirror {--limit=25 : Maximum live rooms to sample in one pass} {--force : Run even when the probe is disabled by config}';

    protected $description = 'Compare engine seat/stage state against the room_microphones mirror (read-only measurement)';

    public function handle(RoomOccupancyReconciler $reconciler): int
    {
        // Built here rather than injected: the pseudonym key is the
        // application key, and a probe without one must not be constructible.
        $probe = new SeatMirrorProbe((string) config('app.key'));

        if (! config('voice_rooms.stream.seat_probe_enabled') && ! $this->option('force')) {
            return self::SUCCESS;
        }

        $rooms = app(\Modules\VoiceRooms\Contracts\StreamEngine::class)->listRooms();

        if (! is_array($rooms) || $rooms === []) {
            // A failed or empty fetch is not "zero drift". Saying nothing here
            // would quietly pad the measurement with agreement that was never
            // observed.
            $this->warn('ListRooms returned no usable data; nothing sampled this pass.');

            return self::SUCCESS;
        }

        $limit = max(1, (int) $this->option('limit'));
        $sampled = 0;
        $agreed = 0;
        $drifted = 0;
        $unreadable = 0;

        foreach ($rooms as $liveRoom) {
            if ($sampled >= $limit) {
                break;
            }

            if (! is_array($liveRoom)) {
                continue;
            }

            // ListRooms says `room_name`; the webhook payload says `name`.
            $roomName = $liveRoom['room_name'] ?? $liveRoom['name'] ?? null;

            if (! is_string($roomName) || $roomName === '') {
                continue;
            }

            $room = $reconciler->resolveRoom($roomName);

            if (! $room) {
                // A UTD Stream room with no local row (a call room, for example).
                continue;
            }

            $sampled++;

            $verdict = $this->sampleRoom($probe, $room, $roomName);

            if ($verdict === 'unreadable') {
                $unreadable++;
            } elseif ($verdict === 'agrees') {
                $agreed++;
            } else {
                $drifted++;
            }
        }

        $this->info("Seat mirror probe: {$sampled} rooms sampled, {$agreed} agree, {$drifted} drifted, {$unreadable} unreadable.");

        Log::info('Seat mirror probe pass', [
            'sampled' => $sampled,
            'agreed' => $agreed,
            'drifted' => $drifted,
            'unreadable' => $unreadable,
        ]);

        return self::SUCCESS;
    }

    /**
     * Compare one room. Never throws: a measurement that can break the
     * scheduler is worse than a measurement that is missing a row.
     */
    private function sampleRoom(SeatMirrorProbe $probe, $room, string $roomName): string
    {
        try {
            $seats = $probe->normalizeSeats(app(\Modules\VoiceRooms\Contracts\StreamEngine::class)->getRoomSeats($roomName));
            $stage = $probe->normalizeStage(app(\Modules\VoiceRooms\Contracts\StreamEngine::class)->getRoomStage($roomName));

            // The LIVE store, not room_microphones. Measured 2026-09-23:
            // room_microphones is empty on all five deployments and MAX(id)=0
            // (never written to once), while rooms.microphone is populated on
            // 100% of rooms. Comparing against the empty table would report
            // every occupied engine seat as drift and mean nothing.
            $mirror = $probe->parseLegacyMicString($room->microphone);

            $diff = $probe->diff($seats['occupied'], $mirror);

            Log::info('Seat mirror probe', [
                'room_id' => $room->id,
                'room_name' => $roomName,
                'seats_shape' => $seats['shape'],
                'stage_shape' => $stage['shape'],
                // Recorded even on success: if the engine ever changes the body,
                // this is what tells us which key moved.
                'seats_response_keys' => $seats['response_keys'],
                'stage_response_keys' => $stage['response_keys'],
                'unmapped_identity_count' => count($seats['unmapped_identities']),
                // The third column: proof by measurement that the table is
                // empty, rather than an assertion that it is.
                'dead_table_rows' => $this->deadTableRowCount((int) $room->id),
            ] + $probe->redact($diff) + [
                'stage_roles' => $probe->redactStage($stage['members']),
            ]);

            if ($diff['engine_unreadable']) {
                return 'unreadable';
            }

            return $diff['agrees'] ? 'agrees' : 'drifted';
        } catch (\Throwable $e) {
            Log::warning('Seat mirror probe failed for one room', [
                'room_name' => $roomName,
                'error' => $e->getMessage(),
            ]);

            return 'unreadable';
        }
    }

    /**
     * How many rows `room_microphones` holds for this room.
     *
     * Kept in the report as a third column so "the table is dead" stays a
     * measured number rather than a claim. Measured 2026-09-23: zero on every
     * deployment, with MAX(id)=0 — the auto-increment has never been used, so
     * it is not that the rows were cleared, it is that none were ever written.
     * Its only writer, RoomMicrophoneRepository, has no callers at all.
     */
    private function deadTableRowCount(int $roomId): int
    {
        return RoomMicrophone::query()->where('room_id', $roomId)->limit(100)->count();
    }
}
