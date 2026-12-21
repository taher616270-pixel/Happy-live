<?php

namespace Modules\GamesUtd\Tests\Feature;

use App\Features\FeatureContract;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Services\AllGameService;
use Modules\GamesUtd\Support\ProviderStatus;
use Tests\TestCase;

/**
 * A server that came from the old Games feature keeps its Modules/Games folder. Its texts are not the ones of this
 * feature, so the texts added since then are asked by this feature's own name (games_utd::), never by `games::`:
 * - the feature check of an update (FeatureContract) reads `games::` from that old folder, and stopped the update;
 * - if the old feature still registers `games` after this one, the code that asks `games::` shows the raw key.
 */
final class GamesUtdOwnTextsBesideTheOldGamesTest extends TestCase
{
    use DatabaseTransactions;

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir() . '/gu-old-games-' . bin2hex(random_bytes(6));
        mkdir($this->tmp . '/Modules/Games/Resources/lang/en', 0777, true);
        mkdir($this->tmp . '/Modules/Games/Resources/lang/ar', 0777, true);
        // the old feature as a client still has it: its own feature.json, and its texts from before this feature
        file_put_contents($this->tmp . '/Modules/Games/feature.json', json_encode(['contract' => '2.1', 'slug' => 'games', 'kind' => 'feature', 'version' => '1.0.0', 'namespace' => 'Modules\\Games']));
        foreach (['en', 'ar'] as $lang) {
            file_put_contents($this->tmp . "/Modules/Games/Resources/lang/{$lang}/dashboard.php", "<?php\n\nreturn ['confirm_enable_can_play' => 'x', 'confirm_disable_can_play' => 'x'];\n");
            file_put_contents($this->tmp . "/Modules/Games/Resources/lang/{$lang}/api.php", "<?php\n\nreturn ['old_text' => 'x'];\n");
        }
        symlink(module_path('GamesUtd'), $this->tmp . '/Modules/GamesUtd');
    }

    protected function tearDown(): void
    {
        app('translator')->addNamespace('games', module_path('GamesUtd', 'Resources/lang'));
        app('translator')->setLoaded([]);
        @unlink($this->tmp . '/Modules/GamesUtd');
        foreach (['en', 'ar'] as $lang) {
            @unlink($this->tmp . "/Modules/Games/Resources/lang/{$lang}/dashboard.php");
            @unlink($this->tmp . "/Modules/Games/Resources/lang/{$lang}/api.php");
            @rmdir($this->tmp . "/Modules/Games/Resources/lang/{$lang}");
        }
        @rmdir($this->tmp . '/Modules/Games/Resources/lang');
        @rmdir($this->tmp . '/Modules/Games/Resources');
        @unlink($this->tmp . '/Modules/Games/feature.json');
        @rmdir($this->tmp . '/Modules/Games');
        @rmdir($this->tmp . '/Modules');
        @rmdir($this->tmp);
        parent::tearDown();
    }

    public function test_the_feature_check_finds_every_text_beside_the_old_games_folder(): void
    {
        $violations = (new FeatureContract($this->tmp . '/Modules', base_path()))->violations('GamesUtd');

        $texts = array_values(array_filter($violations, fn (array $v) => $v['code'] === 'contract_translations'));
        $this->assertSame([], $texts, 'an update next to the old Modules/Games stops on these texts');
    }

    public function test_with_the_old_games_texts_registered_last_every_new_text_still_shows(): void
    {
        // the old feature's provider booting after this one: `games` now names its folder
        app('translator')->addNamespace('games', $this->tmp . '/Modules/Games/Resources/lang');
        app('translator')->setLoaded([]);
        app()->setLocale('en');

        $service = app(AllGameService::class);
        $this->assertSame('Send the game_id', $service->updateGame(null, null)['message']);
        $this->assertSame('This game was not found', $service->updateGame(PHP_INT_MAX, null)['message']);

        DB::table('all_games')->delete();
        $this->assertSame([['problem' => false, 'line' => 'Games: none added yet']], ProviderStatus::watchRows());

        // the error page of the report asks this one (the contract test above checks the page asks it by this name)
        $this->assertSame('Try again', __('games_utd::dashboard.try_again'));
        app()->setLocale('ar');
        $this->assertSame('أعد المحاولة', __('games_utd::dashboard.try_again'));
    }
}
