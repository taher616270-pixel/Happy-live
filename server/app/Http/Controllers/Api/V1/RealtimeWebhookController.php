<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\Realtime\RealtimeChannelOccupied;
use App\Events\Realtime\RealtimeChannelVacated;
use App\Events\Realtime\RealtimeClientEvent;
use App\Events\Realtime\RealtimeMemberAdded;
use App\Events\Realtime\RealtimeMemberRemoved;
use App\Http\Controllers\Controller;
use App\Services\RealtimeGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/realtime/webhook: the ONE URL Pusher calls for channel existence, presence and client events (set it in the app's Webhooks tab on the
 * Pusher dashboard). A request is believed only when X-Pusher-Key is our key and X-Pusher-Signature is the HMAC-SHA256 of the raw body with our
 * secret (401 otherwise, nothing is dispatched); it carries no user session. The events become general Laravel events (App\Events\Realtime\*)
 * that the features listen to. An event of a kind the base does not know (cache_miss, subscription_count) is left out; one listener that throws is
 * reported and does not stop the others or make Pusher resend the batch.
 */
class RealtimeWebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        if (! RealtimeGate::configured()) {
            return response()->json(['message' => __('Realtime is not configured')], 503);
        }

        $headers = ['X-Pusher-Key' => (string) $request->header('X-Pusher-Key', ''), 'X-Pusher-Signature' => (string) $request->header('X-Pusher-Signature', '')];
        $body = $request->getContent();
        if (! $this->signed($headers, $body)) {
            return response()->json(['message' => __('Unauthenticated')], 401);
        }

        $payload = json_decode($body);
        if (! is_object($payload) || ! is_array($payload->events ?? null)) {
            return response()->json(['message' => __('Invalid request')], 400);
        }

        $timeMs = is_int($payload->time_ms ?? null) ? $payload->time_ms : 0;
        foreach ($payload->events as $event) {
            try {
                if (is_object($event) && ($event = $this->decrypted($event)) && ($mapped = $this->map($event, $timeMs))) {
                    event($mapped);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json(['ok' => true]);
    }

    /**
     * The event as it is, or with its data decrypted when it came on a private-encrypted-* channel (the master key is the base's; without it, or with
     * data that does not decrypt, the event is dropped: null).
     */
    private function decrypted(object $event): ?object
    {
        $channel = $event->channel ?? null;
        if (! is_string($channel) || ! RealtimeGate::isEncryptedChannel($channel)) {
            return $event;
        }
        if (! RealtimeGate::encryptionReady() || ! is_string($event->data ?? null)) {
            return null;
        }
        try {
            return (new \Pusher\PusherCrypto((string) base64_decode(RealtimeGate::encryptionMasterKey(), true)))->decrypt_event($event);
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param array{X-Pusher-Key:string,X-Pusher-Signature:string} $headers */
    private function signed(array $headers, string $body): bool
    {
        $credentials = RealtimeGate::credentials();

        return hash_equals($credentials['key'], $headers['X-Pusher-Key'])
            && hash_equals(hash_hmac('sha256', $body, $credentials['secret']), $headers['X-Pusher-Signature']);
    }

    private function map(object $event, int $timeMs): ?object
    {
        $channel = is_string($event->channel ?? null) ? $event->channel : '';
        if ($channel === '') {
            return null;
        }
        $user = isset($event->user_id) && is_scalar($event->user_id) ? (string) $event->user_id : null;

        return match ($event->name ?? null) {
            'channel_occupied' => new RealtimeChannelOccupied($channel, $timeMs),
            'channel_vacated' => new RealtimeChannelVacated($channel, $timeMs),
            'member_added' => $user === null ? null : new RealtimeMemberAdded($channel, $user, $timeMs),
            'member_removed' => $user === null ? null : new RealtimeMemberRemoved($channel, $user, $timeMs),
            'client_event' => is_string($event->event ?? null) && is_string($event->socket_id ?? null)
                ? new RealtimeClientEvent($channel, $event->event, is_string($event->data ?? null) ? $event->data : (string) json_encode($event->data ?? null), $event->socket_id, $user, $timeMs)
                : null,
            default => null,
        };
    }
}
