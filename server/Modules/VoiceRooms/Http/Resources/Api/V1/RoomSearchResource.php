<?php

namespace Modules\VoiceRooms\Http\Resources\Api\V1;

use Carbon\Carbon;
use Modules\VoiceRooms\Entities\Room;
use Illuminate\Http\Resources\Json\JsonResource;

class RoomSearchResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $achievement_images = ($this->owner && \App\Support\UserExtensions::hasMethod('wornRoomAchievementImages') ? $this->owner->wornRoomAchievementImages() : []);
        $isHideCountry = \App\Support\UserPayload::value(null, 'hide_country', $this->owner, false);
        $country = $this?->country
            ? \App\Support\UserPayload::value($this, 'country', $this?->country, ['id' => 0, 'name' => '', 'flag' => '', 'lang' => '', 'phone_code' => ''])
            : [
                'id' => 0,
                'name' => '',
                'flag' => '',
                'lang' => '',
                'phone_code' => ''
            ];
        $endCountry = !$isHideCountry  ?  $country: (object)[];
        $noWorn = ['frame' => ['img1' => '', 'img2' => ''], 'bubble' => ['show_img' => ''], 'intro' => ['img1' => '', 'img2' => '', 'image_type' => '']];
        $worn = $this->owner ? \App\Support\UserPayload::value($this, 'worn_look_v2', $this->owner, $noWorn) : $noWorn;
        $frame = $worn['frame']['img2'] ?: $worn['frame']['img1'];
        return [
            'id' => $this->id ?? 0,
            'room_id' => (string) $this->id ?? '0',
            "room_name" => $this->room_name ?? '',
            "numid" => $this->numid ?? 0,
            "hot" => $this->hot ?? '',
            "room_cover" => $this->room_cover ?? '',
            "cover" => $this->room_cover ?? '',
            "room_description" => $this->room_description ?? '',
            "room_background" => @$this->final_room_image ?? '',
            "room_welcome" => $this->room_welcome ?? '',
            "mode" => @$this->mode ?? 0,
            'giftPrice' => @$this->session_string ?? "0",
            "show_pk"             => @$this->is_show_pk ?? 0,
            'password_status'     => !(@$this->room_pass == ""),
            'type-number'                => @$this->room_type ?? 0,
            'type' => @$this->myType ?: new \stdClass(),
            "is_pk"               => (bool) (!is_null(@$this?->room_id) ? app(\Modules\VoiceRooms\Contracts\RoomPks::class)->runningStatus((int) $this->room_id) : 0),

            // read password_status
            "room_pass" => '',
            "uid" => $this->uid ?? 0,
            'owner_id' =>  $this->uid ?? 0,
            'owner_uid' => $this->owner?->uid ?? '',
            "name" => $this->name ?? '',

            'country' =>$endCountry ,
            'achievement_images' => $achievement_images,
//            'medals'               => @$this->owner?->medals()?->where('is_enable', true)->get() ?? [],
            'country_hidden' => $isHideCountry,
            'frame' => $frame,
            'room_type' => $this->type,

        ];
    }
}
