<?php

namespace Modules\VoiceRooms\Jobs;

use App\Events\Ticker;
use App\Helpers\Common;
use App\Models\Config;
use Modules\VoiceRooms\Entities\Room;
use GuzzleHttp\Promise\Utils;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AllOpeningRoomsZegoRequest implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private $json;
    private $senderId;
    private $roomID;
    private bool $isExceptRoom;


    /**
     * Create a new job instance.
     *
     * @param $json
     * @param $senderId
     */
    public function __construct($json, $senderId, $roomID, $isExceptRoom = true)
    {
        //
        $this->json = $json;
        $this->senderId = $senderId;
        $this->roomID = $roomID;
        $this->isExceptRoom = $isExceptRoom;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $data = json_decode($this->json, true);

        // بث البانرات والأحداث للغرف عبر القناة اللحظية فقط (تمت إزالة Zego بالكامل).
        if (($data['messageContent']['message'] ?? null) === 'showBanner') {
            $bannerRoom = Room::query()->find($data['messageContent']['gift']['place_id'] ?? $data['messageContent']['gift']['room_id'] ?? 0);
            if (!empty($data['messageContent']['gift']) && \Modules\VoiceRooms\Support\PublicRoomAnnouncement::allowsRoom($bannerRoom)) {
                event(new \Modules\VoiceRooms\Gifts\Events\GiftBannerEvent($data['messageContent']['gift']));
            }

            return;
        }

        // a ticker that names a room (the special message: name, cover, owner, password flag) goes out for a public room only
        if (\Modules\VoiceRooms\Support\PublicRoomAnnouncement::allowsPayload($data)) {
            event(new Ticker($data));
        }
    }


}
