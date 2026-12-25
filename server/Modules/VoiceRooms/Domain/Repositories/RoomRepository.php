<?php

namespace Modules\VoiceRooms\Domain\Repositories;

use Auth;
use Carbon\Carbon;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Modules\VoiceRooms\Entities\EnteredRoom;
use Modules\VoiceRooms\Entities\RoomPrivateMessages;
use Illuminate\Database\Eloquent\Builder;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomResource;
use phpDocumentor\Reflection\PseudoTypes\True_;
use Modules\VoiceRooms\Http\Resources\Api\V1\NowRoomUserResource;
use App\Domain\Repositories\AbstractRepository;

/** @property Room $model*/
class RoomRepository extends AbstractRepository
{
    /**
     * The unread chat counts of the owner come from the chat feature's relations on the user: asked only when the user model knows them.
     *
     * @return array<string, Closure>
     */
    private static function ownerChatRelations($authUserId): array
    {
        $unread = fn ($column) => fn ($q) => $q->where($column, $authUserId)
            ->withCount(['messages as unread_messages_count' => function ($query) use ($authUserId) {
                $query->where('user_id', '<>', $authUserId)->where('status', '<>', 'seen');
            }]);
        $known = \App\Support\KnownRelations::of(User::class, ['chatRoomsAsUser' => $unread('user_id2'), 'chatRoomsAsUser2' => $unread('user_id')]);

        return array_combine(array_map(fn ($name) => 'owner.' . $name, array_keys($known)), $known);
    }

    /**
     * The owner's medals are another feature's relations on the user (a base without that feature has no `medals` relation, and asking for it
     * makes every room list answer 500 as soon as one room exists): ask only for the ones the user model knows.
     *
     * @return list<string>
     */
    private static function medalRelations(string $prefix = ''): array
    {
        return array_map(
            fn ($relation) => $prefix . $relation,
            \App\Support\KnownRelations::of(User::class, ['enabledMedals', 'medals.achievementLevel.achievement'])
        );
    }

    public function __construct()
    {
        parent::__construct(new Room);
    }

    public function findRoomUser($userId, $withoutAppends = true)
    {
        $model = $this->model;
        if ($withoutAppends) $model = $model->withoutProfileAppends();
        return $model->where('uid', $userId)->with(\App\Support\KnownRelations::of(\Modules\VoiceRooms\Entities\Room::class, ['owner', 'roomCategory', 'family']))->first();
    }

    public function findById($id)
    {
        return $this->model->find($id);
    }

    public function findRoomTypeUser($userId, $type = 'audio', $withoutAppends = true)
    {
        $model = $this->model;
        if ($withoutAppends) $model = $model->withoutProfileAppends();
        return $model->where('type', $type)->where('uid', $userId)->with(\App\Support\KnownRelations::of(\Modules\VoiceRooms\Entities\Room::class, ['owner', 'roomCategory', 'family']))->first();
    }
    public function findAudioRoomUser($userId, $withoutAppends = true)
    {
        $model = $this->model;
        if ($withoutAppends) $model = $model->withoutProfileAppends();
        return $model->where('type', 'audio')->where('uid', $userId)->with(\App\Support\KnownRelations::of(\Modules\VoiceRooms\Entities\Room::class, ['owner', 'roomCategory', 'family']))->first();
    }

    public function findRoomId($id, $withoutAppends = true)
    {
        $query = $this->model;

        if ($withoutAppends) {
            $query = $query->withoutProfileAppends();
        }
        $query = $query->select(['id', 'uid', 'room_admin']);
        return $query->where('id', $id)->first();
    }

    public function findRoomUserByType($userId, $type, $withoutAppends = true)
    {
        $model = $this->model;
        if ($withoutAppends) {
            $model = $model->withoutProfileAppends();
        }

        switch ($type) {
            case 'audio':
                return $model->where('uid', $userId)
                    ->where('type', 'audio')
                    ->with(\App\Support\KnownRelations::of(\Modules\VoiceRooms\Entities\Room::class, ['owner', 'roomCategory', 'family']))
                    ->first();

            default:
                return null;
        }
    }


    public function findRoomAdmins($userId, $withoutAppends = true)
    {
        $query = $this->model;

        if ($withoutAppends) {
            $query = $query->withoutProfileAppends();
        }
        $query = $query->select(['id', 'uid', 'room_admin']);
        //        $query = $query->with(['family:id,user_id,name,image']);
        return $query->where('uid', $userId)->first();
    }


