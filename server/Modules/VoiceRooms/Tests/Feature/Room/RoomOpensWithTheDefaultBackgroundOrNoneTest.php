<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\Config;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Http\Resources\Api\V1\EnterRoomCollection;
use Modules\VoiceRooms\Support\DefaultRoomBackground;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The background of a room that has none of its own is the rooms' own default: the picture the admin set in the rooms' settings,
 * else the one that ships with the rooms; the rooms read no catalogue and ask no add-on, so a room always opens with a picture.
 */
class RoomOpensWithTheDefaultBackgroundOrNoneTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        DefaultRoomBackground::forget();
    }

    private function background(): ?string
    {
        $room = (new Room())->forceFill(['id' => 987654321, 'mode' => '1']);

        return (new EnterRoomCollection($room))->getRoomBackground();
    }

    private function answer(?string $image): void
    {
        if ($image === null) {
            Config::where('name', 'default_room_background')->get()->each->delete();
        } else {
            Config::updateOrCreate(['name' => 'default_room_background'], ['value' => $image]);
        }
        Cache::forget('all_configs');
        DefaultRoomBackground::forget();
    }

    public function test_the_room_takes_the_default_the_feature_answers(): void
    {
        $this->answer('images/zz-default-background.png');

        $this->assertSame('images/zz-default-background.png', $this->background());
    }

    #[Group('needs:RoomBackgrounds')]
    public function test_no_default_set_means_the_picture_that_ships_with_the_rooms_even_when_an_old_catalogue_row_is_enabled(): void
    {
        DB::table('backgrounds')->insert(['img' => 'images/zz-old-catalogue-row.png', 'enable' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->answer(null);

        $this->assertSame(DefaultRoomBackground::shipped(), $this->background(), 'the rooms do not pick the first enabled catalogue row');
    }

    #[Group('needs:RoomBackgrounds')]
    public function test_an_empty_catalogue_and_no_default_still_answers_the_shipped_picture(): void
    {
        DB::table('backgrounds')->delete();
        $this->answer(null);

        $this->assertSame(DefaultRoomBackground::shipped(), $this->background());
    }

    private function backgroundOfMode(int $mode, array $attributes = []): ?string
    {
        $room = (new Room())->forceFill(['id' => 987654322, 'mode' => $mode] + $attributes);

        return (new EnterRoomCollection($room))->getRoomBackground();
    }

    public function test_the_default_layout_mode_3_wears_the_default_background_not_the_cinema_picture(): void
    {
        $this->answer('images/zz-default-background.png');
        request()->default_background = 'images/zz-default-background.png';

        $this->assertSame('images/zz-default-background.png', $this->backgroundOfMode(3));
        $this->assertNotSame(Room::CINEMA_IMAGE, $this->backgroundOfMode(3));
    }

    public function test_only_the_cinema_room_mode_5_gets_the_cinema_picture(): void
    {
        $this->answer('images/zz-default-background.png');
        request()->default_background = 'images/zz-default-background.png';

        $this->assertSame(Room::CINEMA_IMAGE, $this->backgroundOfMode(5));
        foreach ([1, 2, 6, 7, 9] as $mode) {
            $this->assertSame('images/zz-default-background.png', $this->backgroundOfMode($mode), "mode {$mode}");
        }
    }

    public function test_the_entrance_says_what_the_room_payload_says_pk_custom_and_mode_8_included(): void
    {
        $this->answer('images/zz-default-background.png');
        request()->default_background = 'images/zz-default-background.png';

        $this->assertSame(Room::PK_IMAGE, $this->backgroundOfMode(3, ['is_pk_custom' => true]));
        $this->assertSame(Room::BACKGROUND_IMAGE_MODE_8, $this->backgroundOfMode(8));
    }
}
