<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Gifts\Services;

use App\Models\User;
use App\Support\Outbox\Outbox;
use App\Support\Outbox\OutboxSteps;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Gifts\Entities\Gift;
use Modules\VoiceRooms\Gifts\Support\GiftRooms;

/**
 * What the room is owed for a paid gift (its frames) as an effect-outbox row. The row is written INSIDE the transaction that takes the coins, so it exists
 * if and only if the coins were taken: nothing reaches the room before the debit commits, and a debit that committed always has its row, even when the
 * process dies right after the commit. A worker publishes it (step `publish`); the sweeper dispatches it again when that worker, the queue or the dispatch was lost.
 *
 * - Once: a marker by frame id is written after the publish and read before it, so a row run again after the publish went out (the worker died before it
 *   marked the step done) does not publish again. The only window left is between the publish and the marker, and that second frame carries the same
 *   frame_id, which every client drops (app: gift_message_handler `_giftFrameDedup`).
 * - In order: the rows of one sender run in the order they were written (Outbox, `ordered`), with a lease of a few seconds so a dead worker's row holds the
 *   sender's next gifts back for that long and no longer.
 */
final class GiftFrameOutbox
{
    public const KIND = 'room_frame';

    /** seconds a worker holds a frame row: short, because a dead worker's row holds the sender's next frames until it runs out */
    public const LEASE_SECONDS = 8;

    private const PUBLISHED_TTL_SECONDS = 86400;

    public static function register(): void
    {
        OutboxSteps::configure(self::KIND, connection: 'roomFrames', ordered: true, lease: self::LEASE_SECONDS);
        // outside a transaction: the room-frames connection pushes after the commit, and a push held back past the done row is a lost frame when it fails
        OutboxSteps::register(self::KIND, 'publish', self::publish(...), atLeastOnce: true);
    }

    /**
     * Call inside the money transaction, after the debit. $chat is null or ['text' => ..., 'message_id' => ..., 'gift_id' => ...] (the line is built by
     * the worker: the sender's chat decoration is a cache read nothing in the money transaction needs).
     *
     * @param  list<string>  $frames  ready JSON frames, in publish order
     */
    public static function enqueue(string $frameId, int $roomId, int $senderId, string $kind, array $frames, ?array $chat): void
    {
        Outbox::enqueue(self::KIND, $frameId, [
            'room_id' => $roomId,
            'sender_id' => $senderId,
            'kind' => $kind,
            'frames' => array_values($frames),
            'chat' => $chat,
        ], ['publish'], subjectId: $senderId, queue: self::queueName());
    }

    public static function publish(array $payload, string $frameId): void
    {
        $marker = 'gift_frame_published:' . $frameId;
        if (Cache::has($marker)) {
            return;
        }

        $frames = $payload['frames'];
        $chat = $payload['chat'] ?? null;
        if ($chat !== null) {
            // its own try: a missing avatar must not cost the room the gift animation, which rides the same publish; the animation frame goes first, then its line
            try {
                $sender = User::query()->find((int) $payload['sender_id']);
                $gift = Gift::query()->find((int) $chat['gift_id']);
                if ($sender !== null && $gift !== null) {
                    $frames[] = GiftChatLine::frame((string) $chat['message_id'], $sender, (string) $chat['text'], GiftChatLine::senderChrome($sender, $gift));
                }
            } catch (\Throwable $e) {
                Log::error('gift chat line build failed: ' . $e->getMessage());
            }
        }

        app(GiftRooms::class)->publish((int) $payload['room_id'], (int) $payload['sender_id'], $frames, (string) $payload['kind']);
        Cache::put($marker, 1, self::PUBLISHED_TTL_SECONDS);
    }

    private static function queueName(): string
    {
        $queue = config('queue.connections.roomFrames.queue');

        return is_string($queue) && trim($queue) !== '' ? $queue : 'room_frames';
    }
}
