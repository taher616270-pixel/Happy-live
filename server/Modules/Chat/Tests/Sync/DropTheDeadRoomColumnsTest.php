<?php

namespace Modules\Chat\Tests\Sync;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DropTheDeadRoomColumnsTest extends SyncTestCase
{
    private const FILE = '2026_11_20_000200_chat_messages_drop_two_dead_columns.php';

    private const BACKUP = 'f_chat__messages_dead_cols_backup_20261106';

    private function drop(): object
    {
        return $this->migration(self::FILE);
    }

    private function shape(array $columns, bool $withIndex = false): void
    {
        Schema::dropIfExists(self::BACKUP);
        foreach (['room_id', 'room_owner_id'] as $column) {
            if (Schema::hasColumn('chat_messages', $column)) {
                DB::statement('ALTER TABLE chat_messages DROP COLUMN `' . $column . '`');
            }
        }
        foreach ($columns as $column) {
            DB::statement('ALTER TABLE chat_messages ADD COLUMN `' . $column . '` BIGINT NULL');
        }
        if ($withIndex) {
            DB::statement('ALTER TABLE chat_messages ADD INDEX idx_dead_room (`room_id`, `room_owner_id`)');
        }
    }

    private function message(array $extra = []): int
    {
        DB::table('users')->insertOrIgnore(['id' => 1, 'name' => 'user1']);

        return DB::table('chat_messages')->insertGetId(array_merge(['user_id' => 1, 'message' => 'hi', 'created_at' => now(), 'updated_at' => now()], $extra));
    }

    private function indexNames(): array
    {
        return array_values(array_unique(array_map(fn ($r) => $r->Key_name, DB::select('SHOW INDEX FROM chat_messages'))));
    }

    public function test_a_table_with_values_keeps_them_in_the_backup_then_loses_the_columns_and_their_index(): void
    {
        $this->shape(['room_id', 'room_owner_id'], true);
        $a = $this->message(['room_id' => 7, 'room_owner_id' => 9]);
        $b = $this->message(['room_id' => 8]);
        $c = $this->message();

        $this->drop()->up();

        $this->assertFalse(Schema::hasColumn('chat_messages', 'room_id'));
        $this->assertFalse(Schema::hasColumn('chat_messages', 'room_owner_id'));
        $this->assertNotContains('idx_dead_room', $this->indexNames());
        $this->assertSame(3, DB::table('chat_messages')->count());
        $this->assertSame(2, DB::table(self::BACKUP)->count());
        $this->assertEquals(['room_id' => 7, 'room_owner_id' => 9], (array) DB::table(self::BACKUP)->where('id', $a)->first(['room_id', 'room_owner_id']));
        $this->assertEquals(['room_id' => 8, 'room_owner_id' => null], (array) DB::table(self::BACKUP)->where('id', $b)->first(['room_id', 'room_owner_id']));
        $this->assertNull(DB::table(self::BACKUP)->where('id', $c)->first());
    }

    public function test_columns_without_any_value_drop_without_a_backup(): void
    {
        $this->shape(['room_id', 'room_owner_id']);
        $this->message();

        $this->drop()->up();

        $this->assertFalse(Schema::hasColumn('chat_messages', 'room_id'));
        $this->assertFalse(Schema::hasTable(self::BACKUP));
    }

    public function test_a_table_without_the_columns_is_left_alone(): void
    {
        $this->shape([]);
        $this->message();
        $before = DB::selectOne('SHOW CREATE TABLE chat_messages');

        $this->drop()->up();

        $this->assertEquals($before, DB::selectOne('SHOW CREATE TABLE chat_messages'));
        $this->assertFalse(Schema::hasTable(self::BACKUP));
        $this->assertSame(1, DB::table('chat_messages')->count());
    }

    public function test_only_one_of_the_two_columns_present_is_enough(): void
    {
        $this->shape(['room_owner_id']);
        $id = $this->message(['room_owner_id' => 5]);

        $this->drop()->up();

        $this->assertFalse(Schema::hasColumn('chat_messages', 'room_owner_id'));
        $this->assertSame(5, (int) DB::table(self::BACKUP)->where('id', $id)->value('room_owner_id'));
    }

