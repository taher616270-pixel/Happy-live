<?php

namespace Modules\Live\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * users.win_streak (written after every team PK match, read by nothing) and task_streams.mix_id (never written, never read) are gone;
 * a server that still holds values in them keeps a copy. The test adds the columns back to play a server that has them, so it
 * commits (DDL does) and cleans up after itself instead of leaning on a rolled-back transaction.
 */
class LiveTeamPkDeadColumnsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
    }

    public function test_the_columns_are_not_part_of_the_schema(): void
    {
        $this->assertFalse(Schema::hasColumn('users', 'win_streak'));
        $this->assertFalse(Schema::hasColumn('task_streams', 'mix_id'));
    }

    /** the team PK tables belong to its add-on: a server without them runs the migration and nothing changes (no error, no column made up) */
    public function test_a_server_without_the_team_pk_tables_is_left_as_it_is(): void
    {
        if (Schema::hasTable('task_streams')) {
            $this->assertTrue(true, 'this server has the add-on: the next test plays the migration on its tables');

            return;
        }

        $before = Schema::getColumnListing('users');
        (require base_path('Modules/TaskStream/Database/Migrations/2026_10_21_100000_drop_the_dead_team_pk_columns.php'))->up();

        $this->assertSame($before, Schema::getColumnListing('users'));
        $this->assertFalse(Schema::hasTable('task_streams'));
    }

    public function test_a_server_that_holds_values_keeps_a_copy_of_them(): void
    {
        if (! Schema::hasTable('task_streams')) {
            $this->assertFalse(Schema::hasTable('task_stream_rooms'), 'no team PK add-on here: its tables are absent together; the previous test covers this server');

            return;
        }

        $user = User::factory()->create();
        $roomId = null;
        $streamId = null;
        DB::statement('ALTER TABLE users ADD COLUMN win_streak INT NOT NULL DEFAULT 0');
        DB::statement('ALTER TABLE task_streams ADD COLUMN mix_id VARCHAR(255) NULL');
        try {
            DB::table('users')->where('id', $user->id)->update(['win_streak' => 7]);
            $roomId = (int) DB::table('rooms')->insertGetId([
                'uid' => $user->id, 'numid' => random_int(1000000, 9000000), 'room_name' => 'qa-' . uniqid(),
                'room_status' => 1, 'room_class' => 1, 'room_type' => 1, 'room_cover' => 'room/qa.png',
                'room_description' => 'QA', 'room_welcome' => 'QA', 'muted_users' => '[]', 'type' => 'live',
                'is_live' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $streamId = (int) DB::table('task_streams')->insertGetId(['room_id' => $roomId, 'mix_id' => 'mix-1', 'created_at' => now(), 'updated_at' => now()]);

            (require base_path('Modules/TaskStream/Database/Migrations/2026_10_21_100000_drop_the_dead_team_pk_columns.php'))->up();

            $this->assertFalse(Schema::hasColumn('users', 'win_streak'));
            $this->assertFalse(Schema::hasColumn('task_streams', 'mix_id'));
            $this->assertEquals(7, DB::table('users_win_streak_backup_20261021')->where('id', $user->id)->value('win_streak'));
            $this->assertSame('mix-1', DB::table('task_streams_mix_id_backup_20261021')->where('id', $streamId)->value('mix_id'));
            $this->assertSame(1, DB::table('users_win_streak_backup_20261021')->count(), 'only the rows that held a value are copied');
        } finally {
            foreach (['users' => 'win_streak', 'task_streams' => 'mix_id'] as $table => $column) {
                if (Schema::hasColumn($table, $column)) {
                    DB::statement("ALTER TABLE {$table} DROP COLUMN {$column}");
                }
            }
            Schema::dropIfExists('users_win_streak_backup_20261021');
            Schema::dropIfExists('task_streams_mix_id_backup_20261021');
            if ($streamId) {
                DB::table('task_streams')->where('id', $streamId)->delete();
            }
            if ($roomId) {
                DB::table('rooms')->where('id', $roomId)->delete();
            }
            DB::table('users')->where('id', $user->id)->delete();
        }
    }

    public function test_a_server_that_holds_nothing_gets_no_backup_table(): void
    {
        DB::statement('ALTER TABLE users ADD COLUMN win_streak INT NOT NULL DEFAULT 0');
        try {
            (require base_path('Modules/TaskStream/Database/Migrations/2026_10_21_100000_drop_the_dead_team_pk_columns.php'))->up();

            $this->assertFalse(Schema::hasColumn('users', 'win_streak'));
            $this->assertFalse(Schema::hasTable('users_win_streak_backup_20261021'));
        } finally {
            if (Schema::hasColumn('users', 'win_streak')) {
                DB::statement('ALTER TABLE users DROP COLUMN win_streak');
            }
        }
    }
}
