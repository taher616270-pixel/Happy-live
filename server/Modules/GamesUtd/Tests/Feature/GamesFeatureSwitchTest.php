<?php

namespace Modules\GamesUtd\Tests\Feature;

use Modules\GamesUtd\Http\Controllers\AllGameController as ApiAllGameController;
use App\Http\Controllers\Api\V1\HomeController;
use Modules\GamesUtd\Http\Controllers\Web\AllGameController as AdminAllGameController;
use Modules\GamesUtd\Http\Controllers\Web\GamesAccessSettingsController;
use App\Http\Middleware\AppFeatureEnable;
use App\Models\AppFeature;
use App\Models\User;
use App\Services\AppFeatureService;
use Database\Seeders\AppFeatureSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * The open/close switch of the games (app_features.games). It closes the coin games in the app and their admin
 * screens; the light in-chat games (dice, rock-paper-scissors, lucky number) have no server route and keep working.
 *
 * Closing stops NEW starts. The provider's callbacks carry no route gate and always settle, so a closed switch never
 * strands coins.
 */
class GamesFeatureSwitchTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        // The switches go back with the transaction; what this process remembers of them is cleared here.
        AppFeatureService::forgetStatus('games');
        AppFeatureService::forgetStatus('games_utd');
        parent::tearDown();
    }

    private const GAMES_CONTROLLERS = [
        ApiAllGameController::class,
        AdminAllGameController::class,
        GamesAccessSettingsController::class,
    ];

    private function setGames(bool $open): void
    {
        $this->setSwitch('games', $open);
    }

    /** `games` is the switch of the games tab inside UTD Games; `games_utd` is the feature's own switch. */
    private function setSwitch(string $slug, bool $open): void
    {
        AppFeature::query()->updateOrCreate(['slug' => $slug], ['status' => $open ? 1 : 0, 'name' => $slug]);
        AppFeatureService::forgetStatus($slug);
    }

    private function isGated($route): bool
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware)
                && preg_match('/^(?:' . preg_quote(AppFeatureEnable::class, '/') . '|appFeatureEnable):(.+)$/', $middleware, $m)
                && in_array('games', explode(',', $m[1]), true)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, \Illuminate\Routing\Route> */
    private function routesOf(array $controllers): array
    {
        $found = [];
        foreach (Route::getRoutes() as $route) {
            // A route registered through the panel manifest carries the class with a leading backslash.
            $class = ltrim((string) $route->getControllerClass(), '\\');
            if ($class !== '' && in_array($class, $controllers, true)) {
                $found[implode('|', $route->methods()) . ' ' . $route->uri()] = $route;
            }
        }

        return $found;
    }

    /** The player's routes that must be closed when games is closed. */
    private function apiGatedRoutes(): array
    {
        $routes = $this->routesOf([ApiAllGameController::class]);

        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();
            // The player-facing list of who is playing.
            if ($action === \Modules\GamesUtd\Http\Controllers\PlayController::class . '@players') {
                $routes[implode('|', $route->methods()) . ' ' . $route->uri()] = $route;
            }
        }

        return $routes;
    }

    public function test_every_utd_games_route_is_gated_by_games(): void
    {
        $api = $this->apiGatedRoutes();

        // Fails loudly if route discovery itself breaks, so the loop below cannot pass on nothing.
        $this->assertGreaterThanOrEqual(3, count($api), 'API games routes not discovered: ' . implode(', ', array_keys($api)));

        $admin = $this->routesOf([AdminAllGameController::class, GamesAccessSettingsController::class]);
        $this->assertGreaterThanOrEqual(8, count($admin), 'admin games routes not discovered');

        $ungated = [];
        foreach ($api + $admin as $key => $route) {
            if (!$this->isGated($route)) {
                $ungated[] = $key;
            }
        }

        $this->assertSame([], $ungated, 'games routes without appFeatureEnable:games: ' . implode(', ', $ungated));
    }

    public function test_every_route_of_the_games_controllers_is_gated_or_deliberately_open(): void
    {
        // A new route of a games controller must be gated; there is no allow-list.
        foreach ($this->routesOf(self::GAMES_CONTROLLERS) as $key => $route) {
            $this->assertTrue($this->isGated($route), "{$key} is a games route and is not behind games.");
        }
    }

    private function actAsPlayer(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function hit($route): \Illuminate\Testing\TestResponse
    {
        $uri = '/' . ltrim(preg_replace('/\{[^}]+\??\}/', '1', $route->uri()), '/');
        $method = in_array('GET', $route->methods(), true) ? 'GET' : 'POST';

        return $this->json($method, $uri, []);
    }

    /** The games tab switch closed refuses every player route of the games (403); UTD Games switched off answers 404. */
    public function test_closing_games_refuses_every_api_games_route(): void
    {
        $this->actAsPlayer();
        Http::fake();

        $routes = $this->apiGatedRoutes();
        $this->assertNotEmpty($routes);

        $this->setGames(false);
        foreach ($routes as $key => $route) {
            $response = $this->hit($route);
            $this->assertSame(403, $response->getStatusCode(), "{$key} answered {$response->getStatusCode()} while the games tab switch is closed");
        }

        $this->setGames(true);
        $this->setSwitch('games_utd', false);
        foreach ($routes as $key => $route) {
            $response = $this->hit($route);
            $this->assertSame(404, $response->getStatusCode(), "{$key} answered {$response->getStatusCode()} while UTD Games is switched off");
        }
    }

    public function test_opening_games_restores_every_api_games_route(): void
    {
        $this->setGames(false);
        $this->setGames(true);
        $this->actAsPlayer();
        Http::fake();

        foreach ($this->apiGatedRoutes() as $key => $route) {
            $status = $this->hit($route)->getStatusCode();
            $this->assertNotContains($status, [403, 404], "{$key} still refused after reopening games");
        }
    }

    public function test_games_is_open_by_default_with_no_row_and_with_the_seeded_row(): void
    {
        AppFeature::where('slug', 'games')->delete();
        Cache::forget('app_feature_status_games');
        $this->assertTrue(AppFeatureService::isEnable('games'), 'a missing row must read as open');

        // The panel shows one card, UTD Games'. The old migration plants the `games` row only where the old Games
        // module is on, so a new server gets no second card.
        (require base_path('Modules/GamesUtd/Database/Migrations/2026_10_02_120000_seed_games_app_feature_row.php'))->up();
        AppFeatureService::forgetStatus('games');
        $this->assertNull(AppFeature::where('slug', 'games')->first(), 'no Games module here: no second card');
        $this->assertTrue(AppFeatureService::isEnable('games'));

        // A server that has the row keeps it and its status.
        $this->setGames(false);
        (require base_path('Modules/GamesUtd/Database/Migrations/2026_10_02_120000_seed_games_app_feature_row.php'))->up();
        AppFeatureService::forgetStatus('games');
        $this->assertSame(0, (int) AppFeature::where('slug', 'games')->value('status'));
        $this->assertFalse(AppFeatureService::isEnable('games'));
    }

    public function test_admin_games_screens_are_refused_with_games_closed_and_pass_when_open(): void
    {
        $middleware = new AppFeatureEnable();
        $next = fn () => response('ok', 200);
        $request = Request::create('/admin/all-games', 'GET');

        $this->setGames(false);
        try {
            $middleware->handle($request, $next, 'games');
            $this->fail('admin games screen was not refused while games is closed');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->setGames(true);
        $this->assertSame(200, $middleware->handle($request, $next, 'games')->getStatusCode());
    }

    public function test_the_features_page_that_flips_the_switch_is_not_behind_games(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (str_contains($route->uri(), 'app-features')) {
                $this->assertFalse($this->isGated($route), $route->uri() . ' must stay reachable to reopen games.');
            }
        }
    }

    /** @dataProvider states */
    public function test_app_check_reports_is_games_active(bool $open): void
    {
        $this->setGames($open);

        // The switch of the games tab is a value of UTD Games' answer: open true, closed false.
        $this->postJson('/api/config/app-check', ['version' => 1, 'OS' => 'Android'])->assertOk()->assertJsonPath('is_games_active', $open);
    }

    public function test_with_utd_games_switched_off_the_app_check_has_no_games_answer(): void
    {
        $this->setGames(true);
        $this->setSwitch('games_utd', false);

        // Switched off, the feature's answers are not there; the app hides every entry on the missing game_available.
        $this->postJson('/api/config/app-check', ['version' => 1, 'OS' => 'Android'])->assertOk()->assertJsonMissingPath('is_games_active');
    }

    public static function states(): array
    {
        return ['open' => [true], 'closed' => [false]];
    }

    public function test_no_light_game_or_chat_route_is_behind_games(): void
    {
        $leaks = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if ($this->isGated($route)
                && preg_match('#dice|rps|rock|paper|scissor|lucky-?number|chat|message#i', $uri)) {
                $leaks[] = $uri;
            }
        }

        $this->assertSame([], $leaks, 'light games / chat must not depend on the games switch');
    }
}
