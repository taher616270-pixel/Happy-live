<?php

namespace Modules\VoiceRooms\Listeners;

use Modules\VoiceRooms\Entities\RoomLevelRewardWinner;
use Modules\VoiceRooms\Jobs\PayRoomLevelRewards;
use Modules\VoiceRooms\Services\LevelRewards\LegacyLevelsRoomRewards;

/**
 * A room reached a higher level ('rooms.level_up': room id, owner id, level): its owner wins the rewards of the room interval that covers it,
 * once per interval. The levels' RewardRoomLevelWinner, brought to the rooms with the rewards, with the same check.
 * A server whose levels still pay the room rewards themselves (a build from before that day) is left to them: one payer, never two.
 */
class PayRoomLevelReward
{
    public function __construct(private LegacyLevelsRoomRewards $legacy)
    {
    }

    public function handle(int $roomId, int $ownerId, int $level): void
    {
        if ($this->legacy->levelsStillPay()) {
            return;
        }

        $had = RoomLevelRewardWinner::query()
            ->where('min', '<=', $level)
            ->where('max', '>=', $level)
            ->where('user_id', $ownerId)
            ->exists()
            || $this->legacy->wonCovering($ownerId, $level);

        if (! $had) {
            dispatch(new PayRoomLevelRewards($ownerId, $level))->onQueue(PayRoomLevelRewards::QUEUE);
        }
    }
}
