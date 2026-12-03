<?php

namespace Modules\VoiceRooms\Domain\Services;

use Modules\VoiceRooms\Facades\RoomHelper;
use App\Helpers\Common;
use Modules\VoiceRooms\Contracts\RoomPks;
use Modules\VoiceRooms\Domain\Repositories\RoomRepository;
use App\Domain\Repositories\UserRepository;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Log;

class MicService
{
    public function __construct(

        private readonly RoomRepository $roomRepository,
        private readonly UserRepository $userRepository,
        private readonly RoomPks $roomPks,

    ) {}


    public function upMic($data)
    {
        $user = $this->userRepository->findById($data['user_id']);

        if (!$user) throw new Exception(__('voicerooms::api_responses.this_user_not_found'));
        $roomId = $data->room_id;
        $room = $roomId
            ? $this->roomRepository->findById($roomId)
            : $this->roomRepository->findRoomUserEnableAudio($data['owner_id']);

        if (!$room)  throw new Exception(__('room does not exist'));
        $data['owner_id'] = $room->uid;
        //
        $position = $data['position']; // mic index
        $mic_arr = explode(',', $room->microphone);
        $main_mic = explode(',', $room->main_microphone);
        $base_mic = explode(',', $room->microphone_only_users);

        if (!isset($mic_arr[$position])) {
            throw new Exception(__('This seat is out of the designated range'));
        } elseif ($position == 0 && $room->uid != \Auth::id()) {
            throw new Exception(__('This seat is for owner'));
        }

        $current = $mic_arr[$position] ?? '0';
        $old_status = '0';
        $old_user = '0';

        if (str_contains($current, '#')) {
            [$old_user, $old_status] = explode('#', $current);
        } elseif (is_numeric($current) && (int)$current > 0) {
            $old_user = $current;
            $old_status = '0'; // Assume occupied but no explicit status
        } else {
            $old_user = '0';
            $old_status = $current;
        }

        if ($main_mic[$position] == '-1' && !RoomHelper::checkUserIsAdminOrOwner($room->room_admin ?? '', $data['owner_id'])) {
            throw new Exception(__('This microphone is closed and cannot be accessed'));
        }


        if (in_array($user->id, $mic_arr)) {
            event('voice_rooms.mic.seat_left', [$user->id]);

            $key = array_search($user->id, $mic_arr);
            $old = $main_mic[$key] ?? '0';
            $base_mic[$key] = $old;
        }

        $base_mic[$position] = $user->id . '#' . $old_status;

        $mic = implode(',', $base_mic);

        $this->updateMicAndPK($room, $mic);
        //Remove mic sequence
        \Modules\VoiceRooms\Services\RoomHands::delMicHand($user->id);

        // the mic timer is opened by the engine's own word (the stream webhook, track_published AUDIO), never by this call
        $this->handleCpLovely($user, $room, $position);

        return [$user, $room];
    }

    public function upMic2($data)
    {
        // #929: the seat actor is the authenticated caller, never a user_id from the body.
        $user = request()->user();

        if (!$user) throw new Exception(__('voicerooms::api_responses.this_user_not_found'));
        $roomId = $data->room_id;
        $room = $roomId
            ? $this->roomRepository->findById($roomId)
            : $this->roomRepository->findRoomUserEnableAudio($data['owner_id']);

        if (!$room)  throw new Exception(__('room does not exist'));
        $data['owner_id'] = $room->uid;

        $position = (int) $data['position'];

        $maxPositions = \Modules\VoiceRooms\Services\RoomModeService::maxGuestMicPosition($room->mode);
        if ($position < 0 || $position > $maxPositions) {
            throw new Exception(__('voicerooms::api_responses.position_error'));
        }
        if ($position == 1 && $room->mode == 7) {
            $this->checkTopUserMood($user->id, $room->id);
        }
        $micSeat = $room->microphones()->where('position', $position)->first();

        if (!$micSeat) {
            $micSeat = $room->microphones()->create([
                'position' => $position,
                'status'   => 1,
                'user_id'  => null,
            ]);
        }

        $old_user   = $micSeat?->user_id ?? 0;
        $old_status = $micSeat?->status ?? '0';

        if ($micSeat->status == -1 && !RoomHelper::checkUserIsAdminOrOwner($room->room_admin ?? '', $room->uid)) {
            throw new Exception(__('This microphone is closed and cannot be accessed'));
        }

        // #929: an occupied seat is never taken over; only its holder may re-take it.
        if ($old_user > 0 && (int) $old_user !== (int) $user->id) {
            throw new Exception(__('voicerooms::api_responses.position_error'));
        }

        $existingMic = $room->microphones()->where('user_id', $user->id)->first();
        if ($existingMic) {

            if ($existingMic->position !== $position) {

                event('voice_rooms.mic.seat_left', [$user->id]);

                $existingMic->delete();
            } else {
            }
        }


        $micSeat->update([
            'user_id' => $user->id,
            'status'  => $old_status,
        ]);

        $micString = $room->microphones()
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

        $this->updatePK($room, $micString);
        //Remove mic sequence
        \Modules\VoiceRooms\Services\RoomHands::delMicHand($user->id);

        // the mic timer is opened by the engine's own word (the stream webhook, track_published AUDIO), never by this call
        $this->handleCpLovely($user, $room, $position);

        return [$user, $room];
    }

