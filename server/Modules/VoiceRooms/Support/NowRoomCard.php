<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Http\Resources\Api\V1\NowRoomResource;

/**
 * "Where is this user right now": the room card the base's user resources and profile screens show, answered by the voice rooms through
 * the user payload keys `now_room` and `current_room_id` (see the provider). The base never names a room table or resource.
 *
 * now_room_uid is written on room enter and survives app kills, so on its own it lies; only room_visitors (webhooks + rooms:sync-occupancy)
 * says the user is inside NOW. A user whose room is hidden by privilege 16 shows nothing.
 */
final class NowRoomCard
{
    /** the profile screens' card: [] when not in a room, {} when hidden, otherwise the resource (rendered by the caller) */
    public static function forProfile(User $user): array|object
    {
        if (! $user->now_room_uid) {
            return [];
        }

        if ($user->relationLoaded('nowRoomOwner')) {
            $nowRoomOwner = $user->nowRoomOwner;
        } else {
            $nowRoomOwner = $user->loadMissing([
                ...\App\Support\UserPayload::value(null, 'bag_eager', 'nowRoomOwner', [], ['shape' => 'worn_ware']),
            ])->nowRoomOwner;
        }

        if (\App\Support\UserPayload::value(null, 'hide_room', $nowRoomOwner, false)) {
            return (object) [];
        }

        return new NowRoomResource($user);
    }

    /** the V1 user resource's card: always an array or {} */
    public static function forUserResource(User $user): array|object
    {
        if (! $user->now_room_uid) {
            return (object) [];
        }

        $nowRoomOwner = $user->nowRoomOwner;

        if (! $nowRoomOwner) {
            return (object) [];
        }

        if (\App\Support\UserPayload::value(null, 'hide_room', $nowRoomOwner, false)) {
            return (object) [];
        }

        $resource = (new NowRoomResource($user))->toArray(request());

        return empty($resource) ? (object) [] : $resource;
    }

    /**
     * The id of the room the user is inside now (the visitor profile's "follow" badge), or null: the same live-presence gate and the same
     * room-hidden privacy gate as the card. No extra query beyond the presence check: it relies on already eager-loaded relations.
     */
    public static function currentRoomId(User $user): ?int
    {
        if (! $user->now_room_uid) {
            return null;
        }

        $nowRoomOwner = $user->nowRoomOwner;

        if (! $nowRoomOwner) {
            return null;
        }

        if (\App\Support\UserPayload::value(null, 'hide_room', $nowRoomOwner, false)) {
            return null;
        }

        $room = @$user->room;
        if (! $room ||
            ! DB::table('room_visitors')
                ->where('user_id', $user->id)
                ->where('room_id', $room->id)
                ->exists()) {
            return null;
        }

        return (int) $user->now_room_uid;
    }
}
