<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The duration column gets its default by SET DEFAULT: the column keeps its type and the values already in it. Run on a column that has
 * lost its default (so the migration has something to do), and without a wrapping transaction: ALTER commits in MySQL anyway.
 */
final class BannerDurationDefaultMigrationTest extends TestCase
{
    private const FILE = 'Modules/Banners/Database/migrations/2026_11_03_100000_give_the_banner_duration_column_its_default.php';

    /** @var list<int> */
    private array $rows = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The column default is a MySQL statement.');
        }
    }

    protected function tearDown(): void
    {
        if ($this->rows !== []) {
            DB::table('home_carousels')->whereIn('id', $this->rows)->delete();
        }
        (require base_path(self::FILE))->up();
        parent::tearDown();
    }

    /** @return array{type:string, default:?string, nullable:string} */
    private function column(): array
    {
        $c = DB::selectOne("SELECT COLUMN_TYPE t, COLUMN_DEFAULT d, IS_NULLABLE n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'home_carousels' AND COLUMN_NAME = 'input'");

        return ['type' => (string) $c->t, 'default' => $c->d === null ? null : (string) $c->d, 'nullable' => (string) $c->n];
    }

    public function test_it_sets_the_default_and_touches_neither_the_type_nor_the_values(): void
    {
        DB::statement('ALTER TABLE `home_carousels` ALTER COLUMN `input` DROP DEFAULT');
        $before = $this->column();
        $this->assertNull($before['default'], 'the test needs a column without its default');

        $kept = DB::table('home_carousels')->insertGetId(['img' => 'q.png', 'type' => 'normal', 'input' => 7.5, 'enable' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->rows[] = $kept;
        $values = DB::table('home_carousels')->orderBy('id')->pluck('input', 'id')->all();

        $migration = require base_path(self::FILE);
        $migration->up();
        $migration->up();

        $after = $this->column();
        $this->assertSame($before['type'], $after['type']);
        $this->assertSame($before['nullable'], $after['nullable']);
        $this->assertSame(0.0, (float) $after['default']);
        $this->assertSame($values, DB::table('home_carousels')->orderBy('id')->pluck('input', 'id')->all());

        $this->rows[] = DB::table('home_carousels')->insertGetId(['img' => 'q.png', 'type' => 'normal', 'enable' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(0.0, (float) DB::table('home_carousels')->where('id', end($this->rows))->value('input'));
    }
}