    protected function checkTopUserMood($userId, $roomId)
    {
        // the biggest sender of the day first; a server without the gifts has no senders
        $topSenderId = \Modules\VoiceRooms\Gifts\Services\RoomGiftLedger::senders((int) $roomId, Carbon::now()->startOfDay(), Carbon::now()->endOfDay(), 1)[0]->sender_id ?? null;

        if ($topSenderId != $userId) {
            throw new Exception(__('Send more gifts to become the top sender and set mic'));
        }

        return true;
    }

    public function handleCpLovely($user, $room, $position)
    {
        if ($room->mode == 0 && $position == 0) {
            return true;
        }

        event('voice_rooms.mic.seated', [$user, $room->id, $position, function () use ($room, $position) {
            $micSeats = $room->microphones()->orderBy('position')->pluck('user_id', 'position')->toArray();

            $seats = [];
            foreach ($this->getUserNearby($position, $room->mode) as $neighborPosition) {
                $seats[$neighborPosition] = $micSeats[$neighborPosition] ?? null;
            }

            return $seats;
        }]);

        return true;
    }

    public function getUserNearby($index, $mode)
    {
        // $neighbors = [];

        // $rowSize = match ($mode) {
        //     1 => 16,
        //     2 => 12,
        //     default => 9,
        // };

        // $rowStart = intdiv($index - 1, $rowSize) * $rowSize + 1;
        // $rowEnd = $rowStart + $rowSize - 1;
        // if ($rowSize <= 1) {
        //     return [];
        // }


        // if ($index - 1 >= $rowStart) {
        //     $neighbors[] = $index - 1;
        // }
        // if ($index + 1 <= $rowEnd) {
        //     $neighbors[] = $index + 1;
        // }

        // return $neighbors;

        $rowSize = 4;

        // $rowStart = intdiv($index, $rowSize) * $rowSize;
        // $rowEnd = $rowStart + $rowSize - 1;

        // $neighbors = [];

        // for ($i = $rowStart; $i <= $rowEnd; $i++) {
        //     if ($i !== $index) {
        //         $neighbors[] = $i;
        //     }
        // }
        $rowStart = intdiv($index - 1, $rowSize) * $rowSize + 1;
        $rowEnd = $rowStart + $rowSize - 1;
        if ($rowSize <= 1) {
            return [];
        }


        if ($index - 1 >= $rowStart) {
            $neighbors[] = $index - 1;
        }
        if ($index + 1 <= $rowEnd) {
            $neighbors[] = $index + 1;
        }


        return $neighbors;
    }




    public function goMic($data)
    {
        $user = $this->userRepository->findById($data->user_id);

        if (!$user) throw new Exception(__('voicerooms::api_responses.this_user_not_found'));

        $roomId = $data->room_id;
        $room = $roomId
            ? $this->roomRepository->findById($roomId)
            : $this->roomRepository->findRoomUserEnableAudio($data['owner_id']);
        if (!$room) throw new Exception(__('voicerooms::api_responses.room_not_found'));

        $this->goMicrophoneHand($user, $room);
        return $room;
    }

    public function goMic2($data)
    {
        $actor = request()->user();
        if (!$actor) throw new Exception(__('voicerooms::api_responses.this_user_not_found'));

        $roomId = $data->room_id;
        $room = $roomId
            ? $this->roomRepository->findById($roomId)
            : $this->roomRepository->findRoomUserEnableAudio($data['owner_id']);
        if (!$room) throw new Exception(__('voicerooms::api_responses.room_not_found'));

        // #929: leaving is self-service; pulling someone else off the mic is a
        // moderation act gated by the granular power (owner always allowed).
        $targetId = (int) ($data->input('user_id') ?: $actor->id);
        if ($targetId !== (int) $actor->id) {
            if (!RoomHelper::can((int) $room->id, 'remove_from_mic')) {
                throw new Exception(__('you do not have permission'));
            }
            $user = $this->userRepository->findById($targetId);
            if (!$user) throw new Exception(__('voicerooms::api_responses.this_user_not_found'));
        } else {
            $user = $actor;
        }

        $this->goMicrophoneHand2($user, $room);
        return $room;
    }

