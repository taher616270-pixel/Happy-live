<?php

namespace Modules\Live\Http\Controllers\Api;

use Modules\Live\Events\LiveStreamWebhookReceived;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * The engine's webhook for the live broadcast alone (POST /api/live-utd-stream-webhook), for a server that runs the broadcast without the
 * voice rooms: the video track going on and off air and the PK battles are told to the listeners of the live feature and the add-ons.
 * `participant_left` of the host takes the stream off air, `room_finished` and `live_ended` (the broadcast's room finished on the engine) end it here. Every other event is answered 200 and ignored (they belong to the rooms' own webhook).
 */
class LiveStreamWebhookController extends Controller
{
    private const EVENTS = ['track_published', 'track_unpublished', 'participant_left', 'room_finished', 'live_ended', 'pk_started', 'pk_ended'];

    public function handle(Request $request)
    {
        $event = (string) $request->input('event');

        if (!in_array($event, self::EVENTS, true)) {
            return response()->json(['status' => 'ok'], 200);
        }

        try {
            event(new LiveStreamWebhookReceived($event, $request->all()));

            return response()->json(['status' => 'ok'], 200);
        } catch (\Exception $e) {
            Log::error('Live UTD-Stream webhook processing error', ['event' => $event, 'error' => $e->getMessage()]);

            return response()->json(['status' => 'error'], 500);
        }
    }
}
