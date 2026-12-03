<?php

declare(strict_types=1);

namespace Tests\Feature\Realtime;

use App\Events\UserStatus;
use App\Services\RealtimeGate;
use App\Services\SettingsService;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * Pusher's end-to-end encrypted channels (private-encrypted-*) need the master key: a missing key is a plain 503, never a 500 from the
 * library, and a valid one (settings row first, env second, 32 bytes of base64) makes the authorization carry the channel's shared secret.
 * A user's status flags travel on a private channel that only he may join.
 */
final class EncryptedChannelsAndStatusChannelTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();
        config([
            'broadcasting.default' => 'pusher',
            'broadcasting.connections.pusher.key' => 'qa-key',
            'broadcasting.connections.pusher.secret' => 'qa-secret',
            'broadcasting.connections.pusher.app_id' => '1',
            'broadcasting.connections.pusher.cluster' => 'eu',
            'broadcasting.connections.pusher.encryption_master_key_base64' => '',
        ]);
        (new SettingsService())->set('pusher_encryption_master_key', '');
        app(BroadcastManager::class)->purge('pusher');
        require base_path('routes/channels.php');
    }

    private function key(): string
    {
        return base64_encode(str_repeat('k', 32));
    }

    private function auth(string $token, string $channel)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => $channel]);
    }

    public function test_the_master_key_is_read_from_the_settings_then_the_env_and_must_be_32_bytes(): void
    {
        $this->assertSame('', RealtimeGate::encryptionMasterKey());

        config(['broadcasting.connections.pusher.encryption_master_key_base64' => $this->key()]);
        $this->assertSame($this->key(), RealtimeGate::encryptionMasterKey(), 'env fallback');

        require base_path('routes/channels.php');
        $other = base64_encode(str_repeat('s', 32));
        (new SettingsService())->set('pusher_encryption_master_key', $other);
        Cache::flush();
        $this->assertSame($other, RealtimeGate::encryptionMasterKey(), 'the settings row wins');

        foreach ([base64_encode('too short'), 'not base64 at all !!', base64_encode(str_repeat('x', 33))] as $bad) {
            (new SettingsService())->set('pusher_encryption_master_key', $bad);
            config(['broadcasting.connections.pusher.encryption_master_key_base64' => '']);
            Cache::flush();
            $this->assertSame('', RealtimeGate::encryptionMasterKey(), 'a key that is not 32 bytes is no key');
        }
    }

    public function test_an_encrypted_channel_without_the_key_answers_503_with_a_plain_error(): void
    {
        $user = $this->appUser(['status' => 1]);
        $token = $user->createToken('api_token')->plainTextToken;

        $res = $this->auth($token, 'private-encrypted-user.' . $user->id);

        $res->assertStatus(503);
        $this->assertSame('encryption_not_configured', $res->json('error'));
        // an ordinary private channel is not affected
        $this->auth($token, 'private-user.' . $user->id)->assertOk();
    }

    public function test_an_encrypted_channel_with_the_key_carries_the_shared_secret(): void
    {
        config(['broadcasting.connections.pusher.encryption_master_key_base64' => $this->key()]);
        Cache::flush();
        app(BroadcastManager::class)->purge('pusher');
        require base_path('routes/channels.php');
        $user = $this->appUser(['status' => 1]);
        $token = $user->createToken('api_token')->plainTextToken;

        $res = $this->auth($token, 'private-encrypted-user.' . $user->id);

        $res->assertOk();
        $this->assertNotEmpty($res->json('shared_secret'));
        $this->assertNotEmpty($res->json('auth'));
    }

    public function test_the_status_flags_travel_on_a_private_channel_of_their_owner(): void
    {
        $channels = (new UserStatus(['flag' => 1], 7))->broadcastOn();

        $this->assertCount(1, $channels);
        $this->assertInstanceOf(PrivateChannel::class, $channels[0]);
        $this->assertSame('private-status-user.7', $channels[0]->name);
    }

    public function test_only_the_owner_joins_his_status_channel(): void
    {
        $user = $this->appUser(['status' => 1]);
        $other = $this->appUser(['status' => 1]);
        $token = $user->createToken('api_token')->plainTextToken;

        $this->auth($token, 'private-status-user.' . $user->id)->assertOk()->assertJsonStructure(['auth']);
        $this->auth($token, 'private-status-user.' . $other->id)->assertStatus(403);
    }
}
