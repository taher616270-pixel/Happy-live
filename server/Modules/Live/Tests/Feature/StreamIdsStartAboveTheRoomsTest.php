<?php

declare(strict_types=1);

namespace Modules\Live\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The next stream id starts a million above the highest id of the rooms and the streams, so a stream and a room never share an id (the gift sources and
 * the engine look a target up by it). The migration alone does it: a server that never ran live:copy-streams is covered.
 */
final class StreamIdsStartAboveTheRoomsTest extends TestCase
{
    private function autoIncrement(): int
    {
        // MySQL 8 serves information_schema.TABLES from a cache that lives a day (information_schema_stats_expiry), so the number read right after an ALTER
        // is the one from before it; MariaDB has no such variable
        try {
            DB::statement('SET SESSION information_schema_stats_expiry = 0');
        } catch (\Throwable) {
        }

        return (int) DB::table('information_schema.TABLES')->where('TABLE_SCHEMA', DB::raw('DATABASE()'))->where('TABLE_NAME', 'f_live__streams')->value('AUTO_INCREMENT');
    }

    /**
     * The state, not the migration: gift_logs.room_id holds a stream's id for a gift sent to a stream and a room's id for a gift sent to a room, with no column
     * that tells which (the kind is only the word on the receivers' diamond line), so the stream's profile and the gifts of a room read the same number space.
     * What keeps them apart is that no stream shares an id with a room. If the next stream id ever falls into the rooms' range, or a stream sits on the id of an
     * audio room, the gifts of the two mix: this test is the alarm.
     */
    public function test_the_gap_between_the_streams_ids_and_the_rooms_ids_holds_on_this_server(): void
    {
        $this->assertGreaterThan((int) DB::table('rooms')->max('id'), $this->autoIncrement(), 'the next stream id is above every room id');
        $this->assertGreaterThan((int) DB::table('f_live__streams')->max('id'), $this->autoIncrement(), 'and above every stream id');

        $shared = DB::table('f_live__streams')->join('rooms', 'rooms.id', '=', 'f_live__streams.id')->where('rooms.type', '!=', 'live')->count();
        $this->assertSame(0, $shared, 'a stream never sits on the id of a room that is not a live room (the ones copied from a live room keep its id on purpose)');
    }

    public function test_the_migration_lifts_the_next_stream_id_above_every_room(): void
    {
        DB::statement('ALTER TABLE f_live__streams AUTO_INCREMENT = ' . ((int) DB::table('f_live__streams')->max('id') + 1));
        $highest = max((int) DB::table('rooms')->max('id'), (int) DB::table('f_live__streams')->max('id'));
        $this->assertLessThan($highest + 1000000, $this->autoIncrement(), 'the fixture starts low');

        $migration = require base_path('Modules/Live/Database/Migrations/2026_10_27_150000_start_stream_ids_above_the_rooms.php');
        $migration->up();

        $this->assertGreaterThanOrEqual($highest + 1000000, $this->autoIncrement());

        $lifted = $this->autoIncrement();
        $migration->up();
        $this->assertSame($lifted, $this->autoIncrement(), 'a second run changes nothing');
    }
}
