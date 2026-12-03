<?php

namespace Modules\VoiceRooms\Services;

use App\Http\Resources\Api\V1\UserResource;
use Modules\VoiceRooms\Entities\Mic;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;

/**
 * Who is on the mics and in the room of an owner (the room payload of RoomResource / NowRoomUserResource), moved out of RoomTrait
 * unchanged (W6 U5). The room resources call it directly: it is the voice rooms' own, the base no longer has a helper for it.
 * DRAFT moved mechanically for the rooms owner to take over.
 */
final class RoomUsers
{
    public static function get_room_users_2($owner_id,$user_id){
        $room = Room::query()->where('uid', $owner_id)->select('id', 'uid')->with(['microphones.user.profile'])->first();

        if(!$room)   return __('room does not exist');

//        $mic_arr=$room->microphone ? explode(',', $room->microphone) : [];
//        foreach ($mic_arr as $k => &$v) {
//            if($v == 0 || $v == -1 || $v == $owner_id)   unset($mic_arr[$k]);
//        }

        $mic_arr = $room->microphones->whereNotIn('user_id', [0, -1, $owner_id])->pluck('user_id')->filter()->values()->all();

        // Use repository for visitor operations
        $visitorRepo = app(\Modules\VoiceRooms\Repositories\RoomVisitorRepository::class);
        $vis_arr = $visitorRepo->getVisitorIds($room->id)->toArray();

        // Security check: validate user is in room
        if($user_id && !$visitorRepo->isVisitor($room->id, $user_id))    return __('User is not in this room');
        $sea_user=array();

//        $mic_user=User::query ()->whereIn('id',$mic_arr)->with ('profile')->get ();
//        foreach ($mic_user as $k => &$v){
//            $v->is_mic=1;
//            if($user_id == $v->id)  $sea_user[]=$v;
//        }
//        unset($v);

        $mic_user = $room->microphones
            ->whereNotIn('user_id', [0, -1, $owner_id])
            ->pluck('user')
            ->filter()
            ->map(function ($user) use ($user_id) {
                $user->is_mic = 1;
                if ($user->id == $user_id) {
                    $user->is_self = true;
                }
                return $user;
            })
            ->values();

        $pm_arr=$paimai=$shiyin=[];
        $paimai_data=Mic::where('roomowner_id',$owner_id)->select('type','created_at','user_id','roomowner_id')->get ();
        $i=$j=0;
        foreach ($paimai_data as $k => &$v2) {
            $v2->id = $v2->user->id;
            $v2->is_mic=0;
            $v2->name = @$v2->user->name;
            $v2->avatar = \App\Support\Avatar::of($v2->user);

            if($v2->type==1){
                $i++;
                $v2->sort=$i;
                $paimai[]=$v2;
            }elseif($v2->type==2){
                $j++;
                $v2->sort=$j;
                $shiyin[]=$v2;
            }

            $pm_arr[]=$v2->user_id;
            if($user_id == $v2->user_id) $sea_user[]=$v2;
            unset($v2->user);
            unset($v2->user_id);
            unset($v2->roomowner_id);
        }
        unset($v2);

        $vis_arr=array_diff($vis_arr,$mic_arr);
        $vis_arr=array_diff($vis_arr,$pm_arr);
        $room_user=User::query ()->whereIn('id',$vis_arr)->get ();
        foreach ($room_user as $k1 => &$v1){
            $v1->is_mic=0;
            if($user_id == $v1->id) $sea_user[]=$v1;
        }

        unset($v1);

        $data['mic_users']= UserResource::collection ($mic_user) ;
        $data['room_users']= UserResource::collection ($room_user);

        return $data;
    }
}
