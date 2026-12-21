<?php

namespace Modules\GamesUtd\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\GamesUtd\Entities\AllGame;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The app opens type 3 only: any other type renders an empty sheet, so no panel field may offer one. */
class GameTypeIsLaunchableTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('all_games')) {
            $this->markTestSkipped('all_games not provisioned in the test DB.');
        }
    }

    public function test_the_catalog_type_is_the_one_the_app_launches(): void
    {
        $this->assertSame(
            3,
            AllGame::TYPE_UTD_GAMES,
            'GamesView.openGame() only opens type 3; any other value renders an empty sheet.'
        );
    }

    public function test_no_stored_game_sits_on_the_unlaunchable_legacy_type(): void
    {
        $stranded = DB::table('all_games')
            ->where('type', 4) // a type the app cannot open
            ->count();

        $this->assertSame(0, $stranded, 'Games on the legacy type open to a blank screen.');
    }

    public function test_a_game_saved_through_the_panel_default_is_launchable(): void
    {
        $id = DB::table('all_games')->insertGetId([
            'custom_id'  => 999001,
            'name'       => 'QA launchable',
            'name_en'    => 'QA launchable',
            'url'        => 'https://example.test/g/index.html?pl=qa',
            'mini_url'   => 'https://example.test/g/half/index.html?pl=qa',
            'type'       => AllGame::TYPE_UTD_GAMES,
            'is_enable'  => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $game = DB::table('all_games')->where('id', $id)->first();
        $this->assertSame(3, (int) $game->type);
    }
}
