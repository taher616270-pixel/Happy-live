<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Tests\TestCase;

/**
 * A strip of 8 tabs (Third Party settings) opened on ?svc=<a tab past the screen> left the active tab hidden (the cut part is on the left in Arabic).
 * The kit scrolls the strip itself - never the page - to the active tab on load, after a pjax visit, on a click, and again when the strip changes
 * width or a late font moves the tabs; a strip the user scrolled by hand and whose active tab is still seen stays where it is.
 */
class PanelKitTabsActiveIntoViewTest extends TestCase
{
    private function read(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/' . $path);
    }

    public function test_the_strip_scrolls_itself_and_not_the_page(): void
    {
        $js = $this->read('public/js/panel-kit.js');

        $this->assertStringContainsString('strip.scrollBy({left:', $js);
        $this->assertDoesNotMatchRegularExpression('/\.pnl-tab[^;\n]*\.scrollIntoView\(/', $js, 'scrollIntoView on a tab can move the whole page');
    }

    public function test_a_hidden_active_tab_comes_back_when_the_strip_resizes_or_a_font_arrives(): void
    {
        $js = $this->read('public/js/panel-kit.js');

        $this->assertStringContainsString('new ResizeObserver(', $js);
        $this->assertStringContainsString('document.fonts.ready.then(fitAllTabs)', $js);
        $this->assertMatchesRegularExpression('/b\.left < r\.left - 1 \|\| b\.right > r\.right \+ 1\) centreActiveTab\(strip, false\); else fadeTabs\(strip\)/', $js);
    }

    public function test_the_shipped_bundle_has_the_change(): void
    {
        $manifest = json_decode($this->read('public/build/panel/manifest.json'), true);
        $js = $this->read('public/build/panel/' . $manifest['bundles']['body-js']['file']);

        $this->assertStringContainsString('data-fit-watched', $js);
        $this->assertStringContainsString('fonts.ready', $js);
    }
}
