<?php

declare(strict_types=1);

namespace Tests\Feature\Realtime;

use App\Models\User;
use App\Services\SettingsService;
use App\Support\RealtimeWatchlist;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * POST /api/broadcasting/user-auth (pusher:signin): who he is comes from the session token alone, the answer carries his id and name and the
 * watchlist the features gave, signed with the app secret. A ban, a service token, missing keys and a bad socket id are refused.
 */
final class UserAuthTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    private const SOCKET = '123.456';

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();
        foreach (['pusher_app_id', 'pusher_key', 'pusher_secret', 'pusher_cluster'] as $row) {
            (new SettingsService())->set($row, '');
        }
        config([
            'broadcasting.default' => 'pusher',
            'broadcasting.connections.pusher.key' => 'qa-key',
            'broadcasting.connections.pusher.secret' => 'qa-secret',
            'broadcasting.connections.pusher.app_id' => '1',
            'broadcasting.connections.pusher.cluster' => 'eu',
        ]);
        app(BroadcastManager::class)->purge('pusher');
        RealtimeWatchlist::flush();
    }

    protected function tearDown(): void
    {
        RealtimeWatchlist::flush();
        parent::tearDown();
    }

    private function signIn(string $token, array $body = ['socket_id' => self::SOCKET])
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/broadcasting/user-auth', $body);
    }

    private function user(): User
    {
        return $this->appUser(['status' => 1, 'name' => 'Sara Test']);
    }

    public function test_the_answer_is_signed_and_carries_only_his_id_and_name(): void
    {
        $user = $this->user();
        $token = $user->createToken('api_token')->plainTextToken;

        $res = $this->signIn($token)->assertOk();

        $data = json_decode($res->json('user_data'), true);
        $this->assertSame(['id' => (string) $user->id, 'user_info' => ['name' => 'Sara Test']], $data);
        $this->assertSame('qa-key:' . hash_hmac('sha256', self::SOCKET . '::user::' . $res->json('user_data'), 'qa-secret'), $res->json('auth'));
        $this->assertStringNotContainsString('qa-secret', $res->getContent());
    }

    public function test_the_watchlist_joins_the_features_without_duplicates_himself_or_bad_ids(): void
    {
        $user = $this->user();
        $token = $user->createToken('api_token')->plainTextToken;
        RealtimeWatchlist::register('feature_a', fn (User $u) => [5, 7, $u->id, '9', 'abc', -3, 0, 7]);
        RealtimeWatchlist::register('feature_b', fn () => (function () {
            yield 7;
            yield 11;
        })());

        $data = json_decode($this->signIn($token)->assertOk()->json('user_data'), true);

        $this->assertSame(['5', '7', '9', '11'], $data['watchlist']);
    }

    public function test_the_watchlist_stops_at_the_limit_of_pusher(): void
    {
        $user = $this->user();
        $token = $user->createToken('api_token')->plainTextToken;
        RealtimeWatchlist::register('feature_a', fn () => range(1000, 1099));
        RealtimeWatchlist::register('feature_b', fn () => range(2000, 2050));

        $data = json_decode($this->signIn($token)->assertOk()->json('user_data'), true);

        $this->assertCount(100, $data['watchlist']);
        $this->assertSame('1000', $data['watchlist'][0]);
        $this->assertNotContains('2000', $data['watchlist']);
    }

    public function test_a_provider_that_throws_costs_the_sign_in_nothing(): void
    {
        $user = $this->user();
        $token = $user->createToken('api_token')->plainTextToken;
        RealtimeWatchlist::register('feature_a', function () {
            throw new \RuntimeException('boom');
        });
        RealtimeWatchlist::register('feature_b', fn () => [4]);

        $data = json_decode($this->signIn($token)->assertOk()->json('user_data'), true);

        $this->assertSame(['4'], $data['watchlist']);
    }

    public function test_no_watchlist_means_no_key_at_all(): void
    {
        $user = $this->user();
        $token = $user->createToken('api_token')->plainTextToken;

        $data = json_decode($this->signIn($token)->assertOk()->json('user_data'), true);

        $this->assertArrayNotHasKey('watchlist', $data);
    }

    public function test_he_is_always_the_owner_of_the_token_whatever_the_request_says(): void
    {
        $user = $this->user();
        $other = $this->user();
        $token = $user->createToken('api_token')->plainTextToken;

        $res = $this->signIn($token, ['socket_id' => self::SOCKET, 'user_id' => $other->id, 'id' => $other->id, 'user_data' => ['id' => (string) $other->id]]);

        $this->assertSame((string) $user->id, json_decode($res->assertOk()->json('user_data'), true)['id']);
    }

    public function test_a_banned_account_is_refused_with_the_ban_error(): void
    {
        $user = $this->user();
        $this->applyPanelBan($user, ['duration' => 'permanent', 'type' => ['normal']]);
        $token = $user->createToken('api_token')->plainTextToken;

        $this->signIn($token)->assertStatus(403)->assertJson(['code' => 'user_banned']);
    }

    public function test_a_service_token_and_a_stranger_are_refused(): void
    {
        $user = $this->user();
        $user->createToken('api_token');
        $service = $user->createToken('service-probe', ['service'])->plainTextToken;

        $this->signIn($service)->assertStatus(403);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', '')->postJson('/api/broadcasting/user-auth', ['socket_id' => self::SOCKET])->assertStatus(401);
    }

    public function test_without_the_keys_it_answers_503(): void
    {
        config([
            'broadcasting.connections.pusher.key' => '', 'broadcasting.connections.pusher.secret' => '',
            'broadcasting.connections.pusher.app_id' => '', 'broadcasting.connections.pusher.cluster' => '',
        ]);
        $user = $this->user();
        $token = $user->createToken('api_token')->plainTextToken;

        $this->signIn($token)->assertStatus(503);
    }

    public function test_a_missing_or_bad_socket_id_is_refused(): void
    {
        $user = $this->user();
        $token = $user->createToken('api_token')->plainTextToken;

        foreach ([[], ['socket_id' => ''], ['socket_id' => 'abc'], ['socket_id' => '1.2::user::x'], ['socket_id' => ['1.2']]] as $body) {
            $this->signIn($token, $body)->assertStatus(403);
        }
    }
}
