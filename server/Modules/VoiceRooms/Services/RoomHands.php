<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use Modules\VoiceRooms\Entities\LiveTime;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What happens to a person's seat and presence when they leave a voice room: the visitor list, the microphone seat (and the
 * pk that mirrors it), the mic timer rows and the live-time counter. They lived in the base's Common (RoomTrait); nothing
 * outside the voice rooms asks for them, so they moved here unchanged and the callers (the rooms' own controllers/services)
 * name this class.
 */
final class RoomHands
{
    //exit room - perform action
    public static function quitHand($uid,$user_id){
        $room = Room::query ()->where('uid',$uid)->first ();
        if (!$room) {
            return '';
        }

        $visitorRepo = app(\Modules\VoiceRooms\Repositories\RoomVisitorRepository::class);
        $room_visitor = $visitorRepo->getVisitorIds($room->id)->toArray();

        //homeowner exits room
        if($uid == $user_id){
            if ($room){
                $room->update (['is_afk'=>0]);
            }
            Room::query ()->where('uid',$uid)->update(['is_afk'=>0]);
        }

        // Security check: validate user is in room
        if( $uid != $user_id && !$visitorRepo->isVisitor($room->id, $user_id)){
            return implode(',', $room_visitor);
        }

        foreach ($room_visitor as $k => &$v) {
            if($user_id == $v){
                unset($room_visitor[$k]);
            }
        }
        $new_visitor=trim(implode(',', $room_visitor),',');
//        if ($room){
//            $room->update (['room_visitor'=>$new_visitor]);
//        }
//        Room::query ()->where('uid',$uid)->update(['room_visitor'=>$new_visitor]);
        //mic
        self::goMicrophoneHand($uid,$user_id);
        //Remove mic
        self::delMicHand($user_id);
//        self::updrycheck($user_id);
        return $new_visitor;
    }

    public static function quitHand2($uid,$user_id){
        $room = Room::query ()->where('uid',$uid)->first ();
        if (!$room) {
            return '';
        }

        $visitorRepo = app(\Modules\VoiceRooms\Repositories\RoomVisitorRepository::class);
        $room_visitor = $visitorRepo->getVisitorIds($room->id)->toArray();

        if($uid == $user_id){
            if ($room){
                $room->update (['is_afk'=>0]);
            }
            Room::query ()->where('uid',$uid)->update(['is_afk'=>0]);
        }

        // Security check: validate user is in room
        if( $uid != $user_id && !$visitorRepo->isVisitor($room->id, $user_id)){
            return implode(',', $room_visitor);
        }

        foreach ($room_visitor as $k => &$v) {
            if($user_id == $v){
                unset($room_visitor[$k]);
            }
        }
        $new_visitor=trim(implode(',', $room_visitor),',');
        self::goMicrophoneHand2($uid,$user_id);
        self::delMicHand($user_id);
        return $new_visitor;
    }

    //Down the wheat - execute the operation
    public static function goMicrophoneHand($uid,$user_id){
        $room      = Room::withoutProfileAppends()->where('uid', $uid)->select(['id', 'uid', 'microphone'])->first();
        $microphone = $room->microphone;
        $mainMicrophone = $room->main_microphone;
        $baseMic = $room->all_microphone;
        // $baseMic = $room->getOriginal('microphone');


        $microphone = explode(',', $microphone);
        $mainMicrophone = explode(',', $mainMicrophone);
        $baseMic = explode(',', $baseMic);
        if(!$microphone || !in_array($user_id, $microphone)){
            return 0;
        }
        $position = 0;
        for ($i=0; $i < count($microphone); $i++) {
            if($microphone[$i] == $user_id){
                $position = $i;
                break;
            }
        }
        if ($microphone[$position] > 0){
            $baseMic[$position] = $mainMicrophone[$position];
        }


        $result = DB::table('rooms')->where('uid',$uid)->update(['microphone'=>implode(',', $baseMic)]);
        $room = Room::query ()->where ('uid',$uid)->first ();
        app(\Modules\VoiceRooms\Contracts\RoomPks::class)->syncMics((int) $room->id, $microphone);
        //clear timer
        \App\Support\FeatureCalls::call('agency.forget_time_log', null, (int) $uid, (int) $user_id);
        /*$ms = [
            "messageContent"=>[
                "message"=>"leaveMic",
                "userId"=>$user_id,
                "position"=>$position
            ]
        ];
        $json = json_encode ($ms);
        Common::sendToStream ('SendCustomCommand',$room->id,$user_id,$json);*/
        return $result;
    }

    public static function goMicrophoneHand2($uid,$user_id, ?int $roomId = null){
        $room = Room::withoutProfileAppends()->where('type', 'audio')->where('uid', $uid)
            ->when($roomId !== null, fn ($q) => $q->where('id', $roomId))
            ->select(['id', 'uid', 'microphone'])->first();

        if (!$room) {
            // Log::warning("Room not found for UID: {$uid}");
            return 0;
        }
    
        $micSeat = $room->microphones()
            ->where('user_id', $user_id)
            ->first();

            $micSeat2 = $room->microphones();

        if (!$micSeat) {
            // Log::warning("User ID {$user_id} is not on microphone in Room UID: {$uid}");
            return 0;
        }
    
        $micSeat->delete();
    
        $micString = $room->microphones()
            ->orderBy('position')
            ->get()
            ->map(function ($mic) {
                $userId = $mic->user_id ?? 0;
                $status = $mic->status ?? 0;
    
                return $userId > 0 ? "{$userId}#{$status}" : (string)$status;
            })
            ->implode(',');
    
    
        app(\Modules\VoiceRooms\Contracts\RoomPks::class)->syncMics((int) $room->id, $micString);
    
        \App\Support\FeatureCalls::call('agency.forget_time_log', null, (int) $uid, (int) $user_id);
    
        return 1;
    }

    //Remove mic discharge operation
    public static function delMicHand($user_id){
        $res=DB::table('mics')->where(['user_id'=>$user_id])->delete();
        return $res;
    }

    /** The mic timer ends here as everywhere: one closer (MicDayTimer, over the HostingHours port), the server's clock, cut at midnight. */
    public static function calcTime($uid)
    {
        MicDayTimer::calcTime((int) $uid);
    }
}
