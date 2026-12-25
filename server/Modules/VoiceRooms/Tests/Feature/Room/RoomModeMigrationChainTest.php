<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\Setting;
use Modules\VoiceRooms\Services\RoomModeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The four room-mode migrations as an install that has run none of them gets
 * them: in order, on one deploy. 220000 moves the 9-seat name/picture ONTO
 * mode 0 and 100000 moves it back to mode 3, so the final state is what
 * matters: the value on mode 3, nothing left on mode 0 or mode 4.
 */
class RoomModeMigrationChainTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\VoiceRooms\Tests\Support\RegistersRoomModes;

    private const CHAIN = [
        '2026_09_16_200000_drop_room_mode_names_written_by_the_panel_bug.php',
        '2026_09_16_210000_drop_the_game_room_mode_settings.php',
        '2026_09_16_220000_keep_one_name_and_picture_for_the_twin_room_modes.php',
        '2026_09_17_100000_move_the_nine_seat_mode_name_and_picture_off_the_live_stream.php',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('requires the MySQL test database');
        }
        if (!Schema::hasTable('settings')) {
            $this->fail('required table `settings` missing');
        }

        DB::table('settings')->where('key', 'like', 'room\_mode\_%')->delete();
        Cache::flush();
    }

    /** @param array<string,string> $rows */
    private function seedRows(array $rows): void
    {
        foreach ($rows as $key => $value) {
            DB::table('settings')->insert(['key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function runChain(): void
    {
        foreach (self::CHAIN as $file) {
            (require self::migration($file))->up();
        }
    }

    /** @return array<string,string> */
    private function roomModeRows(): array
    {
        return DB::table('settings')->where('key', 'like', 'room\_mode\_%')->orderBy('key')->pluck('value', 'key')->all();
    }

    private function assertNoMode0Or4Rows(): void
    {
        foreach (array_keys($this->roomModeRows()) as $key) {
            $this->assertDoesNotMatchRegularExpression('/^room_mode_(name_|image_)?[04]$/', $key, "{$key} survived the chain");
        }
    }

    /** An install before 200000, with the live switch closed. */
    #[\PHPUnit\Framework\Attributes\Group('needs:GamesUtd')]
    #[\PHPUnit\Framework\Attributes\Group('needs:RoomMode8')]
    public function test_a_demo_shaped_install_ends_with_the_owners_name_and_picture_on_mode_3(): void
    {
        $this->seedRows([
            'room_mode_0' => '0', 'room_mode_4' => '1', 'room_mode_5' => '0',
            'room_mode_name_0' => 'Mod 9', 'room_mode_image_0' => 'images/mode-9.jpg',
            'room_mode_name_3' => 'topCenter', 'room_mode_name_4' => 'game',
            'room_mode_name_5' => 'cinema', 'room_mode_name_1' => 'Party',
        ]);
        $this->assertSame('topCenter', RoomModeService::customName(3)); // warm meta()

        $this->runChain();

        $this->assertSame([
            'room_mode_5' => '0',
            'room_mode_image_3' => 'images/mode-9.jpg',
            'room_mode_name_1' => 'Party',
            'room_mode_name_3' => 'Mod 9',
        ], $this->roomModeRows());

        // No manual cache flush: the chain has to have cleared what it changed.
        $published = collect(RoomModeService::catalogue())->keyBy('id');
        $this->assertSame('Mod 9', $published[3]['name']);
        $this->assertSame(getImagePath('images/mode-9.jpg'), $published[3]['image']);
        $this->assertFalse($published->has(0));
        $this->assertFalse($published->has(4));
        $this->assertNull(getSettingCash('room_mode_4'));
    }

    /** An install whose 9-seat name/picture only ever lived on mode 3: out to 0 and back again. */
    #[\PHPUnit\Framework\Attributes\Group('needs:GamesUtd')]
    #[\PHPUnit\Framework\Attributes\Group('needs:RoomMode8')]
    public function test_an_audio_only_value_survives_the_round_trip(): void
    {
        $this->seedRows(['room_mode_name_3' => 'Nine', 'room_mode_image_3' => 'images/nine.png']);

        $this->runChain();

        $this->assertSame(['room_mode_image_3' => 'images/nine.png', 'room_mode_name_3' => 'Nine'], $this->roomModeRows());
    }

    /** Both twins set: 220000 keeps the one the panel showed (0's), and 100000 lands it on 3. */
    #[\PHPUnit\Framework\Attributes\Group('needs:GamesUtd')]
    #[\PHPUnit\Framework\Attributes\Group('needs:RoomMode8')]
    public function test_when_both_twins_had_a_value_the_panels_one_wins(): void
    {
        $this->seedRows([
            'room_mode_name_0' => 'Live name', 'room_mode_name_3' => 'Audio name',
            'room_mode_image_0' => 'images/live.png', 'room_mode_image_3' => 'images/audio.png',
        ]);

        $this->runChain();

        $this->assertSame(['room_mode_image_3' => 'images/live.png', 'room_mode_name_3' => 'Live name'], $this->roomModeRows());
        $this->assertNoMode0Or4Rows();
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:GamesUtd')]
    #[\PHPUnit\Framework\Attributes\Group('needs:RoomMode8')]
    public function test_an_install_with_no_rows_gains_none(): void
    {
        $this->runChain();

        $this->assertSame([], $this->roomModeRows());
    }

    /** Where the chain already ran, running it again changes nothing. */
    #[\PHPUnit\Framework\Attributes\Group('needs:GamesUtd')]
    #[\PHPUnit\Framework\Attributes\Group('needs:RoomMode8')]
    public function test_a_second_run_changes_nothing(): void
    {
        $this->seedRows([
            'room_mode_0' => '1', 'room_mode_name_0' => 'Mod 9', 'room_mode_name_3' => '',
            'room_mode_1' => '0', 'room_mode_2' => '0', 'room_mode_3' => '0', 'room_mode_6' => '0',
            'room_mode_7' => '0', 'room_mode_8' => '0', 'room_mode_9' => '0',
        ]);

        $this->runChain();
        $after = $this->roomModeRows();
        $this->runChain();

        $this->assertSame($after, $this->roomModeRows());
        $this->assertSame('1', $after['room_mode_3'], 'mode 0 was the last open layout, so 3 had to reopen');
        $this->assertSame('Mod 9', $after['room_mode_name_3']);
        $this->assertNoMode0Or4Rows();
    }

    /** The frozen cache key is the one the service really uses. */
    #[\PHPUnit\Framework\Attributes\Group('needs:GamesUtd')]
    public function test_the_frozen_meta_cache_key_is_still_the_services(): void
    {
        $this->seedRows(['room_mode_name_4' => 'game']);
        RoomModeService::meta();
        $this->assertTrue(Cache::has('room_modes_meta'));

        (require self::migration(self::CHAIN[1]))->up();

        $this->assertFalse(Cache::has('room_modes_meta'));
    }

    /** Setting rows written through the model are what the chain sees too. */
    #[\PHPUnit\Framework\Attributes\Group('needs:GamesUtd')]
    #[\PHPUnit\Framework\Attributes\Group('needs:RoomMode8')]
    public function test_rows_written_by_the_panel_model_are_moved(): void
    {
        Setting::updateOrCreate(['key' => 'room_mode_name_0'], ['value' => 'Mod 9']);

        $this->runChain();

        $this->assertSame(['room_mode_name_3' => 'Mod 9'], $this->roomModeRows());
    }

    /** A migration by name: still in database/migrations, or moved into the module that owns it (same name, same bytes). */
    private static function migration(string $name): string
    {
        $candidates = array_merge([base_path('database/migrations/' . $name)], glob(base_path('Modules/*/Database/Migrations/' . $name)) ?: []);
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }
        throw new \RuntimeException("migration {$name} not found");
    }
}
