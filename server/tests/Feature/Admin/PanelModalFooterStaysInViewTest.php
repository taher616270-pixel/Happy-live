<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Tests\TestCase;

/**
 * On a phone a long dialog (set a room admin) pushed its Save / Cancel off the screen. The phone skin made the WHOLE
 * .modal-content scroll (overflow-y:auto), so the footer scrolled away with the form. The content must clip, and the body must be what scrolls, with the
 * header and the footer fixed; the built bundles carry the same rules.
 */
class PanelModalFooterStaysInViewTest extends TestCase
{
    private function css(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }

    private function bundle(string $name): string
    {
        $manifest = json_decode($this->css('public/build/panel/manifest.json'), true);

        return $this->css('public/build/panel/' . $manifest['bundles'][$name]['file']);
    }

    public function test_the_phone_skin_clips_the_dialog_and_does_not_scroll_it_whole(): void
    {
        foreach ([$this->css('public/css/engine-skin.css'), $this->bundle('css-pre')] as $css) {
            $this->assertMatchesRegularExpression('/\.modal-dialog\s*\.modal-content\s*\{[^}]*overflow:\s*hidden/', $css);
            $this->assertDoesNotMatchRegularExpression('/\.modal-content\s*\{[^}]*overflow-y:\s*auto/', $css);
        }
    }

    public function test_the_body_scrolls_inside_a_column_and_the_footer_does_not(): void
    {
        foreach ([$this->css('public/css/panel-engine.css'), $this->bundle('css-base')] as $css) {
            $this->assertMatchesRegularExpression('/\.modal-content\s*\{[^}]*display:\s*flex;\s*flex-direction:\s*column[^}]*max-height:\s*calc\(100dvh/', $css);
            $this->assertMatchesRegularExpression('/@media ?\(max-width:767px\)\{[^@]*\.modal-body\{[^}]*overflow-y:\s*auto/', $css, 'the body scrolls on a phone');
            $outsidePhone = preg_replace('/@media ?\(max-width:767px\)\{(?:[^{}]*\{[^{}]*\})*\s*\}/', '', $css);
            $this->assertDoesNotMatchRegularExpression('/\.modal-body\s*\{[^}]*overflow-y:\s*auto/', $outsidePhone, 'on the desktop a picker opened in a body is not clipped');
            $this->assertMatchesRegularExpression('/\.modal-header,\s*\.modal-footer\s*\{[^}]*flex:\s*none/', $css);
            $this->assertMatchesRegularExpression('/\.modal-content>form\s*\{[^}]*flex-direction:\s*column/', $css);
        }
    }

    public function test_the_save_and_cancel_buttons_sit_in_a_row_with_a_gap_and_no_clearfix_items(): void
    {
        foreach ([$this->css('public/css/panel-engine.css'), $this->bundle('css-base')] as $css) {
            $this->assertMatchesRegularExpression('/\.modal-footer\s*\{[^}]*display:\s*flex[^}]*gap:\s*8px/', $css);
            $this->assertDoesNotMatchRegularExpression('/\.modal-footer:(?:before|after)/', $css, 'the clearfix pseudo-elements would be empty flex items');
        }
    }

    public function test_the_footer_keeps_the_buttons_on_the_right_in_both_directions_and_the_reset_at_the_left(): void
    {
        foreach ([$this->css('public/css/panel-engine.css'), $this->bundle('css-base')] as $css) {
            $this->assertMatchesRegularExpression('/\.modal-footer\s*\.btn\+\.btn\s*\{[^}]*margin-left:\s*0/', $css, 'the gap is the flex gap, not a left margin on top of it');
            $this->assertMatchesRegularExpression('/\[dir=rtl\]\s*\.modal-footer\s*\{[^}]*justify-content:\s*flex-start/', $css, 'flex-start is the right edge in rtl: Arabic keeps the buttons where text-align:right had them');
            $this->assertMatchesRegularExpression('/\.modal-footer\s*\.pull-left\s*\{[^}]*order:\s*-1[^}]*margin-right:\s*auto/', $css, 'a float:left button (filter Reset) is ignored by flex: it is pushed to the far left, away from Submit');
            $this->assertMatchesRegularExpression('/\[dir=rtl\]\s*\.modal-footer\s*\.pull-left\s*\{[^}]*order:\s*0/', $css);
            $this->assertMatchesRegularExpression('/\[dir=rtl\]\s*\.modal-header\s*\.close\s*\{[^}]*float:\s*left/', $css, 'the x leaves the title in rtl');
        }
    }

