<?php

namespace Modules\VoiceRooms\Http\Resources\Api\V1;
use App\Helpers\StorageHelper;

use JsonSerializable;
use App\Helpers\Common;
use Illuminate\Http\Request;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Resources\Json\JsonResource;

class RoomUserResource extends JsonResource
{

    public static $vipsReceivedImages = null;
    public static $vipsSenderImages = null;

    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array|Arrayable|JsonSerializable
     */
    public function toArray($request)
    {

        if (!self::$vipsReceivedImages && !self::$vipsSenderImages) {
            // the level badges are what the Levels feature adds to a user (UserExtensions method); a server with the rooms and without it has no badge to show
            $levels = \App\Support\UserExtensions::hasMethod('getImageReceiverOrSender');
            $imageReceiver = $levels ? $this->getImageReceiverOrSender('receiver_id', 1) : null;
            $imageSender   = $levels ? $this->getImageReceiverOrSender('sender_id', 2) : null;
        } else {
            $imageReceiver =
                count(self::$vipsReceivedImages) > 0 ? self::$vipsReceivedImages->where('level', $this->total_received_level)->first() : null;
            $imageSender   =
                count(self::$vipsSenderImages) > 0 ? self::$vipsSenderImages->where('level', $this->total_sender_level)->first() : null;
        }


        // the store's part: the worn bubble ('worn_look'); a base without it answers no bubble
        $bubble = \App\Support\UserPayload::value($this, 'worn_look', $this->resource, ['bubble' => ''])['bubble'] ?? '';


        return [
            'id'   => @$this->id, // both //
            'uid' => @$this->uid, // both //
            'name' => @$this->name ?: '', // both //

            'profile_image' => \App\Support\Avatar::of($this) ?? '', // both //
            'uid'                 => @$this->uid, // both
            // #735: the app hides its kick / ban buttons for a protected user (the engine kicks without asking the server)
            'kick_protected'       => \Modules\VoiceRooms\Support\VipRoomPrivileges::kickProtected(@$this->id),
            'ban_protected'        => \Modules\VoiceRooms\Support\VipRoomPrivileges::banProtected(@$this->id),
            ...\App\Support\UserIdFields::fields($this),
            'level'         => [
                'receiver_img' => $imageReceiver ? @$imageReceiver->img : '',
                'sender_img'   => $imageSender ? @$imageSender->img : '',
                'sender_level'  =>@$this->total_sender_level ?? 0,
                'receiver_level' =>@$this->total_received_level ?? 0
            ],

            'vip'            => [
                'level' => @$this->UserVip->level,
            ],
            'bubble'         => @$bubble,// both
            'bubble_id'      => @$bubble != '' ? $this->dress_2 : 0, // both
            //'has_color_name' => @$this->packs->where('type', 18)->first() != null, // both
            // the coloured name is a VIP privilege: the one answer every card gives (a VIP holder has it with no pack)
            'has_color_name'       => \App\Support\UserPayload::value(null, 'colored_name', $this->resource, false), // both
            'type_user' => @$this->type_user ?? 0

        ];
    }

    public static function initializeData($vipsReceivedImages, $vipsSenderImages)
    {
        self::$vipsSenderImages   = $vipsSenderImages;
        self::$vipsReceivedImages = $vipsReceivedImages;

    }

    public static function clear()
    {
        self::$vipsSenderImages   = null;
        self::$vipsReceivedImages = null;
    }
}
