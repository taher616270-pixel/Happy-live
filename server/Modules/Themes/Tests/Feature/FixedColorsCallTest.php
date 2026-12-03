<?php

namespace Modules\Themes\Tests\Feature;

use App\Models\AppFeature;
use App\Support\FeatureCalls;
use App\Support\FeatureSwitch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Modules\Themes\Services\ThemeBook;
use Modules\Themes\Services\ThemeTemplates;
use Tests\TestCase;

/**
 * The panel's colours page (the base) asks the call `themes.fixed_colors_active` whether the theme in force keeps colours of its own: a named theme does (its `themes.palette` is a
 * palette), the default one and a theme built by hand from the form do not, and with no theme on the answer is no. The text it shows is in Arabic and English.
 */
final class FixedColorsCallTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        AppFeature::updateOrCreate(['slug' => 'themes'], ['name' => 'themes', 'status' => 1]);
        Cache::forget('app_feature_status_themes');
        FeatureSwitch::flush();
        Cache::flush();
    }

    private function active(): bool
    {
        return FeatureCalls::call('themes.fixed_colors_active', null) === true;
    }

    public function test_the_call_is_the_themes_and_says_no_while_no_theme_is_on(): void
    {
        $this->assertArrayHasKey('themes.fixed_colors_active', FeatureCalls::registered());
        $this->assertSame('themes', FeatureCalls::registered()['themes.fixed_colors_active']);
        $this->assertFalse($this->active(), 'no theme on: the panel colours are the app\'s');
    }

    public function test_a_named_theme_has_fixed_colours_and_the_classic_one_and_a_hand_made_one_have_not(): void
    {
        foreach (['naqi', 'asri', 'zujaji', 'mico'] as $key) {
            $template = collect(ThemeTemplates::all())->firstWhere('key', $key);
            $theme = ThemeBook::save(null, $template['name'], $template['looks'], fromTemplate: true);
            ThemeBook::activate($theme->id);
            $palette = ((array) ThemeBook::answer()['looks'])['themes.palette'] ?? null;
            $this->assertSame($palette !== null, $this->active(), "{$key}: fixed colours exactly when the theme names a palette");
            if ($key !== 'mico') {
                $this->assertTrue($this->active(), "{$key} is a named theme with a palette of its own");
            }
        }

        $classic = collect(ThemeTemplates::all())->firstWhere('key', 'classic');
        $theme = ThemeBook::save(null, $classic['name'], $classic['looks'], fromTemplate: true);
        ThemeBook::activate($theme->id);
        $this->assertFalse($this->active(), 'the default theme takes the panel colours');

        $naqi = collect(ThemeTemplates::all())->firstWhere('key', 'naqi');
        $theme = ThemeBook::save(null, $naqi['name'], $naqi['looks'], fromTemplate: true);
        ThemeBook::activate($theme->id);
        $this->assertTrue($this->active());
        ThemeBook::deactivate();
        $this->assertFalse($this->active(), 'turned off again: the panel colours');
    }

    public function test_an_explicit_classic_palette_is_not_a_fixed_colour_theme(): void
    {
        $theme = ThemeBook::save(null, 'explicit classic', ['themes.palette' => 'classic']);
        ThemeBook::activate($theme->id);
        $this->assertSame('classic', ((array) ThemeBook::answer()['looks'])['themes.palette'] ?? null, 'the theme names the classic palette');
        $this->assertFalse($this->active(), 'the classic palette is the panel colours: nothing is fixed');
    }

    public function test_the_text_is_there_in_arabic_and_english_and_says_to_switch_to_the_default_theme(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $text = trans('themes::colors.locked', [], $locale);
            $this->assertNotSame('themes::colors.locked', $text, "{$locale} has the text");
            $this->assertGreaterThan(30, mb_strlen($text));
        }
        $this->assertDoesNotMatchRegularExpression('/[A-Za-z]{4,}/', trans('themes::colors.locked', [], 'ar'), 'the Arabic text is Arabic');
    }
}
