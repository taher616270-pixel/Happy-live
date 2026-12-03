<?php

declare(strict_types=1);

namespace Modules\Moment\Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 2026_10_21_100000 drops moment.comment_num / like_num (nothing writes them) after copying any row that holds a value to
 * moment_dead_columns_backup_20261021; 2026_10_21_100100 drops the key moment_user_gifts.gift_id had into the gifts table. Both are safe to
 * run twice. DDL commits in MySQL, so this test cleans up after itself instead of rolling back.
 */
final class MomentDeadColumnsAndGiftKeyMigrationsTest extends TestCase
{
    use \Modules\Moment\Tests\Support\RequiresFeatures;

    private const BACKUP = 'moment_dead_columns_backup_20261021';

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Schema::dropIfExists(self::BACKUP);
    }

    protected function tearDown(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            Schema::dropIfExists(self::BACKUP);
            DB::table('moment')->where('description', 'like', 'QA-DEAD-%')->delete();
            DB::table('users')->where('name', 'like', 'QA-DEAD-%')->delete();
        }
        parent::tearDown();
    }

    private function migration(string $file): object
    {
        return require base_path('Modules/Moment/Database/Migrations/' . $file);
    }

    private function restoreColumns(): void
    {
        foreach (['comment_num', 'like_num'] as $column) {
            if (! Schema::hasColumn('moment', $column)) {
                Schema::table('moment', fn (Blueprint $t) => $t->integer($column)->default(0));
            }
        }
    }

    public function test_the_columns_are_gone_and_a_row_that_held_a_value_is_copied_first(): void
    {
        $this->restoreColumns();
        $author = User::factory()->create(['name' => 'QA-DEAD-A']);
        $held = DB::table('moment')->insertGetId(['user_id' => $author->id, 'description' => 'QA-DEAD-held', 'comment_num' => 4, 'like_num' => 9, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('moment')->insert(['user_id' => $author->id, 'description' => 'QA-DEAD-zero', 'created_at' => now(), 'updated_at' => now()]);
        $backedUpBefore = (int) DB::table('moment')->where(fn ($q) => $q->where('comment_num', '<>', 0)->orWhere('like_num', '<>', 0))->count();

        $migration = $this->migration('2026_10_21_100000_drop_the_dead_moment_counter_columns.php');
        $migration->up();
        $migration->up();

        $this->assertFalse(Schema::hasColumn('moment', 'comment_num'));
        $this->assertFalse(Schema::hasColumn('moment', 'like_num'));
        $backup = DB::table(self::BACKUP)->where('id', $held)->first();
        $this->assertSame([4, 9], [(int) $backup->comment_num, (int) $backup->like_num]);
        $this->assertSame($backedUpBefore, DB::table(self::BACKUP)->count(), 'only rows that held a value are copied');

        $migration->down();
        $this->assertSame([4, 9], [
            (int) DB::table('moment')->where('id', $held)->value('comment_num'),
            (int) DB::table('moment')->where('id', $held)->value('like_num'),
        ], 'down() puts the values back');
    }

    public function test_the_columns_stay_when_the_copy_cannot_be_made(): void
    {
        $this->restoreColumns();
        $author = User::factory()->create(['name' => 'QA-DEAD-B']);
        DB::table('moment')->insert(['user_id' => $author->id, 'description' => 'QA-DEAD-held2', 'comment_num' => 1, 'like_num' => 0, 'created_at' => now(), 'updated_at' => now()]);
        // a backup table that does not match what is held: the migration must not drop what it could not keep
        DB::statement('CREATE TABLE `' . self::BACKUP . '` (`id` BIGINT, `comment_num` INT, `like_num` INT)');

        try {
            $this->migration('2026_10_21_100000_drop_the_dead_moment_counter_columns.php')->up();
            $this->fail('a copy that cannot be checked must fail the migration, not record it as done');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString(self::BACKUP, $e->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('moment', 'comment_num'));
        $this->assertTrue(Schema::hasColumn('moment', 'like_num'));
    }

    public function test_the_gift_key_goes_and_the_rows_stay(): void
    {
        $this->requireFeatures('Gifts');
        // an older server still has the key: put it back first so the migration has something to drop
        $hasKey = fn () => collect(Schema::getForeignKeys('moment_user_gifts'))->contains(fn ($k) => $k['columns'] === ['gift_id']);
        if (! $hasKey()) {
            Schema::table('moment_user_gifts', fn (Blueprint $t) => $t->foreign('gift_id')->references('id')->on('gifts')->onDelete('cascade'));
        }
        $this->assertTrue($hasKey(), 'the test needs the old key to start from');

        $migration = $this->migration('2026_10_21_100100_drop_the_gifts_key_from_moment_user_gifts.php');
        $migration->up();
        $migration->up();

        foreach (Schema::getForeignKeys('moment_user_gifts') as $key) {
            $this->assertNotSame(['gift_id'], $key['columns']);
        }
        $this->assertTrue(Schema::hasColumn('moment_user_gifts', 'gift_id'), 'the column stays, only the key goes');
        $this->assertTrue(
            collect(Schema::getForeignKeys('moment_user_gifts'))->contains(fn ($k) => $k['columns'] === ['moment_id']),
            'the key into the moment table is untouched'
        );
    }
}
