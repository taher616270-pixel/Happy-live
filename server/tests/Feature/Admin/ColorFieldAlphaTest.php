<?php

namespace Tests\Feature\Admin;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/** x-panel.color-field: the default mode is the field it always was (#RGB / #RRGGBB); alpha=true also accepts #AARRGGBB, drawn over a chequered ground. */
class ColorFieldAlphaTest extends TestCase
{
    public function test_the_default_field_is_unchanged_seven_characters_with_a_verdict_and_no_alpha_marks(): void
    {
        $html = Blade::render('<x-panel.color-field name="c" label="Colour" value="#1A73E8" />');

        $this->assertStringContainsString('maxlength="7"', $html);
        $this->assertStringContainsString('pnl-color__preview', $html);
        $this->assertStringContainsString('pnl-color__verdict', $html);
        $this->assertStringContainsString('<button type="button" class="pnl-color__pick" data-color-pick data-value="#1A73E8"', $html);
        $this->assertStringContainsString('class="pnl-color__swatch"', $html);
        $this->assertStringNotContainsString('data-alpha', $html);
        $this->assertStringNotContainsString('pnl-color__alpha', $html);
        $this->assertStringNotContainsString('pnl-color__swatch--alpha', $html);
    }

    public function test_the_default_field_still_refuses_an_eight_digit_value(): void
    {
        $html = Blade::render('<x-panel.color-field name="c" label="Colour" value="#80112233" />');

        $this->assertStringContainsString('is-invalid', $html);
        $this->assertStringContainsString('The colour is not valid', $html);
    }

    public function test_alpha_accepts_aarrggbb_and_draws_it_as_css_rrggbbaa_over_the_chequers(): void
    {
        $html = Blade::render('<x-panel.color-field name="scrim" label="Scrim" value="#80112233" :alpha="true" />');

        $this->assertStringContainsString('maxlength="9"', $html);
        $this->assertStringContainsString('data-alpha', $html);
        $this->assertStringContainsString('pnl-color__swatch--alpha', $html);
        $this->assertStringContainsString('style="--c:#11223380"', $html);
        $this->assertStringContainsString('<button type="button" class="pnl-color__pick" data-color-pick data-value="#112233"', $html);
        $this->assertStringContainsString('value="#80112233"', $html);
        $this->assertStringNotContainsString('is-invalid', $html);
        $this->assertStringNotContainsString('pnl-color__verdict', $html, 'a translucent colour has no contrast verdict');
        $this->assertStringNotContainsString('pnl-color__preview', $html);
    }

    public function test_alpha_still_accepts_the_opaque_forms(): void
    {
        foreach (['#112233' => '#112233', '#123' => '#112233'] as $in => $css) {
            $html = Blade::render('<x-panel.color-field name="c" label="C" value="' . $in . '" :alpha="true" />');
            $this->assertStringNotContainsString('is-invalid', $html, $in);
            $this->assertStringContainsString('style="--c:' . $css . '"', $html, $in);
        }
    }

    public function test_alpha_refuses_what_is_not_a_colour(): void
    {
        foreach (['#1122334', '#GG112233', 'red', '#1234'] as $bad) {
            $html = Blade::render('<x-panel.color-field name="c" label="C" value="' . $bad . '" :alpha="true" />');
            $this->assertStringContainsString('is-invalid', $html, $bad);
        }
    }

    public function test_an_empty_alpha_field_is_neutral(): void
    {
        $html = Blade::render('<x-panel.color-field name="c" label="C" value="" :alpha="true" />');

        $this->assertStringNotContainsString('is-invalid', $html);
        $this->assertStringContainsString('<button type="button" class="pnl-color__pick" data-color-pick data-value=""', $html);
    }

    public function test_the_script_and_the_style_know_the_alpha_mode(): void
    {
        $js = file_get_contents(public_path('js/panel-kit.js'));
        $css = file_get_contents(public_path('css/panel-kit.css'));

        $this->assertStringContainsString("hasAttribute('data-alpha')", $js);
        $this->assertStringContainsString('function paintAlpha', $js);
        $this->assertStringContainsString('.pnl-color__swatch--alpha', $css);
        $this->assertStringContainsString('.pnl-color__alpha', $css);
    }
}