    public function findRoomUserEnable($userId)
    {
        return $this->model->where('uid', $userId)->with(\App\Support\KnownRelations::of(\Modules\VoiceRooms\Entities\Room::class, ['owner', 'roomCategory', 'family']))->where('room_status', 1)->first();
    }

    public function findRoomUserEnableAudio($userId)
    {
        return $this->model->where('uid', $userId)->with(\App\Support\KnownRelations::of(\Modules\VoiceRooms\Entities\Room::class, ['owner', 'roomCategory', 'family']))->where('room_status', 1)->where('type', 'audio')->first();
    }

    public function findUserRoom($ownerId, $selectRow = "*")
    {
        return $this->model->withoutProfileAppends()->where(['uid' => $ownerId])->selectRaw($selectRow)->first();
    }

    public function findTypeUserRoom($ownerId, $type = 'audio', $selectRow = "*")
    {
        return $this->model->withoutProfileAppends()
            ->with('owner:id,uid')
            ->where(['uid' => $ownerId])
            ->where('type', $type)
            ->selectRaw($selectRow)->first();
    }

    public function findUserRoomById($ownerId, $selectRow = "*")
    {
        return $this->model
            ->withoutProfileAppends()
            ->with('owner:id,uid')
            ->where(['id' => $ownerId])
            ->selectRaw($selectRow)
            ->first();
    }
    public function updateRoom($room)
    {
        $room->update();
    }

    public function createPrivetMessage($fromUserId, $toUserId, $message, $price)
    {
        return  RoomPrivateMessages::query()->create([
            'from_user_id' => $fromUserId,
            'to_user_id' => $toUserId,
            'message' => $message,
            'price' => $price
        ]);
    }


    public function findRoom($roomId)
    {
        return $this->model->find($roomId);
    }

    public function findRoomForShow($roomId)
    {
        // Eager-load ONLY relations the RoomResource reads unconditionally so the
        // room-show JSON stays byte-identical to HEAD while killing the owner-block N+1.
        // Relations the resource emits via whenLoaded/relationLoaded (game, taskStream,
        // taskStreamRoom, roomVisitorUsers) are intentionally NOT loaded; microphones is
        // re-queried by the resource via the builder, and roomVisitors count is unused.
        return $this->model
            ->with([
                'lastPk',
                'roomCategory',
                ...app(\Modules\VoiceRooms\Contracts\RoomBoxPresence::class)->eager(),
                'roomLevel',
                'owner.profile',
                'owner.country',
                'owner.agency',
                ...\App\Support\UserPayload::value(null, 'bag_eager', 'owner', [], ['shape' => 'eligible']),
                ...self::medalRelations('owner.'),
            ])
            ->find($roomId);
    }

    public function getRooms($ids)
    {
        return $this->model->whereIn('uid', $ids)->where(function ($q) {
            $q->where('count_room_socket', '!=', 0);
        })->orderBy('hot', 'desc')->get();
    }

    public function updateMicRoom($room, $mic)
    {
        $room->microphone = $mic;
        return $room->save();
    }

    public function updateRoomStatus($userId, $isAvailable)
    {
        return $this->model->query()->where('uid', $userId)->update(['room_status' => $isAvailable ? 2 : 1]);
    }

    public function updateRoomUser($room)
    {
        $room->save();
        return true;
    }

