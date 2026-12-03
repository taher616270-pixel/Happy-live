<?php

namespace Modules\VoiceRooms\Tests\Feature\Rooms;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\VoiceRooms\Entities\Room;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner's rule (11-16): an amount holds 9e15. A buyer who sets $1 = 50,000,000 coins passes an int with one gift, so a room's exp, its game
 * coins and the price of a private message are BIGINT (the settings limit is held by RoomAmountsBackupAndSettingsTest through the panel).
 */
final class RoomAmountsHoldBigNumbersTest extends RegressionTestCase
{
    private const HUNDRED_BILLION = 100_000_000_000;

    public function test_a_room_keeps_a_hundred_billion_of_exp_and_game_coins(): void
    {
        $owner = $this->makeUser();
        $room = Room::create([
            'uid' => $owner->id, 'numid' => \Modules\VoiceRooms\Helpers\RoomHelper::generateUniqueNumid(), 'room_name' => 'BIG-' . uniqid(),
            'room_status' => 1, 'type' => 'audio', 'room_type' => '', 'pin' => 1,
        ]);
        DB::table('rooms')->where('id', $room->id)->update(['exp' => self::HUNDRED_BILLION, 'total_game_coins' => self::HUNDRED_BILLION]);

        $row = DB::table('rooms')->where('id', $room->id)->first(['exp', 'total_game_coins']);

        $this->assertSame(self::HUNDRED_BILLION, (int) $row->exp);
        $this->assertSame(self::HUNDRED_BILLION, (int) $row->total_game_coins);
    }

    public function test_the_amount_columns_are_bigint(): void
    {
        foreach ([['rooms', 'exp'], ['rooms', 'total_game_coins'], ['room_private_messages', 'price']] as [$table, $column]) {
            $this->assertTrue(Schema::hasColumn($table, $column), "{$table}.{$column}");
            $type = DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())->where('table_name', $table)->where('column_name', $column)->value('data_type');
            $this->assertSame('bigint', strtolower((string) $type), "{$table}.{$column} must hold 9e15");
        }
    }
}
