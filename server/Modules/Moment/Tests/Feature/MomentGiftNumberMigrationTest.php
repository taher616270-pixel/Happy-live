<?php

declare(strict_types=1);

namespace Modules\Moment\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 2026_11_17_100000 widens moment_user_gifts.num from INT to BIGINT: the rows are copied (id, num) into f_moments__gift_num_backup_20261117 first,
 * the values and the column's signedness and lack of a default stay, and running it again changes nothing. DDL commits in MySQL, so this test puts
 * the old shape back, and leaves the wide one, by itself instead of rolling back.
 */
final class MomentGiftNumberMigrationTest extends TestCase
{
    private const BACKUP = 'f_moments__gift_num_backup_20261117';

    private const FILE = 'Modules/Moment/Database/Migrations/2026_11_17_100000_widen_moment_gift_number_to_bigint.php';

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('moment_user_gifts')) {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Schema::dropIfExists(self::BACKUP);
    }

    protected function tearDown(): void
    {
        if (DB::connection()->getDriverName() === 'mysql' && Schema::hasTable('moment_user_gifts')) {
            DB::table('moment')->where('description', 'like', 'QA-BIGNUM-%')->delete();
            DB::table('users')->where('name', 'like', 'QA-BIGNUM-%')->delete();
            Schema::dropIfExists(self::BACKUP);
            DB::statement('ALTER TABLE `moment_user_gifts` MODIFY `num` BIGINT NOT NULL');
        }
        parent::tearDown();
    }

    private function migration(): object
    {
        return require base_path(self::FILE);
    }

    private function column(): object
    {
        return DB::selectOne("SELECT DATA_TYPE t, COLUMN_TYPE ct, IS_NULLABLE n, COLUMN_DEFAULT d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'moment_user_gifts' AND COLUMN_NAME = 'num'");
    }

    /** the shape every server had before: an INT, with one gift row of 2,000,000,000 */
    private function oldShapeWithARow(): int
    {
        DB::statement('ALTER TABLE `moment_user_gifts` MODIFY `num` INT NOT NULL');
        $author = User::factory()->create(['name' => 'QA-BIGNUM-A']);
        $momentId = (int) DB::table('moment')->insertGetId(['user_id' => $author->id, 'description' => 'QA-BIGNUM-M', 'created_at' => now(), 'updated_at' => now()]);
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        try {
            return (int) DB::table('moment_user_gifts')->insertGetId(['moment_id' => $momentId, 'user_id' => $author->id, 'gift_id' => 987654, 'num' => 2_000_000_000, 'created_at' => now(), 'updated_at' => now()]);
        } finally {
            \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();
        }
    }

    public function test_the_old_int_is_copied_then_widened_and_every_value_is_kept(): void
    {
        $rowId = $this->oldShapeWithARow();
        $this->assertSame('int', strtolower($this->column()->t), 'the test starts from the old shape');

        $this->migration()->up();

        $column = $this->column();
        $this->assertSame('bigint', strtolower($column->t));
        $this->assertStringNotContainsString('unsigned', strtolower($column->ct), 'it stays signed, as it was');
        $this->assertSame('NO', $column->n);
        $this->assertNull($column->d);
        $this->assertTrue(Schema::hasTable(self::BACKUP));
        $this->assertSame(2_000_000_000, (int) DB::table(self::BACKUP)->where('id', $rowId)->value('num'), 'the backup holds the value as it was');
        $this->assertSame(DB::table('moment_user_gifts')->count(), DB::table(self::BACKUP)->count(), 'the backup holds every row');
        $this->assertSame(2_000_000_000, (int) DB::table('moment_user_gifts')->where('id', $rowId)->value('num'));

        DB::table('moment_user_gifts')->where('id', $rowId)->update(['num' => 100_000_000_000]);
        $this->assertSame(100_000_000_000, (int) DB::table('moment_user_gifts')->where('id', $rowId)->value('num'), 'the column now holds more than an int');
    }

    public function test_running_it_twice_changes_nothing(): void
    {
        $rowId = $this->oldShapeWithARow();
        $this->migration()->up();
        $backed = DB::table(self::BACKUP)->count();
        DB::table(self::BACKUP)->where('id', $rowId)->update(['num' => 7]); // a mark: a second copy would overwrite or fail on it
        DB::table('moment_user_gifts')->where('id', $rowId)->update(['num' => 5_000_000_000]);

        $this->migration()->up();

        $this->assertSame('bigint', strtolower($this->column()->t));
        $this->assertSame($backed, DB::table(self::BACKUP)->count());
        $this->assertSame(7, (int) DB::table(self::BACKUP)->where('id', $rowId)->value('num'), 'the backup is not taken again');
        $this->assertSame(5_000_000_000, (int) DB::table('moment_user_gifts')->where('id', $rowId)->value('num'), 'the rows are not touched');
    }

    public function test_down_leaves_the_wide_column_as_it_is(): void
    {
        $rowId = $this->oldShapeWithARow();
        $this->migration()->up();
        DB::table('moment_user_gifts')->where('id', $rowId)->update(['num' => 100_000_000_000]);

        $this->migration()->down();

        $this->assertSame('bigint', strtolower($this->column()->t));
        $this->assertSame(100_000_000_000, (int) DB::table('moment_user_gifts')->where('id', $rowId)->value('num'));
    }

    public function test_an_empty_table_is_widened_without_a_backup(): void
    {
        DB::statement('ALTER TABLE `moment_user_gifts` MODIFY `num` INT NOT NULL');
        $held = DB::table('moment_user_gifts')->count();
        if ($held > 0) {
            $this->markTestSkipped('the test database holds gift rows');
        }

        $this->migration()->up();

        $this->assertSame('bigint', strtolower($this->column()->t));
        $this->assertFalse(Schema::hasTable(self::BACKUP));
    }
}