    public function all($req, $ids = [], bool $shared = false)
    {
        $roomType = $req->room_type ?? 'audio';
        $user = $req?->user();

        // Hidden-room owners (VIP privilege 16) are the same for every caller; the list is cached briefly
        // instead of being worked out on every request to the hottest endpoint.
        $blockedUserIds = \Modules\VoiceRooms\Support\VipRoomPrivileges::hiddenRoomOwnerIds();

        // Shared build path (no authenticated viewer in the key): is_lucky_box
        // must NOT depend on the viewer's own picks here, otherwise the cached
        // payload would leak one viewer's pick-state to everyone. We stamp a
        // viewer-independent "room HAS an active, unexhausted box" existence flag
        // under the SAME column name; the real per-viewer truth is overlaid by
        // the controller on a deep clone of the cached array per request.
        // the column list comes first: a select() after the flag would throw the is_lucky_box column away
        $result = app(\Modules\VoiceRooms\Contracts\RoomBoxPresence::class)
            ->flagQuery($this->model->newQuery()->select(['rooms.id', 'rooms.uid', 'rooms.room_name', 'rooms.room_background', 'rooms.room_cover', 'rooms.room_description', 'rooms.level_id', 'rooms.room_status', 'rooms.room_pass', 'rooms.room_admin', 'rooms.room_black', 'rooms.room_speak', 'rooms.room_sound', 'rooms.microphone', 'rooms.free_mic', 'rooms.max_admin', 'rooms.is_recommended', 'rooms.is_popular', 'rooms.is_live', 'rooms.hot', 'rooms.pin', 'rooms.top_room', 'rooms.hour_hot', 'rooms.type', 'rooms.mode', 'rooms.created_at', 'rooms.target_lifetime_diamonds']), $shared ? null : $user->id)
            ->with([
                // Only the relations the list-path RoomResource actually reads.
                // Column selects added where the resource touches a single field,
                // so we stop hydrating full rows for the hottest endpoint.
                // Verified field-by-field against RoomResource::toArray (list path).
                'roomLevel',                                                      // room_level_image (audio)
                ...\Modules\VoiceRooms\Support\RoomBackgroundRelations::image(), // final_room_image
                'lastPk:id,room_id',                                              // is_pk
                'roomVisitorUsers' => fn($q) => $q->with('profile:id,user_id,avatar')->limit(5), // visitors_images
                'roomCategory:id,type',                                           // is_party
                'roomVisitors',                                                   // count_room_socket_v2 (visitors_count) without per-row count query
                ...app(\Modules\VoiceRooms\Contracts\RoomBoxPresence::class)->eager(\Modules\VoiceRooms\Contracts\RoomBoxPresence::FLAG), // have_luck_box
                'owner' => [
                    ...self::medalRelations(),
                    'agency:id,name',                      // agency
                    'country',                             // country (relation self-selects its columns)
                    ...\App\Support\UserPayload::value(null, 'bag_eager', '', [], ['shape' => 'eligible']),                  // country_hidden (getPackWithTypeV2)
                    'profile:id,user_id,avatar',           // owner_image
                ],
            ])
            ->withCount('roomVisitors')
            ->whereHas('owner')
            ->whereNotIn('uid', $blockedUserIds)
            //        ->whereDoesntHave('owner.packs', function ($q) {
            //            $q->where('type', 16)
            //                ->where('is_used', 1)
            //                ->where(function ($q) {
            //                    $q->where('expire', 0)
            //                        ->orWhere('expire', '>=', now()->timestamp);
            //                });
            //        })
            ->where('room_status', 1);

        $result->orderByDesc('pin');

        // every open room is listed, empty ones too: people first, the empty rooms after
        $result->orderByRaw('is_top = 1 DESC');
        $result->orderByDesc('room_visitors_count');

        $result->orderByDesc('hour_hot');

        if (!is_null($req->country_id)) {
            $result->whereHas('owner', function ($q) use ($req) {
                $q->where('country_id', $req->country_id);
            });
        }

        switch ($req->filter) {
            case 'boss':
                $roomIds = EnteredRoom::query()
                    ->where('uid', $user->id)
                    ->orderByDesc('entered_at')
                    ->pluck('rid')
                    ->toArray();
                $result->whereIn('rooms.id', $roomIds);
                break;

            case 'trend':
                $result->orderBy('top_room', 'DESC')
                    ->orderByDesc('session');
                break;

            case 'popular':
                $result->orderByDesc('top_room');
                break;

            case 'last_create':
                $result->where('rooms.created_at', '>=', \Modules\VoiceRooms\Support\NewRooms::since())
                    ->orderByDesc('rooms.id');
                break;

            case 'pk':
                $result->has('lastPk');
                break;

            case 'party':
                $result->whereHas('roomCategory', function ($query) {
                    $query->where('type', 'party');
                });
                break;

            case 'recently':
            case 'festival':
                $result->orderByDesc('top_room')
                    ->orderByDesc('session');
                break;

            case 'interested':
                $roomTypes = EnteredRoom::query()
                    ->where('uid', $user->id)
                    ->where('entered_at', '>=', Carbon::now()->subDay())
                    ->with('room')
                    ->get()
                    ->pluck('room.room_type')
                    ->unique();

                $result->whereIn("room_type", $roomTypes)
                    ->orderByDesc('top_room')
                    ->orderByDesc('session');
                break;

            case 'following':
                $result->whereIn('uid', \Modules\Profile\Social\Api\Social::graph()->followedIds((int) $user->id))
                    ->orderByDesc('top_room')
                    ->orderByDesc('session');
                break;

            case 'friends':
                $result->whereIn('uid', \Modules\Profile\Social\Api\Social::graph()->friendIds((int) $user->id))
                    ->orderByDesc('top_room')
                    ->orderByDesc('session');
                break;

            case 'nearby':
                $userLat = $user->lat;
                $userLong = $user->long;

                $result->selectRaw(
                    '( 6371 * acos( cos( radians(?) ) * cos( radians( owner.lat ) ) * cos( radians( owner.long ) - radians(?) ) + sin( radians(?) ) * sin( radians( owner.lat ) ) ) ) AS distance',
                    [$userLat, $userLong, $userLat]
                )
                    ->join('users as owner', 'rooms.uid', '=', 'owner.id')
                    ->orderBy('distance');
                break;
        }

        if (count($ids) > 0) {
            $result = $result->whereIn('rooms.uid', $ids);
        }

        // Every branch above orders by
        // pin/is_top/room_visitors_count/hour_hot/etc, none of which is unique -
        // a freshly created room ties every other quiet room at zero on all of
        // them. Without a final unique tiebreaker, MySQL is free to return tied
        // rows in whatever order its execution plan happens to pick, and
        // paginate(10) then keeps whichever 10 of the tied rows THAT plan
        // returned first - reproduced directly: 14 rooms tied on every sort key
        // above, and the same unchanged data answered the same repeated request
        // with the last-created room present 0 of 10 times and the
        // first-created room present 10 of 10 times, never in between. Newest
        // first, not id ASC: a brand new, zero-engagement room should not be
        // permanently buried behind older zero-engagement rooms it happens to
        // tie with.
        $result->orderByDesc('rooms.id');

        return $result->where('type', $roomType)->paginate(10);
    }



