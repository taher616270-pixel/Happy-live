<?php

declare(strict_types=1);

namespace Modules\Levels\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Modules\Levels\Jobs\SendLevelUpMessage;
use Modules\Levels\Support\ExpSourceCatalog;

final class ExpAwarder
{
    private const COLUMN = ['wealth' => 'total_diamond_send', 'charm' => 'total_diamond_received'];

    public function __construct(private readonly LevelUp $levelUp) {}

    /** Exp points actually given: 0 for a repeated key, an unknown or switched-off source, or a spent daily cap. */
    public function award(int $userId, string $ladder, string $source, int $amount, string $key): int
    {
        if ($key === '' || ! isset(self::COLUMN[$ladder])) {
            return 0;
        }
        $row = ExpSourceCatalog::find($source);
        if ($row === null || ! $row['enabled'] || $row['ladder'] !== $ladder) {
            Log::info('level exp refused: the source is unknown, off or on another ladder', ['source' => $source, 'ladder' => $ladder]);

            return 0;
        }
        $base = $row['fixed_amount'] ?? $amount;
        if ($base <= 0) {
            return 0;
        }
        $scaled = (int) floor($base * $row['multiplier']);

        return (int) DB::transaction(function () use ($userId, $ladder, $source, $amount, $key, $scaled, $row) {
            $user = User::query()->lockForUpdate()->find($userId);
            if ($user === null) {
                return 0;
            }
            $today = now()->toDateString();
            $applied = $scaled;
            if ($row['daily_cap'] !== null) {
                $used = (int) DB::table('f_levels__exp_awards')->where(['user_id' => $userId, 'source' => $source, 'awarded_on' => $today])->sum('applied');
                $applied = min($scaled, max(0, $row['daily_cap'] - $used));
            }
            if ($applied <= 0) {
                return 0;
            }
            $inserted = DB::table('f_levels__exp_awards')->insertOrIgnore([
                'user_id' => $userId, 'ladder' => $ladder, 'source' => $source, 'award_key' => $key,
                'amount' => $amount, 'applied' => $applied, 'awarded_on' => $today, 'created_at' => now(),
            ]);
            if ($inserted === 0) {
                return 0;
            }
            $column = self::COLUMN[$ladder];
            User::query()->whereKey($userId)->increment($column, $applied);
            if ($this->levelUp->settle($ladder, User::query()->findOrFail($userId))) {
                $this->tellTheUser($ladder, $userId);
            }

            return $applied;
        });
    }

    /**
     * The level went up with this award: "users.level_up" (user id, 'sender' for the wealth ladder or 'received' for the charm one) is what this feature
     * listens to for the push and the official message. It is said once per award that moved the level (a repeated key never gets here), and only after
     * the award committed, so a gift that rolls back tells nobody. The recalculation of a ladder does not say it: an admin editing the curve must not
     * message every user whose level moved.
     */
    private function tellTheUser(string $ladder, int $userId): void
    {
        $side = $ladder === 'wealth' ? SendLevelUpMessage::SENDER : SendLevelUpMessage::RECEIVED;
        \App\Support\AfterCommit::guarded(
            fn () => Event::dispatch('users.level_up', [$userId, $side]),
            'the level-up message dispatch failed after a committed award',
            ['user_id' => $userId, 'ladder' => $ladder],
        );
    }
}
