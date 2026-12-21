<?php

namespace Modules\GamesUtd\Tests\Feature\Games;

use Modules\GamesUtd\Support\ProviderFields;
use Modules\GamesUtd\Http\Middleware\VerifyLeaderCCMiddleWare;
use Modules\GamesUtd\Entities\GameProviderSetting;
use App\Models\User;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The provider's wallet callbacks come from one address for every player, so a limit per address would answer 429 to
 * the whole platform and leave bets unsettled. The gate is the signature (verify.game.signature) and there is no rate
 * limit: these tests fail if one is added.
 *
 * Not DatabaseTransactions: rows are removed in tearDown.
 */
class LeaderCcCallbackThrottleTest extends TestCase
{
    private const KEY = 'qa-provider-key';

    private const PATHS = [
        'api/leader-cc-game/get-user-info', 'api/leader-cc-game/change-balance', 'api/leader-cc-game/make-up-orders',
        'leader-cc-game/get-user-info', 'leader-cc-game/change-balance', 'leader-cc-game/make-up-orders',
    ];

    /** @var int[] */
    private array $userIds = [];

    /** @var string[] */
    private array $orderIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Cache::forever('game_provider_utd', new GameProviderSetting([
            'provider_code' => 'utd', 'provider_name' => 'UTD Game', 'app_key' => self::KEY, 'is_active' => true,
        ]));
    }

    protected function tearDown(): void
    {
        if ($this->userIds) {
            DB::table('coin_game_users')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        foreach ($this->orderIds as $order) {
            DB::table('game_processed_orders')->where('order_id', hash('sha256', $order))->delete();
        }
        Cache::flush();
        parent::tearDown();
    }

    private function player(int $coinBalance = 1000): User
    {
        $u = User::factory()->create();
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => $coinBalance]);
        $this->userIds[] = $u->id;

        return $u;
    }

    private function coinBalance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function cb(User $u, string $order, int $type = 2, int $coin = 50, string $prefix = 'api/')
    {
        $this->orderIds[] = $order;
        $token = 'qa-token-' . $u->id;
        Cache::forever(VerifyLeaderCCMiddleWare::tokenCacheKey($token), $u->id);
        $p = [
            'orderId' => $order, 'gameId' => '101', 'roundId' => 'r-' . $order, 'uid' => $u->id,
            'coin' => $coin, 'type' => $type, 'rewardType' => 1, 'token' => $token, 'winId' => '', ProviderFields::SESSION_REF => '9',
        ];
        $p['sign'] = md5($p['orderId'] . $p['gameId'] . $p['roundId'] . $p['uid'] . $p['coin'] . $p['type']
            . $p['rewardType'] . $p['token'] . $p['winId'] . $p[ProviderFields::SESSION_REF] . self::KEY);

        return $this->postJson('/' . $prefix . 'leader-cc-game/change-balance', $p);
    }

    private function makeUp(User $u, string $order, int $coin = 50)
    {
        $this->orderIds[] = $order;
        $p = [
            'orderId' => $order, 'gameId' => '101', 'roundId' => 'r-' . $order, 'uid' => $u->id,
            'coin' => $coin, 'rewardType' => 1, 'winId' => '', ProviderFields::SESSION_REF => '',
        ];
        $p['sign'] = md5($p['orderId'] . $p['gameId'] . $p['roundId'] . $p['uid'] . $p['coin'] . $p['rewardType']
            . $p['winId'] . $p[ProviderFields::SESSION_REF] . self::KEY);

        return $this->postJson('/api/leader-cc-game/make-up-orders', $p);
    }

    private function userInfo(User $u, string $prefix = 'api/')
    {
        $token = 'qa-token-' . $u->id;
        Cache::forever(VerifyLeaderCCMiddleWare::tokenCacheKey($token), $u->id);
        $p = ['gameId' => '101', 'uid' => $u->id, 'token' => $token, ProviderFields::SESSION_REF => '9'];
        $p['sign'] = md5($p['gameId'] . $p['uid'] . $p['token'] . $p[ProviderFields::SESSION_REF] . self::KEY);

        return $this->postJson('/' . $prefix . 'leader-cc-game/get-user-info', $p);
    }

    /** The limiter key ThrottleRequests derives for an anonymous caller from 127.0.0.1. */
    private function ipKey(): string
    {
        return sha1('|127.0.0.1');
    }

    public function test_a_burst_of_signed_callbacks_from_the_provider_ip_is_never_throttled(): void
    {
        $u = $this->player(1000);

        // 120 callbacks inside one minute, from one address, across the three endpoints and both mounts. Zero-coin
        // amounts answer before the wallet and leave the limiter's counter alone, so the count below is the real one.
        $statuses = [];
        for ($i = 0; $i < 40; $i++) {
            $statuses[] = $this->userInfo($u, $i % 2 ? '' : 'api/')->getStatusCode();
            $statuses[] = $this->cb($u, "burst-cb-$i", 2, 0, $i % 2 ? '' : 'api/')->getStatusCode();
            $statuses[] = $this->makeUp($u, "burst-mu-$i", 0)->getStatusCode();
        }

        $this->assertCount(120, $statuses);
        $this->assertNotContains(429, $statuses, 'a provider callback was answered 429: ' . json_encode(array_count_values($statuses)));
        $this->assertSame(1000, $this->coinBalance($u));
    }

    public function test_no_throttle_middleware_of_any_kind_runs_on_any_callback_route(): void
    {
        $found = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! in_array($uri, self::PATHS, true)) {
                continue;
            }
            $found[] = $uri;
            foreach (app('router')->gatherRouteMiddleware($route) as $mw) {
                $this->assertStringNotContainsString('hrottle', (string) $mw, "$uri still has a rate limit: $mw");
            }
            $this->assertContains('verify.game.signature', $route->gatherMiddleware(), "$uri lost its signature gate");
        }
        foreach (self::PATHS as $p) {
            $this->assertContains($p, $found, "$p is not registered");
        }
        $this->assertCount(count(self::PATHS), $found);
    }

    public function test_an_exhausted_ip_bucket_does_not_refuse_callbacks_and_a_bad_signature_is_still_rejected(): void
    {
        $u = $this->player(1000);

        // The bucket of the address is filled far past any limit: the callbacks must still go through.
        for ($i = 0; $i < 6100; $i++) {
            RateLimiter::hit($this->ipKey(), 60);
        }
        $this->cb($u, 'free-1', 2, 50)->assertOk()->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 1050);
        $this->cb($u, 'free-1', 2, 50)->assertOk()->assertJsonPath('data.coins', 1050);
        $this->makeUp($u, 'free-2', 70)->assertOk()->assertJsonPath('data.coin', 1120);
        $this->assertSame(1120, $this->coinBalance($u));

        // The signature stays the gate: a forged call is refused, and the wallet is untouched.
        $token = 'qa-token-' . $u->id;
        $bad = $this->postJson('/api/leader-cc-game/change-balance', [
            'orderId' => 'forged-1', 'gameId' => '101', 'roundId' => 'r', 'uid' => $u->id, 'coin' => 500, 'type' => 2,
            'rewardType' => 1, 'token' => $token, 'winId' => '', ProviderFields::SESSION_REF => '9', 'sign' => 'forged',
        ]);
        $this->assertNotSame(429, $bad->getStatusCode());
        $this->assertNotSame(1620, (int) ($bad->json('data.coins') ?? 0));
        $this->assertSame(1120, $this->coinBalance($u), 'a forged call must not move coins');
    }
}
