<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * The Save button of a settings page (more=false) stands alone in its .pnl-split, and its end corners came out square because the rule that squares them
 * for a button with a chevron next to it matched the first child whether or not another follows. The corners are squared only when the button is NOT the
 * last child; the built bundle carries the same rule.
 */
class PanelSaveAloneKeepsItsCornersTest extends TestCase
{
    private function endCornerRules(string $css): array
    {
        preg_match_all('/([^{}]*\.pnl-split>\.pnl-btn:first-child[^{}]*)\{[^}]*border-(?:start|end)-(?:start|end)-radius:0[^}]*\}/', $css, $m);

        return $m[1];
    }

    public function test_a_lone_save_button_is_the_first_and_the_last_child_and_with_the_chevron_it_is_not_the_last(): void
    {
        $alone = Blade::render('<x-panel.save-bar :more="false" />');
        $with = Blade::render('<x-panel.save-bar />');

        $this->assertSame(1, substr_count($alone, 'pnl-btn pnl-btn--primary'), 'one button when more is false');
        $this->assertStringNotContainsString('data-pop', $alone);
        $this->assertStringContainsString('data-pop', $with, 'the chevron follows the button when there is more to offer');
    }

    public function test_the_end_corners_are_squared_only_for_a_button_that_has_a_chevron_after_it(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 3) . '/public/css/panel-kit.css');
        $rules = $this->endCornerRules($css);

        $this->assertNotSame([], $rules, 'the rule that joins the button to its chevron is there');
        foreach ($rules as $selector) {
            $this->assertStringContainsString(':not(:last-child)', $selector, 'a lone button keeps its rounded end corners: ' . trim($selector));
        }
    }

    public function test_the_built_bundle_carries_the_same_rule(): void
    {
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/public/build/panel/manifest.json'), true);
        $css = (string) file_get_contents(dirname(__DIR__, 3) . '/public/build/panel/' . $manifest['bundles']['css-ui']['file']);
        $rules = $this->endCornerRules($css);

        $this->assertNotSame([], $rules);
        foreach ($rules as $selector) {
            $this->assertStringContainsString(':not(:last-child)', $selector);
        }
    }
}
