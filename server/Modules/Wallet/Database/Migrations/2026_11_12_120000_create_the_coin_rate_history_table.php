<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * f_wallet__coin_rate_history: every price of the coin (N = coins per 1 USD) there has been, append-only (the database refuses an UPDATE or a
 * DELETE). The newest row is the price now (the wallet's coin rate class). The table is seeded ONCE, with its first row:
 *   - a server that already holds `configs.one_usd_value_in_coins` as a whole number >= 1 keeps that number (it is never overwritten);
 *   - a server without it (a new one) gets 10,000, and the config row is created with the same number for the readers that still read it by name.
 * A table that already has a row is left as it is (idempotent). Add-only: nothing is dropped.
 */
return new class extends Migration
{
    private const TABLE = 'f_wallet__coin_rate_history';

    private const TRIGGERS = [
        'f_wallet__coin_rate_history_never_updated' => ['BEFORE UPDATE', 'A coin price in the history is never edited: a new price is a new row.'],
        'f_wallet__coin_rate_history_never_deleted' => ['BEFORE DELETE', 'A coin price in the history is never deleted.'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS `f_wallet__coin_rate_history` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `rate` bigint unsigned NOT NULL,
  `previous_rate` bigint unsigned NULL DEFAULT NULL,
  `changed_by` bigint unsigned NULL DEFAULT NULL,
  `note` varchar(191) NULL DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        }

        // a trigger is created only when it is missing (a migration of a financial table never drops anything)
        $have = array_map('strtolower', DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA', DB::raw('DATABASE()'))->where('EVENT_OBJECT_TABLE', self::TABLE)->pluck('TRIGGER_NAME')->all());
        foreach (self::TRIGGERS as $name => [$timing, $message]) {
            if (in_array(strtolower($name), $have, true)) {
                continue;
            }
            DB::unprepared(
                'CREATE TRIGGER `' . $name . '` ' . $timing . ' ON `' . self::TABLE . '` FOR EACH ROW '
                . "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = " . DB::getPdo()->quote($message)
            );
        }
        $present = array_map(fn ($row) => strtolower((string) ((array) $row)['Trigger']), DB::select('SHOW TRIGGERS LIKE ' . DB::getPdo()->quote(self::TABLE)));
        if (count(array_intersect($present, array_keys(self::TRIGGERS))) !== count(self::TRIGGERS)) {
            throw new RuntimeException('the coin price history triggers were not created: refusing to record this migration as done');
        }

        $held = Schema::hasTable('configs') ? DB::table('configs')->where('name', 'one_usd_value_in_coins')->value('value') : null;
        if (! DB::table(self::TABLE)->exists()) {
            $rate = $this->firstRate($held);
            $kept = $held !== null;
            DB::table(self::TABLE)->insert(['rate' => $rate, 'previous_rate' => null, 'changed_by' => null, 'note' => $kept ? 'kept from configs.one_usd_value_in_coins' : 'seeded on a new server']);
        }
        // the config row ends equal to the newest price, whatever it held ("7000.00" becomes "7000"): the readers that still read it by name see the same number
        if (Schema::hasTable('configs')) {
            $now = (string) DB::table(self::TABLE)->orderByDesc('id')->value('rate');
            if ($held === null) {
                DB::table('configs')->insert(['name' => 'one_usd_value_in_coins', 'value' => $now, 'desc' => null, 'created_at' => now(), 'updated_at' => now()]);
            } elseif ((string) $held !== $now) {
                DB::table('configs')->where('name', 'one_usd_value_in_coins')->update(['value' => $now, 'updated_at' => now()]);
            }
        }
    }

    /**
     * The first price of the history from what the server held: the rule is written out here (a migration runs with nothing but the database: --migrate-first ships it on its own,
     * against the code still in the container), the same rule the wallet's coin rate class applies to a held value (a test keeps the two equal). 10,000 when nothing is held;
     * "7000.00", "7,000", " 7000 " and "1e4" are read as numbers and a fraction is cut; a number outside 100 .. 1,000,000,000 is refused with the words that tell the person what to do.
     */
    private function firstRate(mixed $held): int
    {
        $seed = 10000;
        $least = 100;
        $most = 1_000_000_000;
        if ($held === null) {
            return $seed;
        }
        $text = is_string($held) || is_int($held) || is_float($held) ? str_replace([',', ' '], '', trim((string) $held)) : '';
        $number = is_numeric($text) && is_finite((float) $text) ? floor((float) $text) : null;
        if ($number === null || $number < $least || $number > $most) {
            throw new RuntimeException(
                'configs.one_usd_value_in_coins holds ' . (is_scalar($held) ? "'" . $held . "'" : gettype($held)) . ', which is not a plausible coin price (a whole number from '
                . $least . ' to ' . $most . '): refusing to seed the price history from it or to replace it. Decide the price, set the config to it (or remove the row to seed '
                . $seed . '), then run this migration again.'
            );
        }

        return (int) $number;
    }

    public function down(): void
    {
        // nothing: a financial history is never dropped by a rollback
    }
};
