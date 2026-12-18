<?php

declare(strict_types=1);

namespace App\Support;

use App\Contracts\StreamEngine;
use App\Jobs\PushStreamDataJob;
use Illuminate\Support\Facades\Log;

/**
 * The data channel of the stream engine: one realtime frame to everyone in an engine room, or to one identity of it. Whoever talks to
 * the engine sends its frames through here, so the frame has ONE shape ({Action, MessageContent, ...} - the client contract) and ONE
 * failure policy, whatever feature the frame comes from.
 *
 * The engine room is addressed by its name. Callers pass the numeric id of their room (or, in a few ban/partner cases, a uid); the
 * engine node resolves both forms (room_name / numid), so the identifier is forwarded as-is. The Action + MessageContent envelope is
 * preserved inside the data frame so the client contract is unchanged.
 *
 * Which engine carries the frame: the one the base resolves for {@see StreamEngine} (the default), or a client the sender names with
 * {@see via()}: a feature that keeps its own engine keys sends its own frames through its own client.
 *
 * Failure policy: a publish must never break - nor slow - the HTTP request that triggered it (front-proxy 504 protection). Every method
 * swallows its own errors and returns null, and the HTTP hop itself runs on a queue worker (PushStreamDataJob): a degraded engine held
 * Octane workers for the full send-data timeout per frame before (139 cURL timeouts/24h, 2026-06-12).
 */
final class StreamData
{
    private function __construct(private readonly ?string $engine)
    {
    }

    /** the engine the base resolves for the contract */
    public static function default(): self
    {
        return new self(null);
    }

    /**
     * The frames go through the engine client of this class (it must implement {@see StreamEngine}; it is resolved by the container on the
     * worker, at send time).
     *
     * @param  class-string<StreamEngine>  $engine
     */
    public static function via(string $engine): self
    {
        if (! is_a($engine, StreamEngine::class, true)) {
            throw new \InvalidArgumentException("{$engine} is not a stream engine client");
        }

        return new self($engine);
    }

    public function sendToStream($Action, $RoomId, $FromUserId, $MessageContent, $IsTest = 'false')
    {
        return $this->push($Action, $RoomId, [
            'FromUserId' => $FromUserId,
            'MessageContent' => $MessageContent,
        ]);
    }

    public function sendToStream_2($Action, $RoomId, $UserId, $UserName, $MessageContent, $IsTest = 'false')
    {
        return $this->push($Action, $RoomId, [
            'UserId' => $UserId,
            'UserName' => $UserName,
            'MessageContent' => $MessageContent,
        ]);
    }

    public function sendToStream_4($Action, $RoomId, $fromUserId, $toUserId, $MessageContent, $IsTest = 'false')
    {
        return $this->push($Action, $RoomId, [
            'FromUserId' => $fromUserId,
            'MessageContent' => $MessageContent,
        ], $toUserId);
    }

    /**
     * Forward a data frame to the engine. Single seam used by every public sendToStream* shim above. The publish is queued
     * (fire-and-forget): no caller reads the engine response, so nothing may hold the request worker on a slow engine.
     */
    private function push($Action, $RoomId, array $frame, $destinationIdentities = null)
    {
        $roomName = (string) ($RoomId ?? request()->room_id);

        if ($roomName === '') {
            return null;
        }

        // Backend->room frames are sent in the {Action, MessageContent, FromUserId} envelope. The APP's room_message_processor unwraps this
        // envelope (reads result['MessageContent'], json-decodes it, applies receiver_charisma_totals on the server `showGifts` copy, then
        // dispatches banners/etc). The kit's own seat_controller ignores it (reads lowercase `messageContent`), which is correct - only the
        // app consumes server frames. Do NOT unwrap here: stripping the envelope routes the server `showGifts` copy down the client
        // (animation) path, dropping charisma + double-animating.
        $payload = json_encode([
            'Action' => $Action,
            'MessageContent' => $frame['MessageContent'] ?? null,
        ] + $frame);

        if ($payload === false) {
            Log::error('StreamData::push frame is not json', ['action' => $Action, 'roomId' => $RoomId, 'error' => json_last_error_msg()]);

            return null;
        }

        try {
            dispatch(new PushStreamDataJob($roomName, $payload, $destinationIdentities, $this->engine));
        } catch (\Throwable $e) {
            Log::error('StreamData::push exception', [
                'action' => $Action,
                'roomId' => $RoomId,
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }
}
