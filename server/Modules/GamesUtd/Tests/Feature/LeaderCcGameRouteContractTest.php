<?php

namespace Modules\GamesUtd\Tests\Feature;

use Modules\GamesUtd\Support\ProviderFields;
use Modules\GamesUtd\Http\Middleware\VerifyLeaderCCMiddleWare;
use Modules\GamesUtd\Entities\GameProviderSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The wallet callbacks of the provider, on both mounts: /api/leader-cc-game/* and the bare /leader-cc-game/*. One
 * route file is mounted twice, so both must have the same actions, middleware and wire contract.
 *
 * The contract is the provider's envelope, NOT Common::apiResponse:
 *   {"errorCode":0,"errorMsg":"success","data":{...}}
 * The provider reads errorCode and nothing else, so another shape reads as success.
 *
 * Everything here stops inside VerifyLeaderCCMiddleWare, before the wallet, so no test writes a balance. The provider
 * row and the token are primed into the cache.
 */
class LeaderCcGameRouteContractTest extends TestCase
{
    private const APP_KEY = 'qa-provider-key';

    /** Both paths the provider calls. */
    private const MOUNTS = ['api/leader-cc-game', 'leader-cc-game'];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    /** The provider row as the middleware reads it, without the database. */
    private function primeProvider(bool $active = true, ?string $key = self::APP_KEY): void
    {
        $provider = new GameProviderSetting([
            'provider_code' => 'utd',
            'provider_name' => 'UTD Game',
            'app_key'       => $key,
            'is_active'     => $active,
        ]);

        Cache::forever('game_provider_utd', $provider);
    }

    /** Makes $token resolve to $uid as a live Sanctum lookup would. */
    private function primeToken(string $token, int $uid): void
    {
        Cache::forever(VerifyLeaderCCMiddleWare::tokenCacheKey($token), $uid);
    }

    private function sign(string $rawBase, string $key = self::APP_KEY): string
    {
        return md5($rawBase . $key);
    }

    /** A change-balance payload that is valid except for what the test breaks. */
    private function changeBalancePayload(array $override = []): array
    {
        $payload = array_merge([
            'orderId'    => 'qa-order-1',
            'gameId'     => '101',
            'roundId'    => 'qa-round-1',
            'uid'        => 77,
            'coin'       => 50,
            'type'       => 1,
            'rewardType' => 1,
            'token'      => 'qa-plain-token',
            'winId'      => '',
            ProviderFields::SESSION_REF => '9',
        ], $override);

        $payload['sign'] = $this->sign(
            $payload['orderId']
            . $payload['gameId']
            . $payload['roundId']
            . $payload['uid']
            . $payload['coin']
            . $payload['type']
            . $payload['rewardType']
            . $payload['token']
            . $payload['winId']
            . $payload[ProviderFields::SESSION_REF]
        );

        return $payload;
    }

