<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The three guards of the migration that drops the old catalogue column: a copy that is not equal stops the drop, a
 * table without screen_mode is left alone, and a table that cannot drop instantly falls back to the plain drop.
 */
final class GamesDropOldScreenFlagGuardsTest extends TestCase
{
    private const FILE = '2026_11_06_220000_all_games_drops_the_old_screen_flag_column';

    private const BACKUP = 'f_games__screen_flag_backup_20261106';

    private const NAMES = ['guard-screen-a', 'guard-screen-b', 'guard-screen-c'];

    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists(self::BACKUP);
    }

    protected function tearDown(): void
    {
        DB::statement('ALTER TABLE all_games ROW_FORMAT=DYNAMIC');
        DB::table('all_games')->whereIn('name', self::NAMES)->delete();
        if (Schema::hasColumn('all_games', 'in_room')) {
            Schema::table('all_games', fn ($t) => $t->dropColumn('in_room'));
        }
        if (! Schema::hasColumn('all_games', 'screen_mode')) {
            Schema::table('all_games', fn ($t) => $t->integer('screen_mode')->default(0));
        }
        Schema::dropIfExists(self::BACKUP);
        parent::tearDown();
    }

    private function drop(): object
    {
        return require base_path('Modules/GamesUtd/Database/Migrations/' . self::FILE . '.php');
    }

    /** A database that holds both columns, the values copied: a=0, b=1, c=2 in each. */
    private function bothColumns(): void
    {
        if (! Schema::hasColumn('all_games', 'screen_mode')) {
            Schema::table('all_games', fn ($t) => $t->integer('screen_mode')->default(0));
        }
        if (! Schema::hasColumn('all_games', 'in_room')) {
            Schema::table('all_games', fn ($t) => $t->integer('in_room')->default(0));
        }
        foreach ([0, 1, 2] as $i => $mode) {
            DB::table('all_games')->insert(['name' => self::NAMES[$i], 'name_en' => self::NAMES[$i], 'is_enable' => 1, 'type' => 0, 'url' => 'https://games.invalid/x', 'in_room' => $mode, 'screen_mode' => $mode]);
        }
    }

    private function gameId(string $name): int
    {
        return (int) DB::table('all_games')->where('name', $name)->value('id');
    }

    public function test_a_copy_that_is_not_equal_stops_the_drop(): void
    {
        $this->bothColumns();
        $b = $this->gameId('guard-screen-b');
        $c = $this->gameId('guard-screen-c');
        Schema::create(self::BACKUP, function ($table) {
            $table->unsignedBigInteger('id')->primary();
            $table->integer('in_room')->default(0);
        });
        DB::table(self::BACKUP)->insert(['id' => $b, 'in_room' => 9]);
        Log::spy();

        $this->drop()->up();

        Log::shouldHaveReceived('error')->once();
        $this->assertTrue(Schema::hasColumn('all_games', 'in_room'), 'a copy that does not equal the column is never followed by the drop');
        $this->assertSame(1, (int) DB::table('all_games')->where('id', $b)->value('in_room'));
        $this->assertSame(2, (int) DB::table('all_games')->where('id', $c)->value('in_room'));
    }

    public function test_a_table_without_screen_mode_keeps_the_old_column_and_copies_nothing(): void
    {
        $this->bothColumns();
        Schema::table('all_games', fn ($t) => $t->dropColumn('screen_mode'));
        Log::spy();

        $this->drop()->up();

        Log::shouldHaveReceived('error')->once();
        $this->assertTrue(Schema::hasColumn('all_games', 'in_room'), 'with no screen_mode the old column holds the only copy of the values');
        $this->assertFalse(Schema::hasTable(self::BACKUP));
    }

    public function test_a_table_that_cannot_drop_instantly_falls_back_to_the_plain_drop_and_keeps_the_values(): void
    {
        $this->bothColumns();
        $b = $this->gameId('guard-screen-b');
        DB::statement('ALTER TABLE all_games ROW_FORMAT=COMPRESSED');
        try {
            DB::statement('ALTER TABLE all_games DROP COLUMN `in_room`, ALGORITHM=INSTANT');
            $this->markTestSkipped('this server drops a column of a compressed table instantly, so there is nothing to fall back from');
        } catch (QueryException $e) {
            $this->assertSame(1845, (int) $e->errorInfo[1]);
        }

        $this->drop()->up();

        $this->assertFalse(Schema::hasColumn('all_games', 'in_room'));
        $this->assertSame(1, (int) DB::table(self::BACKUP)->where('id', $b)->value('in_room'));
    }

    private function isFallbackError(int $code, string $driverMessage): bool
    {
        $pdo = new \PDOException($driverMessage);
        $pdo->errorInfo = ['HY000', $code, $driverMessage];
        $error = new QueryException('mysql', 'ALTER TABLE `all_games` DROP COLUMN `in_room`, ALGORITHM=INSTANT', [], $pdo);
        $migration = $this->drop();

        return (new \ReflectionMethod($migration, 'algorithmIsNotSupported'))->invoke($migration, $error);
    }

    public function test_only_an_error_that_names_instant_turns_into_the_plain_drop(): void
    {
        $this->assertTrue($this->isFallbackError(1845, 'ALGORITHM=INSTANT is not supported for this operation. Try ALGORITHM=COPY/INPLACE'));
        $this->assertTrue($this->isFallbackError(1064, "You have an error in your SQL syntax; check the manual near 'INSTANT' at line 1"));
    }

    public function test_an_error_that_has_nothing_to_do_with_instant_is_thrown_again(): void
    {
        $this->assertFalse($this->isFallbackError(1845, 'Cannot drop column needed in a foreign key constraint'));
        $this->assertFalse($this->isFallbackError(1064, 'You have an error in your SQL syntax near foo'));
        $this->assertFalse($this->isFallbackError(1146, 'Table all_games does not exist, INSTANT'));
        $this->assertFalse($this->isFallbackError(1205, 'Lock wait timeout exceeded'));
    }
}
