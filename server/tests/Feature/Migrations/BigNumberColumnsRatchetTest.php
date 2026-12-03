<?php

namespace Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

require_once dirname(__DIR__, 3).'/tools/lib/big-number-columns.php';

/**
 * Owner's rule (11-16): every coin / diamond / point / exp / target / balance / price / score column holds 9,000,000,000,000,000 (9e15, the limit of JSON,
 * JavaScript and a Dart double), because a buyer who sets $1 = 50,000,000 coins reaches 100 billion at once. bigint, or a decimal with 16+ digits before
 * the point; never int, mediumint, float, double or decimal(15,2).
 *
 * The baseline lists the columns that still do not, per feature owner (taken on a database migrated with every feature open). The list only shrinks: a
 * column that is now wide and still listed fails (delete the row), a new narrow column fails (widen it). A listed table that is not in this database (the
 * feature is not installed) is not judged against the database; the migration files are also read as text, so a closed feature cannot add one unseen.
 */
final class BigNumberColumnsRatchetTest extends TestCase
{
    private const BASELINE = 'tests/baselines/big-number-columns-ratchet.json';

    private function baseline(): array
    {
        return json_decode((string) file_get_contents(base_path(self::BASELINE)), true);
    }

    public function test_no_new_column_is_too_narrow_and_no_fixed_column_stays_listed(): void
    {
        $found = \BigNumberColumns::violations(DB::connection()->getPdo());
        $exists = fn (string $key): bool => DB::selectOne(
            'SELECT COUNT(*) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            explode('.', $key, 2)
        )->c > 0;

        $r = \BigNumberColumns::compare($found, $this->baseline()['columns'], $exists);
        $excused = 'tables not judged because they are dated backups (_backup_YYYYMMDD): '.implode(', ', \BigNumberColumns::backupTables(DB::connection()->getPdo()) ?: ['none']);

        $this->assertSame([], $r['new'], 'a column that cannot hold 9e15 (use bigint, or decimal with 16+ digits before the point; an id/count/percent is named in tools/lib/big-number-columns.php with its reason): '.implode(', ', $r['new']).' | '.$excused);
        $this->assertSame([], $r['stale'], 'now wide enough: delete the row from '.self::BASELINE.': '.implode(', ', $r['stale']).' | '.$excused);
    }

    public function test_the_comparison_names_a_new_column_and_a_fixed_one_and_leaves_a_missing_table_alone(): void
    {
        $found = ['a.coins' => 'int', 'b.price' => 'int'];
        $baseline = ['b.price' => [], 'c.points' => [], 'd.balance' => [], 'gone.coins' => []];
        $exists = fn (string $key): bool => $key !== 'gone.coins';

        $r = \BigNumberColumns::compare($found, $baseline, $exists);

        $this->assertSame(['a.coins'], $r['new'], 'a narrow column nobody listed');
        $this->assertSame(['c.points', 'd.balance'], $r['stale'], 'listed, exists, and wide now; the column of a table that is not installed (gone.coins) is not judged');
        $this->assertSame(['new' => [], 'stale' => []], \BigNumberColumns::compare(['b.price' => 'int'], ['b.price' => []], $exists));
    }

    #[\PHPUnit\Framework\Attributes\Group('monorepo')]
    public function test_the_migration_files_declare_no_new_narrow_money_column(): void
    {
        $now = \BigNumberColumns::staticFindings(base_path());
        $listed = $this->baseline()['migrations'];

        $this->assertSame([], array_values(array_diff($now, $listed)), 'a migration declares a narrow money column (->integer/->float/->double/->decimal below 16 digits): use bigInteger, or decimal with 16+ digits before the point');
        $this->assertSame([], array_values(array_diff($listed, $now)), 'listed in '.self::BASELINE.' "migrations" but no longer declared (the file went): delete the row');
    }

    public function test_the_guard_judges_every_width_at_the_boundary(): void
    {
        $t = 'zz_big_numbers_probe';
        DB::statement("DROP TABLE IF EXISTS `$t`");
        DB::statement("CREATE TABLE `$t` (id BIGINT UNSIGNED PRIMARY KEY, user_id INT, coins INT, wide_coins BIGINT, gift_price DECIMAL(15,2), big_price DECIMAL(20,2),
            score DOUBLE, hits_total TINYINT(1), gift_id INT, expire INT,
            coins_d15 DECIMAL(15,0), coins_d16 DECIMAL(16,0), coins_d17_2 DECIMAL(17,2), coins_d18_2 DECIMAL(18,2),
            usd_amount_ok DECIMAL(12,2), usd_amount_bad DECIMAL(11,2),
            rate_usd_ok DECIMAL(18,6), rate_usd_bad DECIMAL(17,6),
            is_gold_coin TINYINT(1), is_hidden_gift TINYINT(1), earning_usd INT, quantity INT)");
        try {
            $found = \BigNumberColumns::violations(DB::connection()->getPdo(), ["$t.usd_amount_ok", "$t.usd_amount_bad"], ["$t.rate_usd_ok" => 'x', "$t.rate_usd_bad" => 'x']);
            foreach (['coins', 'gift_price', 'score', 'coins_d15', 'coins_d17_2', 'usd_amount_bad', 'rate_usd_bad', 'is_gold_coin', 'earning_usd', 'quantity'] as $bad) {
                $this->assertArrayHasKey("$t.$bad", $found, "$bad must be flagged");
            }
            foreach (['wide_coins', 'big_price', 'user_id', 'gift_id', 'expire', 'hits_total', 'coins_d16', 'coins_d18_2', 'usd_amount_ok', 'rate_usd_ok', 'is_hidden_gift'] as $ok) {
                $this->assertArrayNotHasKey("$t.$ok", $found, "$ok must not be flagged");
            }
        } finally {
            DB::statement("DROP TABLE IF EXISTS `$t`");
        }
    }

