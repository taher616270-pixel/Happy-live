<?php

declare(strict_types=1);

namespace Tests\Feature\Realtime;

use App\Services\RealtimeGate;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\AppliesPanelBans;
use Tests\Concerns\BootsRealtimeWorker;
use Tests\TestCase;

/**
 * POST /api/broadcasting/auth answers a JSON object, always: {auth, channel_data?} on a 200, else a JSON error with its status.
 * The app (pusher_transport.dart _authorizeOverHttp) throws "channel authorization answer is not an object" on a 2xx whose body is
 * not a Map. The driver is built once per worker, when routes/channels.php registers the channels at boot: a worker that booted
 * before the admin saved the Pusher keys holds the inert driver, and its auth() is an empty 200.
 */
final class ChannelAuthAnswerShapeTest extends TestCase
{
    use AppliesPanelBans;
    use BootsRealtimeWorker;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Queue::fake();
        $this->forgetRealtimeKeys();
    }

    private function auth(int $userId, array $body = []): TestResponse
    {
        $user = \App\Models\User::query()->findOrFail($userId);
        $token = $user->createToken('api_token')->plainTextToken;
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/broadcasting/auth', $body + ['socket_id' => '123.456', 'channel_name' => 'private-user.' . $userId]);
    }

    public function test_keys_saved_after_the_worker_booted_get_a_signed_object_not_an_empty_200(): void
    {
        $this->bootWorker();
        $this->assertInstanceOf(NullBroadcaster::class, app(BroadcastManager::class)->driver('pusher'), 'precondition: the worker booted without keys');
        $this->adminSaves($this->realtimeKeys('qa-key', 'qa-secret'));
        $this->assertTrue(RealtimeGate::configured());
        $user = $this->appUser(['status' => 1]);

        $answer = $this->assertJsonObject($this->auth($user->id)->assertOk());

        $this->assertSame($this->pusherAuth('qa-key', 'qa-secret', 'private-user.' . $user->id), $answer['auth']);
    }

    public function test_keys_the_admin_changed_after_boot_sign_with_the_new_secret(): void
    {
        $this->adminSaves($this->realtimeKeys('old-key', 'old-secret'));
        $this->bootWorker();
        $this->adminSaves($this->realtimeKeys('new-key', 'new-secret'));
        $user = $this->appUser(['status' => 1]);

        $answer = $this->assertJsonObject($this->auth($user->id)->assertOk());

        $this->assertSame($this->pusherAuth('new-key', 'new-secret', 'private-user.' . $user->id), $answer['auth']);
    }

    public function test_the_channels_survive_the_rebuild_a_stranger_is_still_refused_with_a_json_object(): void
    {
        $this->adminSaves($this->realtimeKeys('qa-key', 'qa-secret'));
        $this->bootWorker();
        $user = $this->appUser(['status' => 1]);
        $other = $this->appUser(['status' => 1]);

        $this->auth($user->id)->assertOk();
        $this->assertJsonObject($this->auth($user->id, ['channel_name' => 'private-user.' . $other->id])->assertForbidden());
        $this->assertJsonObject($this->auth($user->id, ['channel_name' => 'private-nobody.registers.this'])->assertForbidden());
    }

    public function test_an_encryption_key_saved_after_boot_authorizes_the_encrypted_channel(): void
    {
        $this->adminSaves($this->realtimeKeys('qa-key', 'qa-secret'));
        $this->bootWorker();
        $this->adminSaves(['pusher_encryption_master_key' => base64_encode(str_repeat('k', 32))]);
        $user = $this->appUser(['status' => 1]);

        $answer = $this->assertJsonObject($this->auth($user->id, ['channel_name' => 'private-encrypted-user.' . $user->id])->assertOk());

        $this->assertIsString($answer['shared_secret'] ?? null);
    }

    public function test_a_malformed_or_missing_socket_id_is_a_json_403_not_a_server_error(): void
    {
        $this->adminSaves($this->realtimeKeys('qa-key', 'qa-secret'));
        $this->bootWorker();
        $user = $this->appUser(['status' => 1]);

        $this->assertJsonObject($this->auth($user->id, ['socket_id' => 'not-a-socket'])->assertForbidden());
        $this->assertJsonObject($this->auth($user->id, ['socket_id' => ['123.456']])->assertForbidden());
    }

    public function test_a_driver_that_answers_nothing_is_a_json_503_never_an_empty_200(): void
    {
        $this->adminSaves($this->realtimeKeys('qa-key', 'qa-secret'));
        $this->bootWorker();
        // the default connection is not the keyed Pusher one: its auth() answers nothing
        config(['broadcasting.default' => 'log']);
        $user = $this->appUser(['status' => 1]);

        $response = $this->auth($user->id)->assertStatus(503);

        $this->assertSame('realtime_unavailable', $this->assertJsonObject($response)['error'] ?? null);
    }

    /** @dataProvider unsignedAnswers */
    public function test_an_object_without_a_text_auth_is_a_json_503_never_a_200(array $answer): void
    {
        $this->adminSaves($this->realtimeKeys('qa-key', 'qa-secret'));
        $this->bootWorker();
        $this->defaultDriverAnswers($answer);
        $user = $this->appUser(['status' => 1]);

        $response = $this->auth($user->id)->assertStatus(503);

        $this->assertSame('realtime_unavailable', $this->assertJsonObject($response)['error'] ?? null);
    }
}
