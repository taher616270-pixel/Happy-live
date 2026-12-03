<?php

namespace App\helper;

use App\Http\Resources\Api\V1\MiniUserResource;
use Carbon\Carbon;
use App\Models\User;

class UserDataHelper
{
    /**
     * Single source of truth for a user's presence.
     *
     * Built from the live columns maintained by UpdateUserLastSeenJob and the
     * users:update-offline command (online + last_seen_at), and honours the
     * privacy toggle a feature may register ('hide_last_active'). When hidden, presence
     * is fully suppressed: online=0 and last_seen_at=null.
     *
     * @return array{online:int, last_seen_at:?string}
     */
    public static function presence(User $user, bool $respectPackExpiry = false): array
    {
        // a feature that lets a user hide the last activity answers this key; a base without it never hides
        $hidden = \App\Support\UserPayload::value(null, 'hide_last_active', $user, false);

        if ($hidden) {
            return ['online' => 0, 'last_seen_at' => null];
        }

        $lastSeen = $user->last_seen_at ? Carbon::parse($user->last_seen_at) : null;

        $isOnline = (int) \App\Support\OnlineNow::is($user->online, $lastSeen);

        return [
            'online'       => $isOnline,
            'last_seen_at' => $lastSeen?->toIso8601String(),
        ];
    }

    /**
     * Human readable "last seen" string, derived from the unified presence
     * source (last_seen_at), not the legacy online_time column.
     */
    public static function formatOnlineTime(User $user): string
    {
        $presence = self::presence($user);

        if ($presence['online']) return __('online');

        if (!$presence['last_seen_at']) return '';

        $lastSeen = Carbon::parse($presence['last_seen_at']);

        return $lastSeen->isPast()
            ? $lastSeen->diffForHumans(now())
            : __('In the future');
    }

}
