<?php

namespace Modules\VoiceRooms\Http\Resources\Api\V1;
use App\Helpers\StorageHelper;

use App\Helpers\Common;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\V1\UserResource;

class RoomResource extends JsonResource
{
    /** A list of rooms reads the seats its cards wear once, for the whole page (RoomMicImages), not once per card. */
    public static function collection($resource)
    {
        $items = $resource instanceof \Illuminate\Pagination\AbstractPaginator ? $resource->getCollection() : $resource;
        if ($items instanceof \Illuminate\Support\Collection) {
            \Modules\VoiceRooms\Support\RoomMicImages::preload($items->map(fn ($room) => is_object($room) ? ($room->id ?? null) : null));
        }

        return parent::collection($resource);
    }

    public function toArray($request)
    {
        // \App\Services\MiscHelperService::setHourHot($this->uid);

        $userId = \Auth::id();
        $pk = $this->lastPk;
        $achievement_images = ($this->owner && \App\Support\UserExtensions::hasMethod('wornRoomAchievementImages') ? $this->owner->wornRoomAchievementImages() : []);
        $isParty = $this->roomCategory && $this->roomCategory->type === 'party';
        $have_luck_box = app(\Modules\VoiceRooms\Contracts\RoomBoxPresence::class)->hasOpenBox($this->resource);
        $isHideCountry = \App\Support\UserPayload::value(null, 'hide_country', $this->owner, false);

        if ($this->owner->relationLoaded('chatRoomsAsUser') || $this->owner->relationLoaded('chatRoomsAsUser2')) {
            $chatRoom = $this->owner->chatRoomsAsUser->first() ?? $this->owner->chatRoomsAsUser2->first();
        }

        $agency_joined = $this->owner->agency;
        if ($agency_joined) {

            $agency_joined = [
                'id' => $agency_joined->id,
                'name' => $agency_joined->name,
            ];
        } else {
            $agency_joined = (object)[];
        }

        /**@var Room $this*/
        $data = [
            'id' => $this->id,
            'owner_id' => $this->uid ?: 0,
            //            'owner_uid' => $this->owner?->uid ?: 0,
            'owner_uid' => $this->owner?->uid ?: 0,
            'owner_name' => $this->owner?->name ?: '',
            'room_name' => $this->owner?->name ?: '',
            'owner_image' => \App\Support\Avatar::of($this->owner) ?: '',
            'room_id' => (string)($this->id ?: 0),
            'owner_id_image'            => "",
            'owner_image_color'          => null,
            'owner_task_room_id' => $this->whenLoaded('taskStream', fn() => $this->taskStream?->id),
            'current_task_room_id' => $this->whenLoaded('taskStreamRoom', fn() => $this->taskStreamRoom?->task_stream_id),
            'chat_id' => $chatRoom->id ?? null,
            'owner_deleted_at' => $this->owner?->deleted_at,
            'unread_messages_count' => $chatRoom->unread_messages_count ?? 0,
            'name' => $this->room_name ?: '',
            "mode" => $this->mode,
            'agency' => $agency_joined,
            'visitors_count' => $this->count_room_socket_v2,
            'cover' => $this->room_cover ?: '',
            'room_level_image'   => $this->type == 'audio' ? @$this->roomLevel->img ?? '' : '',

            'avatar' => [
                'original' => $this->room_cover ?? '',
                'thumbnail' =>  $this->avatar_thumb ?? \App\Services\Media\MediaFileService::getImageUrl($this->room_cover ?? '', 'thumb'),
                'medium' => $this->avatar_medium ?? \App\Services\Media\MediaFileService::getImageUrl($this->room_cover ?? '', 'medium'),
                'large' => $this->avatar_large ?? \App\Services\Media\MediaFileService::getImageUrl($this->room_cover ?? '', 'large'),
            ],

            //            'class' => $this->myClass ?: new \stdClass(),
            //            'type' => $this->myType ?: new \stdClass(),
            'is_hot' => $this->hot ?: 0,
            'session' => $this->session_string,
            'giftPrice' => $this->session_string,
            'is_popular' => $this->is_popular ?: 0,
            'room_status' => $this->room_status,
            'password_status' => (bool) $this->room_pass,
            'room_description' => $this->room_description ?? '',
            'max_admin' => $this->max_admin ?: '',
            'is_recommended' => $this->is_recommended ?: 0,
            'lang' => $this->lang ?: '',
            'is_pk' => (bool) $pk,
            'is_party' => $isParty,
            'room_background' => $this->final_room_image,
            'mic_images' => \Modules\VoiceRooms\Support\RoomMicImages::of((int) $this->id),
            'stream_type' => $this->type ?? 'audio',
            'is_live' => (bool)$this->is_live,
            'is_lucky_box' => $this->is_lucky_box ?? false,
            'country' => $isHideCountry ? (object) [] : ($this->owner?->country
                ? \App\Support\UserPayload::value($this, 'country', $this->owner->country, ['id' => 0, 'name' => '', 'flag' => '', 'lang' => '', 'phone_code' => ''])
                : [
                    'id' => 0,
                    'name' => '',
                    'flag' => '',
                    'lang' => '',
                    'phone_code' => ''
                ]),
            'have_luck_box' => (bool) $have_luck_box,
            'achievement_images' => $achievement_images,
            $this->mergeWhen((bool) $request['show'], fn () => ['room_achievements' => ($this->owner && \App\Support\UserExtensions::hasMethod('earnedRoomAchievements') ? $this->owner->earnedRoomAchievements() : [])]),
            /** refactored */
            'medals'               =>  @$this->owner?->enabledMedals ?? [],
            //            'medals'               => @$this->owner?->medals()?->where('is_enable', true)->get() ?? [],
            $this->mergeWhen($this->distance, [
                'distance' => $this->distance,
            ]),
            $this->mergeWhen($this->relationLoaded('roomVisitorUsers'), [
                'visitors_images' => $this->getVisitorsImages(),
            ]),
            'country_hidden' => $isHideCountry,
        ];

        if ($request['show']) {

            $micString = $this->microphones()
                ->orderBy('position')
                ->get()
                ->map(function ($mic) {
                    $userId = $mic->user_id ?? 0;
                    $status = $mic->status ?? 0;

                    if ($userId > 0) {
                        return "{$userId}#{$status}";
                    } else {
                        return (string)$status;
                    }
                })
                ->implode(',');

            $data = array_merge($data, [
                'room_users' => \Modules\VoiceRooms\Services\RoomUsers::get_room_users_2($this->owner()?->id, $request->user()->id),
                'background' => $this->final_room_image ?: $this->room_background,
                //                'mics' => $this->microphone ? explode(',', $this->microphone) : [],
                'mics' => $micString ? explode(',', $micString) : [],
                'is_mics_free' => $this->free_mic ?: 0,
                'owner' => $this->owner(),
                'admins' => $this->admins(),
                'admins_ids' => $this->admins()->pluck('id'),
                'speak_ban_list' => $this->banList(),
                'muted_list' => $this->muteList(),
                'black_list' => $this->blackList(),
                'created_at' => $this->created_at,
            ]);
        }
        return $data;
    }


    protected function owner()
    {
        return new UserResource(User::query()->find($this->uid));
    }

    protected function admins()
    {
        $ids = explode(',', $this->room_admin);
        $ids = $this->removeOwner($ids);
        return UserResource::collection(User::query()->whereIn('id', $ids)->get());
    }


    protected function visitors()
    {
        // Use roomVisitorUsers relation (HasManyThrough) to avoid N+1 query
        // Filter out owner if needed
        $visitors = $this->roomVisitorUsers()->where('users.id', '!=', $this->uid)->get();
        return UserResource::collection($visitors);
    }

    protected function blackList()
    {
        $ids = explode(',', $this->room_black);
        return UserResource::collection(User::query()->whereIn('id', $ids)->get());
    }

    protected function banList()
    {
        $ids = explode(',', $this->room_speak);
        return UserResource::collection(User::query()->whereIn('id', $ids)->get());
    }

    protected function muteList()
    {
        $ids = explode(',', $this->room_sound);
        return UserResource::collection(User::query()->whereIn('id', $ids)->get());
    }

    protected function removeOwner($ids)
    {
        if (($key = array_search($this->uid, $ids)) !== false) {
            unset($ids[$key]);
        }
        return $ids;
    }
}
