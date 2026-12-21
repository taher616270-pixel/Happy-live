<?php

namespace Modules\GamesUtd\Tests\Feature\Games;

use Modules\GamesUtd\Support\ProviderFields;
use Modules\GamesUtd\Http\Controllers\LeaderCCgameController;
use Modules\GamesUtd\Http\Middleware\VerifyLeaderCCMiddleWare;
use Modules\GamesUtd\Entities\GameProviderSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * change-balance and make-up-orders credit an order ONCE: the claim is a row of game_processed_orders (unique
 * endpoint + order_id) inserted in the transaction of the balance change.
 *
 * Not DatabaseTransactions: the concurrency test needs two real connections. Every row is removed in tearDown.
 *
 * The provider retries on every answer except 4005, so a replay must answer errorCode 0 with the current balance.
 */
class LeaderCcOrderIdempotencyTest extends TestCase
{
    private const KEY = 'qa-provider-key';

    /** @var int[] */
    private array $userIds = [];

    /** @var string[] */
    private array $orderIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->primeProvider();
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
        parent::tearDown();
    }

    private function primeProvider(): void
    {
        Cache::forever('game_provider_utd', new GameProviderSetting([
            'provider_code' => 'utd',
            'provider_name' => 'UTD Game',
            'app_key'       => self::KEY,
            'is_active'     => true,
        ]));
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

    private function rows(string $order): int
    {
        return DB::table('coin_game_users')->where('order_id', $order)->count();
    }

    private function claims(string $order): int
    {
        return DB::table('game_processed_orders')->where('order_id', hash('sha256', $order))->count();
    }

    /** @return array<string,mixed> signed change-balance params */
    private function cbParams(User $u, string $order, int $type, int $coin): array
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

        return $p;
    }

    private function changeBalance(User $u, string $order, int $type, int $coin = 50)
    {
        return $this->postJson('/api/leader-cc-game/change-balance', $this->cbParams($u, $order, $type, $coin));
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

    public function test_a_duplicate_win_delivery_credits_once_and_answers_success(): void
    {
        $u = $this->player(1000);

        $this->changeBalance($u, 'dup-win', 2, 50)->assertOk()->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 1050);
        $this->changeBalance($u, 'dup-win', 2, 50)->assertOk()->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 1050);

        $this->assertSame(1050, $this->coinBalance($u), 'the duplicate credited a second time');
        $this->assertSame(1, $this->rows('dup-win'));
        $this->assertSame(1, $this->claims('dup-win'));
    }

    public function test_a_duplicate_bet_delivery_debits_once(): void
    {
        $u = $this->player(1000);

        $this->changeBalance($u, 'dup-bet', 1, 100)->assertOk()->assertJsonPath('data.coins', 900);
        $this->changeBalance($u, 'dup-bet', 1, 100)->assertOk()->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 900);

        $this->assertSame(900, $this->coinBalance($u));
        $this->assertSame(1, $this->rows('dup-bet'));
    }

    public function test_a_duplicate_make_up_order_credits_once(): void
    {
        $u = $this->player(1000);

        $this->makeUp($u, 'dup-mu', 70)->assertOk()->assertJsonPath('errorCode', 0)->assertJsonPath('data.coin', 1070);
        $this->makeUp($u, 'dup-mu', 70)->assertOk()->assertJsonPath('errorCode', 0)->assertJsonPath('data.coin', 1070);

        $this->assertSame(1070, $this->coinBalance($u));
        $this->assertSame(1, $this->rows('dup-mu'));
    }

    public function test_a_make_up_for_an_order_change_balance_already_settled_is_a_duplicate(): void
    {
        $u = $this->player(1000);

        $this->changeBalance($u, 'cross-order', 2, 50)->assertJsonPath('data.coins', 1050);
        $this->makeUp($u, 'cross-order', 50)->assertOk()->assertJsonPath('errorCode', 0)->assertJsonPath('data.coin', 1050);

        $this->assertSame(1050, $this->coinBalance($u), 'make-up re-credited an order change-balance had settled');
    }

    public function test_a_duplicate_after_the_old_cache_ttl_still_credits_once(): void
    {
        $u = $this->player(1000);

        $this->changeBalance($u, 'late-dup', 2, 50)->assertJsonPath('data.coins', 1050);

        // 31 minutes later, with the cache gone.
        $this->travel(31)->minutes();
        Cache::flush();
        $this->primeProvider();

        $this->changeBalance($u, 'late-dup', 2, 50)->assertOk()->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 1050);

        $this->assertSame(1050, $this->coinBalance($u), 'a delivery after the cache TTL credited again');
        $this->assertSame(1, $this->rows('late-dup'));
    }

    public function test_an_insufficient_balance_refusal_does_not_consume_the_order(): void
    {
        $u = $this->player(10);

        $this->changeBalance($u, 'retry-bet', 1, 100)->assertOk()->assertJsonPath('errorCode', 4004);
        $this->assertSame(0, $this->claims('retry-bet'), 'the refused call left a committed claim');

        DB::table('users')->where('id', $u->id)->update(['coin_balance' => 500]);
        $this->changeBalance($u, 'retry-bet', 1, 100)->assertOk()->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 400);
    }

    /**
     * Only a duplicate key means a replay. If the claim table is missing or locked, the delivery must fail loudly
     * (errorCode 500, which the provider retries) with the balance untouched.
     */
    public function test_a_claim_insert_failing_for_another_reason_is_an_error_not_a_duplicate(): void
    {
        $u = $this->player(1000);
        $params = $this->cbParams($u, 'claim-table-down', 2, 50);

        \Illuminate\Support\Facades\Schema::rename('game_processed_orders', 'game_processed_orders_521_away');
        try {
            $response = $this->postJson('/api/leader-cc-game/change-balance', $params);
        } finally {
            \Illuminate\Support\Facades\Schema::rename('game_processed_orders_521_away', 'game_processed_orders');
        }

        $this->assertSame(500, $response->json('errorCode'), 'a failed claim insert was not reported as an error');
        $this->assertSame(1000, $this->coinBalance($u), 'the balance moved although the claim could not be taken');
        $this->assertSame(0, $this->rows('claim-table-down'));
    }

    public function test_order_ids_differing_only_by_case_are_different_orders(): void
    {
        $u = $this->player(1000);

        $this->changeBalance($u, 'AbC-1', 2, 50)->assertJsonPath('data.coins', 1050);
        $this->changeBalance($u, 'abc-1', 2, 50)->assertJsonPath('data.coins', 1100);

        $this->assertSame(1100, $this->coinBalance($u));
    }

    public function test_a_very_long_order_id_is_claimed_not_truncated(): void
    {
        $u = $this->player(1000);
        $a = str_repeat('x', 200) . 'A';
        $b = str_repeat('x', 200) . 'B';

        $this->changeBalance($u, $a, 2, 50)->assertJsonPath('data.coins', 1050);
        $this->changeBalance($u, $b, 2, 50)->assertJsonPath('data.coins', 1100);
        $this->changeBalance($u, $a, 2, 50)->assertJsonPath('data.coins', 1100);
    }

    /**
     * A forced interleave on two REAL connections: while request A runs, before its transaction, an identical
     * delivery B completes and commits on a second connection. A then hits the unique key and credits nothing.
     */
    public function test_a_twin_delivery_committing_inside_the_race_window_credits_once(): void
    {
        config(['database.connections.mysql_b' => config('database.connections.mysql')]);
        $u = $this->player(1000);
        $params = $this->cbParams($u, 'race-win', 2, 50);

        $fired = false;
        $twinAnswer = null;
        DB::listen(function ($query) use (&$fired, &$twinAnswer, $params) {
            if ($fired || $query->connectionName !== 'mysql' || !str_starts_with($query->sql, 'select `coin_balance` from `users`')) {
                return;
            }
            $fired = true;

            $default = DB::getDefaultConnection();
            DB::setDefaultConnection('mysql_b');
            try {
                $twinAnswer = app(LeaderCCgameController::class)
                    ->updateGameCoin(Request::create('/api/leader-cc-game/change-balance', 'POST', $params))
                    ->getData(true);
            } finally {
                DB::setDefaultConnection($default);
            }
        });

        $a = $this->postJson('/api/leader-cc-game/change-balance', $params);

        $this->assertTrue($fired, 'the interleave never happened - the test would prove nothing');
        $this->assertSame(0, $twinAnswer['errorCode'] ?? null);
        $this->assertSame(1050, $twinAnswer['data']['coins'] ?? null, 'the twin on the second connection should have been the one that credited');
        $a->assertOk()->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 1050);

        $this->assertSame(1050, $this->coinBalance($u), 'two concurrent deliveries credited twice');
        $this->assertSame(1, $this->rows('race-win'));
        $this->assertSame(1, $this->claims('race-win'));
    }

    public function test_a_twin_make_up_committing_inside_the_race_window_credits_once(): void
    {
        config(['database.connections.mysql_b' => config('database.connections.mysql')]);
        $u = $this->player(1000);
        $this->orderIds[] = 'race-mu';
        $p = [
            'orderId' => 'race-mu', 'gameId' => '101', 'roundId' => 'r-race-mu', 'uid' => $u->id,
            'coin' => 70, 'rewardType' => 1, 'winId' => '', ProviderFields::SESSION_REF => '',
        ];
        $p['sign'] = md5($p['orderId'] . $p['gameId'] . $p['roundId'] . $p['uid'] . $p['coin'] . $p['rewardType']
            . $p['winId'] . $p[ProviderFields::SESSION_REF] . self::KEY);

        $fired = false;
        DB::listen(function ($query) use (&$fired, $p) {
            if ($fired || $query->connectionName !== 'mysql' || !str_starts_with($query->sql, 'select `coin_balance` from `users`')) {
                return;
            }
            $fired = true;

            $default = DB::getDefaultConnection();
            DB::setDefaultConnection('mysql_b');
            try {
                app(LeaderCCgameController::class)->makeUpOrders(Request::create('/api/leader-cc-game/make-up-orders', 'POST', $p));
            } finally {
                DB::setDefaultConnection($default);
            }
        });

        $this->postJson('/api/leader-cc-game/make-up-orders', $p)->assertOk()->assertJsonPath('errorCode', 0)->assertJsonPath('data.coin', 1070);

        $this->assertTrue($fired);
        $this->assertSame(1070, $this->coinBalance($u), 'two concurrent make-up deliveries credited twice');
        $this->assertSame(1, $this->rows('race-mu'));
    }
}
