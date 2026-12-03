<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\LuckyBox\Entities\BoxUse;
use Modules\LuckyBox\Http\Resources\BoxUseResource;
use Modules\VoiceRooms\Contracts\RoomBoxPresence;

/**
 * The rooms' side of the RoomBoxPresence port while the lucky box is installed: what the room lists and the room screen ask about the
 * boxes thrown into a room (box_uses.venue_id is the room's id). The queries are the ones the lucky box ran itself before it needed no room.
 */
final class EloquentRoomBoxPresence implements RoomBoxPresence
{
    public function eager(string $shape = self::ALL): array
    {
        return match ($shape) {
            self::FLAG => ['boxUse:id,venue_id,is_closed,not_used_num,end_at'],
            self::OPEN => ['boxUse' => fn ($q) => $q->where('not_used_num', '>=', 1)],
            default => ['boxUse'],
        };
    }

    public function flagQuery(Builder|Model $rooms, ?int $viewerId): Builder
    {
        $rooms = $rooms instanceof Model ? $rooms->newQuery() : $rooms;
        $now = now()->timestamp;

        return $rooms->withExists([
            'boxUse as is_lucky_box' => function ($q) use ($viewerId, $now) {
                $q->select('id')
                    ->where('not_used_num', '>', 0)
                    ->where('end_at', '>=', $now);
                if ($viewerId !== null) {
                    $q->whereDoesntHave('picks', fn ($q) => $q->where('user_id', $viewerId));
                }
                $q->limit(1);
            },
        ]);
    }

    /** a box is working when it is not closed, still has a taker and has not run out of time */
    public function hasOpenBox(Model $room): bool
    {
        if ($room->relationLoaded('boxUse')) {
            $now = now()->timestamp;

            return $room->boxUse->contains(fn ($box) => (int) $box->is_closed === 0 && (int) $box->not_used_num > 0 && (int) $box->end_at >= $now);
        }

        return BoxUse::query()->where('venue_id', $room->id)->where('is_closed', 0)
            ->where('not_used_num', '>', 0)->where('end_at', '>=', now()->timestamp)->exists();
    }

    public function roomsWithBoxFor(array $roomIds, ?int $viewerId): array
    {
        return BoxUse::query()
            ->whereIn('venue_id', $roomIds)
            ->where('not_used_num', '>', 0)
            ->where('end_at', '>=', now()->timestamp)
            ->whereDoesntHave('picks', function ($q) use ($viewerId) {
                $q->where('user_id', $viewerId);
            })
            ->distinct()
            ->pluck('venue_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function boxes(int $roomId, ?int $viewerId): iterable
    {
        $boxes = BoxUse::query()
            ->with([
                'user' => fn ($q) => $q->with('profile')->withoutProfileAppends()->select(['id', 'name', 'uid']),
                'box:id,coins',
            ])
            ->where('venue_id', $roomId)
            ->where('not_used_num', '>', 0)
            ->where('end_at', '>=', now()->timestamp)
            ->whereDoesntHave('picks', function ($q) use ($viewerId) {
                $q->where('user_id', $viewerId);
            })
            ->where('is_closed', 0)
            ->get();

        // withoutProfileAppends() above flips a global static on the User model that is never cleared; reset it so later User
        // serialization in this request is not silently stripped of its appended attrs.
        User::$withoutAppends = false;

        $boxUserIds = $boxes->pluck('user.id')->filter()->unique()->values();
        $followedIds = [];
        if ($viewerId && $boxUserIds->isNotEmpty()) {
            $followedIds = \Modules\Profile\Social\Api\Social::graph()->followedAmong((int) $viewerId, $boxUserIds->all());
        }
        BoxUseResource::initializeFollowMap($viewerId, $followedIds);

        return $boxes;
    }

    public function boxesPayload(int $roomId, ?int $viewerId): mixed
    {
        return BoxUseResource::collection($this->boxes($roomId, $viewerId));
    }
}