    public function test_on_a_desktop_the_footer_sticks_to_the_bottom_of_the_screen(): void
    {
        foreach ([$this->css('public/css/panel-engine.css'), $this->bundle('css-base')] as $css) {
            $this->assertMatchesRegularExpression('/@media ?\(min-width:768px\)\{[^@]*\.modal-footer\{[^}]*position:\s*sticky[^}]*bottom:\s*0/', $css, 'a tall dialog scrolls with the page on a desktop, so Save / Cancel must stay in view');
        }
    }
    /** a declaration that takes what it styles out of the screen; "!important" is dropped with or without a space before it (the build writes 0!important) */
    private static function hides(string $declaration): bool
    {
        $declaration = (string) preg_replace('/\s*!\s*important\s*$/i', '', trim($declaration));

        return preg_match('/^(display:\s*(none|contents)|visibility:\s*(hidden|collapse)|opacity:\s*0(\.0+)?|(max-)?(width|height):\s*0(px|%)?|font-size:\s*0(px)?|line-height:\s*0(px)?|clip(-path)?:\s*\S.*|transform:\s*scale\(0\)|position:\s*absolute|(left|right|top|bottom):\s*-\d+(\.\d+)?[a-z%]*)$/i', $declaration) === 1;
    }

    public function test_the_hiding_check_sees_a_declaration_however_it_is_written(): void
    {
        foreach (['display:none', 'display: none !important', 'display:none!important', 'display:none ! important', 'display:contents', 'visibility:hidden!important', 'opacity:0', 'width:0%', 'height:0px!important', 'bottom:-0.5em', 'line-height:0', 'font-size:0', 'bottom:-20px', 'left:-999px', 'position:absolute'] as $hides) {
            $this->assertTrue(self::hides($hides), $hides . ' hides');
        }
        foreach (['display:flex', 'display:flex!important', 'bottom:0', 'position:sticky', 'width:100%', 'margin-right:auto', 'order:-1', 'gap:8px', 'opacity:1', 'opacity:0.5', 'width:0.5em', 'bottom:0'] as $keeps) {
            $this->assertFalse(self::hides($keeps), $keeps . ' keeps it');
        }
    }

    /**
     * A mutant with display:none on .pull-left (the filter dialog Reset disappears) passed, because the other tests only look for the
     * rules that place the buttons. No rule of the footer may take a button out of the screen, in the source or in the built bundle (a media block counts).
     */
    public function test_no_footer_rule_hides_a_button_or_the_footer(): void
    {
        foreach (['public/css/panel-engine.css' => $this->css('public/css/panel-engine.css'), 'css-base bundle' => $this->bundle('css-base')] as $file => $css) {
            $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
            preg_match_all('/([^{}@]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
            $seen = 0;
            foreach ($rules as [, $selector, $body]) {
                if (! str_contains($selector, '.modal-footer')) {
                    continue;
                }
                $seen++;
                foreach (explode(';', $body) as $declaration) {
                    $this->assertFalse(self::hides($declaration), 'in ' . $file . ' the rule "' . trim($selector) . '" hides what is in a dialog footer (Save / Cancel / Reset): ' . trim($declaration));
                }
            }
            $this->assertGreaterThan(4, $seen, 'the footer rules were found in ' . $file);
        }
    }

    public function test_the_kit_dialog_follows_the_visible_screen_and_a_wrapping_form_keeps_its_foot(): void
    {
        foreach ([$this->css('public/css/panel-kit.css'), $this->bundle('css-ui')] as $css) {
            $this->assertStringContainsString('max-height:88dvh', $css);
            $this->assertMatchesRegularExpression('/\.pnl-modal__panel>form\s*\{[^}]*flex-direction:\s*column/', $css);
        }
    }
}
