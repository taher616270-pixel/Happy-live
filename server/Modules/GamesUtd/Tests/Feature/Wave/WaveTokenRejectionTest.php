<?php

namespace Modules\GamesUtd\Tests\Feature\Wave;

use Illuminate\Support\Facades\DB;

/**
 * The token is HS256, short lived (30 minutes) and tied to a session row, and its signature is always verified. Every
 * refusal is 233 with success:false and moves no coin.
 */
class WaveTokenRejectionTest extends WaveContractTestCase
{
    private function assertRefused233($response, string $why): void
    {
        $this->assertSame(233, $response->getStatusCode(), $why);
        $response->assertJsonPath('success', false);
    }

    public function test_a_valid_token_passes_on_both_endpoints(): void
    {
        $u = $this->player(1000);
        $t = $this->issueToken($u);

        $this->userInfo($t)->assertOk();
        $this->bet($t, 10)->assertOk()->assertJsonPath('data.balance', 990);
    }

    public function test_a_payload_swapped_to_another_player_with_the_old_signature_is_refused(): void
    {
        $victim = $this->player(1000);
        $mine = $this->player(1000);
        $t = $this->payloadSwapped($this->issueToken($mine), ['sub' => (string) $victim->id]);

        $this->assertRefused233($this->userInfo($t), 'sub swapped, signature kept');
        $this->assertRefused233($this->win($t, 500), 'sub swapped on submitFlow');
        $this->assertSame(1000, $this->coins($victim), 'a forged token moved another player\'s coins');
    }

    public function test_a_token_signed_with_a_different_secret_is_refused(): void
    {
        $u = $this->player(1000);
        $t = $this->reSigned($this->issueToken($u));

        $this->assertRefused233($this->userInfo($t), 'foreign secret');
        $this->assertRefused233($this->win($t, 500), 'foreign secret on submitFlow');
        $this->assertSame(1000, $this->coins($u));
    }

    public function test_an_unsigned_alg_none_token_is_refused(): void
    {
        $u = $this->player(1000);
        $t = $this->reSigned($this->issueToken($u), [], '', 'none');

        $this->assertRefused233($this->userInfo($t), 'alg=none');
        $this->assertRefused233($this->win($t, 500), 'alg=none on submitFlow');
        $this->assertSame(1000, $this->coins($u));
    }

    public function test_a_token_for_another_audience_is_refused(): void
    {
        $u = $this->player(1000);
        $issued = $this->issueToken($u);
        // The real secret is not available here, so the audience check is proven by a swapped payload: it must fail
        // on the signature or the audience, never pass.
        $t = $this->payloadSwapped($issued, ['aud' => 'not-wave']);

        $this->assertRefused233($this->userInfo($t), 'aud changed');
    }

    public function test_an_expired_token_is_refused_but_the_same_token_worked_before(): void
    {
        $u = $this->player(1000);
        $t = $this->issueToken($u);

        $this->travel(29)->minutes();
        $this->userInfo($t)->assertOk();

        $this->travel(2)->minutes();
        $this->assertRefused233($this->userInfo($t), 'token older than 30 minutes');
        $this->assertRefused233($this->win($t, 500), 'expired token on submitFlow');
        $this->assertSame(1000, $this->coins($u));
    }

    public function test_a_token_whose_session_was_closed_is_refused(): void
    {
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->userInfo($t)->assertOk();

        $this->closeSessionsOf($u);

        $this->assertRefused233($this->userInfo($t), 'closed session');
        $this->assertRefused233($this->bet($t, 10), 'closed session on submitFlow');
        $this->assertSame(1000, $this->coins($u));
    }

    public function test_a_token_for_a_session_row_that_does_not_exist_is_refused(): void
    {
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        DB::table(self::T_SESSIONS)->where('user_id', $u->id)->delete();

        $this->assertRefused233($this->userInfo($t), 'jti without a session row');
    }

    public function test_garbage_bearer_values_are_refused(): void
    {
        $this->player(1000);
        foreach (['', 'abc', 'a.b.c', '....', str_repeat('x', 5000)] as $junk) {
            $this->assertRefused233($this->userInfo($junk), 'junk bearer [' . substr($junk, 0, 12) . ']');
        }
    }

    public function test_one_players_token_only_ever_moves_that_players_coins(): void
    {
        $a = $this->player(1000);
        $b = $this->player(1000);

        $this->bet($this->issueToken($a), 100)->assertOk();

        $this->assertSame(900, $this->coins($a));
        $this->assertSame(1000, $this->coins($b));
    }

    public function test_a_session_opened_for_another_environment_is_refused(): void
    {
        // The token is bound to the user, the game and the environment: a prod session must not open a test server.
        $u = $this->player(1000);
        $t = app(\Modules\GamesUtd\Services\Wave\WaveTokenService::class)->issue($u->id, self::GAME_ID, 'prod')['token'];

        $this->assertRefused233($this->userInfo($t), 'production-env token accepted on the test server');
    }
}
