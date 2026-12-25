<?php

namespace Modules\VoiceRooms\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Http\Controllers\Api\V1\RoomListController;
use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/**
 * The rooms need only their own requires (users, wallet, profile). The list controller asked the container for the boom add-on's presenter in its
 * constructor, so on an install without that add-on every route of the controller (`/api/rooms`, `/api/rooms/mine`, the extra data) died with a 500
 * (class not found). Without the add-on the lists answer, and `open_boom` is null.
 */
class ZzRoomListWorksWithoutRoomBoomTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['rooms.shared_cache_enabled' => false]);
    }

    private function boomInstalled(): bool
    {
        return Module::has('RoomBoom') && Module::isEnabled('RoomBoom');
    }

    private function room(): Room
    {
        $owner = User::factory()->create();

        return Room::create(['uid' => $owner->id, 'numid' => random_int(1000000, 9000000), 'room_name' => 'QA no boom', 'type' => 'audio', 'room_status' => 1, 'room_pass' => '', 'pin' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_controller_does_not_name_the_boom_add_on_in_its_constructor(): void
    {
        $ctor = (new \ReflectionClass(RoomListController::class))->getConstructor();
        foreach ($ctor->getParameters() as $p) {
            $this->assertStringNotContainsString('RoomBoom', (string) $p->getType(), 'a constructor type of another add-on makes the whole controller fail to build without it');
        }
    }

    private function answerOf(string $url, bool $asOwner = true): \Illuminate\Testing\TestResponse
    {
        // an exception is turned into a failure that names it: the CI log prints the text of failures, not of errors
        try {
            $room = $this->room();
            Sanctum::actingAs($asOwner ? User::find($room->uid) : User::factory()->create());

            return $this->getJson(str_replace('{uid}', (string) $room->uid, $url));
        } catch (\Throwable $e) {
            $this->fail(get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 400) . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
        }
    }

    private function assert200(\Illuminate\Testing\TestResponse $response): void
    {
        $this->assertSame(200, $response->getStatusCode(), mb_substr((string) $response->getContent(), 0, 300));
    }

    public function test_the_room_list_answers_200(): void
    {
        $this->assert200($this->answerOf('/api/rooms', false));
    }

    public function test_my_room_answers_200(): void
    {
        $this->assert200($this->answerOf('/api/rooms/mine'));
    }

    public function test_a_users_room_answers_200(): void
    {
        $this->assert200($this->answerOf('/api/rooms/user/{uid}'));
    }

    public function test_the_extra_data_answers_and_without_the_add_on_has_no_open_boom(): void
    {
        $room = $this->room();
        Sanctum::actingAs(User::find($room->uid));

        $byOwner = $this->getJson('/api/rooms/' . $room->uid . '/extra-data')->assertOk();
        $byRoom = $this->getJson('/api/rooms/extra-data?room_id=' . $room->id)->assertOk();

        foreach ([$byOwner, $byRoom] as $response) {
            $this->assertArrayHasKey('open_boom', $response->json('data'));
            if (! $this->boomInstalled()) {
                $this->assertNull($response->json('data.open_boom'));
                $this->assertSame([], (array) $response->json('data.achievements'));
            }
        }
    }
}
