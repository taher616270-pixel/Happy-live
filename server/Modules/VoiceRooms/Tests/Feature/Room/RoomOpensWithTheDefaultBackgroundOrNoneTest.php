<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Http\Resources\Api\V1\EnterRoomCollection;
use Tests\TestCase;

/**
 * The background of a room that has none of its own is what the backgrounds feature answers for `default_room_background`, read at the time of the
 * request. The rooms read no catalogue of their own: no default means no background, the room still opens, and nothing is drawn in its place.
 */
class RoomOpensWithTheDefaultBackgroundOrNoneTest extends TestCase
{
    use DatabaseTransactions;

    /** the part the backgrounds feature registered for the key, kept to be put back: the rooms name no class of that feature */
    private mixed $originalPart = null;

    protected function setUp(): void
    {
        parent::setUp();
        $parts = new \ReflectionProperty(UserPayload::class, 'parts');
        $parts->setAccessible(true);
        $this->originalPart = $parts->getValue()['default_room_background'] ?? null;
        // the backgrounds feature is on (its key is answered), as the rooms ask it
        DB::table('app_features')->updateOrInsert(['slug' => 'room_backgrounds'], ['name' => 'Room Backgrounds', 'name_ar' => 'x', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        // the backgrounds feature's own answer again, for whatever runs next in this process
        if ($this->originalPart !== null) {
            UserPayload::register('default_room_background', $this->originalPart['owner'], $this->originalPart['fn'], $this->originalPart['preload'] ?? null);
        }
        parent::tearDown();
    }

    private function background(): ?string
    {
        $room = (new Room())->forceFill(['id' => 987654321, 'mode' => '1']);

        return (new EnterRoomCollection($room))->getRoomBackground();
    }

    private function answer(?string $image): void
    {
        UserPayload::register('default_room_background', 'room_backgrounds', fn () => $image);
    }

    public function test_the_room_takes_the_default_the_feature_answers(): void
    {
        $this->answer('images/zz-default-background.png');

        $this->assertSame('images/zz-default-background.png', $this->background());
    }

    public function test_no_default_means_no_background_even_when_an_old_catalogue_row_is_enabled(): void
    {
        DB::table('backgrounds')->insert(['img' => 'images/zz-old-catalogue-row.png', 'enable' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->answer(null);

        $this->assertNull($this->background(), 'the rooms do not pick the first enabled catalogue row any more');
    }

    public function test_an_empty_catalogue_and_no_default_still_answers_without_failing(): void
    {
        DB::table('backgrounds')->delete();
        $this->answer(null);

        $this->assertNull($this->background());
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
