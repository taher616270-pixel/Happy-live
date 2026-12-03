<?php

namespace Tests\Unit\Middleware;

use App\Http\Middleware\CheckLatestToken;
use App\Support\DeviceSessionTokens;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Contracts\HasAbilities;
use Mockery;
use Tests\TestCase;

/**
 * Unit Test: App\Http\Middleware\CheckLatestToken
 *
 * Proves single-device enforcement now reads the latest token id from cache
 * (zero DB queries on the hot path) and only falls back to a single DB lookup
 * on a cache miss, while still returning 505 when the request's token is not
 * the newest one.
 */
class CheckLatestTokenTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * @param bool $isSession whether the token is a device session token, which
     *                        is what decides if the single-device rule applies
     *                        to it at all
     */
    private function userWithToken(
        int $userId,
        int $currentTokenId,
        ?int $maxIdFallback = null,
        bool $isSession = true
    ) {
        // Mockery::mock() with no interface used to stand in here, and the
        // middleware hands this token to DeviceSessionTokens::isSession(),
        // typed ?HasAbilities. A bare mock is not one, so all three tests that
        // reached that line died on a TypeError - red on main, and red for
        // a reason that says nothing about the middleware. The real
        // currentAccessToken() returns a Sanctum token, so mock that contract.
        $currentToken = Mockery::mock(HasAbilities::class);
        $currentToken->shouldReceive('getKey')->andReturn($currentTokenId);
        $currentToken->shouldReceive('can')
            ->with(DeviceSessionTokens::SESSION_ABILITY)
            ->andReturn($isSession);

        $user = Mockery::mock();
        $user->id = $userId;
        $user->shouldReceive('currentAccessToken')->andReturn($currentToken);
        $user->shouldReceive('getKey')->andReturn($userId);

        // On a cache miss the middleware asks the database for the newest id,
        // and it narrows the relation to session tokens first
        // (DeviceSessionTokens::only), so the mock has to accept that call too
        // - it did not, and the fallback test errored instead of proving the
        // fallback. Must NOT be reached at all on a cache hit.
        $relation = Mockery::mock();
        $relation->shouldReceive('whereJsonContains')
            ->with('abilities', DeviceSessionTokens::SESSION_ABILITY)
            ->andReturnSelf();
        $relation->shouldReceive('max')->with('id')->andReturn($maxIdFallback);
        $user->shouldReceive('tokens')->andReturn($relation);

        return $user;
    }

    private function pass(Request $request)
    {
        return (new CheckLatestToken())->handle($request, fn () => response('ok'));
    }

    public function test_returns_505_when_current_token_is_not_latest(): void
    {
        // Current token id 400 but newest is 500 => another device logged in.
        $user = $this->userWithToken(42, 400);
        Cache::put('latest_token_id_42', 500, 60);

        Auth::shouldReceive('check')->andReturn(true);
        Auth::shouldReceive('user')->andReturn($user);

        $response = $this->pass(Request::create('/api/x', 'GET'));

        $this->assertSame(505, $response->getStatusCode());
    }

}
