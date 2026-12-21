<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Linking a way of signing in (POST account/bind) checks a platform token, a code or a Firebase proof, some of it against an outside service, and
 * had only the general API budget (90 a minute) while changing the number is held to 3 in 5 minutes (Mariam's review 2026-11-04, follow-up 4).
 * It has a counter of its own now, the named limiter `account-bind`: ten a minute per account, which the rest of the API does not share.
 * The base owns the route, so the tests run on the base alone: a bind of an empty body is answered 200 here, and `account/delete-reasons`, which
 * sits in the same route group, stands in for "the rest of the API".
 */
final class AccountBindHasItsOwnLimitTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // an installed sign-in feature registers its answer to login.bind_asks_missing_method at boot: none here, so the empty bind means the same on any tree
        FeatureCalls::flush();
    }

    protected function tearDown(): void
    {
        FeatureCalls::flush();
        parent::tearDown();
    }

    /** @var array<int, string> only the newest token of a user works, so one token per user */
    private array $tokens = [];

    private function asUser(User $user): static
    {
        // the sanctum guard keeps the first person it authenticated for the whole test: forget it, so a second person is really the second
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->tokens[$user->id] ??= $user->createToken('api_token')->plainTextToken);
    }

    private function bind(User $user, array $headers = []): \Illuminate\Testing\TestResponse
    {
        return $this->asUser($user)->withHeaders($headers)->postJson('/api/account/bind', []);
    }

    private function reasons(User $user): \Illuminate\Testing\TestResponse
    {
        return $this->asUser($user)->getJson('/api/account/delete-reasons');
    }

    public function test_the_eleventh_bind_in_a_minute_is_refused_with_a_retry_hint_in_the_language_of_the_request(): void
    {
        $me = User::factory()->create();

        for ($i = 1; $i <= 10; $i++) {
            $this->bind($me)->assertOk();
        }
        $ar = $this->bind($me, ['X-localization' => 'ar']);
        $en = $this->bind($me, ['X-localization' => 'en']);

        foreach ([$ar, $en] as $refused) {
            $refused->assertStatus(429);
            $this->assertSame('rate_limited', $refused->json('error'));
            $this->assertIsInt($refused->json('retry_after'));
            $this->assertGreaterThanOrEqual(1, $refused->json('retry_after'));
            $this->assertLessThanOrEqual(60, $refused->json('retry_after'), 'a minute at most');
            $this->assertSame((string) $refused->json('retry_after'), $refused->headers->get('Retry-After'), 'the header and the body say the same');
        }
        $this->assertSame(__('Too many attempts. Please try again later.', [], 'ar'), $ar->json('message'));
        $this->assertSame(__('Too many attempts. Please try again later.', [], 'en'), $en->json('message'));
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $ar->json('message'), 'a translated sentence, not the English key');
        $this->assertNotSame($ar->json('message'), $en->json('message'));
    }

    public function test_the_budget_is_a_minute_long_the_next_minute_binds_again(): void
    {
        $me = User::factory()->create();
        for ($i = 1; $i <= 10; $i++) {
            $this->bind($me)->assertOk();
        }
        $this->bind($me)->assertStatus(429);

        $this->travel(61)->seconds();

        $this->bind($me)->assertOk();
    }

    public function test_another_account_has_a_budget_of_its_own(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        for ($i = 1; $i <= 10; $i++) {
            $this->bind($first)->assertOk();
        }
        $this->bind($first)->assertStatus(429);

        // everything here comes from one address: the counter is the account's, not the address's, and the second account has the whole ten
        for ($i = 1; $i <= 10; $i++) {
            $this->bind($second)->assertOk();
        }
        $this->bind($second)->assertStatus(429);
    }

    public function test_the_counter_is_the_accounts_whatever_the_address_the_binds_come_from(): void
    {
        $me = User::factory()->create();

        // five from one address and five from another spend the one budget of the account; the three addresses are of three networks (the documentation
        // ranges 203.0.113.0/24, 198.51.100.0/24 and 192.0.2.0/24), so a counter kept for the account and a part of the address - its /24, its first number - fails too
        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10']);
            $this->bind($me)->assertOk();
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20']);
            $this->bind($me)->assertOk();
        }

        // the eleventh is refused from either of them and from a third: an account that moves between addresses does not get a budget per address
        foreach (['203.0.113.10', '198.51.100.20', '192.0.2.30'] as $address) {
            $this->withServerVariables(['REMOTE_ADDR' => $address]);
            $this->bind($me)->assertStatus(429);
        }
    }

    public function test_the_rest_of_the_api_neither_spends_the_bind_budget_nor_is_closed_by_it(): void
    {
        $me = User::factory()->create();

        // more reads of a route of the same group than the whole bind budget: not one of the ten binds is gone
        for ($i = 1; $i <= 12; $i++) {
            $this->reasons($me)->assertOk();
        }
        for ($i = 1; $i <= 10; $i++) {
            $this->bind($me)->assertOk();
        }
        $this->bind($me)->assertStatus(429);

        $this->reasons($me)->assertOk();
    }
}
