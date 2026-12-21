<?php

/**
 * Which numeric columns of a migrated database cannot hold 9,000,000,000,000,000 (9e15, the largest whole number JSON, JavaScript and a Dart double carry
 * exactly). Shared by tests/Feature/Migrations/BigNumberColumnsRatchetTest.php and by `php tools/big-number-columns.php`.
 *
 * A column is looked at when its name has a money / points / score word in it. It is a violation when it is a (tiny|small|medium)int, an int, a float, a
 * double, or a decimal with fewer than 16 digits before the point. It is not looked at when it is named below with the reason: an id, a day count or
 * timestamp, a percent, a count of things (not a value), a flag, a rate per $1, or a dollar / crypto amount (dollars: 10^10 is far above what 9e15 coins
 * are worth at 1 USD = 10^7 coins).
 */
final class BigNumberColumns
{
    public const WORDS = '/(coin|diamond|point|exp|xp|charm|wealth|target|balance|amount|price|value|total|score|rank_value|sum|gift|reward|prize|commission|income|withdraw|deposit|charge|recharge|salary|dollar|gold|money|cost|fee|earning|obtain|usd|quantity)/i';

    public const LIMIT_INT_DIGITS = 16;

    /** matched on the column name */
    public const NAME_PATTERNS = [
        '/(^|_)ids?$/i' => 'an id',
        '/Id$/' => 'an id',
        '/^expire/i' => 'a number of days or a timestamp',
        '/(percent|_pct|_bps)$/i' => 'a percent',
    ];

    /** table.column => reason: a count of things, a flag or a level, not an amount of value */
    public const NOT_A_VALUE = [
        'translation_stats.total' => 'count of translated keys',
        'streaming_analytics.total_messages' => 'count',
        'streaming_analytics.total_participant_minutes' => 'minutes',
        'streaming_analytics.total_participants' => 'count',
        'streaming_analytics.total_session_minutes' => 'minutes',
        'streaming_analytics.total_sessions' => 'count',
        'streaming_room_sessions.total_participants' => 'count',
        'f_live__streams.live_viewers_total' => 'count',
        'rooms.live_viewers_total' => 'count',
        'change_level_histories.new_total_received_level' => 'a level',
        'change_level_histories.new_total_sender_level' => 'a level',
        'change_level_histories.old_total_received_level' => 'a level',
        'change_level_histories.old_total_sender_level' => 'a level',
        'users.charge_level' => 'a level',
        'users.sub_charger_level' => 'a level',
        'users.charge_status' => 'a status',
        'users.total_days' => 'days',
        'users.is_gold_id' => 'a flag',
        'users.target_earning_needs_update' => 'a flag',
        'users.appear_charger_agency' => 'a flag',
        'users.new_gift' => 'a flag',
        'users.stopshow_gift' => 'a flag',
        'user_target.target_days' => 'days',
        'user_target.target_hours' => 'hours',
        'user_target.target_agency_share' => 'a percent (the agency share of the level)',
        'additional_infos.salary' => 'whole dollars an applicant types on the agency form (the earnings he expects): an answer, never summed or paid (Salim 11-17)',
        'admin_rewards.gave_reward_no' => 'count',
        'admin_rewards.no_reward' => 'a flag',
        'charges.amount_type' => 'a kind',
        'f_games_utd__game_win_marks.reward_type' => 'a kind',
        'user_day_progress.get_rewards' => 'a flag',
        'gifts.music_gift' => 'a flag',
        'users.earnings_transfer_enabled' => 'a flag',
        'admin_users.earnings_transfer_enabled' => 'a flag',
        'f_moments__scores.points' => 'a ranking score (decaying), not an amount of value; owner decision 11-16',
        'f_moments__scores.score' => 'a ranking score (decaying), not an amount of value; owner decision 11-16',
    ];

    /**
     * table.column => reason: a column nothing reads or writes any more, kept as it is until the dead-code card removes it (not widened: there is
     * no figure in it to protect, and a migration for it would be churn).
     */
    public const DEAD = [
        'targets.coin' => 'no reader or writer since the levels carry absolute dollar amounts (11-11); removed with the dead code card of the split plan (Salim 11-17)',
    ];

