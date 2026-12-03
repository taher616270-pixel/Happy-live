<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The 2025_09_07 migration changed rooms.type with ->change() and no default, so a room made without a type (the region's and the country's create form, a factory) failed
 * with "Field 'type' doesn't have a default". The default is audio again, and the repair does nothing to a database that has it.
 */
class RoomsTypeKeepsItsAudioDefaultTest extends TestCase
{
    private function default(): mixed
    {
        return DB::selectOne("SELECT /*+ MAX_EXECUTION_TIME(10000) */ COLUMN_DEFAULT AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'type'")->d;
    }

    private function repair(): void
    {
        (require base_path('Modules/VoiceRooms/Database/Migrations/2026_11_12_100000_give_rooms_type_its_audio_default_back.php'))->up();
    }

    public function test_a_rooms_table_without_the_default_gets_audio_back_and_a_second_run_changes_nothing(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('rooms')) {
            $this->markTestSkipped('needs the MySQL rooms table');
        }
        // the shape 2025_09_07_120332 left: VARCHAR(20), NOT NULL, no default
        DB::statement('ALTER TABLE `rooms` MODIFY `type` VARCHAR(20) COLLATE utf8mb4_unicode_ci NOT NULL');
        $this->assertContains($this->default(), [null, 'NULL'], 'the broken shape is really in place');

        $this->repair();
        $this->assertSame('audio', trim((string) $this->default(), "'"));

        $this->repair();
        $this->assertSame('audio', trim((string) $this->default(), "'"), 'a table that has the default is left as it is');

        $id = DB::table('rooms')->insertGetId(['uid' => 1, 'numid' => random_int(1000000, 9000000), 'room_name' => 'QA-TYPE-DEFAULT', 'room_status' => '1', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('audio', DB::table('rooms')->where('id', $id)->value('type'), 'a room made without a type is an audio room');
        DB::table('rooms')->where('id', $id)->delete();
    }
}
