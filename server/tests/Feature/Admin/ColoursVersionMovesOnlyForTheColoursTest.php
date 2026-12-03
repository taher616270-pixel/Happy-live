<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Classes\AppSetting;
use App\Models\Setting;
use App\Support\PanelColors;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\TestCase;

/**
 * Every move of colors_updated_at makes every phone fetch the colours again. It moved for any key that ends in _color (a feature's own colour
 * setting, the body theme's), for every background_*, gradient_*, nav_* and bottom_nav_* key, for the names of fields the colours answer only
 * computes (card_color, text_primary_color, the *_grad ones) and for the palette_* rows of the retired per-look system. It moves for a save of
 * what the answer is built from and nothing else: the six colours the panel owns (palette_<role>) and the bottom-bar icons, which are app icons now
 * (App\Support\AppIcons, not settings rows): a write of one must still reach the phones at once, and a settings row named like the old ones moves nothing.
 */
class ColoursVersionMovesOnlyForTheColoursTest extends TestCase
{
    use DatabaseTransactions, IsolatesAppSettingsFile;

    /** the number every key of the file starts from; a move is a number past it */
    private const OLD = 1793280987;

    /** the colours version, which the observer writes, and the two numbers nothing writes or reads now (the colour time and the background's: app-check compares every flag of the colours with the colours version) */
    private const VERSIONS = ['colors_updated_at', 'color_setting_updated_at', 'ground_updated_at'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupAppSettingsFiles((string) json_encode(array_fill_keys(self::VERSIONS, self::OLD)));
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    /** @return array<string, int> the versions as the settings file holds them */
    private function versions(): array
    {
        $file = json_decode((string) file_get_contents(AppSetting::dataPath()), true, 512, JSON_THROW_ON_ERROR);

        return array_map('intval', array_intersect_key($file, array_flip(self::VERSIONS)));
    }

    /** through the model, as every writer does: the observer is what moves the versions */
    private function save(string $key, string $value = '#123456'): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /** @return array<string, array{0: string}> */
    public static function theSixColours(): array
    {
        return [
            'primary' => ['primary'], 'secondary' => ['secondary'], 'background' => ['background'],
            'card' => ['card'], 'text' => ['text'], 'header' => ['header'],
        ];
    }

    #[DataProvider('theSixColours')]
    public function test_a_save_of_one_of_the_six_colours_moves_the_version(string $role): void
    {
        $this->save(PanelColors::key($role));

        $now = $this->versions();
        $this->assertGreaterThan(self::OLD, $now['colors_updated_at'], 'the colours version');
        $this->assertSame(self::OLD, $now['color_setting_updated_at'], 'no save writes the retired colour time: color_time is compared with the colours version');
        $this->assertSame(self::OLD, $now['ground_updated_at'], 'no save writes the retired background number');
    }

    public function test_the_six_of_the_provider_are_the_six_the_panel_owns(): void
    {
        $this->assertSame(PanelColors::roles(), array_keys(self::theSixColours()));
    }

    /** a tab in the bottom bar's slot 7, so that the icons of that slot exist */
    private function tabInSlotSeven(): void
    {
        \App\Admin\Support\PanelSlots::register('default_screen.option', 'icons_test', 'icons_test', ['label' => 'Seven', 'enabled' => fn () => true, 'nav_tab' => 7]);
        \App\Support\AppIcons::flush();
    }

    protected function tearDownIcons(): void
    {
        \App\Admin\Support\PanelSlots::forget('default_screen.option', 'icons_test');
        \App\Support\AppIcons::flush();
    }

    public function test_a_write_of_a_bottom_bar_app_icon_moves_the_colours_version_and_the_icons_version(): void
    {
        $this->tabInSlotSeven();
        try {
            \Illuminate\Support\Facades\DB::table('app_icons')->where('key', 'base.nav.slot_7.active')->delete();
            \Illuminate\Support\Facades\DB::table('app_icons')->insert(['key' => 'base.nav.slot_7.active', 'feature' => 'base', 'surface' => 'nav', 'path' => 'images/' . str_repeat('a', 32) . '.png', 'mime' => 'image/png', 'created_at' => now(), 'updated_at' => now()]);
            \App\Support\AppIcons::publish('base.nav.slot_7.active');

            $this->assertGreaterThan(self::OLD, $this->versions()['colors_updated_at']);
            $this->assertSame(self::OLD, $this->versions()['color_setting_updated_at']);
        } finally {
            $this->tearDownIcons();
        }
    }

    public function test_a_write_of_a_feature_app_icon_moves_the_icons_version_and_leaves_the_colours_version(): void
    {
        $before = \App\Support\AppIcons::version();
        \App\Support\AppIcons::publish('vip.menu.icon');

        $this->assertGreaterThan($before, \App\Support\AppIcons::version(), 'the phones are told the icons changed');
        $this->assertSame(array_fill_keys(self::VERSIONS, self::OLD), $this->versions(), 'an icon that is not in the bar made every phone fetch the colours again');
    }

    public function test_a_new_bottom_bar_icon_reaches_the_colours_answer_at_once_not_after_the_hour_it_is_cached_for(): void
    {
        $this->tabInSlotSeven();
        try {
            \Illuminate\Support\Facades\DB::table('app_icons')->where('key', 'base.nav.slot_7.active')->delete();
            $first = $this->getJson('/api/colors')->assertOk()->json('data.nav_icons.6.active');

            \Illuminate\Support\Facades\DB::table('app_icons')->insert(['key' => 'base.nav.slot_7.active', 'feature' => 'base', 'surface' => 'nav', 'path' => 'images/' . str_repeat('b', 32) . '.png', 'mime' => 'image/png', 'created_at' => now(), 'updated_at' => now()]);
            \App\Support\AppIcons::publish('base.nav.slot_7.active');

            $second = $this->getJson('/api/colors')->assertOk()->json('data.nav_icons.6.active');
            $this->assertNotSame($first, $second, 'the answer is cached under the colours version: an icon write that leaves the version where it was is served the old icon');
            $this->assertStringContainsString(str_repeat('b', 32), (string) $second);
        } finally {
            \Illuminate\Support\Facades\DB::table('app_icons')->where('key', 'base.nav.slot_7.active')->delete();
            $this->tearDownIcons();
        }
    }

    public function test_the_old_nav_icon_settings_rows_are_not_read_any_more_and_move_nothing(): void
    {
        foreach (['nav_icon_1', 'nav_icon_active_4', 'nav_icon_inactive_7'] as $key) {
            $this->save($key, 'images/' . str_repeat('a', 32) . '.png');
        }

        $this->assertSame(self::OLD, $this->versions()['colors_updated_at']);
        $icons = $this->getJson('/api/colors')->assertOk()->json('data.nav_icons');
        $this->assertSame('', $icons[0]['active'] . $icons[3]['active'] . $icons[6]['inactive']);
    }

    /** @return array<string, array{0: string}> */
    public static function keysThatAreNotWhatTheAnswerIsBuiltFrom(): array
    {
        return [
            'a feature colour setting' => ['agency_badge_color'],
            'the body theme colour' => ['background_body_theme_color'],
            'a stop of the body theme ramp' => ['background_body_theme_color_one'],
            'a colour key of a form' => ['text_color'],
            'card_color, a field the answer computes' => ['card_color'],
            'icon_color' => ['icon_color'],
            'button_text_color' => ['button_text_color'],
            'text_primary_color' => ['text_primary_color'],
            'text_secondary_color' => ['text_secondary_color'],
            'text_header_color' => ['text_header_color'],
            'app_primary_color' => ['app_primary_color'],
            'background_color' => ['background_color'],
            'bottom_nav_bottom_color' => ['bottom_nav_bottom_color'],
            'bottom_nav_active_color' => ['bottom_nav_active_color'],
            'bottom_nav_inactive_color' => ['bottom_nav_inactive_color'],
            'dark_mode_color' => ['dark_mode_color'],
            'light_mode_color' => ['light_mode_color'],
            'a gradient sibling' => ['card_color_grad'],
            'a direction' => ['body_direction'],
            'a reverse flag' => ['body_reverse'],
            'a colour type' => ['card_color_type'],
            'the retired background type' => ['background_type'],
            'the retired gradient' => ['gradient_1'],
            'the retired app background' => ['app_background'],
            'the retired body region' => ['body_bg'],
            'the retired nav region' => ['nav_bg'],
            'the retired dark switch' => ['dark_mode'],
            'a retired per-look row (light)' => ['palette_light_primary'],
            'a retired per-look row (dark)' => ['palette_dark_background'],
            'a palette_ key that is none of the six' => ['palette_tertiary'],
            'a bottom-bar slot past the last' => ['nav_icon_8'],
            'a bottom-bar slot before the first' => ['nav_icon_active_0'],
            'a key that only starts like the icons' => ['nav_icon_active_1_note'],
            'a key that starts like a colour row' => ['palette_primary_note'],
        ];
    }

    #[DataProvider('keysThatAreNotWhatTheAnswerIsBuiltFrom')]
    public function test_a_save_of_any_other_key_leaves_every_version_where_it_was(string $key): void
    {
        $this->save($key);

        $this->assertSame(array_fill_keys(self::VERSIONS, self::OLD), $this->versions(), "a save of $key made every phone fetch the colours again");
    }
}
