<?php

namespace Modules\GamesUtd\Tests\Feature;

use App\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The provider's middleware name, its callback routes (both mounts) and its route file are this feature's; the base
 * names none of them.
 */
final class GamesUtdModuleWiringTest extends TestCase
{
    public function test_the_provider_middleware_name_comes_from_the_games_provider_not_the_kernel(): void
    {
        $base = [];
        foreach (['routeMiddleware', 'middlewareAliases'] as $property) {
            $prop = new \ReflectionProperty(Kernel::class, $property);
            $prop->setAccessible(true);
            $base += (array) $prop->getValue(app(Kernel::class));
        }
        $this->assertNotEmpty($base, 'the Kernel still lists its other aliases: an empty read would make the checks below pass for nothing');
        $this->assertArrayNotHasKey('verify.game.signature', $base);
        $this->assertStringNotContainsString('verify.game.signature', (string) file_get_contents(app_path('Http/Kernel.php')));

        $names = app('router')->getMiddleware();
        $this->assertSame(\Modules\GamesUtd\Http\Middleware\VerifyLeaderCCMiddleWare::class, $names['verify.game.signature']);
    }

    public function test_the_provider_callbacks_are_still_on_both_paths_with_the_signature_middleware(): void
    {
        foreach (['api/leader-cc-game', 'leader-cc-game'] as $mount) {
            foreach (['get-user-info', 'change-balance', 'make-up-orders'] as $leaf) {
                $route = Route::getRoutes()->match(Request::create("/{$mount}/{$leaf}", 'POST'));
                $this->assertContains('verify.game.signature', $route->gatherMiddleware(), "{$mount}/{$leaf}");
            }
        }
    }

    public function test_the_bare_money_mount_is_registered_before_the_web_catch_all(): void
    {
        $uris = array_map(fn ($r) => $r->uri(), Route::getRoutes()->getRoutes());
        $bare = array_search('leader-cc-game/change-balance', $uris, true);
        $catchAll = array_search('leader-cc-game/{any}', $uris, true);

        $this->assertNotFalse($bare);
        $this->assertNotFalse($catchAll);
        $this->assertLessThan($catchAll, $bare, 'the catch-all answers 4005 and must never shadow a wallet callback');
    }

    public function test_the_provider_route_file_is_the_addons(): void
    {
        $this->assertFileExists(base_path('Modules/GamesUtd/Routes/leader-cc-game.php'));
    }
}
