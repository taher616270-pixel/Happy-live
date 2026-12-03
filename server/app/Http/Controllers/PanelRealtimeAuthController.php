<?php

namespace App\Http\Controllers;

use App\Services\RealtimeGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * POST /panel-broadcasting/auth: the panels' private-channel authorization (the platform and the scoped portals). Unlike the
 * app's /api/broadcasting/auth (a sanctum token), this answers the panel's own session: the 'admin' guard and the CSRF token of the
 * page. Which channel a staff member may join is each channel's own rule (Broadcast::channel with the 'admin' guard).
 * A 200 is always the JSON object {auth, channel_data?} (plus shared_secret on a private-encrypted-* channel), signed with the keys stored now
 * (RealtimeGate::signChannel): anything else is a 503 {"error":"realtime_unavailable"}; a malformed socket id is a 403.
 */
class PanelRealtimeAuthController extends Controller
{
    public function auth(Request $request)
    {
        if (! RealtimeGate::configured()) {
            return response()->json(['message' => __('Realtime is not configured')], 503);
        }

        if (Auth::guard('admin')->guest()) {
            return response()->json(['message' => __('Unauthenticated')], 403);
        }

        $socketId = $request->input('socket_id');
        if (! is_string($socketId) || ! RealtimeGate::validSocketId($socketId)) {
            return response()->json(['message' => __('Forbidden')], 403);
        }

        $signed = RealtimeGate::signChannel($request);
        if ($signed === null) {
            return response()->json(['message' => __('Realtime is not configured'), 'error' => 'realtime_unavailable'], 503);
        }

        return response()->json($signed);
    }
}