    public function goMicrophoneHand($user, $room)
    {

        $microphone = explode(',', $room->microphone);
        $mainMicrophone = explode(',', $room->main_microphone);
        $original = explode(',', $room->getOriginal('microphone'));
        if (!$microphone || !in_array($user->id, $microphone)) {
            return 0;
        }

        $position = array_search($user->id, $microphone);
        if ($position === false) return 0;

        // Remove user
        $microphone[$position] = "0";

        $final = [];

        for ($i = 0; $i < count($microphone); $i++) {
            $mic = $microphone[$i] ?? '0';
            $main = $mainMicrophone[$i] ?? '0';

            if ($mic != '0' && $main != '0' && $mic != $main) {
                $final[] = $mic . '#' . $main;
            } elseif ($mic != '0') {
                $final[] = $mic;
            } elseif ($main != '0') {
                $final[] = $main;
            } else {
                $final[] = '0';
            }
        }

        // Save to DB
        $result = implode(',', $final);
        $this->updateMicAndPK($room, $result);

        // Clear mic timer and leave CP
        \App\Support\FeatureCalls::call('agency.forget_time_log', null, (int) $room->uid, (int) $user->id);
        $this->handleLeaveCp($user, $room);

        return true;
    }

    public function goMicrophoneHand2($user, $room)
    {
        //        $microphone = explode(',', $room->microphone);
        //        $mainMicrophone = explode(',', $room->main_microphone);
        //        $original = explode(',', $room->getOriginal('microphone'));
        //        if (!$microphone || !in_array($user->id, $microphone)) {
        //            return 0;
        //        }

        $micSeat = $room->microphones()
            ->where('user_id', $user->id)
            ->first();

        if (!$micSeat) {
            return 0;
        }

        //        $position = array_search($user->id, $microphone);
        //        if ($position === false) return 0;

        $micSeat->delete();

        $micString = $room->microphones()
            ->orderBy('position')
            ->get()
            ->map(function ($m) {
                $userId = $m->user_id ?? 0;
                $status = $m->status ?? 0;
                return "{$userId}#{$status}";
            })
            ->implode(',');

        // Save to DB
        //        $result = implode(',', $final);
        //        $this->updateMicAndPK($room, $result);

        $this->updatePK($room, $micString);

        // Clear mic timer and leave CP
        \App\Support\FeatureCalls::call('agency.forget_time_log', null, (int) $room->uid, (int) $user->id);
        $this->handleLeaveCp($user, $room);

        return true;
    }

    public function handleLeaveCp($user, $room)
    {
        event('voice_rooms.mic.left', [$user, $room->id]);
    }
    public function removeUserCpInRoom(mixed $userId): void
    {
        event('voice_rooms.mic.seat_left', [(int) $userId]);
    }
    public function mic($data, $type)
    {
        $user = request()->user();
        $position = $data['position'];
        $roomId = $data->room_id;
        $room = $roomId
            ? $this->roomRepository->findById($roomId)
            : $this->roomRepository->findRoomUserEnableAudio($data['owner_id']);
        if (!$room) throw new Exception(__('room fot found'));
        if ($user->id != $room->uid && !in_array($user->id, $room->admins ?? [])) {
            throw new Exception(__('you do not have permission'));
        }
        $data['owner_id'] = $room->uid;

        if ($room['mode'] == 0) {
            if ($position < 0 || $position > 9) throw new Exception(__('voicerooms::api_responses.position_error'));
        } else {
            if ($position < 0 || $position > 17) throw new Exception(__('voicerooms::api_responses.position_error'));
        }
        $admins = $room->room_admin;
        $admins = explode(',', $admins);

        if ($data->user()->id != $data['owner_id'] && !in_array($data->user()->id, $admins)) {
            return Common::apiResponse(0, __('voicerooms::api_responses.you_dont_have_permission'), null, 408);
        }


        // $microphone = $room->getOriginal('microphone');
        $microphone = $room->all_microphone;
        //        logger('microphone:', [$microphone]);

        $microphone = $this->micType($type, $microphone, $position);
        //        logger(' end microphone:', [$microphone]);

        $this->updateMic($room, $microphone);
        return $room;
    }

