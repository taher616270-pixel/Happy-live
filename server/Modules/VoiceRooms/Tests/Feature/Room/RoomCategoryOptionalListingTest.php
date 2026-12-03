<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use Modules\VoiceRooms\Helpers\RoomHelper;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Tests\Support\FakesRoomCoverUpload;
use Tests\TestCase;

/**
 * Room category/type is optional (owner decision, 2026-09-20): a host who
 * skips the picker must still be able to create a room, and that room must
 * still surface in the home listing. RoomRepository::all() only excludes a
 * room by category in the 'party' filter branch (whereHas('roomCategory',
 * type=party)) - every other branch, including the default listing, never
 * joins/filters on room_type, so a category-less room (room_type = '') is
 * not supposed to disappear anywhere.
 */
class RoomCategoryOptionalListingTest extends TestCase
{
    use DatabaseTransactions;
    use FakesRoomCoverUpload;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the MySQL test database');
        }
        foreach (['users', 'rooms', 'configs', 'room_categories', 'user_coin_logs'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }

        Cache::flush();
        Queue::fake();
        Storage::fake('images');

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function buyer(): User
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['coin_balance' => 1000]);
        Sanctum::actingAs($user);

        return $user;
    }

    /**
     * A room with no category assigned, made through the real insert shape
     * (room_type = ''), pinned so it clears the visitor-count listing gate
     * that applies to every room regardless of category.
     */
    private function categorylessRoom(User $owner): Room
    {
        return Room::create([
            'uid' => $owner->id,
            'numid' => RoomHelper::generateUniqueNumid(),
            'room_name' => 'TST-NOCAT-' . uniqid(),
            'room_status' => 1,
            'type' => 'audio',
            'room_type' => '',
            'pin' => 1,
        ]);
    }

    /**
     * The app sends room_type = '' when the host skips the picker (Dio posts
     * an explicit empty field, never omits the key - see
     * base_home_remote_data_source.dart). Omitting the key entirely instead
     * falls through to the rooms.room_type schema default ('16', a real
     * category), which would silently assign a category nobody chose -
     * exactly the bug this test guards against.
     */
    public function test_create_without_room_type_succeeds_and_stores_no_category(): void
    {
        $buyer = $this->buyer();

        $this->post('api/rooms/create', ['room_name' => 'QA', 'type' => 'audio', 'room_type' => '', 'room_cover' => $this->fakeRoomCover()])
            ->assertOk();

        $this->assertSame(
            '',
            (string) DB::table('rooms')->where('uid', $buyer->id)->value('room_type')
        );
    }

    public function test_a_room_without_a_category_still_appears_in_the_room_list(): void
    {
        $viewer = $this->buyer();
        $room = $this->categorylessRoom($viewer);

        $response = $this->getJson('api/rooms/?room_type=audio')->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertContains(
            $room->id,
            $ids,
            'a room with no category was dropped from the default room listing'
        );
    }

    /**
     * The guard itself: reverting the fix (room_type required again) must
     * make this test fail. Grep the same string EnteranceController and the
     * store path key on so this stays a live tripwire, not dead weight.
     */
    public function test_the_type_picker_offering_zero_types_does_not_block_creation(): void
    {
        // No enabled room_categories rows at all - the exact production-fleet shape
        // the ticket describes (zero enabled subcategories).
        DB::table('room_categories')->update(['enable' => 0]);

        $buyer = $this->buyer();

        $this->post('api/rooms/create', ['room_name' => 'QA', 'type' => 'audio', 'room_type' => '', 'room_cover' => $this->fakeRoomCover()])
            ->assertOk();

        $this->assertSame(
            '',
            (string) DB::table('rooms')->where('uid', $buyer->id)->value('room_type')
        );
    }
}
