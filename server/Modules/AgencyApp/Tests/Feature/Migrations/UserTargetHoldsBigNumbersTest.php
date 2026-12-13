<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Entities\UserTarget;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * The 9e15 rule on user_target (Salim 11-17): the diamonds are BIGINT, the dollars DECIMAL(15,2) (an old fraction rounded to the cent, the original
 * kept in the dated backup), the agency share a percent left as it is. The migration is run on a copy of the old shape (all DOUBLE), so what it does
 * to a server that still has them is measured, and its down() gives the original values back.
 */
final class UserTargetHoldsBigNumbersTest extends AgencyRegressionTestCase
{
    private const MIGRATION = __DIR__ . '/../../../Database/Migrations/2026_11_17_100000_user_target_holds_big_numbers.php';

    private ?string $old = null;

    private ?string $backup = null;

    /** @var list<int> */
    private array $rows = [];

    /** @var list<int> */
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('user_target')) {
            $this->markTestSkipped('needs the MySQL user_target table');
        }
        // the migration's DDL ends any transaction: this class commits, and tearDown removes what it wrote
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }

    protected function tearDown(): void
    {
        if ($this->rows !== []) {
            DB::table('user_target')->whereIn('id', $this->rows)->delete();
        }
        if ($this->users !== []) {
            DB::table('users')->whereIn('id', $this->users)->delete();
        }
        foreach ([$this->old, $this->backup] as $scratch) {
            if ($scratch !== null) {
                Schema::dropIfExists($scratch); // this test's own scratch tables
            }
        }
        parent::tearDown();
    }

    private function type(string $table, string $column): string
    {
        return strtolower((string) DB::selectOne(
            'SELECT COLUMN_TYPE t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        )->t);
    }

    public function test_the_diamonds_are_bigint_the_dollars_cents_and_the_share_untouched(): void
    {
        foreach (['target_diamonds', 'user_diamonds', 'next_diamond'] as $c) {
            $this->assertStringStartsWith('bigint', $this->type('user_target', $c), $c);
        }
        foreach (['target_usd', 'user_obtain', 'agency_obtain'] as $c) {
            $this->assertSame('decimal(15,2)', $this->type('user_target', $c), $c);
        }
        $this->assertSame('double', $this->type('user_target', 'target_agency_share'), 'a percent is left as it is');
    }

    public function test_a_hundred_billion_diamonds_and_eleven_digit_dollars_are_stored_and_read_back_exactly(): void
    {
        $host = $this->makeUser();
        $this->users[] = (int) $host->id;
        $id = (int) DB::table('user_target')->insertGetId([
            'user_id' => $host->id, 'add_month' => 10, 'add_year' => 2026, 'period_type' => 'monthly', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31',
            'target_diamonds' => 100_000_000_000, 'user_diamonds' => 100_000_000_001, 'next_diamond' => 9_000_000_000_000_000,
            'target_usd' => '12345678901.23', 'user_obtain' => '98765432109.87', 'agency_obtain' => '0.01',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->rows[] = $id;

        $row = UserTarget::findOrFail($id);
        $this->assertSame(100_000_000_000, $row->target_diamonds);
        $this->assertSame(100_000_000_001, $row->user_diamonds, 'one diamond above a hundred billion is not lost');
        $this->assertSame(9_000_000_000_000_000, $row->next_diamond);
        $this->assertSame(12345678901.23, $row->target_usd);
        $this->assertSame(98765432109.87, $row->user_obtain);
        $this->assertSame(0.01, $row->agency_obtain);
        $this->assertSame('100000000001', json_encode($row->toArray()['user_diamonds']), 'the API carries the whole number');
    }

    public function test_the_migration_rounds_an_old_fraction_to_the_cent_keeps_the_original_and_down_gives_it_back(): void
    {
        $this->old = 'f_agencies__qa_user_target_old_' . bin2hex(random_bytes(3));
        $this->backup = 'f_agencies__qa_bignum_backup_' . bin2hex(random_bytes(3));
        // the shape of 2023-2025: all DOUBLE, user_obtain/agency_obtain NULL DEFAULT 0, the others NULL
        DB::statement('CREATE TABLE `' . $this->old . '` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `target_diamonds` DOUBLE NULL, '
            . '`user_diamonds` DOUBLE NULL, `next_diamond` DOUBLE NULL, `target_usd` DOUBLE NULL, `user_obtain` DOUBLE NULL DEFAULT 0, '
            . '`agency_obtain` DOUBLE NULL DEFAULT 0, `target_agency_share` DOUBLE NULL)');
        DB::table($this->old)->insert([
            ['target_diamonds' => 100000000000, 'user_diamonds' => 150000.4, 'next_diamond' => null, 'target_usd' => 70.006, 'user_obtain' => 33.333333, 'agency_obtain' => 0.125, 'target_agency_share' => 10.5],
            ['target_diamonds' => null, 'user_diamonds' => null, 'next_diamond' => null, 'target_usd' => null, 'user_obtain' => null, 'agency_obtain' => null, 'target_agency_share' => null],
        ]);

        $migration = require self::MIGRATION;
        $migration->widen($this->old, $this->backup);

        $this->assertStringStartsWith('bigint', $this->type($this->old, 'user_diamonds'));
        $this->assertSame('decimal(15,2)', $this->type($this->old, 'user_obtain'));
        $this->assertSame('double', $this->type($this->old, 'target_agency_share'));
        $column = DB::selectOne('SELECT IS_NULLABLE n, COLUMN_DEFAULT d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$this->old, 'user_obtain']);
        $this->assertSame(['YES', '0.00'], [$column->n, trim((string) $column->d, "'")], 'its NULL and DEFAULT 0 are kept');

        $row = DB::table($this->old)->orderBy('id')->first();
        $this->assertSame([100000000000, 150000, null], [(int) $row->target_diamonds, (int) $row->user_diamonds, $row->next_diamond]);
        $this->assertSame(['70.01', '33.33', '0.13'], [(string) $row->target_usd, (string) $row->user_obtain, (string) $row->agency_obtain], 'rounded to the nearest cent');
        $this->assertSame('10.5', (string) $row->target_agency_share);

        $kept = DB::table($this->backup)->where('source', $this->old)->get();
        $this->assertCount(1, $kept, 'the row that held a value is kept; the empty one is not');
        $this->assertSame([150000.4, 33.333333, 0.125], [(float) $kept[0]->user_diamonds, (float) $kept[0]->user_obtain, (float) $kept[0]->agency_obtain]);

        $migration->widen($this->old, $this->backup);
        $this->assertCount(1, DB::table($this->backup)->get(), 'a second run backs nothing up again and changes nothing');

        $migration->narrow($this->old, $this->backup);
        $this->assertSame('double', $this->type($this->old, 'user_obtain'));
        $back = DB::table($this->old)->orderBy('id')->first();
        $this->assertSame([150000.4, 33.333333, 0.125, 70.006], [(float) $back->user_diamonds, (float) $back->user_obtain, (float) $back->agency_obtain, (float) $back->target_usd], 'down() gives the originals back');
    }

    private function meta(string $table, string $column): array
    {
        $r = DB::selectOne('SELECT IS_NULLABLE n, COLUMN_DEFAULT d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);

        return [(string) $r->n, $r->d === null ? null : trim((string) $r->d, "'")];
    }

    /**
     * Adam 11-17: a column NOT NULL with a default other than 0 (next_diamond NOT NULL DEFAULT 7), a fraction default (agency_obtain DEFAULT 0.5)
     * and a column with no default keep exactly that through the widening (the default written for the new type: 7, 0.50) and back through down().
     */
    public function test_not_null_a_non_zero_default_and_a_fraction_default_survive_up_and_down(): void
    {
        $this->old = 'f_agencies__qa_user_target_old_' . bin2hex(random_bytes(3));
        $this->backup = 'f_agencies__qa_bignum_backup_' . bin2hex(random_bytes(3));
        DB::statement('CREATE TABLE `' . $this->old . '` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `target_diamonds` DOUBLE NULL, '
            . '`user_diamonds` DOUBLE NULL, `next_diamond` DOUBLE NOT NULL DEFAULT 7, `target_usd` DOUBLE NOT NULL, `user_obtain` DOUBLE NULL DEFAULT 0, '
            . '`agency_obtain` DOUBLE NULL DEFAULT 0.5, `target_agency_share` DOUBLE NULL)');
        DB::table($this->old)->insert(['next_diamond' => 3, 'target_usd' => 1.5]);

        $migration = require self::MIGRATION;
        $migration->widen($this->old, $this->backup);

        $this->assertSame(['NO', '7'], $this->meta($this->old, 'next_diamond'), 'NOT NULL DEFAULT 7 kept on the BIGINT');
        $this->assertSame(['NO', null], $this->meta($this->old, 'target_usd'), 'NOT NULL with no default kept');
        $this->assertSame(['YES', '0.50'], $this->meta($this->old, 'agency_obtain'), 'the default 0.5 kept as 0.50');
        $this->assertSame(['YES', '0.00'], $this->meta($this->old, 'user_obtain'));
        $this->assertSame(['YES', null], $this->meta($this->old, 'target_diamonds'));

        DB::table($this->old)->insert(['target_usd' => 2]);
        $fresh = DB::table($this->old)->orderByDesc('id')->first();
        $this->assertSame(['7', '0.50'], [(string) $fresh->next_diamond, (string) $fresh->agency_obtain], 'a row written after the upgrade gets the defaults');
        $this->assertThrows(fn () => DB::table($this->old)->insert(['next_diamond' => null, 'target_usd' => 1]), \Illuminate\Database\QueryException::class, null);

        $migration->narrow($this->old, $this->backup);

        $this->assertSame(['NO', '7'], $this->meta($this->old, 'next_diamond'), 'down() keeps NOT NULL DEFAULT 7');
        $this->assertSame(['NO', null], $this->meta($this->old, 'target_usd'));
        $this->assertSame('0.5', (string) (float) $this->meta($this->old, 'agency_obtain')[1], 'down() keeps the default 0.5');
        $this->assertSame('YES', $this->meta($this->old, 'agency_obtain')[0]);
    }
}
