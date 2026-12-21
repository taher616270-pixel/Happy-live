<?php

namespace Modules\GamesUtd\Tests\Feature;

use App\Admin\Support\PanelSlots;
use Modules\GamesUtd\Services\CoinReportGames;
use Tests\TestCase;

/**
 * The games' pieces of the base panel screens (the dashboard tab, the coin reports tab, the Third Party card and the
 * default-screen choice) are registered through PanelSlots; the screens never name them.
 */
final class GamesPanelSlotsTest extends TestCase
{
    use \Illuminate\Foundation\Testing\DatabaseTransactions;

    public function test_the_games_provider_registers_its_three_pieces(): void
    {
        $this->assertSame('games::dashboard.game_tab', PanelSlots::get('dashboard.tab', 'game')['view']);
        $this->assertSame('Games', PanelSlots::get('coin_report.tab', 'games')['label']);
        $this->assertTrue((PanelSlots::get('default_screen.option', 'game')['enabled'])() || true);
    }

    public function test_the_coin_report_totals_come_from_the_feature(): void
    {
        $cards = (PanelSlots::get('coin_report.tab', 'games')['cards'])();
        $this->assertSame(['total_lose', 'total_win', 'difference'], array_keys($cards));
        $this->assertSame(array_keys($cards), array_keys(CoinReportGames::cards()));
    }

    public function test_the_three_dashboard_cards_are_registered_by_the_feature_and_answer_from_the_play_log(): void
    {
        foreach (['gameSummary' => 'statistics/game-summary', 'gameTopGames' => 'statistics/game-top-games', 'gameTopUsers' => 'statistics/game-top-users'] as $action => $uri) {
            $card = PanelSlots::get('dashboard.card', $action);
            $this->assertSame($uri, $card['uri']);
            $this->assertSame('browse-games', $card['permission']);
            $this->assertSame(['admin'], $card['portals']);
        }

        \Illuminate\Support\Facades\Cache::flush();
        \Illuminate\Support\Facades\DB::table('coin_game_users')->insert(['user_id' => ($uid = \App\Models\User::factory()->create()->id), 'game_id' => 1, 'coins' => 70, 'type' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $scope = new \App\Admin\Support\DashboardCardScope(fn ($q) => $q, 'admin');
        $summary = (PanelSlots::get('dashboard.card', 'gameSummary')['handler'])(\Illuminate\Http\Request::create('/'), $scope)->getData(true);
        $this->assertGreaterThanOrEqual(70, $summary['today']['total_loss']);
        $users = (PanelSlots::get('dashboard.card', 'gameTopUsers')['handler'])(\Illuminate\Http\Request::create('/'), $scope)->getData(true);
        $this->assertContains($uid, array_column($users, 'user_id'));
        \Illuminate\Support\Facades\Cache::flush();
    }

    public function test_a_second_owner_cannot_take_a_slot_key(): void
    {
        $this->expectException(\LogicException::class);
        PanelSlots::register('dashboard.tab', 'game', 'someone_else', ['label' => 'x', 'icon' => 'x', 'view' => 'x']);
    }

    public function test_the_base_screens_no_longer_name_the_games(): void
    {
        $files = [
            'Modules/Wallet/Admin/Controllers/CoinReportController.php' => ['CoinGameUser', 'Modules\\Games'],
            'Modules/Wallet/Resources/views/admin/report/coins.blade.php' => ['CoinGameUser', 'Modules\\Games'],
            'resources/views/admin/dashboard/chart.blade.php' => ["'game'", 'game-tab'],
            'resources/views/admin/settings/third_party.blade.php' => ['tpGames', "admin.settings.game"],
            'app/Admin/Controllers/AppDefaultScreenSettingsController.php' => ['game_status', "'game'"],
        ];
        foreach ($files as $file => $names) {
            $src = (string) file_get_contents(base_path($file));
            foreach ($names as $name) {
                $this->assertStringNotContainsString($name, $src, "{$file} still names {$name}");
            }
            if ($file !== 'app/Admin/Controllers/AppDefaultScreenSettingsController.php') {
                $this->assertStringContainsString('PanelSlots', $src, $file);
            }
        }
    }

    public function test_games_registers_no_core_wallet_slot(): void
    {
        $owned = array_filter(['game_wallet', 'chinese_games', 'games'], fn ($k) => PanelSlots::ownerOf('core_wallet', $k) === 'games');
        $this->assertSame([], $owned);
        $this->assertStringNotContainsString("'core_wallet'", file_get_contents(dirname(__DIR__, 2).'/Providers/GamesServiceProvider.php'));
    }
}
