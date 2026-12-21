<?php

namespace Modules\GamesUtd\Tests\Feature;

use Modules\GamesUtd\Ports\GameTopGamers;
use Modules\GamesUtd\Entities\CoinGameUser;
use App\Models\User;
use Modules\Ranking\Services\RankingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Modules\GamesUtd\Support\TopGamers;
use Tests\TestCase;

/**
 * The base asks for the games through two contracts (provider-settings save, top gamers); the games provider binds
 * them.
 */
final class GamesBasePortsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_games_provider_binds_the_top_gamers_contract(): void
    {
        $this->assertInstanceOf(TopGamers::class, app(GameTopGamers::class));
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:Ranking')]
    public function test_the_base_files_no_longer_name_the_games_classes(): void
    {
        $ranking = (string) file_get_contents(base_path('Modules/Ranking/Services/RankingService.php')) . (string) file_get_contents(base_path('Modules/Ranking/Repositories/RankingRepository.php'));
        foreach (['CoinGameUser', 'GameRankingResource', 'GameRankingService'] as $name) {
            $this->assertStringNotContainsString($name, $ranking, $name);
        }
        $settings = (string) file_get_contents(app_path('Http/Controllers/SettingsController.php'));
        $this->assertStringNotContainsString('GameProviderSetting::', $settings);
        $this->assertStringNotContainsString('GameProviderSetting)', $settings);
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:Ranking')]
    public function test_the_home_top_users_block_gets_the_top_gamers_from_the_contract_and_an_empty_list_without_it(): void
    {
        $service = \Mockery::mock(RankingService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('getRankUserAvatars')->andReturn([]);
        $service->shouldReceive('getRankRoomAvatars')->andReturn([]);

        // The ranking asks by name (games.top_gamers), with [] as the default.
        \App\Support\FeatureCalls::flush();
        \App\Support\FeatureCalls::register('games.top_gamers', 'games', fn (): array => [['user_id' => 4242]]);
        $this->assertSame([['user_id' => 4242]], $service->getTodayTopUsers()['top_gamer']);

        \App\Support\FeatureCalls::flush();
        $this->assertFalse(\App\Support\FeatureCalls::has('games.top_gamers'));
        $this->assertSame([], $service->getTodayTopUsers()['top_gamer']);
    }

    public function test_top_gamers_rows_come_from_the_winners_table(): void
    {
        $u = User::factory()->create();
        CoinGameUser::query()->insert(['user_id' => $u->id, 'coins' => 777, 'type' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $rows = app(GameTopGamers::class)->topGamers();
        $this->assertNotEmpty($rows);
        $this->assertStringContainsString((string) $u->id, json_encode($rows));
    }

    public function test_the_top_gamers_feature_call_gives_the_port_rows(): void
    {
        $u = User::factory()->create();
        CoinGameUser::query()->insert(['user_id' => $u->id, 'coins' => 777, 'type' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame('games_utd', \App\Support\FeatureCalls::registered()['games.top_gamers'] ?? null);
        $rows = \App\Support\FeatureCalls::call('games.top_gamers', []);
        $this->assertSame(app(GameTopGamers::class)->topGamers(), $rows);
        $this->assertSame($u->id, $rows[0]['user']['id']);
        $this->assertSame(['id', 'user'], array_keys($rows[0]));
        $this->assertSame(['id', 'uid', 'name', 'image'], array_keys($rows[0]['user']));
    }
}
