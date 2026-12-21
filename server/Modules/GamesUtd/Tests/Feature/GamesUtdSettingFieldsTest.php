<?php

namespace Modules\GamesUtd\Tests\Feature;

use App\Support\FeatureSwitch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Support\SettingFields;
use Tests\TestCase;

/** The games bar number is this feature's field on the games settings page (SettingFields). */
final class GamesUtdSettingFieldsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['games', 'games_utd'] as $slug) {
            DB::table('app_features')->updateOrInsert(['slug' => $slug], ['name' => $slug, 'name_ar' => $slug, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
            Cache::forget('app_feature_status_' . $slug);
        }
        FeatureSwitch::flush();
        Cache::forever('all_configs', []);
    }

    protected function tearDown(): void
    {
        Cache::forget('all_configs');
        foreach (['games', 'games_utd'] as $slug) {
            Cache::forget('app_feature_status_' . $slug);
        }
        FeatureSwitch::flush();
        parent::tearDown();
    }

    public function test_the_games_bar_number_is_registered_by_the_addon_that_reads_it(): void
    {
        $field = SettingFields::all()['game_bar'] ?? null;
        $this->assertNotNull($field, 'the provider add-on registers its number on the games settings page');
        $this->assertSame('game_map_win_coins', $field['config'], 'the stored name is kept');
        $this->assertSame(10000, SettingFields::value($field));
        $this->assertStringNotContainsStringIgnoringCase('map', $field['label'] . $field['hint']);
    }

    public function test_the_games_settings_page_draws_the_add_ons_number_with_its_value(): void
    {
        $fields = array_map(fn (array $f) => $f + ['value' => SettingFields::value($f)], SettingFields::all());
        $html = view('games::admin.games_settings', compact('fields'))->render();
        $this->assertStringContainsString('name="field[game_bar]"', $html);
        $this->assertStringContainsString('value="10000"', $html, 'the field shows the current number');
    }
}
