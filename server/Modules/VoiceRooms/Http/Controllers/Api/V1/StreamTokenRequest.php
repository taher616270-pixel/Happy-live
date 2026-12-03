<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1;

use Illuminate\Http\Request;

/**
 * What the room token call may carry: the fields and their limits. Lowercases `os` first, then refuses an unknown shape (422).
 */
final class StreamTokenRequest
{
    public static function validate(Request $request): void
    {
        if (is_string($request->input('os'))) {
            $request->merge(['os' => strtolower($request->input('os'))]);
        }

        $request->validate([
            'room_name' => 'required|string',
            // 'admin' is a real engine role (moderators join with it); the seat
            // params are host-only layout hints the engine expects at mint time.
            'role'       => 'nullable|string|in:host,admin,guest,audience,visitor',
            'service'    => 'required|string|in:rooms,streaming',
            'room_owner_id' => 'nullable|string',
            'seat_count' => 'nullable|integer|min:1|max:64',
            'seat_mode'  => 'nullable|string|in:free,request',
            'host_seat'  => 'nullable|integer|min:0',
            'mode_id'    => 'nullable|string|max:16',
            // Engine gates the beauty-filter (videoEffects) entitlement on the
            // caller OS at mint time — fail-closed when absent.
            'os'         => 'nullable|string|in:android,ios',
            'device_model' => 'nullable|string|max:64',
            'os_version'   => 'nullable|string|max:32',
            'app_version'  => 'nullable|string|max:32',
        ]);
    }
}