    public function randomOwner()
    {
        return $this->model->query()
            ->where('room_status', 1)
            ->where('uid', '!=', null)
            ->whereNotIn('uid', \Modules\VoiceRooms\Support\VipRoomPrivileges::hiddenRoomOwnerIds())
            ->where(function ($q) {
                $q->where('count_room_socket', '!=', 0)->orWhere('is_afk', 1);
            })->pluck('uid')->random();
    }

    public function updateRoomBlack($room, $roomBlack)
    {
        $room->room_black = trim($roomBlack, ',');
        $this->updateRoomUser($room);
    }

    public function roomUsers($userId)
    {
        // the owner's audio room
        return $this->model->withoutProfileAppends()->withCount('roomVisitors')->where('uid', $userId)->where('type', 'audio')->first();
    }

    public function mine($req, $id)
    {
        $user     = User::find($id);
        $query = $this->baseRoomQueryMyMine($user);


        $audio = (clone $query)->where('type', 'audio')->first();

        return [
            'audio' => $audio
                ? new RoomResource($audio)
                : (object)[],
        ];
    }

    public function getUserRooms($req, $id)
    {
        $user     = User::find($id);
        
        // Handle case where user is not found
        if (!$user) {
            return [
                'audio'     => null,
                'nowRooms'  => [],
            ];
        }
        
        // the owner hides his room (VIP privilege 16): another person's page of his rooms shows none
        if (\Modules\VoiceRooms\Support\VipRoomPrivileges::hiddenRoom($user->id)) {
            return [
                'audio'     => (object) [],
                'nowRooms'  => [],
            ];
        }

        $query = $this->baseRoomQueryMine($user);


        $audio = (clone $query)->where('type', 'audio')->first();
        $nowRooms  = $this->getNowRooms($user);
          //          'now_room'             => $this->formatNowRoom(),


        return [
            'audio' => $audio
                ? new RoomResource($audio)
                : (object)[],

            'now_room'  => $nowRooms
                ? $nowRooms
                : (object)[],
        ];
    }
    private function getNowRooms($user)
    {

        if (!$user->now_room_uid) return (object)[];

        $nowRoomOwner = $user->nowRoomOwner;
      //  dd($nowRoomOwner);

        if (!$nowRoomOwner) return (object)[];

        if (\App\Support\UserPayload::value(null, 'hide_room', $nowRoomOwner, false)) return (object)[];

        $resource = (new NowRoomUserResource($user->room))->toArray(request());

        return empty($resource) ? (object)[] : $resource;
    }

