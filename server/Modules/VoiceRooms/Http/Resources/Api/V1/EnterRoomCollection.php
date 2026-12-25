<?php

namespace Modules\VoiceRooms\Http\Resources\Api\V1;
use App\Helpers\StorageHelper;

use App\Helpers\Common;

use App\Models\User;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Support\LocalizedText;

class EnterRoomCollection extends JsonResource
{


    /**
     * Transform the resource collection into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {

        $pkBlock = app(\Modules\VoiceRooms\Contracts\RoomPks::class)->enterPayload((int) $this->id);

        request()->type = 1;
        $owner = $this->owner;
        // owner can be null if the owner account was deleted
        $vip_level_img = $owner ? \App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'rankImageV2', $owner) : '';

        // CP pairs map to numbered mic seats (a room has only a handful). The
        // unbounded get() could scan stale rows if exit-cleanup was ever missed;
        // a generous LIMIT 100 (>> any real seat count) bounds the worst case
        // while leaving the rendered cp_indexs identical for real rooms. No
        // orderBy so the default row order the client receives is unchanged.
        $indices = \App\Support\FeatureCalls::call('couples.room_pairs', [], (int) $this->id, 100);

        /** @var User $owner*/
        return [
            "id"                  => $this->id, // room id
            "mode"                => $this->mode, // room mode
            "owner_id"            => $this->uid, // owner id
            "uid"                => $owner?->uid ?? '', // owner uid
            "room_name"           => $this->room_name, // room name
            "owner_name"          => @$owner->name ?? '', // owner name
            "room_cover"          => $this->room_cover, // room cover
            "room_background"     => $this->final_room_image, // room background
            'mic_images'          => \Modules\VoiceRooms\Support\RoomMicImages::of((int) $this->id), // the seat the room wears; null: the general pictures
            "owner_image"         => \App\Support\Avatar::of($owner) ?: '', // owner image (eager-loaded profile)
            'owner_task_room_id'  => $this->taskStream?->id,
            'current_task_room_id' => $this->taskStreamRoom?->task_stream_id,
            "giftPrice"           => $this->session_string ?: '', // gift price
            "password_status"     => !($this->room_pass == ""), // room password state
            "admins"              => explode(',', $this->room_admin ?? ''), // room admins
            // user_id => [permission keys] | null (null = ALL powers).
            "admin_permissions"   => Cache::remember(
                'room:' . $this->id . ':admin_perms',
                300,
                fn () => app(\Modules\VoiceRooms\Repositories\RoomAdministratorRepository::class)
                    ->getAdminPermissions($this->id)
            ),
            "pk"                  => $pkBlock['pk'], // all pk data
            "room_description"    => $this->room_description, // the room's description (the room_description column)
            //            "microphones"         => $this->getMicrophones($this->microphone, $this->main_microphone), // seat states
            "microphones"         => $this->getMicrophones2(), // seat states
            "cp_indexs"           => $indices, // cp
            "charisma_status"     => ($this->charizma_status) ? true : false, // isCharisma
            // Server-authoritative cumulative room charisma for the room OWNER badge
            // (the owner holds the room badge without sitting on a numbered mic).
            // Floored coins from the durable per-room store; 0 when charisma is off
            // or the owner has none. Lets a late-joiner render the owner badge with
            // zero client resync.
            "owner_charisma_total" => $this->charizma_status
                ? \Modules\VoiceRooms\Charisma\RoomCharismaStore::total((int) $this->id, (int) $this->uid)
                : 0,
            // {userId: total} as the gift frame carries it. The seats live in the engine, so the list of microphones above does not know who sits where.
            "receiver_charisma_totals" => (object) ($this->charizma_status ? \Modules\VoiceRooms\Charisma\RoomCharismaStore::forEntrance($this->resource) : []),
            "is_comment_closed"   => $this->is_comment_closed,
            "chat_tabs_enabled"   => (bool) $this->chat_tabs_enabled,
            // Does the requesting user follow the host? Drives the live
            // "متابعة" pill (hidden for the host / existing followers).
            'is_following_owner'  => \Modules\Profile\Social\Api\Social::follows(auth()->id(), $this->uid),
            "room_rule"           => \Modules\VoiceRooms\Entities\RoomRule::forReader(), // room rules: the default language's text, the reader's language from the translation system
            //////////////////////////////////////////////////////////
            ///
            ///
            // 60s TTL: getSettingsValue() force-refreshes (DB hit) on every entry;
            // panel changes still propagate within a minute.
            'lucky_gift_coins'    => Cache::remember('enter_lucky_gift_coins', 60, fn () => Common::getSettingsValue('lucky_gift_coins')) ?: 2000,
            // Panel-set gift-combo durations, delivered here so the gift sheet
            // already holds them when it opens — the owner's requirement was no
            // fetch, and therefore no delay, at the moment of the first tap.
            // Cached per key (invalidated on save), so this costs no query.
            'gift_combo'          => \App\Support\FeatureCalls::call('gifts.combo_payload', []),
            "room_id_num"         => $this->numid,
            "room_status"         => (string)$this->room_status,

            "name"                => @$this->name ?? '',
            // read password_status
            "room_pass"           => '',
            'room_type'           =>  LocalizedText::of($this->roomCategory, 'name'),
            'room_level_image'   => $this->type == 'audio' ? @$this->roomLevel->img ?? '' : '',
            "hot"                 => '',
            "microphone"          => $this->microphone,
            "room_welcome"        => $this->room_welcome,
            "session"             => $this->session,
            // the families' part: the family the room's owner leads; {} for no family, and without the families
            "room_family"         => \App\Support\FeatureCalls::call('family.room_card', null, $this->resource) ?? new \stdClass(),

            'avatar' => [
                'original' => $this->room_cover ?? '',
                'thumbnail' =>  $this->avatar_thumb ?? \App\Services\Media\MediaFileService::getImageUrl($this->room_cover, 'thumb'),
                'medium' => $this->avatar_medium ?? \App\Services\Media\MediaFileService::getImageUrl($this->room_cover, 'medium'),
                'large' => $this->avatar_large ?? \App\Services\Media\MediaFileService::getImageUrl($this->room_cover, 'large'),
            ],
            "is_pk"               => $pkBlock['is_pk'],
            "show_pk"             => @$this->is_show_pk ?? 0,
            'top_user'            => new \stdClass(),
            'owner_sound'         => 1,
            'ban_users'           => [],
            'owner_id_image'            => "",
            'owner_image_color'          => null,
            'owner_avatar'        => \App\Support\Avatar::of($owner) ?? '',
            'owner_vip_level'     => (int) ($owner?->UserVip?->level ?? 0),
            'owner_vip_img'     => $vip_level_img,
            'vip' => [
                'id'        => 1,
                'level'     =>  0,
                'name'      =>  '',
                'price'     => 0,
                'img_old'     =>  '',
                'img'     =>  '',
                'image'     => '',
                'image_from_wares'     => '',
                'expire'    =>  0,
                'ware_id' =>  0,
                'color' =>  '',
                'vip_gifts' => 0,
                'vip_upload_gif' => 0,
                'colored_name' =>  '',
            ],
            'owner_country'        =>        \App\Support\UserPayload::value(null, 'hide_country', $owner, false) ? (object) [] : ($owner && $owner->country
                ? [
                    'id' => $owner->country->id,
                    'name' => $this->country ? (LocalizedText::of($owner->country, 'name') ?? '') : '',
                    'flag' => $owner->country->flag,
                    'lang' => $owner->country->lang,
                    'phone_code' => $owner->country->phone_code
                ]
                : [
                    'id' => 0,
                    'name' => '',
                    'flag' => '',
                    'lang' => '',
                    'phone_code' => ''
                ]),
            // Lifetime counter (never reset/decremented — see
            // UserHandling::resetUserAgencyData), not this session's total.
            'owner_total_diamonds' => (int) ($owner->total_diamond_received ?? 0),
            'room_visitors_count' => $this->count_room_socket_v2 ?? 1,
            'boxes'               => [],
            'muted_users'         => $this->muted_users,
            'stream_type'         =>  $this->type ?? 'audio',
            'room_keys' => [
                "comment_room_key" => (string)(Common::getConfig('comment_room_key') ?? 13456489535)
            ],
            'writing_disabled'    => ($this->writing_disabled) ? true : false,
            'show_welcom_animation' => settings()->get('show_welcom_enmation') == 'on' ? true : false,
            'private_comment_price' => (Common::getConfig('private_comment_price') ?? 100),
            // The price of one special message: the add-on answers it (null, and the key is left out, without the add-on).
            ...(($specialMessagePrice = \App\Support\FeatureCalls::call('special_message.price', null)) === null ? [] : ['special_message_coin' => $specialMessagePrice]),
            "game_key" => (string)Common::getConfig('comment_room_key') ??  (string)13456489535,
            'room_level'   => [
                'name' => LocalizedText::of($this->level, 'name') ?? '',
                'image'  => @$this->level->image ?? '',
                'exp' => @$this->exp ?? 0,
                'level_num' => @$this->level->level ?? 0,
            ],
        ];
    }


    private function getTopUser(int $roomOwner)
    {

        return @$this->topUser;
    }

    /**
     * @return mixed
     */
    public function getRoomBackground()
    {
        // only the cinema room (mode 5) draws its own black picture; every other layout wears what the room wears, as Room::final_room_image says
        // (a PK-custom picture, the room's own background, the preset, then the default the backgrounds feature answers; none = nothing is drawn)
        return $this->mode == 5
            ? \Modules\VoiceRooms\Entities\Room::CINEMA_IMAGE
            : ($this->final_room_image ?? \Modules\VoiceRooms\Support\DefaultRoomBackground::get());
    }

    public function getOwnerSound($ownerId, $roomSound)
    {
        $roomSound = explode(',', $roomSound);
        return in_array($ownerId, $roomSound);
    }

    private function getBans($roomSpeak)
    {
        $roomSpeak = trim($roomSpeak);
        if ($roomSpeak == '') return [];
        $bans      = [];
        $uid_black = explode(',', trim($roomSpeak));
        foreach ($uid_black as $b) {
            $u      = explode('#', trim($b));
            $bans[] = $u[0];
        }
        return $bans;
    }

    private function getRoomVisitorCount($roomVisitors)
    {
        $roomVisitors = trim($roomVisitors);
        if ($roomVisitors == '') return 1;
        return count(explode(',', $roomVisitors)) + 1;
    }

    private function getMicrophones($microphones, $mainMicrophone)
    {
        $microphones = trim($microphones);
        $mainMicrophone = trim($mainMicrophone);
        if ($microphones == '') return [];
        $microphones = explode(',', $microphones);
        $mainMicrophone = explode(',', $mainMicrophone);
        $arr         = ['0', '-1', '-2'];

        // this users id with 1020#-1
        $usersIds = array_diff($microphones, $arr);

        if (count($usersIds) > 0) {
            //get all users with ids
            $users = User::withoutProfileAppends()->with('profile')->whereIn('id', $usersIds)->select(['id', 'name'])->get();
        }

        for ($i = 0, $j = 0; $i < count($microphones); $i++) {
            $mic = $microphones[$i];
            if ($mic == '0') {
                $microphones[$i] = 'empty';
            } elseif ($mic == '-1') {
                $microphones[$i] = 'locked';
            } elseif ($mic == '-2') {
                $microphones[$i] = 'muted';
            } else {
                //                $microphones[$i] = $users[$j]->setAppends([])->toArray();
                $user = $users->where('id', $microphones[$i])->first();
                if ($user) {
                    $microphones[$i] = [
                        'id'   => $user->id,
                        'name' => $user->name,
                        'img'  => \App\Support\Avatar::of($user) ?? '',
                        'seat_condition' => ($mainMicrophone[$i] == '0') ? 'empty' : ((($mainMicrophone[$i] == '-1') ? 'locked' : (($mainMicrophone[$i] == '-2') ? 'muted' : 'empty'))),
                    ];
                    $j++;
                } else {
                    $microphones[$i] = 'empty';
                }
            }
        }
        return $microphones;
    }

    private function getMicrophones2()
    {
        $microphones = $this->microphones
            ->sortBy('position')
            ->values();

        $maxPosition = $microphones->max('position') ?? 0;

        $micsByPosition = $microphones->keyBy('position');

        // Server-authoritative charisma totals for every seated user, read ONCE
        // (single HMGET) so a late-joiner renders correct seat badges on entry
        // with zero client resync. Skipped entirely when charisma is off.
        $charismaTotals = [];
        if ($this->charizma_status) {
            $seatedIds = $microphones->map(fn ($m) => $m->user?->id)->filter()->values()->all();
            $charismaTotals = \Modules\VoiceRooms\Charisma\RoomCharismaStore::totals((int) $this->id, $seatedIds);
        }

        $result = [];
        for ($i = 0; $i <= $maxPosition; $i++) {
            if (!isset($micsByPosition[$i])) {
                $result[] = 'empty';
                continue;
            }

            $mic = $micsByPosition[$i];
            $status = (string) $mic->status;

            $seatCondition = match ($status) {
                '0'  => 'empty',
                '-1' => 'locked',
                '-2' => 'muted',
                default => 'empty'
            };

            if (!$mic->user) {
                $result[] = $seatCondition;
            } else {
                $result[] = [
                    'id'   => $mic->user->id,
                    'name' => $mic->user->name,
                    'img'  => \App\Support\Avatar::of($mic->user) ?? '',
                    'seat_condition' => $seatCondition,
                    // Floored cumulative room charisma for this seat (0 if none).
                    'charisma_total' => $charismaTotals[(int) $mic->user->id] ?? 0,
                ];
            }
        }

        return $result;
    }


    private function getUserType($roomAdmin, $roomJudge)
    {
        $userType = 5;
        [$isAdminInRoom, $roomAdmin] = $this->getAdminAndType(trim($roomAdmin));
        //        [$isUserIsJudge, $roomJudge] = $this->getAdminAndType(trim($roomJudge));

        if ($isAdminInRoom) $userType = 2;
        //        if($isUserIsJudge) $userType = 4;

        return [$userType, $roomAdmin];
    }

    private function getAdminAndType($roomAdmins)
    {
        $isAdminInRoom = false;
        $roomAdmin     = explode(',', $roomAdmins ?? '');

        if (in_array((string)auth()->id(), $roomAdmin)) $isAdminInRoom = true;
        return [$isAdminInRoom, $roomAdmin];
    }

    /*private function getJudgeAndType($roomJudge)
    {
        $isUserIsJudge = false;
        $roomJudge     = explode(',', $roomJudge ?? '');

        if (in_array((string)$this->userId, $roomJudge)) $isUserIsJudge = true;
        return [$isUserIsJudge, $roomJudge];
    }*/
}
