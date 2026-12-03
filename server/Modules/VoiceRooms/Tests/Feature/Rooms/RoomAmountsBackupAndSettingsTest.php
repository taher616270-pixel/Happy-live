<?php

namespace Modules\VoiceRooms\Tests\Feature\Rooms;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Helpers\RoomHelper;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner's rule (11-16, "backup first"): the widening migration copies the rows that exist into its backup tables before it changes a column, the
 * columns keep their nullability and default, and the room settings stop at exactly 9e15 (saved through the panel, not read off a constant).
 */
final class RoomAmountsBackupAndSettingsTest extends RegressionTestCase
{
    private const HUNDRED_BILLION = 100_000_000_000;
    private const ROOMS_BACKUP = 'f_voice_rooms__room_amounts_backup_20261116';
    private const PRICE_BACKUP = 'f_voice_rooms__private_message_price_backup_20261116';

    private function column(string $table, string $column): object
    {
        return DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())->where('table_name', $table)->where('column_name', $column)
            ->first(["is_nullable as nullable", "column_default as dflt"]);
    }

    public function test_the_amount_columns_keep_their_nullability_and_default(): void
    {
        $this->assertSame('YES', $this->column('room_private_messages', 'price')->nullable, 'a message with no price stays valid');
        $this->assertSame('YES', $this->column('rooms', 'exp')->nullable);
        $this->assertSame('NO', $this->column('rooms', 'total_game_coins')->nullable);
        $this->assertSame('0', (string) $this->column('rooms', 'total_game_coins')->dflt);
    }

    public function test_the_migration_copies_the_rows_into_its_backup_tables_before_it_widens(): void
    {
        foreach ([self::ROOMS_BACKUP, self::PRICE_BACKUP] as $backup) {
            if (Schema::hasTable($backup) && DB::table($backup)->exists()) {
                $this->markTestSkipped("{$backup} holds a real backup on this database; the test does not drop it");
            }
        }
        $owner = $this->makeUser();
        $peer = $this->makeUser();
        $room = Room::create([
            'uid' => $owner->id, 'numid' => RoomHelper::generateUniqueNumid(), 'room_name' => 'BAK-' . uniqid(),
            'room_status' => 1, 'type' => 'audio', 'room_type' => '', 'pin' => 1,
        ]);
        DB::table('rooms')->where('id', $room->id)->update(['exp' => self::HUNDRED_BILLION, 'total_game_coins' => 12345]);
        $messageId = DB::table('room_private_messages')->insertGetId([
            'from_user_id' => $owner->id, 'to_user_id' => $peer->id, 'message' => 'x', 'price' => 777, 'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            Schema::dropIfExists(self::ROOMS_BACKUP);
            Schema::dropIfExists(self::PRICE_BACKUP);
            $migration = require base_path('Modules/VoiceRooms/Database/Migrations/2026_11_16_130000_widen_room_amounts_to_bigint.php');
            $migration->up();

            $copied = DB::table(self::ROOMS_BACKUP)->where('id', $room->id)->first();
            $this->assertNotNull($copied, 'the room was copied before the columns changed');
            $this->assertSame(self::HUNDRED_BILLION, (int) $copied->exp);
            $this->assertSame(12345, (int) $copied->total_game_coins);
            $this->assertSame(DB::table('rooms')->count(), DB::table(self::ROOMS_BACKUP)->count(), 'the backup holds every room');
            $this->assertSame(777, (int) DB::table(self::PRICE_BACKUP)->where('id', $messageId)->value('price'));
            $this->assertSame(DB::table('room_private_messages')->count(), DB::table(self::PRICE_BACKUP)->count());
            // and what the migration leaves behind keeps its nullability and default
            $this->assertSame('YES', $this->column('room_private_messages', 'price')->nullable, 'the migration keeps a message without a price valid');
            $this->assertSame('YES', $this->column('rooms', 'exp')->nullable);
            $this->assertSame('0', (string) $this->column('rooms', 'total_game_coins')->dflt);
        } finally {
            // the DDL above committed the rows: take back what this test planted
            DB::table('room_private_messages')->where('id', $messageId)->delete();
            DB::table('rooms')->where('id', $room->id)->delete();
            Schema::dropIfExists(self::ROOMS_BACKUP);
            Schema::dropIfExists(self::PRICE_BACKUP);
        }
    }

    private function save(array $data)
    {
        $this->app['auth']->forgetGuards();
        $id = DB::table('admin_users')->insertGetId(['email' => 'rs_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'rs', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return $this->actingAs(Admin::findOrFail($id), 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post('/admin/room-settings', $data + ['_token' => csrf_token()]);
    }

    private function stored(string $name): ?string
    {
        $v = DB::table('configs')->where('name', $name)->value('value');

        return $v ?? DB::table('settings')->where('key', $name)->value('value');
    }

    public static function amountKeys(): array
    {
        return [['paid_room_amount'], ['private_comment_price'], ['special_message_coin']];
    }

    /** @dataProvider amountKeys */
    public function test_exactly_nine_e_fifteen_is_saved_and_one_more_is_refused(string $key): void
    {
        $extra = $key === 'paid_room_amount' ? ['paid_room' => '1'] : [];

        $this->assertContains($this->save([$key => '9000000000000000'] + $extra)->getStatusCode(), [200, 302], $key);
        $this->assertSame('9000000000000000', $this->stored($key), "{$key} holds 9e15");

        foreach (['9000000000000001', '99999999999999999999'] as $over) {
            $this->assertSame(422, $this->save([$key => $over] + $extra)->getStatusCode(), "{$key} {$over} is refused");
        }
        $this->assertSame('9000000000000000', $this->stored($key), "{$key} keeps the last accepted value");
    }
}
