<?php

namespace Modules\GamesUtd\Tests\Feature;

use App\Support\WatchChecks;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Modules\GamesUtd\Entities\AllGame;
use Modules\GamesUtd\Entities\GameProviderSetting;
use Modules\GamesUtd\Support\ProviderStatus;
use Tests\TestCase;

/**
 * The provider row's two numbers go to its card and its health line goes to the watch report through WatchChecks; the
 * base names none of it.
 */
final class GamesUtdProviderStatusTest extends TestCase
{
    use DatabaseTransactions;

    private function provider(string $code, bool $active, ?string $key): void
    {
        $row = new GameProviderSetting();
        $row->provider_code = $code;
        $row->is_active = $active;
        $row->app_key = $key;
        $row->save();
    }

    private function providerLines(): array
    {
        $word = strtok(__('games::api.report_ready'), ':');

        return array_values(array_filter(WatchChecks::run(), fn ($r) => str_starts_with($r['line'], $word . ':')));
    }

    private function oneGame(): void
    {
        AllGame::create(['name' => 'w-' . uniqid(), 'name_en' => 'w', 'custom_id' => 'c' . uniqid(), 'type' => AllGame::TYPE_UTD_GAMES, 'is_enable' => 1]);
    }

    public function test_utd_provider_gives_only_the_two_form_facts_and_never_a_secret(): void
    {
        GameProviderSetting::query()->delete();
        $this->assertNull(ProviderStatus::utdProvider());

        $this->provider('utd', true, 'KEY-PLAIN-123');
        $out = ProviderStatus::utdProvider();

        $this->assertSame(['is_active' => true, 'app_key_saved' => true], $out);
        $this->assertStringNotContainsString('PLAIN', json_encode($out));
    }

    public function test_the_key_count_ignores_inactive_rows_and_active_rows_without_a_key(): void
    {
        GameProviderSetting::query()->delete();
        $this->assertSame(0, ProviderStatus::activeWithKeyCount());

        $this->provider('p_off', false, 'k');
        $this->provider('p_nokey', true, '');
        $this->assertSame(0, ProviderStatus::activeWithKeyCount(), 'an active row with an empty (encrypted) key is not a usable provider');

        $this->provider('p_ok', true, 'k');
        $this->assertSame(1, ProviderStatus::activeWithKeyCount());
    }

    public function test_the_watch_report_warns_of_a_catalogue_with_no_usable_provider_and_the_games_feature_registered_the_check(): void
    {
        GameProviderSetting::query()->delete();
        $this->oneGame();

        $mine = $this->providerLines();
        $this->assertCount(1, $mine, 'the games feature adds its line to the report');
        $this->assertTrue($mine[0]['problem']);

        $this->provider('utd', true, 'k');
        $mine = $this->providerLines();
        $this->assertCount(1, $mine);
        $this->assertFalse($mine[0]['problem']);
    }

    public function test_a_base_without_the_games_check_says_nothing_about_games(): void
    {
        GameProviderSetting::query()->delete();
        $this->oneGame();
        $was = WatchChecks::flush();
        $this->beforeApplicationDestroyed(fn () => WatchChecks::restore($was));

        $this->assertSame([], $this->providerLines());
        Artisan::call('appgo:watch-disk');
        $this->assertStringNotContainsString(strtok(__('games::api.report_ready'), ':') . ':', Artisan::output());
    }

    public function test_the_base_files_no_longer_name_the_provider_model_or_the_ranking_service(): void
    {
        foreach (['app/Admin/Controllers/SettingController.php', 'app/Http/Controllers/SettingsController.php', 'app/Console/Commands/WatchDiskAndLogs.php'] as $f) {
            $src = (string) file_get_contents(base_path($f));
            $this->assertStringNotContainsString('GameProviderSetting::', $src, $f);
            $this->assertStringNotContainsString('use Modules\GamesUtd\Entities\GameProviderSetting', $src, $f);
            $this->assertStringNotContainsString('GameProviderStatus', $src, $f);
            $this->assertStringNotContainsString('GameProviderSettingsSaver', $src, $f);
            $this->assertStringNotContainsString('provider_code', $src, $f);
        }
    }
}
