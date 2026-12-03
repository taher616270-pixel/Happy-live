<?php

namespace Modules\VoiceRooms\Http\Resources\Api\V1;
use App\Helpers\StorageHelper;

use App\Helpers\Common;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\V1\ProfileResource;

class RoomAdminsResource extends JsonResource
{
    public function toArray($request)
    {
        $worn = \App\Support\UserPayload::value($this, 'worn_look_v2', $this->resource, ['frame' => ['img1' => '', 'img2' => ''], 'bubble' => ['show_img' => ''], 'intro' => ['img1' => '', 'img2' => '', 'image_type' => '']]);

//        $agency = $this->whenLoaded('agency');
//        $family = $this->whenLoaded('family');
        $profile = $this->whenLoaded('profile');
//        $chatSetting = $this->whenLoaded('chatSetting');
//        $userSetting = $this->whenLoaded('userSetting');
//        $ownAgency = $this->whenLoaded('ownAgency');

        return [
            'id' => $this->id,
            'uid' => $this->uid,
            'name' => \App\Support\Identity\UserName::orFallback($this->name, $this->uid),
//            'nick_name' => $this->nick_name,
//            'agency' => $this->formatAgency($agency),
//            'family_data' => $this->formatFamily($family),
            'profile' => $profile ? new ProfileResource($profile) : null,
//            'online_time' => $this->formatOnlineTime(),
//            'diamonds' => $this->total_diamond_received ?? 0,
            'vip' => $this->getVip(),
            'frame' => $worn['frame']['img2'] ?? $worn['frame']['img1'] ?? '',
//            'bubble' => $this->getUserDress(5, $this->dress_2, 'show_img'),
//            'intro' => $this->getUserDress(6, $this->dress_3),
//            'intro_type' => $this->getUserDress(6, $this->dress_3, 'image_type'),
//            'chat_setting' => $chatSetting ? new ChatSettingResource($chatSetting) : null,
//            'change_room_effect' => $userSetting ? new ShowUserSettingResource($userSetting) : null,
//            'my_agency' => $ownAgency ? $ownAgency->only(['id','name','status','img','phone','url','contents']) : null,
            'level' => \App\Support\FeatureCalls::call('levels.card', ['receiver_img' => '', 'sender_img' => ''], 'search', @$this),
//            'level' => $this->preloaded_level ,
//            'user_types' => $this->user_types2 ?? [0],
            'has_color_name' => \App\Support\UserPayload::value(null, 'colored_name', $this->resource, false), // both
            ...\App\Support\UserIdFields::fields($this),
        ];
    }

    private function getVip()
    {
        static $vip = null;
        if ($vip === null) {
            $vip = \App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'cardV2', $this);
        }
        return $vip;
    }

//    private function getLevel()
//    {
//        static $level = null;
//        if ($level === null) {
//        }
//        return $level;
//    }
}