    private function baseRoomQueryMyMine($user)
    {
        return $this->model
            ->where('uid', $user->id)
            ->select([
                'id',
                'uid',
                'room_name',
                'room_cover',
                'room_description',
                'room_status',
                'room_pass',
                'room_admin',
                'room_black',
                'room_speak',
                'room_sound',
                'microphone',
                'free_mic',
                'max_admin',
                'is_recommended',
                'is_popular',
                'is_live',
                'hot',
                'pin',
                'top_room',
                'hour_hot',
                'room_background',
                'type',
                'mode',
                'level_id',
                'created_at',
                'target_lifetime_diamonds'
            ])
            ->with([
                'roomLevel',
                ...\Modules\VoiceRooms\Support\RoomBackgroundRelations::image(),
                'lastPk:id,room_id',
                'roomVisitorUsers' => fn($q) => $q->limit(5),
                'myClass',
                'roomCategory:id,type',
                'myType',
                ...\App\Support\UserPayload::value(null, 'bag_eager', 'roomVisitors.user', [], ['shape' => 'packs']),
                ...self::medalRelations('owner.'),
                'owner.country',
                ...\App\Support\UserPayload::value(null, 'bag_eager', 'owner', [], ['shape' => 'eligible']),
                'owner.profile',
                ...app(\Modules\VoiceRooms\Contracts\RoomBoxPresence::class)->eager(),
                ...\App\Support\KnownRelations::of(Room::class, ['taskStream', 'taskStreamRoom']),
            ])
            ->withCount('roomVisitors')
            ->orderByDesc('pin')
            ->orderByDesc('room_visitors_count')
            ->orderByDesc('hour_hot');
    }

    private function baseRoomQueryMine($user)
    {
        $authUserId = request()->user()->id ?? $user->id;

        return $this->model
            ->where('uid', $user->id)
            ->select([
                'id',
                'uid',
                'room_name',
                'room_cover',
                'room_description',
                'room_status',
                'room_pass',
                'room_admin',
                'room_black',
                'room_speak',
                'room_sound',
                'microphone',
                'free_mic',
                'max_admin',
                'is_recommended',
                'is_popular',
                'is_live',
                'hot',
                'pin',
                'top_room',
                'hour_hot',
                'room_background',
                'type',
                'mode',
                'created_at',
                'target_lifetime_diamonds'
            ])
            ->with([
                ...\Modules\VoiceRooms\Support\RoomBackgroundRelations::image(),
                'lastPk:id,room_id',
                'roomVisitorUsers' => fn($q) => $q->limit(5),
                'myClass',
                'roomCategory:id,type',
                'myType',
                ...\App\Support\UserPayload::value(null, 'bag_eager', 'roomVisitors.user', [], ['shape' => 'packs']),
                ...self::medalRelations('owner.'),
                'owner.country',
                ...\App\Support\UserPayload::value(null, 'bag_eager', 'owner', [], ['shape' => 'eligible']),
                'owner.profile',
                ...app(\Modules\VoiceRooms\Contracts\RoomBoxPresence::class)->eager(),
                ...self::ownerChatRelations($authUserId),
            ])
            ->withCount('roomVisitors')
            ->where('room_status', 1)
            ->orderByDesc('pin')
            ->orderByDesc('room_visitors_count')
            ->orderByDesc('hour_hot');
    }

    private function applyTopRoomsOrder($query, $topRooms)
    {
        if ($topRooms) {
            $query->orderByRaw('is_top = 1 DESC');
        } else {
            $query->where(function ($q) {
                $q->whereHas('roomVisitors')->orWhere('pin', 1);
            });
        }
    }

    /**
     * The room a user owns, with the relations the room screen needs.
     *
     * Came from App\Repositories\Room\RoomRepository, whose other method,
     * getRoomsByGameId(), was a copy of the one above it here without the
     * $with argument, and had no caller.
     */
    public function FindByUserId($userId)
    {
        return $this->model->where('uid', $userId)->with('lastPk', 'topUserGift')->first();
    }
}
