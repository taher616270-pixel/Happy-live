<?php

namespace Modules\VoiceRooms\Jobs;

use App\Helpers\Common;
use Modules\VoiceRooms\Support\RoomData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class EnterRoomZigoRequest implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private $user;
    private $roomId;
    /**
     * @var false
     */
    private $hasVip;

    /** The entering user's request language: the job runs on a worker with the default locale. */
    private ?string $locale;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($user, $roomId, $hasVip = false)
    {
        //
        $this->user   = $user;
        $this->roomId = $roomId;
        $this->hasVip = $hasVip;
        $this->locale = app()->getLocale();
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        // Who enters anonymously (VIP privilege 17) announces nothing: no entrance line carrying his name, id or picture, and no "joined" line.
        if (\Modules\VoiceRooms\Support\VipRoomPrivileges::anonymous($this->user->id)) {
            return;
        }

        $ifIntroExist = false;
        if ($this->user->dress_3) {
            $livePacks = \App\Support\UserPayload::value(null, 'pack_query', $this->user->id, null, ['type' => 6]);
            $ifIntroExist = $livePacks !== null && $livePacks->where('target_id', $this->user->dress_3)->exists();
        }

        $this->user->withoutAppends = false;
        $d                          = [
            "messageContent" => [
                "message"    => "userEntro",
                "entroImg"   => $this->user->intro ?? '',
                "entroImgId" => $ifIntroExist ? (string)$this->user->dress_3 : "",
                'userName'   => $this->user->name,
                'userImge'   => $this->user->avatar,
                'vip'        => $this->hasVip,
                'uid'        => $this->user->id
            ]
        ];

        $json = json_encode($d);

        RoomData::sendToStream('SendCustomCommand', $this->roomId, $this->user->id, $json);
        RoomData::sendToStream_2('SendBroadcastMessage', $this->roomId, $this->user->id, $this->user->name, ' ' . __('voicerooms::api.joinedRoom', [], $this->locale ?? null));
    }
}
