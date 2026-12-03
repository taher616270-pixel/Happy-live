<?php

namespace Modules\Levels\Jobs;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Levels\Entities\LevelInterval;
use Modules\Levels\Entities\RewardLevelInterval;
use Modules\Levels\Entities\WinnerLevelInterval;
use App\Services\Rewards\SkipReason;
use Modules\Levels\Services\LevelRewardGrant;
use Modules\Levels\Services\LevelRewardOnce;

class RewardWinnerLevelInterval implements ShouldQueue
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

        $levelIntervals = LevelInterval::query()
            ->where('min', '<=', $this->level)
           // ->where('max', '>=', $this->level)
            ->where('type', $this->type)->orderBy('min')->get();


        if ($levelIntervals) {
            foreach ($levelIntervals as $levelInterval) {
                $rewards = RewardLevelInterval::where('level_interval_id', $levelInterval->id)->get();
                $user = User::query()->find($this->userId);
                if (!$user) return;

                // #1278: the check "did he take this interval" and the giving are one step under one lock per (user, interval)
                // (they were a read and then a long give, so two workers could both pass the read)
                LevelRewardOnce::run((int) $user->id, $levelInterval, function () use ($rewards, $user, $levelInterval) {
                    foreach ($rewards as $rewad) {
                        if (! LevelRewardGrant::handles((string) $rewad->type)) {
                            continue;   // a type nobody serves (a badge) is not given and not recorded
                        }
                        // a reward whose target is gone is still recorded (as it always was); the engine gives coins, vip and ware alike
                        $outcome = LevelRewardGrant::give((int) $user->id, $rewad, 'reward-winner-interval');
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
                    }
                });
            }
        }
    }
}