    public function test_two_runs_in_a_row_are_the_same_as_one(): void
    {
        $this->shape(['room_id', 'room_owner_id'], true);
        $this->message(['room_id' => 7, 'room_owner_id' => 9]);

        $this->drop()->up();
        $once = [DB::selectOne('SHOW CREATE TABLE chat_messages'), DB::table(self::BACKUP)->get()->all(), DB::table('chat_messages')->count()];
        $this->drop()->up();

        $this->assertEquals($once, [DB::selectOne('SHOW CREATE TABLE chat_messages'), DB::table(self::BACKUP)->get()->all(), DB::table('chat_messages')->count()]);
    }

    public function test_a_backup_that_does_not_hold_the_values_keeps_the_columns_warns_and_lets_the_migrate_go_on(): void
    {
        $this->shape(['room_id', 'room_owner_id']);
        $id = $this->message(['room_id' => 7, 'room_owner_id' => 9]);
        Schema::create(self::BACKUP, function ($table) {
            $table->unsignedBigInteger('id')->primary();
            $table->bigInteger('room_id')->nullable();
            $table->bigInteger('room_owner_id')->nullable();
        });
        DB::table(self::BACKUP)->insert(['id' => $id, 'room_id' => 1, 'room_owner_id' => 1]);
        \Illuminate\Support\Facades\Log::spy();

        $this->drop()->up();

        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->once();
        $this->assertTrue(Schema::hasColumn('chat_messages', 'room_id'));
        $this->assertTrue(Schema::hasColumn('chat_messages', 'room_owner_id'));
        $this->assertSame(7, (int) DB::table('chat_messages')->where('id', $id)->value('room_id'));
    }

    public function test_a_table_that_cannot_drop_instantly_falls_back_to_the_plain_drop_and_keeps_the_values(): void
    {
        $this->shape(['room_id', 'room_owner_id']);
        $id = $this->message(['room_id' => 7, 'room_owner_id' => 9]);
        DB::statement('ALTER TABLE chat_messages ROW_FORMAT=COMPRESSED');
        try {
            DB::statement('ALTER TABLE chat_messages DROP COLUMN `room_id`, ALGORITHM=INSTANT');
            $this->markTestSkipped('this server drops a column of a compressed table instantly, so there is nothing to fall back from');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertSame(1845, (int) $e->errorInfo[1]);
        }

        try {
            $this->drop()->up();
        } finally {
            DB::statement('ALTER TABLE chat_messages ROW_FORMAT=DYNAMIC');
        }

        $this->assertFalse(Schema::hasColumn('chat_messages', 'room_id'));
        $this->assertFalse(Schema::hasColumn('chat_messages', 'room_owner_id'));
        $this->assertSame(9, (int) DB::table(self::BACKUP)->where('id', $id)->value('room_owner_id'));
    }

    private function isFallbackError(int $code, string $driverMessage): bool
    {
        $sql = 'ALTER TABLE `chat_messages` DROP COLUMN `room_id`, ALGORITHM=INSTANT';
        $pdo = new \PDOException($driverMessage);
        $pdo->errorInfo = ['HY000', $code, $driverMessage];
        $error = new \Illuminate\Database\QueryException('mysql', $sql, [], $pdo);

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
        $this->assertFalse($this->isFallbackError(1845, 'Cannot drop column needed in a foreign key constraint'), 'the sql text of the exception always says INSTANT, only the driver message tells why');
        $this->assertFalse($this->isFallbackError(1064, 'You have an error in your SQL syntax near foo'));
        $this->assertFalse($this->isFallbackError(1146, 'Table chat_messages does not exist, INSTANT'));
        $this->assertFalse($this->isFallbackError(1205, 'Lock wait timeout exceeded'));
    }

    public function test_down_brings_the_two_empty_columns_back(): void
    {
        $this->shape(['room_id', 'room_owner_id']);
        $this->drop()->up();

        $this->drop()->down();

        $this->assertTrue(Schema::hasColumn('chat_messages', 'room_id'));
        $this->assertTrue(Schema::hasColumn('chat_messages', 'room_owner_id'));
    }

    public function test_the_migration_is_listed_so_the_installer_lets_it_drop(): void
    {
        $feature = json_decode(file_get_contents(module_path('Chat', 'feature.json')), true);

        $this->assertContains(self::FILE, $feature['slots']['data']['legacy_migrations']);
        $this->assertContains(self::BACKUP, $feature['slots']['data']['tables']);
        $this->assertNotNull(\App\Features\MigrationScanner::destructive(file_get_contents(module_path('Chat', 'Database/Migrations/' . self::FILE))), 'the scanner would refuse it without the list');
    }
}
