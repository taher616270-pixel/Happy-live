<?php

namespace Tests\Feature\Realtime;

use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * POST /api/broadcasting/auth is a user route: only the current device session may open a private channel. A session an
 * earlier sign-in replaced, a service token (webview launch / QA probe) and a banned account are all refused.
 */
class ChannelAuthTokenTest extends TestCase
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
        ]);
        // the channels were registered at boot on the inert driver (no keys then); register them on the keyed one
        app(BroadcastManager::class)->purge('pusher');
        require base_path('routes/channels.php');
    }

    private function auth(string $token, int $userId)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-user.' . $userId]);
    }

    private function user()
    {
        return $this->appUser(['status' => 1]);
    }

    public function test_the_current_session_token_gets_its_own_channel(): void
    {
        $user = $this->user();
        $token = $user->createToken('api_token')->plainTextToken;

        $this->auth($token, $user->id)->assertOk()->assertJsonStructure(['auth']);
    }

    public function test_a_token_an_newer_sign_in_replaced_is_refused(): void
    {
        $user = $this->user();
        $old = $user->createToken('api_token')->plainTextToken;
        $user->createToken('api_token');

        $this->auth($old, $user->id)->assertStatus(505);
    }

    public function test_a_service_token_is_refused(): void
    {
        $user = $this->user();
        $user->createToken('api_token');
        $service = $user->createToken('service-probe', ['service'])->plainTextToken;

        $this->auth($service, $user->id)->assertStatus(403);
    }

    public function test_a_banned_account_is_refused(): void
    {
        $user = $this->user();
        $this->applyPanelBan($user, ['duration' => 'permanent', 'type' => ['normal']]);
        // the ban revoked his tokens; a session minted after it reaches the channel gate, which must still say no
        $token = $user->createToken('api_token')->plainTextToken;

        $this->auth($token, $user->id)->assertStatus(403);
    }
}
