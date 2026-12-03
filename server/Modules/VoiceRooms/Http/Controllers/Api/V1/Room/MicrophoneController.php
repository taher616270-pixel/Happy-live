<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1\Room;

use Exception;
use Carbon\Carbon;
use Modules\VoiceRooms\Entities\Room;
use App\Helpers\Common;
use Modules\VoiceRooms\Support\RoomData;
use Carbon\CarbonInterval;
use Modules\VoiceRooms\Facades\RoomHelper;
use Illuminate\Http\Request;
use Modules\VoiceRooms\Services\MicDayTimer;
use Modules\VoiceRooms\Domain\Services\MicService;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;

class MicrophoneController extends Controller
{

    protected $microphoneService;

    public function __construct(MicService $microphoneService)
    {
        $this->microphoneService = $microphoneService;
    }




    // on the mic

    public function upMicrophone2(Request $request)
    {
        $data = $request;
        // #929: the seated user is the caller; a `user_id` in the body is ignored.
        if (!$data['owner_id'] && !$request->room_id) return Common::apiResponse(0, __('voicerooms::api_responses.Missing_data'), null, 422);
        try {
            [$user, $room] = $this->microphoneService->upMic2($data);
        } catch (Exception $e) {
            $message = $this->micFailureMessage($e, 'MicrophoneController: request failed');
            return Common::apiResponse(false, $message, null, 407);
        }

        return Common::apiResponse(1, __('voicerooms::api_responses.Success_on_the_mic'));
    }

    public function goMicrophone2(Request $request)
    {
        $data = $request;
        try {
            $room = $this->microphoneService->goMic2($data);
        } catch (Exception $e) {
            $message = $this->micFailureMessage($e, 'MicrophoneController: request failed');
            return Common::apiResponse(false, $message, null, 407);
        }

        if ($room) {
            // #929: self-leave unless a moderator named someone else (goMic2 authorized that).
            MicDayTimer::calcTime((int) ($request->input('user_id') ?: $request->user()->id));
            // Charisma is client-side seat state now; it resets on the client when
            // the holder leaves the seat — no backend cleanup needed here.
            return Common::apiResponse(1, __('voicerooms::api_responses.success'));
        } else {
            return Common::apiResponse(0, __('voicerooms::api_responses.failed'), null, 400);
        }
    }

    //mute mic place
    public function mute_microphone2(Request $request)
    {
        $data = $request;
        try {
            $room = $this->microphoneService->mic2($data, 'mute');
        } catch (Exception $e) {
            $message = $this->micFailureMessage($e, 'MicrophoneController: request failed');
            return Common::apiResponse(false, $message, null, 407);
        }
        if (true) {
            $ms = [
                'messageContent' => [
                    'message' => 'muteMic',
                    'userId' => $request->user()->id,
                    'position' => $data['position']
                ]
            ];
            $json = json_encode($ms);
            RoomData::sendToStream('SendCustomCommand', $room->id, $request->user()->id, $json);
            return Common::apiResponse(1, __('voicerooms::api_responses.Successfully_locked_the_microphone_position'));
        } else {
            return Common::apiResponse(0, __('voicerooms::api_responses.Failed_to_lock_microphone'), null, 400);
        }
    }

    public function kickMicrophone(Request $request)
    {
        return $this->microphoneService->kickMicrophone($request);
    }

    //unmute mic place
    public function unmute_microphone2(Request $request)
    {
        $data = $request;
        try {
            $room = $this->microphoneService->mic2($data, 'unmute');
        } catch (Exception $e) {
            $message = $this->micFailureMessage($e, 'MicrophoneController: request failed');
            return Common::apiResponse(false, $message, null, 407);
        }
        if (true) {

            $ms = [
                'messageContent' => [
                    'message' => 'unmuteMic',
                    'userId' => $request->user()->id,
                    'position' => $data['position']
                ]
            ];
            $json = json_encode($ms);
            RoomData::sendToStream('SendCustomCommand', $room->id, $request->user()->id, $json);
            return Common::apiResponse(1, __('voicerooms::api_responses.Successfully_unlocked_the_microphone'));
        } else {
            return Common::apiResponse(0, __('voicerooms::api_responses.Failed_to_unlock_microphone'), null, 400);
        }
    }

    //lock mic place
    public function shut_microphone2(Request $request)
    {
        $data = $request;
        try {
            $room = $this->microphoneService->mic2($data, 'shut');
        } catch (Exception $e) {
            $message = $this->micFailureMessage($e, 'MicrophoneController: request failed');
            return Common::apiResponse(false, $message, null, 407);
        }
        if ($room) {
            $ms = [
                'messageContent' => [
                    'message' => 'lockMic',
                    'userId' => $request->user()->id,
                    'position' => $data['position']
                ]
            ];
            $json = json_encode($ms);
            RoomData::sendToStream('SendCustomCommand', $room->id, $request->user()->id, $json);
            return Common::apiResponse(1, __('voicerooms::api_responses.Successfully_unlocked_the_microphone'));
        } else {
            return Common::apiResponse(0, __('voicerooms::api_responses.Failed_to_unlock_microphone'), null, 400);
        }
    }

    //open mic place
    public function open_microphone2(Request $request)
    {
        $data = $request;
        try {
            $room = $this->microphoneService->mic2($data, 'open');
        } catch (Exception $e) {
            $message = $this->micFailureMessage($e, 'MicrophoneController: request failed');
            return Common::apiResponse(false, $message, null, 407);
        }
        if (true) {
            $room = Room::query()->where('uid', $data['owner_id'])->first();
            $ms = [
                'messageContent' => [
                    'message' => 'unLockMic',
                    'userId' => $request->user()->id,
                    'position' => $data['position']
                ]
            ];
            $json = json_encode($ms);
            RoomData::sendToStream('SendCustomCommand', $room->id, $request->user()->id, $json);
            return Common::apiResponse(1, __('voicerooms::api_responses.Successfully_unlocked_the_microphone'));
        } else {
            return Common::apiResponse(0, __('voicerooms::api_responses.Failed_to_unlock_microphone'), null, 400);
        }
    }

    /**
     * Old apps still call this with the seconds they counted. The mic hours are the server's clock only (the timer opened when the seat was taken, closed
     * when it was left), so the number sent is not read and nothing is written; the answer is the hours the server has for him today.
     */
    public function lifeTime(Request $request)
    {
        $hours = app(\Modules\VoiceRooms\Contracts\HostingHours::class)->hoursToday((int) $request->user()->id);
        $totalTime = sprintf('%02d:%02d', (int) $hours, (int) round(($hours - (int) $hours) * 60));

        return Common::apiResponse(1, __('voicerooms::api_responses.liveTime') . $totalTime . ' ' . __('voicerooms::api_responses.hours'), null, 200);
    }

    /**
     * #380: MicService's own refusals are all a bare \Exception with a fixed,
     * safe, translated message. Anything else (a QueryException, ...) is
     * internal.
     */
    private function micFailureMessage(\Throwable $e, string $operation): string
    {
        if (get_class($e) === Exception::class) {
            return $e->getMessage();
        }

        \Log::error($operation, [
            'class' => get_class($e),
            'error' => $e->getMessage(),
        ]);

        return __('api_responses.something_went_wrong');
    }
}
