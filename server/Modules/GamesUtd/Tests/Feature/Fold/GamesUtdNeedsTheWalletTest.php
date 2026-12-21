<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature\Fold;

use App\Features\FeatureInstaller;
use Illuminate\Support\Facades\Artisan;
use Modules\GamesUtd\Providers\GamesServiceProvider;
use Tests\TestCase;

/**
 * The games are played with coins, so the wallet is in `requires`: a server without it is refused at install with a
 * sentence that names it. A server that still has the old games module on registers nothing twice until the upgrade
 * switches it off.
 */
final class GamesUtdNeedsTheWalletTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/games-utd-no-wallet-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
        // Every module of this server, except the wallet.
        foreach (glob(base_path('Modules/*'), GLOB_ONLYDIR) ?: [] as $dir) {
            if (basename($dir) !== 'Wallet') {
                symlink($dir, $this->root . '/Modules/' . basename($dir));
            }
        }
        copy((string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json')), $this->root . '/modules_statuses.json');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root . '/Modules/*') ?: [] as $link) {
            is_link($link) ? unlink($link) : $this->rmTree($link);
        }
        @rmdir($this->root . '/Modules');
        @unlink($this->root . '/modules_statuses.json');
        foreach (glob($this->root . '/*') ?: [] as $f) {
            is_dir($f) ? $this->rmTree($f) : @unlink($f);
        }
        @rmdir($this->root);
        parent::tearDown();
    }

    private function rmTree(string $p): void
    {
        if (is_dir($p) && ! is_link($p)) {
            foreach (scandir($p) ?: [] as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rmTree($p . '/' . $f);
                }
            }
            @rmdir($p);
        } else {
            @unlink($p);
        }
    }

    public function test_the_wallet_is_a_requirement_not_an_option(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/GamesUtd/feature.json')), true);

        $this->assertContains('wallet@^1', $manifest['requires']);
        $this->assertNotContains('wallet', $manifest['optional'] ?? []);
        $this->assertNotContains('games@^1', $manifest['requires'], 'the games are inside this feature, not a feature it needs');
    }

    public function test_a_server_without_the_wallet_is_refused_with_a_sentence_that_names_it(): void
    {
        $plan = (new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json'))->plan('games_utd');

        $this->assertContains("'games_utd' requires 'wallet' which is not on disk (Modules/*/feature.json)", $plan['errors']);
        $this->assertNotContains('wallet', $plan['order']);
    }

    public function test_feature_install_says_it_to_the_admin_and_stops(): void
    {
        $root = $this->root;
        $this->app->bind(FeatureInstaller::class, fn ($app, array $params) => new FeatureInstaller($root . '/Modules', $root . '/modules_statuses.json'));

        $exit = Artisan::call('feature:install', ['feature' => 'games_utd']);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString("'games_utd' requires 'wallet' which is not on disk", Artisan::output());
    }

    public function test_with_the_wallet_the_plan_has_no_wallet_error(): void
    {
        $plan = (new FeatureInstaller(base_path('Modules'), (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'))))->plan('games_utd');

        $this->assertSame([], array_values(array_filter($plan['errors'], fn ($e) => str_contains($e, "'wallet'"))));
    }

    public function test_the_old_games_module_switched_on_keeps_the_games_to_itself(): void
    {
        $statuses = $this->root . '/statuses-old.json';
        mkdir($this->root . '/old/Games', 0777, true);
        file_put_contents($this->root . '/old/Games/module.json', '{"name":"Games"}');

        file_put_contents($statuses, json_encode(['Games' => true, 'GamesUtd' => true]));
        $this->assertTrue(GamesServiceProvider::retiredModuleOn($statuses, $this->root . '/old'));

        file_put_contents($statuses, json_encode(['Games' => false, 'GamesUtd' => true]));
        $this->assertFalse(GamesServiceProvider::retiredModuleOn($statuses, $this->root . '/old'), 'switched off by the upgrade');

        file_put_contents($statuses, json_encode(['Games' => true, 'GamesUtd' => true]));
        $this->assertFalse(GamesServiceProvider::retiredModuleOn($statuses, $this->root . '/none'), 'an entry with no folder is not a module');

        // No old module on this server: UTD Games registers the games.
        $this->assertFalse(GamesServiceProvider::retiredModuleOn());
        $this->assertSame('games_utd', \App\Support\FeatureCalls::registered()['games.bet_total'] ?? null);
    }
}