    /**
     * A table named `<anything>_backup_<8 digits>` (the day it was taken) is a copy of what a migration replaced, kept so an upgrade loses nothing: its
     * columns keep the narrow type they had and are not judged. The date is required, and nothing may follow it: `x_backup_2026` and
     * `x_backup_20261116_live` are judged like any table. violations() lists the tables this excused (backupTables()).
     */
    public const BACKUP_TABLE = '/_backup_[0-9]{8}$/D';

    /** table.column => reason: a rate per $1 (14 digits before the point, a billion times what a rate is) */
    public const RATES = [
        'user_target_earnings.target_rate_diamonds_per_usd' => 'diamonds per $1',
        'f_withdrawal__rates.units_per_dollar' => 'units per $1',
    ];

    /** table.column: dollars (or crypto) with 10 or more digits before the point */
    public const DOLLARS = [
        'agency_wallet_logs.after_amount', 'agency_wallet_logs.amount', 'agency_wallet_logs.before_amount',
        'agency_wallets.balance', 'agency_wallets.cut_amount', 'agency_wallets.pending_amount',
        'user_earn_invitations.amount', 'user_withdrawals.amount',
        'users_wallets.balance', 'users_wallets.cut_amount', 'users_wallets.pending_amount',
        'wallet_idempotency_keys.amount', 'wallet_logs.after_amount', 'wallet_logs.amount', 'wallet_logs.before_amount',
        'payment_withdraw_types.min_value', 'gift_logs.agency_obtain', 'user_target.target_usd', 'user_target.user_obtain', 'user_target.agency_obtain', 'targets.usd', 'nowpayments_orders.amount_received', 'nowpayments_orders.pay_amount', 'nowpayments_orders.price_amount',
    ];

    /** a tinyint(1) is a flag unless its name is money: `is_gold_balance` is a number somebody sized wrong */
    public const MONEY_NAME = '/(coin|diamond|balance|amount|price|cost|salary|dollar|gold|money|fee|charm|wealth|income|commission|usd|earning|obtain)/i';

