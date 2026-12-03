<?php

namespace Modules\VoiceRooms\Http\Resources\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;

class RoomVisitorsResource extends JsonResource
{

    public static  $vipsReceivedImages = null;
    public static $vipsSenderImages = null;
    public static int|null $roomOwnerId = null;
    public static array $roomAdmins = [];


    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        if (!self::$vipsReceivedImages && !self::$vipsSenderImages) {
            // the level badges are what the Levels feature adds to a user (UserExtensions method); a server with the rooms and without it has no badge to show
            $levels = \App\Support\UserExtensions::hasMethod('getImageReceiverOrSender');
            $imageReceiver = $levels ? $this->getImageReceiverOrSender('receiver_id', 1) : null;
            $imageSender   = $levels ? $this->getImageReceiverOrSender('sender_id', 2) : null;
        } else {

            $imageReceiver = self::$vipsReceivedImages->count() > 0 ? self::$vipsReceivedImages->where('level', $this->total_received_level)->first() : null;
            $imageSender = self::$vipsSenderImages->count() > 0 ? self::$vipsSenderImages->where('level', $this->total_sender_level)->first() : null;
        }

        $look = \App\Support\UserPayload::value($this, 'visitor_look', $this->resource, ['bubble' => false, 'frame' => '', 'has_color_name' => false]);
        $frame = $look['frame'];


        return [
            'id'=>@$this->id, // both //
            'uid'=>@$this->uid, // both //
            'name'=>@$this->name?:'', // both //
            'uid'                 => @$this->uid, // both
            // #735: the app hides its kick / ban buttons for a protected user (the engine kicks without asking the server)
            'kick_protected'       => \Modules\VoiceRooms\Support\VipRoomPrivileges::kickProtected(@$this->id),
            'ban_protected'        => \Modules\VoiceRooms\Support\VipRoomPrivileges::banProtected(@$this->id),
            ...\App\Support\UserIdFields::fields($this),

            'profile_image'=>\App\Support\Avatar::of($this) ?? '', // both //
            'level'      => [
                'receiver_img' => $imageReceiver ? @$imageReceiver->img : '',
                'sender_img'   => $imageSender ? @$imageSender->img : '',
                'sender_level'  =>@$this->total_sender_level ?? 0,
                'receiver_level' =>@$this->total_received_level ?? 0
            ],

            'vip'        => [
                'level' => @$this->UserVip->level,
            ],
            'bubble'=> $look['bubble'],// both
            'frame'=> $frame, // both
            'frame_id'=>$frame != ''? @$this->dress_1 : 0, // both
            'has_color_name'=>$look['has_color_name'], // both
            'type' => (self::$roomOwnerId != null && @$this->id == self::$roomOwnerId) ? 0 : (gettype(self::$roomAdmins) == 'array' && array_search(@$this->id, self::$roomAdmins) !== false ? 1 : 2),
            'type_user' => @$this->type_user ?? 0

        ];


    }

    public static function initializeData($vipsSenderImages, $vipsReceivedImages, array $roomAdmins, int $roomOwnerId)
    {
        self::$vipsSenderImages = $vipsSenderImages;
        self::$vipsReceivedImages = $vipsReceivedImages;
        self::$roomAdmins = $roomAdmins;
        self::$roomOwnerId = $roomOwnerId;

    }

    public static function clear()
    {
        self::$vipsSenderImages = null;
        self::$vipsReceivedImages = null;
        self::$roomAdmins = [];
        self::$roomOwnerId = null;
    }
}
