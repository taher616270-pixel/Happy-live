<?php

namespace Modules\Levels\Jobs;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Bus\Queueable;
use App\Services\Rewards\SkipReason;
use Modules\Levels\Services\LevelRewardGrant;
use Modules\Levels\Services\LevelRewardOnce;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Levels\Entities\LevelInterval;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Levels\Entities\RewardLevelInterval;
use Modules\Levels\Entities\WinnerLevelInterval;

class RewardWinnerLevel implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    protected $userId;
    protected $level;
    protected $type;

    public function __construct($userId, $level, $type)
    {
        $this->userId = $userId;
        $this->level = $level;
        $this->type = $type;
    }

    public function handle()
    {

        $levelInterval = LevelInterval::where('min', '<=', $this->level)->where('type', $this->type)
            ->where('max', '>=', $this->level)
            ->orderByRaw('(max - min)')->orderBy('id')   // the narrowest interval that covers the level (the one a level's own Rewards button makes), the oldest of equals
            ->first();


        if ($levelInterval) {
            $rewards = RewardLevelInterval::where('level_interval_id', $levelInterval->id)->get();
            $firstReward = $rewards->first();
            $user = User::query()->find($this->userId);
            if (!$user) return;

            // #1278: the rewards of this interval are given to this user once, under one lock per (user, interval): a second worker
            // (a double dispatch, a retry) finds the winner rows and gives nothing. Nothing given = no notification either.
            $given = false;
            LevelRewardOnce::run((int) $user->id, $levelInterval, function () use ($rewards, $user, $levelInterval, &$given) {
                foreach ($rewards as $rewad) {

                    if (! LevelRewardGrant::handles((string) $rewad->type)) {
                        continue;   // a type nobody serves (a badge) is not given and not recorded
                    }
                    // a reward whose target is gone stops the rest (as it always did); the engine gives coins, vip and ware alike
                    $outcome = LevelRewardGrant::give((int) $user->id, $rewad, 'reward-winner-level');
                    if ($outcome->reason() === SkipReason::TargetMissing) return;
                    if ($outcome->reason() === SkipReason::FeatureClosed) continue;

                    $data = [
                        'user_id' => $user->id,
                        'reward_level_interval_id' => $rewad->id,
                        'user_level' => $this->level,
                        'min' => $levelInterval->min,
                        'max' => $levelInterval->max,
                        'type' => $rewad->type,
                        'level_interval_id' => $levelInterval->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                    WinnerLevelInterval::query()->create($data);
                    $given = $given || ! LevelRewardGrant::wasAlreadyGiven($outcome);
                }
            });

            if ($given) {
                // the third word of the message is what the first reward was (this read `$firstReward->rewardLevelInterval->type`, a relation
                // that does not exist, so the job died here after it had given everything and the queue ran it again)
                app(\Modules\Levels\Services\LevelNotifier::class)->levelReward($user->id, (int) $this->type, $this->level, (string) $firstReward?->type);
            }
        }
    }
}
