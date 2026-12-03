<?php

namespace Modules\VoiceRooms\Tests\Feature\Bans;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * #123: "no opening a room". Creating a room is refused, and the owner gets no
 * token for their own room, so it cannot be opened again. A room that is open
 * when the ban is applied is left running (owner decision).
 */
class OpenRoomRestrictionTest extends TestCase
{
    use AppliesPanelBans;
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();
        $this->fakeStreamEngine();
    }

    public function test_room_creation_is_guarded(): void
    {
        $this->assertRouteCarriesRestriction('POST', '/api/rooms/create', 'open_room');
    }

    public function test_the_owner_gets_no_token_for_their_own_room(): void
    {
        $owner = $this->appUser();
        $roomId = $this->roomOwnedBy($owner);
        $this->applyPanelBan($owner, ['duration' => 'permanent', 'restrictions' => ['open_room']]);
        Http::fake(['*' => Http::response(['token' => 'qa-token'], 200)]);

        $response = $this->mintStreamToken($owner, $roomId);

        $this->assertSame(377, $response->getStatusCode());
        Http::assertNothingSent();
    }

    public function test_no_token_for_a_name_that_is_not_one_of_our_rooms(): void
    {
        $owner = $this->appUser();
        $roomId = $this->roomOwnedBy($owner);
        $this->applyPanelBan($owner, ['duration' => 'permanent', 'restrictions' => ['open_room']]);
        Http::fake(['*' => Http::response(['token' => 'qa-token'], 200)]);
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        \Laravel\Sanctum\Sanctum::actingAs($owner);

        foreach (['qa-new-' . uniqid(), $roomId . 'x', '0' . $roomId] as $name) {
            $response = $this->postJson('/api/stream/token', ['room_name' => $name, 'service' => 'rooms']);

            $this->assertSame(377, $response->getStatusCode(), "a token was minted for engine room {$name}");
        }
        Http::assertNothingSent();
    }

    public function test_the_owner_can_still_enter_other_rooms(): void
    {
        $owner = $this->appUser();
        $this->roomOwnedBy($owner);
        $otherRoom = $this->roomOwnedBy($this->appUser());
        $this->applyPanelBan($owner, ['duration' => 'permanent', 'restrictions' => ['open_room']]);

        $this->mintStreamToken($owner, $otherRoom)->assertOk();
    }

    public function test_a_room_that_is_open_when_the_ban_is_applied_keeps_running(): void
    {
        $owner = $this->appUser();
        $roomId = $this->roomOwnedBy($owner, ['type' => 'audio']);
        $this->enterRoom($owner, $roomId)->assertOk();
        $marker = (int) DB::table('users')->where('id', $owner->id)->value('now_room_uid');
        $this->assertNotSame(0, $marker);
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $this->applyPanelBan($owner->fresh(), ['duration' => '1d', 'restrictions' => ['open_room', 'enter_rooms']]);

        Http::assertNothingSent();
        $this->assertSame($marker, (int) DB::table('users')->where('id', $owner->id)->value('now_room_uid'));
    }
}
