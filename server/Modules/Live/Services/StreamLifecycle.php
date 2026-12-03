<?php

declare(strict_types=1);

namespace Modules\Live\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Modules\Live\Http\Controllers\Api\LiveTapsController;
use Modules\Live\Models\LiveStream;

/**
 * What happens to a live stream when the host starts publishing and when the broadcast ends. It is the live feature's own: it reads and
 * writes `f_live__streams` and the feature's own tables (live_tap_totals, live_session_viewers), never `rooms`.
 */
final class StreamLifecycle
{
    /** The host is publishing video now (or stopped): the flag the on-air list filters on. */
    public function setBroadcasting(LiveStream $stream, bool $on): void
    {
        if ((bool) $stream->is_broadcasting === $on) {
            return;
        }
        $stream->forceFill(['is_broadcasting' => $on])->save();
    }

    /**
     * Counts a viewer once per broadcast in the unique-viewers stat: one INSERT IGNORE on the (room_id, user_id) unique key and a counter bump
     * only when the row is new. The host is not a viewer of his own broadcast. The set and the counter start over when the stream ends.
     */
    public function viewerEntered(LiveStream $stream, int $userId): void
    {
        if ($userId === (int) $stream->owner_id) {
            return;
        }

        try {
            $inserted = DB::table('live_session_viewers')->insertOrIgnore(['room_id' => $stream->id, 'user_id' => $userId, 'created_at' => now()]);
            if ($inserted > 0) {
                LiveStream::query()->whereKey($stream->id)->increment('live_viewers_total');
            }
        } catch (\Throwable $e) {
            Log::warning('viewerEntered failed', ['stream_id' => $stream->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * The broadcast is over: it leaves the lists at once, its tap-hearts total is kept (one row per broadcast, the input of the points
     * system) and its unique-viewers count starts over. Idempotent: the engine relay retries the webhook.
     */
    public function end(LiveStream $stream): void
    {
        $this->persistTapTotal($stream);
        $this->resetViewers($stream);
        $stream->forceFill(['is_live' => false, 'is_broadcasting' => false, 'live_viewers_total' => 0, 'session' => 0])->save();
    }

    private function persistTapTotal(LiveStream $stream): void
    {
        try {
            $key = LiveTapsController::totalKey($stream->id);
            $total = (int) Redis::get($key);
            if ($total <= 0) {
                return;
            }
            Redis::del($key);
            DB::table('live_tap_totals')->insert([
                'room_id' => $stream->id,
                'owner_id' => (int) $stream->owner_id,
                'total' => $total,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('persistTapTotal failed', ['stream_id' => $stream->id, 'error' => $e->getMessage()]);
        }
    }

    private function resetViewers(LiveStream $stream): void
    {
        try {
            DB::table('live_session_viewers')->where('room_id', $stream->id)->delete();
        } catch (\Throwable $e) {
            Log::warning('resetViewers failed', ['stream_id' => $stream->id, 'error' => $e->getMessage()]);
        }
    }
}
