<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\Config;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * A banned user re-entering a room was let all the way in and left there.
 *
 * The engine refuses the mint with a 403, but streamRequest returns the decoded
 * body for any status and the controller only checked `!$result` — a refusal
 * body is a non-empty array, so the 403 was answered to the app as
 * `200 {"success":true,"data":{"message":"User is banned"}}`. The app saw a
 * response with no token, fell back to the kit's own app_key mint, the engine
 * refused THAT for an unrelated reason, and the user sat on an empty room
 * screen with no message and no way out.
 *
 * The engine now names every /token refusal: a 403 carries a machine-readable
 * `code`. Only `user_banned` is a verdict on this person; room_type_disabled,
 * streaming_disabled and appkey_identity_mint_disabled are project
 * configuration and stay the generic failure — as does a 403 with no code at
 * all, because the message text is never matched on.
 */
class StreamTokenBanRefusalTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the MySQL test database');
        }
        foreach (['users', 'rooms', 'configs'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }

        Cache::flush();
        Queue::fake();

        \Modules\VoiceRooms\Services\StreamSettings::set('app_id', 'qa-app');
        \Modules\VoiceRooms\Services\StreamSettings::set('server_secret', 'qa-secret');
        \Modules\VoiceRooms\Services\StreamSettings::set('base_url', 'https://engine.qa.invalid/api/v1');
        Cache::flush();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);

        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    private function mint(string $roomName)
    {
        return $this->postJson('api/stream/token', [
            'room_name' => $roomName,
            'service'   => 'rooms',
            'role'      => 'audience',
        ]);
    }

    /** The engine's refusal shape: a 403 whose body names the reason. */
    private function refusal(string $code, string $message)
    {
        return Http::response(['code' => $code, 'message' => $message], 403);
    }

    public function test_the_user_banned_code_answers_403_with_the_code(): void
    {
        Http::fake(['*/token' => $this->refusal('user_banned', 'User is banned')]);

        $response = $this->mint('qa-banned-room');

        $response->assertStatus(403);
        $this->assertSame('user_banned', $response->json('data.code'));
        $this->assertFalse($response->json('success'));
        // The code rides back in the mint's own body: the refusal costs no
        // second call. This path is the hottest one we have.
        Http::assertSentCount(1);
    }

    /**
     * A refusal the kit never asked for is not a verdict on the user: the room
     * type is off for the whole project. Telling this user they were banned
     * would be a false eviction.
     */
    public function test_room_type_disabled_stays_a_generic_failure(): void
    {
        Http::fake([
            '*/token' => $this->refusal('room_type_disabled', "Type 'audio_room' is not enabled for this project"),
        ]);

        $response = $this->mint('qa-room');

        $response->assertStatus(500);
        $this->assertNull($response->json('data.code'));
    }

    /** Streaming off for the project — again configuration, not a ban. */
    public function test_streaming_disabled_stays_a_generic_failure(): void
    {
        Http::fake(['*/token' => $this->refusal('streaming_disabled', 'Streaming is not enabled for this project')]);

        $this->mint('qa-room')->assertStatus(500);
    }

    /** The app_key mint gate refuses the identity, not the person. */
    public function test_appkey_mint_gate_stays_a_generic_failure(): void
    {
        Http::fake([
            '*/token' => $this->refusal('appkey_identity_mint_disabled', 'Identity minting with app_key is disabled'),
        ]);

        $this->mint('qa-room')->assertStatus(500);
    }

    /**
     * The whole point of the code contract: a 403 carrying the banned WORDING
     * but no code must NOT produce a kick notice. We never match the message —
     * the engine is free to reword or translate it, and an old engine build
     * that predates the codes must degrade to the generic failure, not to a
     * false eviction.
     */
    public function test_a_403_with_no_code_is_never_read_as_a_ban(): void
    {
        Http::fake(['*/token' => Http::response(['message' => 'User is banned'], 403)]);

        $response = $this->mint('qa-room');

        $response->assertStatus(500);
        $this->assertNull($response->json('data.code'));
    }

    /** Any non-403 refusal is a service failure, whatever body it carries. */
    public function test_a_non_403_carrying_the_code_is_never_read_as_a_ban(): void
    {
        Http::fake(['*/token' => Http::response(['code' => 'user_banned', 'message' => 'User is banned'], 500)]);

        $response = $this->mint('qa-room');

        $response->assertStatus(500);
        $this->assertNull($response->json('data.code'));
    }

    /**
     * The happy path is untouched — and the refusal path costs exactly one
     * round trip: the code comes back in the mint's own body, so nothing else
     * is called on the hottest path we have.
     */
    public function test_a_minted_token_is_still_returned_in_one_round_trip(): void
    {
        Http::fake(['*' => Http::response(['token' => 'qa-token', 'url' => 'wss://qa'], 200)]);

        $response = $this->mint('qa-room');

        $response->assertOk();
        $this->assertSame('qa-token', $response->json('data.token'));
        Http::assertSentCount(1);
    }
}
