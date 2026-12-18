<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Tests\TestCase;

/**
 * On a phone the pill tabs (VIP privileges, the store) were one line wider than the screen with overflow:visible, so the card cut it and
 * the tabs after "Chat Bubble" could not be reached. The pill strip scrolls sideways like the underline strip (the wrap variant still folds into rows), the script opens it
 * on the chosen pill and fades the edge that hides tabs, and the built bundles carry the same.
 */
class PanelPillTabsScrollOnAPhoneTest extends TestCase
{
    private function read(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }

    private function bundle(string $name): string
    {
        $manifest = json_decode($this->read('public/build/panel/manifest.json'), true);

        return $this->read('public/build/panel/' . $manifest['bundles'][$name]['file']);
    }

    public function test_the_pill_strip_scrolls_sideways_and_is_not_left_visible(): void
    {
        foreach ([$this->read('public/css/panel-kit.css'), $this->bundle('css-ui')] as $css) {
            $this->assertMatchesRegularExpression('/\.pnl-tabs--pill\s*\{[^}]*overflow-x:\s*auto/', $css);
            $this->assertDoesNotMatchRegularExpression('/\.pnl-tabs--pill\s*\{[^}]*overflow:\s*visible/', $css);
            $this->assertMatchesRegularExpression('/\.pnl-tabs--wrap\s*\{[^}]*overflow:\s*visible/', $css, 'a wrapping strip folds into rows, it does not scroll');
        }
    }

    public function test_the_script_opens_a_pill_strip_on_its_chosen_pill(): void
    {
        $js = $this->read('public/js/panel-kit.js');
        $this->assertStringContainsString('.pnl-tabs:not(.pnl-tabs--wrap)', $js);
        $this->assertStringNotContainsString(':not(.pnl-tabs--pill)', $js);
        $this->assertStringContainsString('.pnl-tabs:not(.pnl-tabs--wrap)', $this->bundle('body-js'));
    }

    public function test_on_a_phone_the_pill_strip_fills_its_card_and_its_focus_ring_is_not_clipped(): void
    {
        foreach ([$this->read("public/css/panel-kit.css"), $this->bundle("css-ui")] as $css) {
            $this->assertMatchesRegularExpression("/@media ?\(max-width:720px\)\{\.pnl-tabs--pill\{[^}]*display:flex[^}]*margin-inline:0/", $css);
            $this->assertMatchesRegularExpression("/\.pnl-tabs--pill \.pnl-tab:focus-visible\s*\{[^}]*outline-offset:\s*-2px/", $css, "the ring is drawn inside the clipping strip");
        }
    }
}
