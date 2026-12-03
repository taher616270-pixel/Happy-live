<?php

namespace Modules\VoiceRooms\Tests\Feature\Security;

use Modules\Profile\PersonalData\Http\Controllers\CountryController;
use Modules\Profile\PersonalData\Entities\Country;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#197.
 *
 * The guard test (ApiResponseStatusCodeArgumentOrderGuardTest) proves every
 * apiResponse() call site is now written correctly. This proves the OTHER
 * half: that the fix actually changes what reaches the client - a real
 * controller action, driven exactly as the route resolves it, must now
 * answer with the intended HTTP status and `data: null`, not the old
 * always-422-with-the-code-in-data shape.
 */
class ApiResponseStatusCodeOnRealEndpointsTest extends TestCase
{
    use DatabaseTransactions;

    private function boundRequest(User $actor, array $input = []): Request
    {
        $request = Request::create('/', 'POST', $input);
        $request->setUserResolver(fn () => $actor);
        Auth::setUser($actor);
        $this->app->instance('request', $request);

        return $request;
    }

    public function test_country_change_request_to_the_same_country_is_a_real_400_not_a_disguised_422(): void
    {
        $country = Country::create(['name' => 'QA Country ' . uniqid(), 'status' => 1]);
        $user = User::factory()->create(['country_id' => $country->id]);

        $request = $this->boundRequest($user, ['country_id' => $country->id]);
        $response = app(CountryController::class)->changeRequest($request);

        $this->assertSame(400, $response->getStatusCode());
        $body = json_decode($response->getContent(), true);
        $this->assertFalse($body['success']);
        $this->assertNull($body['data'], 'the intended status code must not leak into the data field');
        $this->assertSame('You are already using this country.', $body['message']);
    }

    /**
     * Same call site, only reachable through the full HTTP contract (real
     * auth, real validation) rather than a direct controller invocation, to
     * prove the fix survives the route/middleware stack too, not just a
     * bare method call.
     */
    public function test_room_add_block_already_blacklisted_is_a_real_400_over_http(): void
    {
        $owner = User::factory()->create();
        $target = User::factory()->create();
        $room = Room::create([
            'uid' => $owner->id,
            'numid' => \Modules\VoiceRooms\Helpers\RoomHelper::generateUniqueNumid(),
            'room_name' => 'TST-197-' . uniqid(),
            'room_status' => 1,
            'type' => 'audio',
            'room_type' => '',
            'pin' => 1,
        ]);

        \Modules\VoiceRooms\Entities\RoomVisitor::create(['room_id' => $room->id, 'user_id' => $target->id]);
        app(\Modules\VoiceRooms\Repositories\RoomBlacklistRepository::class)->addBan($room->id, $target->id, $owner->id, null, 'test');

        $token = $owner->createToken('qa-197')->plainTextToken;

        $response = $this->withHeaders(['Authorization' => 'Bearer ' . $token])
            ->postJson('/api/rooms/add-block', [
                'room_id' => $room->id,
                'user_id' => $target->id,
            ]);

        $response->assertStatus(400);
        $response->assertJsonPath('data', null);
        $response->assertJsonPath('message', 'This user is already in the blacklist');
    }
}
