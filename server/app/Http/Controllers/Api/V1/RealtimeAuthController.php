<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\RealtimeGate;
use App\Support\DeviceSessionTokens;
use App\Support\RealtimeWatchlist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/broadcasting/auth: Laravel's private-channel authorization (routes/channels.php). 503 while the credentials are missing (and, for a private-encrypted-* channel, while the encryption master key is);
 * 403 {"error":"user_banned"} for an account / device ban in force (the app reads exactly that), 403 for a channel that is not his or a malformed socket id.
 * A 200 is always the JSON object {auth, channel_data?} (plus shared_secret on a private-encrypted-* channel), signed with the keys stored now
 * (RealtimeGate::signChannel): anything else is a 503 {"error":"realtime_unavailable"}, never an empty or bare body.
 * POST /api/broadcasting/user-auth is the same gate for the user sign-in.
 */
class RealtimeAuthController extends Controller
{
    public function channelAuth(Request $request)
    {
        if ($refusal = $this->refusal($request)) {
            return $refusal;
        }

        // an encrypted channel needs the master key: say so plainly instead of a server error from the Pusher library
        if (RealtimeGate::isEncryptedChannel((string) $request->input('channel_name')) && ! RealtimeGate::encryptionReady()) {
            return response()->json(['message' => __('Encrypted channels are not configured'), 'error' => 'encryption_not_configured'], 503);
        }

        $socketId = $request->input('socket_id');
        if (! is_string($socketId) || ! RealtimeGate::validSocketId($socketId)) {
            return response()->json(['message' => __('Forbidden')], 403);
        }

        // always the shape the client expects or an explicit status, never a 200 with something else
        $signed = RealtimeGate::signChannel($request);
        if ($signed === null) {
            return response()->json(['message' => __('Realtime is not configured'), 'error' => 'realtime_unavailable'], 503);
        }

        return response()->json($signed);
    }

    /**
     * POST /api/broadcasting/user-auth: the sign-in of Pusher's user authentication (pusher:signin). Who he is comes from the session token
     * only (a user_id in the request is never read); he is told his id and his name, and the watchlist is what the features answered
     * (RealtimeWatchlist). Without the sign-in the connection cannot be terminated and gets no watchlist events.
     */
    public function userAuth(Request $request)
    {
        if ($refusal = $this->refusal($request)) {
            return $refusal;
        }

        $socketId = $request->input('socket_id');
        if (! is_string($socketId) || ! RealtimeGate::validSocketId($socketId)) {
            return response()->json(['message' => __('Forbidden')], 403);
        }

        $user = $request->user();
        $data = ['id' => (string) $user->id, 'user_info' => ['name' => (string) $user->name]];
        $watchlist = RealtimeWatchlist::idsFor($user);
        if ($watchlist !== []) {
            $data['watchlist'] = $watchlist;
        }

        // always the shape the client expects ({auth, user_data}) or an explicit status, never a 200 with something else
        $signed = json_decode(RealtimeGate::client()->authenticateUser($socketId, $data), true);
        if (! is_array($signed) || ! is_string($signed['auth'] ?? null) || ! is_string($signed['user_data'] ?? null)) {
            return response()->json(['message' => __('Realtime is not configured'), 'error' => 'realtime_unavailable'], 503);
        }

        return response()->json($signed);
    }

    /** the three refusals both authorizations share: no keys (503), not a device session (403), a ban in force (403 user_banned) */
    private function refusal(Request $request): ?JsonResponse
    {
        if (! RealtimeGate::configured()) {
            return response()->json(['message' => __('Realtime is not configured')], 503);
        }

        if (! DeviceSessionTokens::isSession($request->user()->currentAccessToken())) {
            return response()->json(['message' => __('Forbidden')], 403);
        }

        if (RealtimeGate::banned((int) $request->user()->id)) {
            return response()->json(['error' => 'user_banned'], 403);
        }

        return null;
    }
}
