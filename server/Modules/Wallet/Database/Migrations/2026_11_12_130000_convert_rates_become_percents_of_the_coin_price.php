<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The four conversion rates become PERCENTS of the one coin price N (settings `convert_pct_*`, basis points 1..10000). The old prices are read ONCE
 * to seed them and are never written or deleted here (they stay, unused, until their own owners remove them):
 *   - diamond -> coin: `diamonds_per_coin` d (a whole number >= 1; else the old "X diamonds = Y coins" pair when it is exactly N per coin) becomes
 *     floor(10000 / d) basis points (d = 2 -> 50%, d = 1 -> 100%);
 *   - dollar -> coins, to self / user / agent: `withdrawal_rate_user_to_self|user|agent` (coins per 1 USD) becomes floor(rate / N x 10000) basis points (a rounding is always in favour of the app),
 *     an old price above N (more coins than the price allows) is NEVER cut or carried: the migration refuses, writes nothing and stops the deploy,
 *     naming the keys and the values, so a person decides the price.
 * An existing `convert_pct_*` row is left as it is; a destination with no old price gets none (it stays closed until the administrator sets it).
 * f_wallet__diamond_logs gets rate_n and convert_bp (nullable, add-only): the exchange writes the price and the percent it used on the row.
 */
return new class extends Migration
{
    private const DOLLAR = [
        'convert_pct_dollar_self' => 'withdrawal_rate_user_to_self',
        'convert_pct_dollar_user' => 'withdrawal_rate_user_to_user',
        'convert_pct_dollar_agent' => 'withdrawal_rate_user_to_agent',
    ];

    public function up(): void
    {
        if (Schema::hasTable('f_wallet__diamond_logs')) {
            $parts = [];
            if (! Schema::hasColumn('f_wallet__diamond_logs', 'rate_n')) {
                $parts[] = 'ADD COLUMN rate_n DECIMAL(20,6) NULL DEFAULT NULL';
            }
            if (! Schema::hasColumn('f_wallet__diamond_logs', 'convert_bp')) {
                $parts[] = 'ADD COLUMN convert_bp SMALLINT UNSIGNED NULL DEFAULT NULL';
            }
            if ($parts !== []) {
                DB::statement('ALTER TABLE f_wallet__diamond_logs ' . implode(', ', $parts));
            }
        }
        if (! Schema::hasTable('settings')) {
            return;
        }

        $plan = [];
        $diamond = $this->diamondBp();
        if ($diamond !== null) {
            $plan['convert_pct_diamond'] = $diamond;
        }

        $n = Schema::hasTable('f_wallet__coin_rate_history') ? DB::table('f_wallet__coin_rate_history')->orderByDesc('id')->value('rate') : null;
        if ($n !== null && (int) $n >= 1) {
            $above = [];
            foreach (self::DOLLAR as $new => $old) {
                $rate = trim((string) DB::table('settings')->where('key', $old)->value('value'));
                if (! is_numeric($rate) || (float) $rate <= 0) {
                    continue;
                }
                // rounded DOWN: any rounding of a conversion is in favour of the app (the coins that leave are floored), never of the user
                $bp = (int) bcdiv(bcmul(number_format((float) $rate, 6, '.', ''), '10000', 6), (string) (int) $n, 0);
                if ($bp > 10000) {
                    $above[] = "{$old} = {$rate}";
                }
                $plan[$new] = max(1, min(10000, $bp));
            }
            if ($above !== []) {
                // more coins per dollar than the one coin price gives is the price of a conversion that gave a BONUS. Cutting it to 100% in silence would cut
                // what users get for a dollar overnight, and carrying it would break the rule that no conversion beats the coin price: nothing is written,
                // the deploy stops here, and the price is decided by a person.
                throw new RuntimeException(
                    'the old conversion prices are above the coin price N = ' . (int) $n . ' coins per USD (' . implode(', ', $above) . '): refusing to turn them into percents. '
                    . 'Decide the price (the percents are set on the Conversion tab of the wallet settings, never above 100%), set convert_pct_* by hand or lower the old values, then run this migration again.'
                );
            }
        }
        foreach ($plan as $key => $bp) {
            $this->seed($key, $bp);
        }
    }

    private function diamondBp(): ?int
    {
        $d = DB::table('settings')->where('key', 'diamonds_per_coin')->value('value');
        if (is_numeric($d) && (int) $d == $d && (int) $d >= 1) {
            return max(1, min(10000, intdiv(10000, (int) $d)));
        }
        $x = DB::table('settings')->where('key', 'exchange_min_diamonds')->value('value');
        $y = DB::table('settings')->where('key', 'exchange_coins_for_min')->value('value');
        if (is_numeric($x) && is_numeric($y) && (int) $y >= 1 && (int) $x >= 1 && (int) $x % (int) $y === 0) {
            $d = intdiv((int) $x, (int) $y);

            return max(1, min(10000, intdiv(10000, $d)));
        }

        return null;
    }

    private function seed(string $key, int $bp): void
    {
        if (DB::table('settings')->where('key', $key)->exists()) {
            return;
        }
        DB::table('settings')->insert(['key' => $key, 'value' => (string) $bp, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        // nothing: the settings and the columns are never removed by a rollback
    }
};