    private function routeFor(string $uri): \Illuminate\Routing\Route
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if ($route->uri() === $uri && in_array('POST', $route->methods(), true)) {
                return $route;
            }
        }

        $this->fail("No POST route registered for [{$uri}] - a money callback lost its mount.");
    }

    public function test_both_mounts_exist_and_point_at_the_same_controller_actions(): void
    {
        $endpoints = [
            'get-user-info'  => 'userInformation',
            'change-balance' => 'updateGameCoin',
            'make-up-orders' => 'makeUpOrders',
        ];

        foreach ($endpoints as $endpoint => $method) {
            $expected = \Modules\GamesUtd\Http\Controllers\LeaderCCgameController::class . '@' . $method;

            foreach (self::MOUNTS as $mount) {
                $this->assertSame(
                    $expected,
                    $this->routeFor("{$mount}/{$endpoint}")->getActionName(),
                    "{$mount}/{$endpoint} no longer resolves to {$expected}"
                );
            }
        }
    }

    public function test_both_mounts_run_an_identical_middleware_stack(): void
    {
        foreach (['get-user-info', 'change-balance', 'make-up-orders'] as $endpoint) {
            $prefixed = $this->routeFor("api/leader-cc-game/{$endpoint}");
            $bare     = $this->routeFor("leader-cc-game/{$endpoint}");

            $this->assertSame(
                $prefixed->gatherMiddleware(),
                $bare->gatherMiddleware(),
                "The two mounts of {$endpoint} disagree on middleware - one of them is unguarded."
            );

            $this->assertSame(
                $prefixed->excludedMiddleware(),
                $bare->excludedMiddleware(),
                "The two mounts of {$endpoint} disagree on excluded middleware."
            );

            $this->assertContains(
                'verify.game.signature',
                $prefixed->gatherMiddleware(),
                "{$endpoint} is not behind the signature check."
            );
        }
    }

    /**
     * EVERY route whose action is the wallet controller must check the signature, so a new route without that check
     * fails here by name.
     */
    public function test_no_route_of_the_wallet_controller_is_left_without_the_signature_check(): void
    {
        $seen = 0;
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->getActionName(), \Modules\GamesUtd\Http\Controllers\LeaderCCgameController::class . '@')) {
                continue;
            }
            $seen++;
            $this->assertContains('verify.game.signature', $route->gatherMiddleware(), $route->uri() . ' reaches the wallet controller with no signature check');
            $this->assertNotContains('verify.game.signature', $route->excludedMiddleware(), $route->uri() . ' excludes the signature check');
        }
        $this->assertGreaterThanOrEqual(6, $seen, 'the loop found the wallet routes (two mounts of three callbacks)');
    }

    public function test_no_active_provider_answers_4005_on_both_mounts(): void
    {
        $this->primeProvider(active: false);

        foreach (self::MOUNTS as $mount) {
            $response = $this->postJson("/{$mount}/change-balance", $this->changeBalancePayload());

            $response->assertOk();
            $this->assertSame(4005, $response->json('errorCode'), "{$mount} should refuse when no provider is active");
        }
    }

    public function test_provider_with_an_empty_key_counts_as_inactive(): void
    {
        // A row without a key must not be usable: md5($base . '') is forgeable by anyone.
        $this->primeProvider(active: true, key: null);

        $response = $this->postJson('/api/leader-cc-game/change-balance', $this->changeBalancePayload());

        $response->assertOk();
        $this->assertSame(4005, $response->json('errorCode'));
    }

    public function test_forged_signature_is_rejected_with_10004_on_both_mounts(): void
    {
        $this->primeProvider();
        $this->primeToken('qa-plain-token', 77);

        foreach (self::MOUNTS as $mount) {
            $payload = $this->changeBalancePayload();
            $payload['sign'] = str_repeat('a', 32);

            $response = $this->postJson("/{$mount}/change-balance", $payload);

            $response->assertOk();
            $this->assertSame(10004, $response->json('errorCode'), "{$mount} accepted a forged signature");
        }
    }

    public function test_a_signature_over_different_values_than_it_claims_is_rejected(): void
    {
        // A signature of a 50-coin order must not open a 5000-coin one.
        $this->primeProvider();
        $this->primeToken('qa-plain-token', 77);

        $payload = $this->changeBalancePayload(['coin' => 50]);
        $payload['coin'] = 5000;

        $response = $this->postJson('/api/leader-cc-game/change-balance', $payload);

        $response->assertOk();
        $this->assertSame(10004, $response->json('errorCode'));
    }

    public function test_token_belonging_to_another_uid_is_rejected_with_10003_on_both_mounts(): void
    {
        $this->primeProvider();
        // The token is valid, but it is player 999's, not the uid being charged.
        $this->primeToken('qa-plain-token', 999);

        foreach (self::MOUNTS as $mount) {
            $response = $this->postJson("/{$mount}/change-balance", $this->changeBalancePayload(['uid' => 77]));

            $response->assertOk();
            $this->assertSame(10003, $response->json('errorCode'), "{$mount} charged a uid its token does not own");
        }
    }

    public function test_an_unresolvable_token_is_rejected_with_10003(): void
    {
        $this->primeProvider();
        // 0 is how findUserByToken caches "no such token".
        Cache::forever(VerifyLeaderCCMiddleWare::tokenCacheKey('qa-plain-token'), 0);

        $response = $this->postJson('/api/leader-cc-game/change-balance', $this->changeBalancePayload());

        $response->assertOk();
        $this->assertSame(10003, $response->json('errorCode'));
    }

    public function test_a_missing_signature_parameter_answers_4005_not_a_500(): void
    {
        $this->primeProvider();
        $this->primeToken('qa-plain-token', 77);

        $payload = $this->changeBalancePayload();
        unset($payload['roundId']);

        $response = $this->postJson('/api/leader-cc-game/change-balance', $payload);

        $response->assertOk();
        $this->assertSame(4005, $response->json('errorCode'));
    }

    public function test_responses_use_the_provider_envelope_and_not_the_app_one(): void
    {
        $this->primeProvider();
        $this->primeToken('qa-plain-token', 999);

        $body = $this->postJson('/api/leader-cc-game/change-balance', $this->changeBalancePayload(['uid' => 77]))
            ->json();

        $this->assertArrayHasKey('errorCode', $body);
        $this->assertArrayHasKey('errorMsg', $body);

        foreach (['code', 'status', 'msg', 'success', 'message'] as $foreignKey) {
            $this->assertArrayNotHasKey(
                $foreignKey,
                $body,
                "The provider envelope leaked an app-shaped key [{$foreignKey}] - the provider only reads errorCode."
            );
        }
    }

    public function test_an_unknown_bare_path_answers_4005_and_never_fakes_success(): void
    {
        // An unknown path on the bare prefix answers HTTP 200 to stop the provider's retries, but the body must still
        // be an error, or a mistyped path reads as money moved.
        $response = $this->post('/leader-cc-game/no-such-endpoint', ['anything' => 1]);

        $response->assertOk();
        $this->assertSame(4005, $response->json('errorCode'));
    }

    /** get-user-info reads the `percentage_games` table, which must exist even for a user with no row in it. */
    public function test_get_user_info_answers_the_provider_envelope_not_a_500_with_an_empty_percentage_games_table(): void
    {
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasTable('percentage_games'),
            'the migration this test guards did not create the table'
        );
        $this->assertSame(
            0,
            \Illuminate\Support\Facades\DB::table('percentage_games')->count(),
            'this test only proves the empty-table path; seed nothing here'
        );

        $this->primeProvider();

        $user = \App\Models\User::factory()->create();
        $this->primeToken('qa-plain-token', $user->id);
        \Illuminate\Support\Facades\DB::table('profiles')->insert([
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payload = [
            'gameId' => '101',
            'uid'    => $user->id,
            'token'  => 'qa-plain-token',
            ProviderFields::SESSION_REF => '9',
        ];
        $payload['sign'] = $this->sign($payload['gameId'] . $payload['uid'] . $payload['token'] . $payload[ProviderFields::SESSION_REF]);

        $response = $this->postJson('/api/leader-cc-game/get-user-info', $payload);

        $response->assertOk();
        $this->assertSame(0, $response->json('errorCode'),
            'expected the success envelope, got: ' . json_encode($response->json()));
        $this->assertEquals(2.00, $response->json('data.water'),
            'a user with no percentage_game_users row must fall back to the 2.00 default, not 500');
    }
}
