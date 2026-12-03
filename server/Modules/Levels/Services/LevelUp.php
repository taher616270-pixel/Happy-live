<?php

declare(strict_types=1);

namespace Modules\Levels\Services;

use App\Models\User;
use Modules\Levels\Entities\WinnerLevelInterval;
use Modules\Levels\Jobs\RewardWinnerLevel;
use Modules\Levels\Jobs\RewardWinnerLevelInterval;
use Modules\Levels\Support\LevelCenter;

class LevelUp
{
    /** @var array<string, array{type:int, level:string, total:string}> */
    private const LADDERS = [
        'wealth' => ['type' => 2, 'level' => 'sender_level', 'total' => 'total_sender_diamonds'],
        'charm' => ['type' => 1, 'level' => 'received_level', 'total' => 'total_received_diamonds'],
    ];

    /** Sets the stored level from the exp and the ladder as they are now; true when it went UP (the caller that gave the exp is the one that tells the user). */
    public function settle(string $ladder, User $user): bool
    {
        $level = $this->levelOf($ladder, $user);
        $column = self::LADDERS[$ladder]['level'];
        if ($level === null || $level === (int) $user->{$column}) {
            return false;
        }

        $rose = $level > (int) $user->{$column};
        $user->{$column} = $level;
        $user->save();

        if ($rose && ! $this->alreadyRewarded($ladder, (int) $user->id, (int) $user->{$ladder === 'wealth' ? 'total_sender_level' : 'total_received_level'})) {
            \App\Support\AfterCommit::guarded(function () use ($ladder, $user, $level) {
                $job = $ladder === 'wealth' ? new RewardWinnerLevelInterval($user->id, $level, 2) : new RewardWinnerLevel($user->id, $level, 1);
                dispatch($job)->onQueue('level_rewards');
            }, 'level reward dispatch failed after a committed level-up', ['user_id' => $user->id, 'ladder' => $ladder]);
        }

        return $rose;
    }

    public function recalculateOnView(User $user): void
    {
        $this->settle('charm', $user);
        $this->settle('wealth', $user);
    }

    private function levelOf(string $ladder, User $user): ?int
    {
        $spec = self::LADDERS[$ladder];

        return LevelCenter::levelForExp($spec['type'], intval($user->{$spec['total']}));
    }

    private function alreadyRewarded(string $ladder, int $userId, int $level): bool
    {
        $type = self::LADDERS[$ladder]['type'] === 2 ? 2 : 1;

        return WinnerLevelInterval::query()
            ->whereHas('levelInterval', fn ($q) => $q->where('type', $type))
            ->where('min', '<=', $level)->where('max', '>=', $level)->where('user_id', $userId)->exists();
    }
}
