<?php

namespace Modules\GamesUtd\Tests\Feature;

use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use App\Features\FeatureValidator;
use App\Features\FirstPartyCatalogue;
use Modules\GamesUtd\Entities\AllGame;
use Modules\GamesUtd\Entities\CoinGameUser;
use Modules\GamesUtd\Providers\GamesServiceProvider;
use Tests\TestCase;

/** The base does not name the games' middleware, route files or panel entries. */
final class GamesModuleTest extends TestCase
{
    protected function tearDown(): void
    {
        HandleActionRegistry::flush();
        parent::tearDown();
    }

    public function test_the_route_files_left_the_base(): void
    {
        $this->assertFileDoesNotExist(base_path('routes/game.php'));
        $this->assertFileDoesNotExist(base_path('routes/leader-cc-game.php'));
    }

    public function test_the_panel_entries_leave_the_base_and_come_back_from_the_provider_with_the_old_values(): void
    {
        foreach ([AllGame::class, CoinGameUser::class] as $model) {
            $this->assertArrayNotHasKey($model, HandleActionPolicy::DELETE_PERMISSIONS);
        }

        HandleActionRegistry::flush(); // the provider is not booted: nothing registered them
        $this->assertArrayNotHasKey(AllGame::class, HandleActionPolicy::deletePermissions());
        $this->assertArrayNotHasKey(CoinGameUser::class, HandleActionPolicy::deletePermissions());

        GamesServiceProvider::registerHandleActions();
        GamesServiceProvider::registerHandleActions();
        $this->assertSame('games', HandleActionPolicy::deletePermissions()[AllGame::class]);
        $this->assertSame('user-coin-report', HandleActionPolicy::deletePermissions()[CoinGameUser::class]);
    }

    public function test_the_manifest_is_valid_and_declares_what_the_provider_does(): void
    {
        $dir = base_path('Modules/GamesUtd');
        $manifest = json_decode((string) file_get_contents($dir . '/feature.json'), true, 64, JSON_THROW_ON_ERROR);

        $problems = (new FeatureValidator($dir, FirstPartyCatalogue::none(), false))->validate($manifest);
        $this->assertSame([], $problems);
        $this->assertSame('games_utd', $manifest['slug'], 'the games are part of UTD Games since 2.3.0: one manifest');
        $this->assertSame(
            ['all_game_delete', 'coin_game_user_delete'],
            array_column($manifest['slots']['handle_actions'], 'id')
        );
    }
}
