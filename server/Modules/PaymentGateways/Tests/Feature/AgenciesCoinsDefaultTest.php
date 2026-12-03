<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 2025_05_13 widened agencies.coins with change(), which redeclares the column and drops its DEFAULT 0: on a server installed from the
 * migrations an agency insert that does not name `coins` failed (1364). The test builds that broken shape itself (NOT NULL, no default),
 * runs the restoring migration, and inserts an agency without `coins`. DDL commits in MySQL, so the column is put back as it was.
 */
final class AgenciesCoinsDefaultTest extends TestCase
{
    private function columnDefault(): array
    {
        $c = DB::selectOne("SELECT COLUMN_DEFAULT AS dflt, IS_NULLABLE AS nullable, COLUMN_TYPE AS type FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'agencies' AND COLUMN_NAME = 'coins'");

        return [$c->dflt, $c->nullable, $c->type];
    }

    private function migration(): object
    {
        return require base_path('Modules/PaymentGateways/Database/Migrations/2026_10_30_100000_restore_agencies_coins_default.php');
    }

    public function test_a_coins_column_without_default_gets_default_zero_and_no_row_changes(): void
    {
        if (! Schema::hasTable('agencies') || ! Schema::hasColumn('agencies', 'coins')) {
            $this->markTestSkipped('agencies.coins is the charge agency add-on column: install it first.');
        }

        [$was] = $this->columnDefault();
        DB::statement('ALTER TABLE agencies MODIFY coins BIGINT UNSIGNED NOT NULL');
        try {
            [$dflt, $nullable] = $this->columnDefault();
            $this->assertNull($dflt, 'the broken shape (no default) was not built');
            $this->assertSame('NO', $nullable);

            $this->migration()->up();

            [$dflt, $nullable, $type] = $this->columnDefault();
            $this->assertSame('0', (string) $dflt);
            $this->assertSame('NO', $nullable);
            // MariaDB and MySQL before 8.0.19 print the display width, MySQL 8 does not: the type is the same
            $this->assertSame('bigint unsigned', preg_replace('/\(\d+\)/', '', strtolower($type)));

            // running it again changes nothing
            $this->migration()->up();
            $this->assertSame('0', (string) $this->columnDefault()[0]);
        } finally {
            DB::statement('ALTER TABLE agencies MODIFY coins BIGINT UNSIGNED NOT NULL' . ($was === null ? '' : ' DEFAULT ' . (int) $was));
        }
    }

    public function test_an_agency_can_be_inserted_without_naming_coins(): void
    {
        if (! Schema::hasTable('agencies') || ! Schema::hasColumn('agencies', 'coins')) {
            $this->markTestSkipped('agencies.coins is the charge agency add-on column: install it first.');
        }

        [$was] = $this->columnDefault();
        DB::statement('ALTER TABLE agencies MODIFY coins BIGINT UNSIGNED NOT NULL');
        try {
            $this->migration()->up();
            // only the NOT NULL columns without a default must be given; `coins` is deliberately left out
            $notNull = collect(DB::select("SELECT COLUMN_NAME AS n, COLUMN_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'agencies' AND IS_NULLABLE = 'NO' AND COLUMN_DEFAULT IS NULL AND EXTRA NOT LIKE '%auto_increment%'"))->pluck('t', 'n')->all();
            $values = [];
            foreach ($notNull as $name => $type) {
                if ($name === 'coins') {
                    $this->fail('coins is still NOT NULL without a default after the migration');
                }
                $values[$name] = str_contains($type, 'int') || str_contains($type, 'decimal') ? 1 : (str_contains($type, 'timestamp') || str_contains($type, 'datetime') ? now() : 'x');
            }
            DB::beginTransaction();
            try {
                $id = DB::table('agencies')->insertGetId($values);
                $this->assertSame(0, (int) DB::table('agencies')->where('id', $id)->value('coins'));
            } finally {
                DB::rollBack();
            }
        } finally {
            DB::statement('ALTER TABLE agencies MODIFY coins BIGINT UNSIGNED NOT NULL' . ($was === null ? '' : ' DEFAULT ' . (int) $was));
        }
    }
}
