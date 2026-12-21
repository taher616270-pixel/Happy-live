<?php

namespace Modules\GamesUtd\Support;

use App\Helpers\Common;
use App\Support\SchemaProbe;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Describes every win the provider paid (f_games_utd__game_win_marks), so an admin can review the ones with no bet
 * before them.
 *
 * The provider documents such wins (reward types 3 to 6 and make-up orders), so they are paid and marked, never
 * refused. The mark is written in the caller's transaction inside its own savepoint, and a failure is only logged:
 * the balance and the answer never depend on it.
 */
final class WinMarker
{
    /** A win above this number is marked "over the limit". Empty or 0 = no limit. */
    public const LIMIT_CONFIG = 'games_utd_unmatched_win_limit';

    public const SOURCE_CHANGE_BALANCE = 'change';

    public const SOURCE_MAKE_UP = 'make_up';

    private static ?bool $hasArchive = null;

    public static function limit(): int
    {
        $raw = Common::getConfig(self::LIMIT_CONFIG);

        return $raw === null || trim((string) $raw) === '' ? 0 : max(0, (int) $raw);
    }

    /** A bet of this player in this round of this game, in today's table or in the archive. */
    public static function hasBet(int $uid, mixed $gameId, mixed $roundId): bool
    {
        if (DB::table('coin_game_users')->where('user_id', $uid)->where('type', 0)->where('game_id', (string) $gameId)->where('round_id', (string) $roundId)->exists()) {
            return true;
        }

        self::$hasArchive ??= Schema::hasTable('coin_game_users_archive');
        if (! self::$hasArchive) {
            return false;
        }

        // The archive keeps game_id and round_id as text, so they are compared as text.
        return DB::table('coin_game_users_archive')->where('user_id', $uid)->where('game_id', (string) $gameId)->where('round_id', (string) $roundId)->where('type', 0)->exists();
    }

    /** @return bool|null whether the win has a bet behind it; null when the mark could not be written */
    public static function record(int $uid, string $orderId, mixed $gameId, mixed $roundId, int $rewardType, int $coins, string $source, ?string $ip = null): ?bool
    {
        try {
            return DB::transaction(function () use ($uid, $orderId, $gameId, $roundId, $rewardType, $coins, $source, $ip): bool {
                $limit = self::limit();
                $matched = self::hasBet($uid, $gameId, $roundId);
                $line = [
                    'user_id' => $uid,
                    'order_id' => mb_substr($orderId, 0, 191),
                    'game_id' => $gameId === null ? null : mb_substr((string) $gameId, 0, 191),
                    'round_id' => $roundId === null ? null : mb_substr((string) $roundId, 0, 191),
                    'reward_type' => max(0, min(65535, $rewardType)),
                    'coins' => $coins,
                    'source' => $source,
                    'matched' => $matched,
                    'over_limit' => $limit > 0 && $coins > $limit,
                    'created_at' => now(),
                ];
                // The column is missing between the update of the files and the migration.
                if (SchemaProbe::hasColumn('f_games_utd__game_win_marks', 'source_ip')) {
                    $line['source_ip'] = $ip;
                }
                DB::table('f_games_utd__game_win_marks')->insert($line);

                return $matched;
            });
        } catch (\Throwable $e) {
            Log::error('GamesUtd win mark failed', \App\Support\FailureForLog::of($e));

            return null;
        }
    }
}