    /**
     * @param  array<string,string>|null  $dollars  table.column list (tests bring their own); null = self::DOLLARS
     * @param  array<string,string>|null  $rates    table.column => reason; null = self::RATES
     * @return array<string, string> "table.column" => column type, sorted
     */
    public static function violations(\PDO $pdo, ?array $dollars = null, ?array $rates = null): array
    {
        $dollars ??= self::DOLLARS;
        $rates ??= self::RATES;
        $rows = $pdo->query(
            "SELECT c.TABLE_NAME t, c.COLUMN_NAME n, c.DATA_TYPE d, c.COLUMN_TYPE ct, c.NUMERIC_PRECISION p, c.NUMERIC_SCALE s
             FROM information_schema.COLUMNS c JOIN information_schema.TABLES x ON x.TABLE_SCHEMA = c.TABLE_SCHEMA AND x.TABLE_NAME = c.TABLE_NAME
             WHERE c.TABLE_SCHEMA = DATABASE() AND x.TABLE_TYPE = 'BASE TABLE'
               AND c.DATA_TYPE IN ('tinyint','smallint','mediumint','int','integer','decimal','numeric','float','double')"
        )->fetchAll(\PDO::FETCH_ASSOC);

        $out = [];
        foreach ($rows as $r) {
            $key = $r['t'].'.'.$r['n'];
            if (preg_match(self::WORDS, $r['n']) !== 1 || self::excused($key, $r['n'], $r['ct'], $r['t'])) {
                continue;
            }
            $d = strtolower($r['d']);
            $isDecimal = in_array($d, ['decimal', 'numeric'], true);
            $digits = (int) $r['p'] - (int) $r['s'];
            $bad = $isDecimal ? $digits < self::LIMIT_INT_DIGITS : true;
            if ($bad && $isDecimal && ((in_array($key, $dollars, true) && $digits >= 10) || (isset($rates[$key]) && $digits >= 12))) {
                $bad = false;
            }
            if ($bad) {
                $out[$key] = $r['ct'];
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * What the ratchet judges: a narrow column nobody listed (new), and a listed column that exists and is wide now (stale: delete its row).
     * A listed column whose table is not in this database (the feature is not installed) is not judged.
     *
     * @param  array<string,string>  $found     violations() of the database
     * @param  array<string,mixed>   $baseline  "table.column" => row
     * @param  callable(string):bool $exists    does this table.column exist in the database
     * @return array{new: list<string>, stale: list<string>}
     */
    public static function compare(array $found, array $baseline, callable $exists): array
    {
        $new = array_values(array_diff(array_keys($found), array_keys($baseline)));
        $stale = [];
        foreach (array_keys($baseline) as $key) {
            if (! isset($found[$key]) && $exists($key)) {
                $stale[] = $key;
            }
        }
        sort($new);
        sort($stale);

        return ['new' => $new, 'stale' => $stale];
    }

    /**
     * The migration files that declare a narrow money column, found in the text: a feature that is switched off in the test database is still scanned.
     * "relative/path.php:column". Replays and retired folders are history and not looked at.
     *
     * @return list<string>
     */
    public static function staticFindings(string $root): array
    {
        $files = array_merge(glob($root.'/database/migrations/*.php') ?: [], glob($root.'/Modules/*/Database/Migrations/*.php') ?: [], glob($root.'/Modules/*/Database/Migrations/*/*.php') ?: []);
        $type = '(?:integer|unsignedInteger|mediumInteger|unsignedMediumInteger|smallInteger|unsignedSmallInteger|float|double|decimal|unsignedDecimal)';
        $out = [];
        foreach ($files as $file) {
            $text = (string) file_get_contents($file);
            if (preg_match_all('/->('.$type.')\(\s*[\'"]([A-Za-z0-9_]+)[\'"]\s*(?:,\s*(\d+)\s*(?:,\s*(\d+))?)?/', $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
                continue;
            }
            // The table a column belongs to is the last Schema::create/table('x') above it: NOT_A_VALUE excuses by table.column here as it does in the database check.
            preg_match_all('/Schema::(?:create|table)\(\s*(?:[\'"]([A-Za-z0-9_]+)[\'"]\s*[,)])?/', $text, $tables, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($m as $hit) {
                $at = $hit[0][1];
                $table = '';
                foreach ($tables as $t) {
                    if ($t[0][1] < $at) {
                        $table = $t[1][0] ?? ''; // a Schema call whose name is not a literal (a variable, a constant) resets it: the column after it is not known to be in the excused table
                    }
                }
                $hit = array_map(fn ($g) => $g[0], $hit);
                $name = $hit[2];
                if ($table !== '' && isset(self::NOT_A_VALUE[$table.'.'.$name])) {
                    continue;
                }
                if (preg_match(self::WORDS, $name) !== 1 || self::excusedByName($name)) {
                    continue;
                }
                if (in_array($hit[1], ['decimal', 'unsignedDecimal'], true) && (int) ($hit[3] ?? 8) - (int) ($hit[4] ?? 2) >= self::LIMIT_INT_DIGITS) {
                    continue;
                }
                $out[] = ltrim(str_replace('\\', '/', substr($file, strlen($root))), '/').':'.$name;
            }
        }
        $out = array_values(array_unique($out));
        sort($out);

        return $out;
    }

    /**
     * The dated backup tables of this database: what the ratchet does not judge. The guard names them whenever it fails, so a live table that
     * took such a name shows.
     *
     * @return list<string>
     */
    public static function backupTables(PDO $pdo): array
    {
        $out = [];
        foreach ($pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $t) {
            if (preg_match(self::BACKUP_TABLE, (string) $t) === 1) {
                $out[] = (string) $t;
            }
        }
        sort($out);

        return $out;
    }

    private static function excused(string $key, string $name, string $columnType, string $table = ''): bool
    {
        if (isset(self::NOT_A_VALUE[$key]) || isset(self::DEAD[$key]) || preg_match(self::BACKUP_TABLE, $table) === 1) {
            return true;
        }
        if (strtolower($columnType) === 'tinyint(1)' && preg_match(self::MONEY_NAME, $name) !== 1) {
            return true;
        }

        return self::excusedByName($name);
    }

    private static function excusedByName(string $name): bool
    {
        foreach (array_keys(self::NAME_PATTERNS) as $p) {
            if (preg_match($p, $name) === 1) {
                return true;
            }
        }

        return false;
    }
}
