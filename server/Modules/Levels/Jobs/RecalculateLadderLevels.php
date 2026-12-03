<?php

declare(strict_types=1);

namespace Modules\Levels\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Modules\Levels\Services\LevelUp;

/** After an admin edits a ladder, every user's level on it is set from his exp and the ladder as it is now (up or down); safe to run again. */
final class RecalculateLadderLevels implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const CHUNK = 500;

    public int $tries = 3;

    public int $timeout = 3600;

    public function __construct(public readonly string $ladder)
    {
        $this->onQueue('level_rewards');
    }

    public function uniqueId(): string
    {
        return $this->ladder;
    }

    public static function statusKey(string $ladder): string
    {
        return 'levels.recalc.' . $ladder;
    }

    /** @return array{state:string, done:int, total:int, at:string}|null */
    public static function status(string $ladder): ?array
    {
        return Cache::get(self::statusKey($ladder));
    }

    public static function request(string $ladder): void
    {
        Cache::put(self::statusKey($ladder), ['state' => 'queued', 'done' => 0, 'total' => 0, 'at' => now()->toDateTimeString()], now()->addDay());
        dispatch(new self($ladder))->delay(now()->addSeconds(5));
    }

    public function handle(LevelUp $levelUp): void
    {
        $total = User::query()->count();
        $done = 0;
        $this->report('running', $done, $total);

        User::query()->chunkById(self::CHUNK, function ($users) use ($levelUp, &$done, $total) {
            foreach ($users as $user) {
                \Illuminate\Support\Facades\DB::transaction(function () use ($levelUp, $user) {
                    $fresh = User::query()->lockForUpdate()->find($user->id);
                    if ($fresh !== null) {
                        $levelUp->settle($this->ladder, $fresh);
                    }
                });
            }
            $done += $users->count();
            $this->report('running', $done, $total);
        });

        $this->report('done', $done, $total);
    }

    private function report(string $state, int $done, int $total): void
    {
        Cache::put(self::statusKey($this->ladder), ['state' => $state, 'done' => $done, 'total' => $total, 'at' => now()->toDateTimeString()], now()->addDay());
    }
}
