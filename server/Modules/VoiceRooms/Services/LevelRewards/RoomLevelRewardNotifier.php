<?php

namespace Modules\VoiceRooms\Services\LevelRewards;

use App\Helpers\Common;
use App\Models\User;
use App\Services\UserCounterServices;
use Illuminate\Support\Facades\DB;

/**
 * The message to an owner whose room reached a level and who won its rewards: the levels' LevelNotifier::RoomLevel, brought with the rewards
 * with the same text, picture (the room level's) and recipients: a push unless he logged out, an official message and its counter.
 */
class RoomLevelRewardNotifier
{
    /** the kind of a reward (ware, vip, coins, achievement) as a word of the user's language; a kind nobody has a word for is said as it is */
    public static function rewardName(string $type, string $lang): string
    {
        return (string) __($type, [], $lang);
    }

    public function roomLevel(int $userId, int $level, string $reward): void
    {
        $user = User::withoutProfileAppends()->where('id', $userId)->with('ownerAudioRoom.roomLevel')->first();
        User::$withoutAppends = false;
        if (! $user) {
            return;
        }

        $lang = $user->lan ?? 'en';
        $tokens = DB::table('users')->where('id', $userId)->value('notification_id');
        $body = __('voicerooms::api.room_level', ['level' => $level, 'reward' => self::rewardName($reward, $lang)], $lang);
        $title = __('congratulation', [], $lang);

        $image = $user->ownerAudioRoom?->roomLevel?->img;
        $data = getImagePath($image);
        if (! $user->is_logout) {
            Common::send_firebase_notification($tokens, \App\Helpers\CustomNotification::appNameOrBrand($user->lan), $body, icon: $data, data: $data);
        }
        Common::sendOfficialMessage($user->id, title: $body, content: $title, titleAr: $body, image: $data);
        (new UserCounterServices)->eventUser($user, 'official-messages', 1);
    }
}
