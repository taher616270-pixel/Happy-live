<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature\Wave;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\GamesUtd\Http\Controllers\WaveGameController;
use Modules\GamesUtd\Http\Middleware\VerifyWaveToken;
use Modules\GamesUtd\Support\Studios\StudioNumbers;
use Modules\GamesUtd\Support\Studios\StudioRegistry;
use Modules\GamesUtd\Support\Wave\WaveSettings;
use Tests\TestCase;

/**
 * The two calls are on the root and under /api before any catch-all, behind the token check; the settings and the
 * numbering keep their rules.
 */
final class WaveStudioWiringTest extends TestCase
{
    private bool $hadRow = false;
    private ?object $savedRow = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedRow = DB::table('f_games_utd__studios')->where('provider_code', 'wave')->first();
        $this->hadRow = $this->savedRow !== null;
        DB::table('f_games_utd__studios')->where('provider_code', 'wave')->delete();
    }

    protected function tearDown(): void
    {
        DB::table('f_games_utd__studios')->where('provider_code', 'wave')->delete();
        if ($this->savedRow !== null) {
            DB::table('f_games_utd__studios')->insert((array) $this->savedRow);
        }
        parent::tearDown();
    }

    private function routeFor(string $method, string $uri): \Illuminate\Routing\Route
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if ($route->uri() === $uri && in_array($method, $route->methods(), true)) {
                return $route;
            }
        }
        $this->fail("No {$method} route for [{$uri}]");
    }

    public function test_both_calls_are_on_the_root_and_under_api_and_reach_the_controller_not_a_catch_all(): void
    {
        foreach (['', 'api/'] as $mount) {
            $this->assertSame(WaveGameController::class . '@userInfo', $this->routeFor('GET', $mount . 'wave/game/userInfo')->getActionName());
            $this->assertSame(WaveGameController::class . '@submitFlow', $this->routeFor('POST', $mount . 'wave/game/submitFlow')->getActionName());
        }
        $uris = array_map(fn ($r) => $r->uri(), Route::getRoutes()->getRoutes());
        $catchAll = array_search('leader-cc-game/{any}', $uris, true);
        $this->assertLessThan($catchAll, array_search('wave/game/userInfo', $uris, true));
    }

    public function test_both_mounts_have_the_token_check_and_no_address_throttle_and_no_body_log(): void
    {
        foreach (['wave/game/userInfo' => 'GET', 'api/wave/game/userInfo' => 'GET', 'wave/game/submitFlow' => 'POST', 'api/wave/game/submitFlow' => 'POST'] as $uri => $method) {
            $route = $this->routeFor($method, $uri);
            $this->assertContains(VerifyWaveToken::class, $route->gatherMiddleware(), $uri);
            foreach (['throttle:api', 'throttle', \App\Http\Middleware\LogApiRequestResponse::class] as $excluded) {
                $this->assertContains($excluded, $route->excludedMiddleware(), "{$uri} must exclude {$excluded}");
            }
        }
    }

    public function test_a_missing_token_is_401_in_the_providers_shape_and_never_the_4005_of_the_catch_all(): void
    {
        StudioNumbers::setEnabled('wave', true);
        WaveSettings::save(['env' => 'test', 'test_app_key' => 'qa-test-key-1']);
        $r = $this->getJson('/wave/game/userInfo');
        $r->assertStatus(401)->assertJsonPath('success', false);
        $this->assertArrayNotHasKey('errorCode', $r->json());
    }

    public function test_no_server_is_a_test_server_until_its_host_is_named(): void
    {
        $this->assertSame('', (require module_path('GamesUtd', 'Config/config.php'))['test_host'], 'empty by default');

        config(['games_utd.test_host' => '', 'app.url' => '']);
        $this->assertFalse(WaveSettings::serverIsInternalTest(), 'an empty setting names nobody, not even a server with no address');
        config(['games_utd.test_host' => 'play-test.example.com', 'app.url' => 'https://api.example.com']);
        $this->assertFalse(WaveSettings::serverIsInternalTest());
        config(['app.url' => 'https://Play-Test.example.com']);
        $this->assertTrue(WaveSettings::serverIsInternalTest());
    }

    public function test_settings_refuse_the_production_key_on_the_test_server_and_equal_keys(): void
    {
        config(['games_utd.test_host' => 'play-test.example.com', 'app.url' => 'https://play-test.example.com']);
        $this->expectException(\InvalidArgumentException::class);
        try {
            WaveSettings::save(['prod_app_key' => 'prod-key-value-1']);
        } finally {
            $this->assertNull(WaveSettings::appKey('prod'), 'the refused key is not kept');
        }
    }

    public function test_equal_test_and_production_keys_are_refused_on_a_real_server(): void
    {
        config(['app.url' => 'https://api.client.example']);
        WaveSettings::save(['env' => 'prod', 'test_app_key' => 'key-aaaaaa-1', 'prod_app_key' => 'key-bbbbbb-2']);
        $this->assertSame('prod', WaveSettings::env());
        $this->expectException(\InvalidArgumentException::class);
        WaveSettings::save(['prod_app_key' => 'key-aaaaaa-1']);
    }

    public function test_a_test_server_plays_test_whatever_was_saved_and_the_secret_is_made_once_and_never_plain_in_the_table(): void
    {
        config(['games_utd.test_host' => 'play-test.example.com', 'app.url' => 'https://api.example.com']);
        WaveSettings::save(['env' => 'prod', 'prod_app_key' => 'key-bbbbbb-2']);
        config(['app.url' => 'https://play-test.example.com']);
        $this->assertSame('test', WaveSettings::env());

        $secret = WaveSettings::secret();
        $this->assertSame(64, strlen($secret));
        $this->assertSame($secret, WaveSettings::secret());
        $stored = (string) DB::table('f_games_utd__studios')->where('provider_code', 'wave')->value('settings');
        foreach ([$secret, 'key-bbbbbb-2'] as $plain) {
            $this->assertStringNotContainsString($plain, $stored);
        }
    }

    public function test_limits_default_conservatively_and_a_bad_number_is_refused(): void
    {
        $this->assertSame(WaveSettings::DEFAULT_CAPS, WaveSettings::caps());
        WaveSettings::save(['caps' => ['max_single_win' => '500', 'rate_per_minute' => '']]);
        $this->assertSame(500, WaveSettings::caps()['max_single_win']);
        $this->assertSame(120, WaveSettings::caps()['rate_per_minute']);
        foreach (['0', '-1', '1e3', '12.5', 'abc'] as $bad) {
            try {
                WaveSettings::save(['caps' => ['max_single_win' => $bad]]);
                $this->fail("{$bad} was accepted");
            } catch (\InvalidArgumentException) {
                $this->assertSame(500, WaveSettings::caps()['max_single_win']);
            }
        }
    }

    public function test_numbers_are_given_once_in_the_order_of_switching_on_and_never_change(): void
    {
        $first = StudioNumbers::activate('wave');
        $this->assertSame($first, StudioNumbers::activate('wave'));
        StudioNumbers::setEnabled('wave', false);
        StudioNumbers::setEnabled('wave', true);
        $this->assertSame($first, StudioNumbers::number('wave'));
        $this->assertSame('Games studio ' . $first, StudioRegistry::title('wave'));
        $this->assertStringNotContainsStringIgnoringCase('wave', StudioRegistry::title('wave'));
    }

    public function test_a_closed_studio_is_listed_as_closed_and_an_unnumbered_first_studio_is_left_alone(): void
    {
        $this->assertContains('wave', StudioRegistry::closedCodes());
        $first = StudioNumbers::row('utd');
        if ($first === null) {
            $this->assertNotContains('utd', StudioRegistry::closedCodes(), 'a server that never switched the first studio on keeps its catalogue as it was');
        }
    }
}
