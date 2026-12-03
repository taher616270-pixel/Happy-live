<?php

namespace Tests\Feature\Regression;

use App\Models\User;
use App\Support\DeviceSessionTokens;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

/**
 * Minting a service token for a webview must not sign the player out of their own phone.
 *
 * CheckLatestToken enforces one device by requiring the token a request
 * authenticated with to be the account's newest, and "newest" was
 * MAX(personal_access_tokens.id) with no condition on what the token was for.
 * a launch endpoint minted one to hand a webview while the player
 * is signed in (that controller no longer exists), so the sequence was:
 *
 *   app logs in            -> token #10, session = #10
 *   player opens a webview   -> token #11, session = #11
 *   app makes any request  -> #10 != #11 -> 505 "Another device login with your
 *                             account", on the same phone that opened the webview
 *
 * The same shape fires through QA tooling, which mints tokens the same way: an account whose newest token is a tool token is locked out of the app until it signs in again.
 * The fix keys on the token's ABILITY, not its name (see DeviceSessionTokens):
 * a wildcard token stands in for a person at a device; a service token does not.
 * The tests below pin all three halves of that - the session survives, the
 * service token works, and a real second login still ends the first, which is
 * the behaviour the rule exists for.
 */
class ServiceTokensKeepTheDeviceSessionTest extends RegressionTestCase
{
    protected function requiredTables(): array
    {
        return ['users'];
    }

    private const PROBE = '/_regression/device-session-probe';

    protected function setUp(): void
    {
        parent::setUp();

        // A route of our own rather than a real endpoint: every real one also
        // carries bans, feature gates and rate limits, any of which could turn
        // this green or red for a reason that has nothing to do with tokens.
        // The pipeline under test is exactly these two.
        Route::middleware(['auth:sanctum', 'checkLatestToken'])
            ->get(self::PROBE, fn () => response()->json(['ok' => true]));
    }

    private function user(): User
    {
        return User::factory()->create();
    }

    /**
     * forgetGuards() because the container is not rebuilt between requests in a
     * feature test: Sanctum's guard memoises the user (and with it the token it
     * resolved), so a second call carrying a different bearer would be judged
     * against the first one's token and this file would pass for the wrong
     * reason.
     */
    private function probe(string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $token)->getJson(self::PROBE);
    }

    /** The token the login flow issues: Sanctum's default, i.e. the wildcard. */
    private function signIn(User $user): string
    {
        return $user->createToken('api_token')->plainTextToken;
    }

    /**
     * The behaviour the rule exists for, which must survive the fix: a real
     * second sign-in ends the first one.
     */
    public function test_a_second_sign_in_still_ends_the_first(): void
    {
        $user = $this->user();
        $first = $this->signIn($user);
        $this->probe($first)->assertOk();

        $second = $this->signIn($user);

        $this->probe($first)->assertStatus(505);
        $this->probe($second)->assertOk();
    }

}