    public function mic2($data, $type)
    {
        $user = request()->user();
        $position = $data['position'];
        $roomId = $data->room_id;
        $room = $roomId
            ? $this->roomRepository->findById($roomId)
            : $this->roomRepository->findRoomUserEnableAudio($data['owner_id']);
        if (!$room) throw new Exception(__('room fot found'));
        //        if ($user->id != $room->uid && !in_array($user->id, $room->admins ?? [])) {
        //            throw new Exception(__('you do not have permission'));
        //        }
        //        $data['owner_id'] = $room->uid;
        //
        //        if ($room['mode'] == 0) {
        //            if ($position < 0 || $position > 9) throw new Exception(__('voicerooms::api_responses.position_error'));
        //        } else {
        //            if ($position < 0 || $position > 17) throw new Exception(__('voicerooms::api_responses.position_error'));
        //        }
        //        $admins = $room->room_admin;
        //        $admins = explode(',', $admins);
        //
        //        if ($data->user()->id != $data['owner_id'] && !in_array($data->user()->id, $admins)) {
        //            return Common::apiResponse(0, __('voicerooms::api_responses.you_dont_have_permission'), null, 408);
        //        }

        $admins = $room->room_admin ? explode(',', $room->room_admin) : [];

        if ($user->id != $room->uid && !in_array($user->id, $admins)) {
            throw new Exception(__('you do not have permission'));
        }

        $data['owner_id'] = $room->uid;

        // position validation based on room mode
        $maxPositions = \Modules\VoiceRooms\Services\RoomModeService::maxGuestMicPosition($room->mode);
        if ($position < 0 || $position > $maxPositions) {
            throw new Exception(__('voicerooms::api_responses.position_error'));
        }

        // $microphone = $room->getOriginal('microphone');
        //        $microphone = $room->all_microphone;
        //        logger('microphone:', [$microphone]);

        //        $microphone = $this->micType($type, $microphone, $position);
        //        logger(' end microphone:', [$microphone]);

        $micSeat = $room->microphones()->where('position', $position)->first();

        if (!$micSeat) {
            $micSeat = $room->microphones()->create([
                'position' => $position,
                'user_id'  => null,
                'status'   => 0,
            ]);
        }

        $this->micType2($type, $micSeat);

        return $room;
    }

    public function micType2(string $type, $micSeat)
    {
        $userId = $micSeat->user_id ?? 0;
        $status = $micSeat->status ?? 0;

        if ($type === 'mute') {
            $status = -2;
        } elseif ($type === 'unmute' || $type === 'open') {
            $status = 0;
        } elseif ($type === 'shut') {
            $status = -1;
        }

        $micSeat->update([
            'status' => $status,
        ]);

        return $micSeat;
    }

    public function kickMicrophone($data)
    {
        $room = $this->roomRepository->findRoom($data['room_id']);

        if (! $room) {
            return Common::apiResponse(0, __('voicerooms::api_responses.room_not_found'), null, 408);
        }

        $admins = $room->room_admin;
        $admins = explode(',', $admins);

        if ($data->user()->id != $room->uid && !in_array($data->user()->id, $admins)) {
            return Common::apiResponse(0, __('voicerooms::api_responses.you_dont_have_permission'), null, 408);
        }

        return Common::apiResponse(true, __('success'), []);
    }


    public function micType(string $type, $microphone, $position)
    {

        $microphone = explode(',', $microphone);
        $current = $microphone[$position] ?? '0';
        //        logger(' explode microphone:', [$microphone]);

        $user = '0';
        $status = '0';

        if (str_contains($current, '#')) {
            [$user, $status] = explode('#', $current);
        } elseif (is_numeric($current) && (int)$current > 0) {
            $user = $current;
            $status = '-1';
        } else {
            $user = '0';
            $status = $current;
        }

        if ($type === 'mute') {
            $status = '-2';
        } elseif ($type === 'unmute' || $type === 'open') {
            $status = '0';
        } elseif ($type === 'shut') {
            $status = '-1';
        }

        if ($user !== '0') {
            $microphone[$position] = $user . '#' . $status;
        } else {
            $microphone[$position] = $status;
        }
        //        logger('implode microphone:', [implode(',', $microphone)]);

        return implode(',', $microphone);
        // $microphone = explode(',', $microphone);
        // if ($type == 'mute') {
        //     if (@$microphone[$position] != -1) {
        //         $microphone[$position] = -2;
        //     }
        // } elseif ($type == 'unmute' || $type == 'open') {
        //     if (@$microphone[$position]) {
        //         $microphone[$position] = 0;
        //     }
        // } elseif ($type == 'shut') {
        //     if (@$microphone[$position] == false) {
        //         $microphone[$position] = -1;
        //     }
        // }
        // return $microphone = implode(',', $microphone);
    }



    public function updateMicAndPK($room, $mic)
    {
        $this->updateMic($room, $mic);
        // getRawOriginal(), not the `microphone` property: Room::getMicrophoneAttribute()
        // shadows the raw column with the (always-empty) room_microphones relation.
        $this->roomPks->syncMics((int) $room->id, $room->getRawOriginal('microphone'));
    }

    public function updatePK($room, $mic)
    {
        $this->roomPks->syncMics((int) $room->id, $mic);
    }

    public function updateMic($room, $mic)
    {
        $this->roomRepository->updateMicRoom($room, $mic);
    }
}
