<?php

namespace Modules\GamesUtd\Tests\Feature;

use App\Events\Ticker;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\GamesUtd\Jobs\BroadcastGameWin;
use Tests\TestCase;

/**
 * The feature stands alone:
 *  - no file imports or names a class of a module its feature.json does not declare;
 *  - the big-win banner is its own job and fires the base banner event;
 *  - the removed webhooks, tables, columns and classes of the provider are gone.
 */
final class GamesUtdStandsAloneTest extends TestCase
{
    use DatabaseTransactions;

    /** @return list<string> */
    private function phpAndViewFiles(string $module): array
    {
        $found = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path("Modules/{$module}"), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! preg_match('/\.(php|json)$/', $path) || str_contains($path, '/Database/Migrations/') || str_contains($path, '/market/') || str_contains($path, '/Tests/')) {
                continue;
            }
            $found[] = $path;
        }

        return $found;
    }

    public function test_no_class_of_another_module_is_named_by_the_addon(): void
    {
        $leaks = [];
        // The modules of the optional features, for a server where they are not on disk and give no feature.json to
        // read the folder from.
        $folders = ['ranking' => 'Ranking', 'ranking_rewards' => 'RankingReward', 'payment_gateways' => 'PaymentGateways'];
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $manifestFile) {
            $folders[(string) (json_decode((string) file_get_contents($manifestFile), true)['slug'] ?? '')] = basename(dirname($manifestFile));
        }
        $declared = function (string $module) use ($folders): array {
            $manifest = json_decode((string) file_get_contents(base_path("Modules/{$module}/feature.json")), true);
            $names = [$module];
            foreach (array_merge($manifest['requires'] ?? [], $manifest['optional'] ?? []) as $dep) {
                $slug = explode('@', (string) $dep)[0];
                if (isset($folders[$slug])) {
                    $names[] = $folders[$slug];
                }
            }

            return $names;
        };
        foreach (['GamesUtd' => $declared('GamesUtd')] as $module => $allowed) {
            foreach ($this->phpAndViewFiles($module) as $path) {
                $source = (string) file_get_contents($path);
                if (str_ends_with($path, 'feature.json')) {
                    $source = preg_replace('/"namespace"\s*:\s*"[^"]*"/', '', $source) ?? $source;
                }
                // `Modules\Name\` as written in PHP (single backslash) or in a JSON string (doubled);
                // `Nwidart\Modules\Facades\` is the module loader, not a module.
                preg_match_all('/(?<!Nwidart\\\\)(?<!Nwidart\\\\\\\\)Modules\\\\{1,2}([A-Za-z0-9]+)\\\\{1,2}/', $source, $m);
                foreach (array_unique($m[1]) as $name) {
                    if (! in_array($name, $allowed, true)) {
                        $leaks[] = str_replace(base_path() . '/', '', $path) . ' names Modules\\' . $name;
                    }
                }
            }
        }

        $this->assertSame([], $leaks, 'another feature named from inside the add-on: ' . implode('; ', $leaks));
    }

    public function test_the_big_win_banner_is_the_addons_job_and_fires_the_base_banner_event(): void
    {
        Event::fake([Ticker::class]);

        $banner = ['messageContent' => ['message' => 'SBG', 'event' => 'game.win.event', 'uId' => 7, 'coins' => '10K']];
        (new BroadcastGameWin($banner))->handle();

        Event::assertDispatched(Ticker::class);
    }

    public function test_the_removed_routes_and_tables_are_gone(): void
    {
        $uris = array_map(fn ($r) => $r->uri(), Route::getRoutes()->getRoutes());
        foreach (['api/webhook/url-games', 'api/webhook/user-info', 'api/webhook/sit-down', 'api/webhook/stand-up', 'api/webhook/game-start', 'api/webhook/game-end'] as $uri) {
            $this->assertNotContains($uri, $uris, "{$uri} is still routed");
        }
        $this->assertContains('api/leader-cc-game/change-balance', $uris, 'the wallet callback stays');

        foreach (['game_sessions', 'reward_winner_games', 'games', 'game_wallets', 'game_charge_histories', 'user_game_challanges'] as $table) {
            $this->assertFalse(Schema::hasTable($table), "{$table} still exists");
        }
        foreach (['app_id', 'app_secret', 'base_url', 'callback_url', 'channel', 'gsp', 'extra_settings', 'webhook_routes', 'webhook_sign_key_source', 'ip_allowlist'] as $column) {
            $this->assertFalse(Schema::hasColumn('game_provider_settings', $column), "game_provider_settings.{$column} still exists");
        }
    }

    public function test_the_removed_provider_classes_are_gone_from_the_disk(): void
    {
        foreach ([
            'Modules/GamesUtd/Http/Controllers/NewLeaderCCGameController.php', 'Modules/GamesUtd/Routes/game.php',
            'Modules/GamesUtd/Http/Middleware/VerifyUtdGamesWebhook.php', 'Modules/GamesUtd/Services/UtdGamesClient.php',
            'Modules/GamesUtd/Entities/GameSession.php', 'Modules/GamesUtd/Entities/RewardWinnerGame.php',
        ] as $file) {
            $this->assertFileDoesNotExist(base_path($file));
        }
    }
}