    public function test_only_a_table_named_backup_and_a_date_is_excused_and_the_guard_lists_them(): void
    {
        $tables = ['zz_bn_a_backup_20261116', 'zz_bn_b_backup_2026', 'zz_bn_c_backup_20261116_live', 'zz_bn_d_backup'];
        foreach ($tables as $t) {
            DB::statement("DROP TABLE IF EXISTS `$t`");
            DB::statement("CREATE TABLE `$t` (id BIGINT UNSIGNED PRIMARY KEY, old_coins INT)");
        }
        try {
            $found = \BigNumberColumns::violations(DB::connection()->getPdo());

            $this->assertArrayNotHasKey('zz_bn_a_backup_20261116.old_coins', $found, 'a dated backup table is not judged');
            foreach (['zz_bn_b_backup_2026', 'zz_bn_c_backup_20261116_live', 'zz_bn_d_backup'] as $live) {
                $this->assertArrayHasKey("$live.old_coins", $found, "$live is not a dated backup: judged like any table");
            }
            $listed = \BigNumberColumns::backupTables(DB::connection()->getPdo());
            $this->assertContains('zz_bn_a_backup_20261116', $listed);
            $this->assertNotContains('zz_bn_b_backup_2026', $listed);
            $this->assertNotContains('zz_bn_c_backup_20261116_live', $listed);
        } finally {
            foreach ($tables as $t) {
                DB::statement("DROP TABLE IF EXISTS `$t`");
            }
        }
    }

    public function test_the_file_scan_flags_narrow_declarations_and_not_wide_ones(): void
    {
        $root = storage_path('framework/testing/big-number-static-'.bin2hex(random_bytes(4)));
        mkdir($root.'/database/migrations', 0777, true);
        file_put_contents($root.'/database/migrations/2026_11_16_000000_probe.php', <<<'PHP'
<?php
Schema::table('t', function ($t) {
    $t->integer('bonus_coins');
    $t->unsignedInteger('level_points');
    $t->float('gift_price');
    $t->decimal('wallet_balance', 15, 2);
    $t->decimal('wide_balance', 20, 2);
    $t->bigInteger('wide_coins');
    $t->integer('gift_id');
    $t->integer('expire_days');
    $t->integer('visits');
});
PHP);
        try {
            $this->assertSame(
                ['database/migrations/2026_11_16_000000_probe.php:bonus_coins', 'database/migrations/2026_11_16_000000_probe.php:gift_price', 'database/migrations/2026_11_16_000000_probe.php:level_points', 'database/migrations/2026_11_16_000000_probe.php:wallet_balance'],
                \BigNumberColumns::staticFindings($root)
            );
        } finally {
            @unlink($root.'/database/migrations/2026_11_16_000000_probe.php');
            @rmdir($root.'/database/migrations');
            @rmdir($root.'/database');
            @rmdir($root);
        }
    }

    public function test_the_file_scan_excuses_a_not_a_value_column_by_its_table_and_not_by_its_name(): void
    {
        $root = storage_path('framework/testing/big-number-table-'.bin2hex(random_bytes(4)));
        mkdir($root.'/database/migrations', 0777, true);
        $file = $root.'/database/migrations/2026_11_17_000000_probe.php';
        file_put_contents($file, <<<'PHP'
<?php
Schema::create('f_moments__scores', function ($t) {
    $t->double('points')->default(0);
    $t->double('score')->default(0);
    $t->double('bonus_coins')->default(0);
});
Schema::create('other_scores', function ($t) {
    $t->double('points')->default(0);
});
Schema::table('f_moments__scores', function ($t) {
    $t->double('score')->default(0);
});
Schema::create($name, function ($t) {
    $t->double('score')->default(0);
});
PHP);
        try {
            $this->assertSame(
                ['database/migrations/2026_11_17_000000_probe.php:bonus_coins', 'database/migrations/2026_11_17_000000_probe.php:points', 'database/migrations/2026_11_17_000000_probe.php:score'],
                \BigNumberColumns::staticFindings($root),
                'points and score of f_moments__scores are listed in NOT_A_VALUE and pass in both of its Schema blocks; the same name in another table, and another double in the same table, are caught, and a Schema call named by a variable forgets the table before it'
            );
        } finally {
            @unlink($file);
            @rmdir($root.'/database/migrations');
            @rmdir($root.'/database');
            @rmdir($root);
        }
    }

    public function test_the_moments_ranking_scores_are_not_among_the_findings_of_the_real_migrations(): void
    {
        $now = \BigNumberColumns::staticFindings(base_path());
        $this->assertSame([], array_values(array_filter($now, fn (string $k) => str_contains($k, 'f_moments_rank_tables.php'))));
        $this->assertArrayHasKey('f_moments__scores.points', \BigNumberColumns::NOT_A_VALUE);
        $this->assertArrayHasKey('f_moments__scores.score', \BigNumberColumns::NOT_A_VALUE);
    }
}
