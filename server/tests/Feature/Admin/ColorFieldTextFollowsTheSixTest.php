<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\Support\AccentButton;
use App\Support\PanelColors;
use App\Support\PanelPalette;
use App\Support\PanelTheme;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Owner decision 2026-11-03: no colour is typed in the code. The two texts the colour field judges a colour by (the light one and the dark one) used to be
 * two hex constants of AccentButton; they are the palette's own roles now (PanelTheme::textOnFill), so they follow Settings > App colors like everything else.
 */
class ColorFieldTextFollowsTheSixTest extends TestCase
{
    use DatabaseTransactions;

    private const SIX = ['primary' => '#047857', 'secondary' => '#1D4ED8', 'background' => '#F6F8FC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF'];

    /** a text colour that is not the one of the default six, on a dark identity */
    private const OTHER = ['primary' => '#7C3AED', 'secondary' => '#F59E0B', 'background' => '#101820', 'card' => '#1B2733', 'text' => '#F2F4F6', 'header' => '#101820'];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function store(array $six): void
    {
        foreach ($six as $role => $hex) {
            DB::table('settings')->updateOrInsert(['key' => PanelColors::key($role)], ['value' => $hex]);
        }
    }

    public function test_the_two_texts_are_roles_of_the_light_look_and_the_tokens_the_panel_prints(): void
    {
        foreach ([self::SIX, self::OTHER] as $six) {
            $this->store($six);
            $palette = PanelPalette::compute(PanelColors::six());
            $on = PanelTheme::textOnFill();
            $light = PanelTheme::tokens()['light'];

            $this->assertSame($palette['light']['on_dark'], $on['light']);
            $this->assertSame($palette['light']['text'], $on['dark']);
            $this->assertSame($light['--on-color'], $on['light'], 'the light one is the text the panel prints on a coloured fill');
            $this->assertSame($light['--text-primary'], $on['dark'], 'the dark one is the text colour of the light look');
            $this->assertSame($on, PanelTheme::textOnFill(PanelColors::six()), 'the six given explicitly is the six the panel reads');
        }
    }

    public function test_the_text_follows_a_new_six(): void
    {
        $this->store(self::SIX);
        $before = PanelTheme::textOnFill();
        $this->store(self::OTHER);
        $after = PanelTheme::textOnFill();

        $this->assertNotSame($before['dark'], $after['dark'], 'a new text colour is a new dark text');
        $this->assertSame(PanelColors::six()['text'], $after['dark'], 'the text colour reads on the page, so it is kept as it is');
    }

    public function test_the_verdict_judges_a_colour_by_those_two_texts_and_nothing_typed(): void
    {
        $colours = ['#047857', '#FFD400', '#7A7A7A', '#1D4ED8', '#FFFFFF', '#0B1020', '#DC2626', '#F59E0B'];
        foreach ([self::SIX, self::OTHER] as $six) {
            $this->store($six);
            $on = PanelTheme::textOnFill();
            foreach ($colours as $hex) {
                $v = AccentButton::verdict($hex);
                $light = PanelPalette::contrast(PanelPalette::rgb($hex), PanelPalette::rgb($on['light']));
                $dark = PanelPalette::contrast(PanelPalette::rgb($hex), PanelPalette::rgb($on['dark']));
                $by = $light >= 4.5 ? 'light' : ($dark >= 4.5 ? 'dark' : null);

                $this->assertNotNull($v, $hex);
                $this->assertSame($by, $v['text'], "$hex on the six of {$six['background']}");
                $this->assertSame($by === null ? null : $on[$by], $v['on'], $hex);
                $this->assertSame(floor($light * 10) / 10, $v['light'], $hex);
                $this->assertSame(floor($dark * 10) / 10, $v['dark'], $hex);
            }
        }
        $this->assertNull(AccentButton::verdict('red'), 'not a colour');
        $this->assertNull(AccentButton::verdict('#12345'));
    }

    public function test_the_verdict_takes_the_two_texts_it_is_given(): void
    {
        $v = AccentButton::verdict('#808080', ['light' => '#000000', 'dark' => '#FFFFFF']);

        $this->assertSame('light', $v['text'], 'the first one that reaches 4.5 wins, whatever it is called');
        $this->assertSame('#000000', $v['on']);
    }

    public function test_the_field_prints_the_palette_texts_for_the_script_and_only_when_it_shows_a_verdict(): void
    {
        $this->store(self::OTHER);
        $on = PanelTheme::textOnFill();

        $shown = Blade::render('<x-panel.color-field name="c" label="Colour" value="#1A73E8" />');
        $this->assertStringContainsString('data-light="' . $on['light'] . '"', $shown);
        $this->assertStringContainsString('data-dark="' . $on['dark'] . '"', $shown);

        $plain = Blade::render('<x-panel.color-field name="c" label="Colour" value="#1A73E8" :contrast="false" />');
        $this->assertStringNotContainsString('data-light', $plain);
        $this->assertStringNotContainsString('pnl-color__verdict', $plain);
        $this->assertStringContainsString('<button type="button" class="pnl-color__pick" data-color-pick data-value="#1A73E8"', $plain, 'a colour field with no verdict still shows its colour');
        $this->assertStringNotContainsString('is-invalid', $plain);

        $bad = Blade::render('<x-panel.color-field name="c" label="Colour" value="#12" :contrast="false" />');
        $this->assertStringContainsString('is-invalid', $bad, 'and still refuses what is not a colour');
    }
}
