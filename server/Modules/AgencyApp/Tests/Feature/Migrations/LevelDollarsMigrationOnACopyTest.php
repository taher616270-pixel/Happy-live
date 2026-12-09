<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * Adam 11-17: the targets.usd migration run on a copy of the old shape (DECIMAL(8,2) NOT NULL with a fraction default), since a level cannot be
 * deleted from the real table: the type is widened, the NOT NULL and the default are kept, every figure is kept as it is (and copied to the
 * backup once), and down() narrows back only when every figure fits.
 */
final class LevelDollarsMigrationOnACopyTest extends AgencyRegressionTestCase
{
    private const MIGRATION = __DIR__ . '/../../../Database/Migrations/2026_11_17_100100_the_level_dollars_hold_big_numbers.php';

    private ?string $old = null;

    private ?string $backup = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL');
        }
        // the migration's DDL ends any transaction: this class commits, and tearDown drops its own scratch tables
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }

    protected function tearDown(): void
    {
        foreach ([$this->old, $this->backup] as $scratch) {
            if ($scratch !== null) {
                Schema::dropIfExists($scratch);
            }
        }
        parent::tearDown();
    }

    /** @return array{0: string, 1: string, 2: ?string} type, nullable, default */
    private function usd(): array
    {
        $r = DB::selectOne('SELECT COLUMN_TYPE t, IS_NULLABLE n, COLUMN_DEFAULT d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$this->old, 'usd']);

        return [strtolower((string) $r->t), (string) $r->n, $r->d === null ? null : trim((string) $r->d, "'")];
    }

    public function test_the_widening_keeps_not_null_the_default_and_every_figure_and_down_narrows_only_when_it_fits(): void
    {
        $this->old = 'f_agencies__qa_targets_old_' . bin2hex(random_bytes(3));
        $this->backup = 'f_agencies__qa_level_backup_' . bin2hex(random_bytes(3));
        DB::statement('CREATE TABLE `' . $this->old . '` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `usd` DECIMAL(8,2) NOT NULL DEFAULT 12.50)');
        DB::table($this->old)->insert([['usd' => '999999.99'], ['usd' => '0.00'], ['usd' => '70.05']]);

        $migration = require self::MIGRATION;
        $migration->widen($this->old, $this->backup);

        $this->assertSame(['decimal(12,2)', 'NO', '12.50'], $this->usd(), 'widened, NOT NULL and the default 12.50 kept');
        $this->assertSame(['999999.99', '0.00', '70.05'], DB::table($this->old)->orderBy('id')->pluck('usd')->map(fn ($v) => (string) $v)->all());
        $this->assertSame(['999999.99', '0.00', '70.05'], DB::table($this->backup)->orderBy('row_id')->pluck('usd')->all(), 'every figure kept in the backup');

        $migration->widen($this->old, $this->backup);
        $this->assertSame(3, DB::table($this->backup)->count(), 'a second run backs nothing up again');

        DB::table($this->old)->insert(['usd' => '1234567890.12']);
        DB::statement('INSERT INTO `' . $this->old . '` () VALUES ()');
        $this->assertSame('12.50', (string) DB::table($this->old)->orderByDesc('id')->value('usd'), 'a row written without a figure gets the default');

        $migration->narrow($this->old);
        $this->assertSame('decimal(12,2)', $this->usd()[0], 'a figure past DECIMAL(8,2) keeps the column wide');

        DB::table($this->old)->where('usd', '1234567890.12')->delete();
        $migration->narrow($this->old);
        $this->assertSame(['decimal(8,2)', 'NO', '12.50'], $this->usd(), 'down() narrows back with NOT NULL and the default');
    }
}
