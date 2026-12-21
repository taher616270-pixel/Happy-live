<?php

namespace Modules\GamesUtd\Tests\Feature\Wave;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * GET /wave/game/userInfo and the route contract: both endpoints on the bare root and on /api reach the second
 * studio's controller and not the /{provider}/{any} catch-all.
 */
class WaveUserInfoAndRoutesTest extends WaveContractTestCase
{
    private const MOUNTS = ['', '/api'];

    public function test_user_info_answers_the_documented_shape_on_both_mounts(): void
    {
        $u = $this->player(5000);
        $token = $this->issueToken($u);

        foreach (self::MOUNTS as $m) {
            $r = $this->userInfo($token, $m . self::PATH_USER_INFO);

            $r->assertOk()->assertJsonPath('success', true)->assertJsonStructure(
                ['success', 'message', 'data' => ['id', 'balance', 'name', 'profilePicture']]
            );
            $this->assertSame($u->id, $r->json('data.id'), "[{$m}] wrong player id");
            $this->assertSame(5000, $r->json('data.balance'), "[{$m}] balance must be the integer coin balance");
        }
    }

    public function test_user_info_never_moves_the_balance_or_writes_a_flow(): void
    {
        $u = $this->player(700);
        $this->userInfo($this->issueToken($u))->assertOk();

        $this->assertSame(700, $this->coins($u));
        $this->assertSame(0, DB::table(self::T_FLOWS)->where('user_id', $u->id)->count());
    }

    public function test_a_valid_token_for_a_deleted_player_answers_404(): void
    {
        $u = $this->player(100);
        $token = $this->issueToken($u);
        DB::table('users')->where('id', $u->id)->delete();

        $r = $this->userInfo($token);

        $this->assertSame(404, $r->getStatusCode());
        $r->assertJsonPath('success', false);
    }

    public function test_both_endpoints_are_registered_on_root_and_api_and_not_on_the_catch_all(): void
    {
        $want = [
            ['GET', 'wave/game/userInfo'], ['POST', 'wave/game/submitFlow'],
            ['GET', 'api/wave/game/userInfo'], ['POST', 'api/wave/game/submitFlow'],
        ];
        foreach ($want as [$method, $uri]) {
            $found = null;
            foreach (Route::getRoutes()->getRoutes() as $route) {
                if ($route->uri() === $uri && in_array($method, $route->methods(), true)) {
                    $found = $route;
                    break;
                }
            }
            $this->assertNotNull($found, "{$method} {$uri} is not registered");
            $this->assertStringContainsString('Wave', $found->getActionName(), "{$method} {$uri} does not reach a Wave controller: " . $found->getActionName());
        }
    }

    public function test_an_unauthenticated_call_gets_a_wave_shaped_401_not_the_leadercc_envelope(): void
    {
        foreach (self::MOUNTS as $m) {
            $r = $this->userInfo(null, $m . self::PATH_USER_INFO);

            $this->assertSame(401, $r->getStatusCode(), "[{$m}] missing Authorization must be 401");
            $r->assertJsonPath('success', false);
            $this->assertArrayNotHasKey('errorCode', $r->json() ?? [], "[{$m}] the LeaderCC catch-all answered a Wave call");
        }
    }

    public function test_submit_flow_without_token_is_401_on_both_mounts_and_moves_nothing(): void
    {
        $u = $this->player(300);

        foreach (self::MOUNTS as $m) {
            $r = $this->submit(null, ['betAmount' => 50, 'type' => 1], $m . self::PATH_SUBMIT);
            $this->assertSame(401, $r->getStatusCode(), "[{$m}]");
            $r->assertJsonPath('success', false);
        }
        $this->assertSame(300, $this->coins($u));
    }
}
