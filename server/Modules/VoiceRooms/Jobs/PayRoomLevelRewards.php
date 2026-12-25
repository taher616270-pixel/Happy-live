<?php

namespace Modules\VoiceRooms\Jobs;

use App\Models\User;
use App\Services\Rewards\RewardDuration;
use App\Services\Rewards\RewardGrant;
use App\Services\Rewards\RewardSource;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use App\Support\FeatureCalls;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Modules\VoiceRooms\Entities\RoomLevelReward;
use Modules\VoiceRooms\Entities\RoomLevelRewardInterval;
use Modules\VoiceRooms\Entities\RoomLevelRewardWinner;
use Modules\VoiceRooms\Services\LevelRewards\RoomLevelRewardNotifier;
use Modules\VoiceRooms\Services\LevelRewards\RoomLevelRewardOnce;

/**
 * A room reached a level: its owner is given the rewards of the room interval that covers it, once. This is the levels' RewardWinnerLevel
 * for the room ladder (type 3) as it was before the rewards came to the rooms, unchanged in what it gives and to whom:
 * coins through the wallet (reason room_level), a VIP level or a ware through the reward port with the reward's own days (else the product's),
 * a custom achievement through the medals; every reward given is a winner row, and the owner is told once.
 */
class PayRoomLevelRewards implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const QUEUE = 'room_level_rewards';

    /** the wallet's reason of the coins (the rooms register it, slots.wallet_credit_types) */
    public const COIN_REASON = 'room_level';

    /** the reward port's source of a VIP level or a ware, the levels' own word for it */
    public const GRANT_SOURCE = 'reward-winner-level';

    public function __construct(public int $userId, public int $level)
    {
    }

    public function handle(): void
    {
        $interval = RoomLevelRewardInterval::covering($this->level);
        if (! $interval) {
            return;
        }

        $rewards = RoomLevelReward::query()->where('interval_id', $interval->id)->get();
        $firstReward = $rewards->first();
        $user = User::query()->find($this->userId);
        if (! $user) {
            return;
        }

        $given = false;
        RoomLevelRewardOnce::run((int) $user->id, $interval, function () use ($rewards, $user, $interval, &$given) {
            foreach ($rewards as $reward) {
                if ($reward->type == 'coins') {
                    // the key makes a retry of the same reward credit nothing the second time
                    FeatureCalls::call('wallet.credit_coins', null, $user, (int) $reward->target, self::COIN_REASON, "{$user->id}:{$interval->id}:{$reward->id}");
                } elseif (in_array($reward->type, ['vip', 'ware'], true)) {
                    // a reward whose target is gone stops the rest (as it always did); a type nobody serves is not given and not recorded
                    $days = (int) $reward->expire;
                    $outcome = app(RewardGrant::class)->for((string) $reward->type)->grant(
                        (int) $user->id,
                        new RewardSpec((string) $reward->type, (int) $reward->target, $days > 0 ? RewardDuration::days($days) : RewardDuration::productDefault()),
                        RewardSource::stored(self::GRANT_SOURCE)
                    );
                    if ($outcome->reason() === SkipReason::TargetMissing) {
                        return;
                    }
                    if ($outcome->reason() === SkipReason::FeatureClosed) {
                        continue;
                    }
                } elseif ($reward->type == 'achievement') {
                    // expire is the medal's number of days (the panel asks a number); read as a date it threw
                    FeatureCalls::call('medals.grant', null, (int) $user->id, (int) $reward->target, 'level', Carbon::now()->addDays((int) $reward->expire)->format('Y-m-d H:i:s'));
                } else {
                    continue;
                }

                RoomLevelRewardWinner::query()->create([
                    'user_id' => $user->id,
                    'reward_id' => $reward->id,
                    'user_level' => $this->level,
                    'min' => $interval->min,
                    'max' => $interval->max,
                    'type' => $reward->type,
                    'interval_id' => $interval->id,
                ]);
                $given = true;
            }
        });

        if ($given) {
            app(RoomLevelRewardNotifier::class)->roomLevel((int) $user->id, $this->level, (string) $firstReward?->type);
        }
    }
}
