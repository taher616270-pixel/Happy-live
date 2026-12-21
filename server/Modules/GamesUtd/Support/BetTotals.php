<?php

namespace Modules\GamesUtd\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The coins a user BET in a window (type 0 of coin_game_users; wins are type 1 and never count), behind
 * games.bet_total and games.bettors_over.
 *
 * Today's table and the archive are read in ONE statement, because coin_game:archive moves yesterday's rows at 07:00
 * and a day in another time zone spans two UTC days. One statement reads one snapshot, so no row is counted twice or
 * missed. The tables are read directly, not through the coin_game_users_all view, so their indexes are used.
 *
 * $from is inclusive and $to exclusive, in any time zone.
 */
final class BetTotals
{
    public const BET = 0;

    /** The time limits: one user's page reads one index range; the list of bettors groups a whole window. */
    private const USER_TIMEOUT_MS = 5000;
    private const PAGE_TIMEOUT_MS = 60000;

    public function forUser(int $userId, CarbonInterface $from, CarbonInterface $to): int
    {
        [$a, $b] = $this->bounds($from, $to);
        $part = 'select coins from %s where user_id = ? and type = ? and created_at >= ? and created_at < ?';
        $row = DB::selectOne(
            $this->bounded('coalesce(sum(t.coins), 0) as total from ('
                . sprintf($part, 'coin_game_users') . ' union all ' . sprintf($part, 'coin_game_users_archive') . ') t', self::USER_TIMEOUT_MS),
            [$userId, self::BET, $a, $b, $userId, self::BET, $a, $b]
        );

        return (int) ($row->total ?? 0);
    }

    /**
     * The users whose bets in the window reach $min: [userId => total] in id order, at most $limit after
     * $afterUserId.
     *
     * @return array<int, int>
     */
    public function usersOver(CarbonInterface $from, CarbonInterface $to, int $min, int $afterUserId, int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }
        [$a, $b] = $this->bounds($from, $to);
        $part = 'select user_id, coins from %s where type = ? and created_at >= ? and created_at < ? and user_id > ?';
        $rows = DB::select(
            $this->bounded('t.user_id, sum(t.coins) as total from ('
                . sprintf($part, 'coin_game_users') . ' union all ' . sprintf($part, 'coin_game_users_archive')
                . ') t group by t.user_id having sum(t.coins) >= ? order by t.user_id limit ?', self::PAGE_TIMEOUT_MS),
            [self::BET, $a, $b, $afterUserId, self::BET, $a, $b, $afterUserId, $min, $limit]
        );

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->user_id] = (int) $row->total;
        }

        return $out;
    }

    /** @return array{0: string, 1: string} */
    private function bounds(CarbonInterface $from, CarbonInterface $to): array
    {
        $zone = (string) config('app.timezone', 'UTC');

        return [
            $from->copy()->setTimezone($zone)->format('Y-m-d H:i:s'),
            $to->copy()->setTimezone($zone)->format('Y-m-d H:i:s'),
        ];
    }

    /** A select with a time limit: the optimizer hint on MySQL, SET STATEMENT ... FOR on MariaDB, none elsewhere. */
    private function bounded(string $selectBody, int $ms): string
    {
        $connection = DB::connection();
        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return 'select ' . $selectBody;
        }
        $connection->reconnectIfMissingConnection();
        $version = (string) $connection->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION);

        return stripos($version, 'mariadb') !== false
            ? 'SET STATEMENT max_statement_time=' . ($ms / 1000) . ' FOR select ' . $selectBody
            : 'select /*+ MAX_EXECUTION_TIME(' . $ms . ') */ ' . $selectBody;
    }
}
