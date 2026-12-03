<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Tests\TestCase;

/**
 * A tab strip wider than its page was cut on one side ("تسجيل الد...") and opened on its first tab, so the active one could be out of sight, with no cue that
 * the strip scrolls. Now the kit scrolls the strip to the active tab, fades the edge(s) that hide tabs, and a row of fields lines its controls up.
 */
class PanelKitTabsScrollActiveTest extends TestCase
{
    private function read(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/' . $path);
    }

    public function test_the_strip_fades_the_cut_edges_and_the_script_marks_them(): void
    {
        $css = $this->read('public/css/panel-kit.css');
        $js = $this->read('public/js/panel-kit.js');

        $this->assertStringContainsString('.pnl-tabs[data-fade-l]', $css);
        $this->assertStringContainsString('.pnl-tabs[data-fade-r]', $css);
        $this->assertStringContainsString("setAttribute('data-fade-l'", $js);
        $this->assertStringContainsString("setAttribute('data-fade-r'", $js);
    }

    public function test_the_strip_opens_on_its_active_tab_and_follows_a_click(): void
    {
        $js = $this->read('public/js/panel-kit.js');

        $this->assertMatchesRegularExpression("/addEventListener\('DOMContentLoaded', fitAllTabs\)/", $js);
        $this->assertMatchesRegularExpression("/addEventListener\('pjax:end', fitAllTabs\)/", $js);
        $this->assertMatchesRegularExpression('/centreActiveTab\(strip, true\);\s*\n\s*if \(tab\.id\)/', $js);
        $this->assertStringNotContainsString('scroll-snap-type:x proximity', $this->read('public/css/panel-kit.css'), 'snapping fights the centring');
    }

    public function test_the_controls_of_one_row_sit_on_one_line(): void
    {
        $this->assertStringContainsString('.pnl-field__head+*{margin-top:auto}', $this->read('public/css/panel-kit.css'));
    }

    public function test_latin_inputs_are_left_to_right_and_a_card_action_drops_under_the_title_on_a_phone(): void
    {
        $css = $this->read('public/css/panel-kit.css');

        $this->assertStringContainsString('.pnl-input[type=tel],.pnl-input[type=email],.pnl-input[type=url],.pnl-input--ltr{direction:ltr}', $css);
        $this->assertMatchesRegularExpression('/@media \(max-width:600px\)\{\s*\.pnl-card__head:has\(>\.pnl-actions\)\{flex-wrap:wrap\}\s*\.pnl-card__head>\.pnl-actions\{flex:1 1 100%;width:100%\}/', $css);
    }

    public function test_the_shipped_bundle_has_the_change(): void
    {
        $manifest = json_decode($this->read('public/build/panel/manifest.json'), true);
        $css = $this->read('public/build/panel/' . ($manifest['bundles']['css-ui']['file'] ?? $manifest['css-ui']['file']));

        $this->assertStringContainsString('data-fade-l', $css);
    }
}
