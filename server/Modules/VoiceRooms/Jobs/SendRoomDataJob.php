<?php

namespace Modules\VoiceRooms\Jobs;

use App\Helpers\Common;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Pushes one or more in-room realtime frames to a SINGLE room over UTD-Stream
 * (the in-room data channel — see RoomDataTrait/UtdStreamTrait).
 *
 * Kept off the request hot path on purpose: UTD-Stream's send-data call can take
 * up to its HTTP timeout, and gift sending is the busiest endpoint in the app
 * (504-sensitive). The HTTP publish therefore runs on a queue worker, never in
 * the gift transaction. Each frame is a ready JSON string in the exact
 * `{messageContent:{message,...}}` envelope the client's RoomMessageProcessor
 * expects; we publish it through Common::sendToStream in the same
 * SendCustomCommand envelope the sendToStream shim builds — directly, because the
 * shim itself now queues (PushStreamDataJob) and this job already IS the queue
 * hop (re-dispatching would double every gift frame's queue cost for nothing).
 *
 * Dispatch it ONLY through dispatchRoomFrame() — the visible frame belongs on the
 * dedicated `room_frames` pool, never on heavyProcessing behind the invisible
 * post-gift arithmetic.
 *
 * Loss policy
 * -----------
 * This is the frame that makes a PAID gift appear. Losing it means the coins were
 * taken and nothing was shown, so it may not fail silently — and it used to, in
 * three separate ways at once: streamSendData returns null for a dropped frame AND
 * for a delivered one with an empty body, the circuit breaker discards every frame
 * for its whole open window without a single per-frame record, and the catch below
 * never fired because streamRequest swallows its own transport errors. handle()
 * now reads the explicit delivery verdict and, on anything short of a 2xx, writes
 * a `room_frame.undelivered` error line, bumps a daily undelivered/sent counter
 * pair, and fails the job so the full payload lands in `failed_jobs` — a durable,
 * queryable, replayable record of every gift that was charged but never rendered.
 *
 * $tries = 1 is still deliberate, but no longer for the old reason. The blocker
 * used to be that server-sent frames sat OUTSIDE the app's duplicate-delivery
 * guard, so a re-published frame that had in fact arrived (a read timeout after
 * the engine accepted it looks identical to a drop) animated twice. The gift
 * frame now carries `frame_id` and every client de-duplicates on it, so a retry
 * is safe to switch on — it is left off only because the SENDER is already
 * covered by its own watchdog (gift_send_bloc.dart) and nothing has yet measured
 * how often the other viewers actually lose a frame. `room_frame:undelivered:<date>`
 * is that measurement. Transport blips are already retried one level down, inside
 * streamSendData (send_data_retries).
 */
class SendRoomDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** @see the "Loss policy" note above — never raise this without client-side de-dup. */
    public int $tries = 1;

    /** 8 days: a full week of history plus slack. */
    private const COUNTER_TTL_SECONDS = 691200;

    /** @param string[] $jsonFrames ready-encoded `{messageContent:{...}}` strings */
    public function __construct(
        private int|string $roomId,
        private int|string $fromUserId,
        private array $jsonFrames,
    ) {
    }

    public function handle(): void
    {
        $attempted = 0;
        $undelivered = [];

        foreach ($this->jsonFrames as $index => $json) {
            if (!is_string($json) || $json === '') {
                continue;
            }

            $attempted++;
            $outcome = null;

            try {
                app(\Modules\VoiceRooms\Contracts\StreamEngine::class)->streamSendData((string) $this->roomId, json_encode([
                    'Action'         => 'SendCustomCommand',
                    'MessageContent' => $json,
                    'FromUserId'     => $this->fromUserId,
                ]), null, $outcome);
            } catch (\Throwable $e) {
                $outcome = ['delivered' => false, 'reason' => 'exception', 'status' => null];

                Log::error('SendRoomDataJob.send_failed', [
                    'room_id' => $this->roomId,
                    'error'   => $e->getMessage(),
                ]);
            }

            if (!($outcome['delivered'] ?? false)) {
                $undelivered[] = [
                    'index'  => $index,
                    'reason' => $outcome['reason'] ?? 'unknown',
                    'status' => $outcome['status'] ?? null,
                ] + $this->describeFrame($json);
            }
        }

        $this->countFrames($attempted, count($undelivered));

        if ($undelivered === []) {
            return;
        }

        Log::error('room_frame.undelivered', [
            'room_id'      => $this->roomId,
            'from_user_id' => $this->fromUserId,
            'job_uid'     => $this->job?->uuid(),
            'frames_total' => $attempted,
            'frames_lost'  => count($undelivered),
            'lost'         => $undelivered,
        ]);

        // Durable side of the same record: the payload in `failed_jobs` carries the
        // room, the sender and the exact frames, so a lost gift can be listed,
        // counted against gift_logs and replayed by hand if that is ever wanted.
        // (queue:prune-failed --hours=720 already bounds the table.)
        $this->fail(new \RuntimeException(sprintf(
            'room_frame.undelivered room=%s frames_lost=%d/%d reasons=%s',
            $this->roomId,
            count($undelivered),
            $attempted,
            implode(',', array_unique(array_column($undelivered, 'reason')))
        )));
    }

    /**
     * Enough of the frame to tie a lost render back to the money that paid for it,
     * without putting the whole payload in every log line.
     *
     * @return array<string, mixed>
     */
    private function describeFrame(string $json): array
    {
        $decoded = json_decode($json, true);
        $content = is_array($decoded) ? ($decoded['messageContent'] ?? null) : null;

        if (!is_array($content)) {
            return ['frame' => 'unknown'];
        }

        return array_filter([
            'frame'      => $content['message'] ?? 'unknown',
            // The id the sender's watchdog is waiting on. A `room_frame.undelivered`
            // line carrying it says exactly which send self-healed on the sender's
            // phone and stayed invisible to everyone else in the room.
            'frame_id'   => $content['frame_id'] ?? null,
            'gift_id'    => $content['gift_id'] ?? null,
            // Per-receiver value of THIS send. `gift_price` is the room's running
            // total and says nothing about what the lost gift cost.
            'userGiftTP' => $content['userGiftTP'] ?? null,
            'num_gift'   => $content['num_gift'] ?? null,
        ], static fn ($value) => $value !== null);
    }

    /**
     * Daily sent/undelivered counters — the live alarm signal. Anything above zero
     * on `room_frame:undelivered:<date>` means paid gifts are not reaching rooms
     * right now; `failed_jobs` then says exactly which ones.
     */
    private function countFrames(int $attempted, int $lost): void
    {
        if ($attempted === 0) {
            return;
        }

        try {
            $date = now()->format('Y-m-d');

            foreach (['sent' => $attempted, 'undelivered' => $lost] as $metric => $delta) {
                if ($delta === 0) {
                    continue;
                }

                $key = "room_frame:{$metric}:{$date}";
                Cache::add($key, 0, self::COUNTER_TTL_SECONDS);
                Cache::increment($key, $delta);
            }
        } catch (\Throwable $e) {
            // Telemetry must never be the reason the frame path breaks.
            Log::warning('room_frame.counter_failed', ['error' => $e->getMessage()]);
        }
    }
}
