<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Owner, 2026-11-10: "the panel always makes me scroll down while the screen is empty below; every page". The cause: AdminLTE's layout.fix() (the engine's app.min.js)
 * writes an inline min-height into .content-wrapper, and when the side menu is taller than the window that value is the height of the menu, so a short page was as long
 * as the menu and scrolled over an empty screen. The menu scrolls on its own, so it must never lengthen the page. The inline value is beaten in the stylesheet
 * (!important wins over a non-important inline style), because the script writes it again on every resize.
 *
 * A browser measures it (the screenshots of the fix); this reads what a browser would be given: the source stylesheet and the bundle the panel serves.
 */
final class PanelPageIsNeverLengthenedByTheMenuTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** the served bundle that holds panel-shell.css */
    private static function servedCss(): string
    {
        $root = self::root();
        $manifest = json_decode((string) file_get_contents($root . '/public/build/panel/manifest.json'), true);
        $file = $manifest['bundles']['css-ui']['file'] ?? '';
        self::assertNotSame('', $file, 'the css-ui bundle is missing from the manifest: run `node tools/panel-assets/build.mjs`');

        return (string) file_get_contents($root . '/public/build/panel/' . basename((string) $file));
    }

    /** the declarations of the last rule whose selector is exactly $selector, spaces ignored */
    private static function declarations(string $css, string $selector): string
    {
        $css = preg_replace('#/\*.*?\*/#s', '', $css) ?? $css;
        $found = '';
        if (preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $m, PREG_SET_ORDER)) {
            foreach ($m as $rule) {
                foreach (explode(',', $rule[1]) as $one) {
                    if (preg_replace('/\s+/', '', $one) === preg_replace('/\s+/', '', $selector)) {
                        $found .= preg_replace('/\s+/', '', $rule[2]);
                    }
                }
            }
        }

        return $found;
    }

    /** @return array<string, array{string}> */
    public static function stylesheets(): array
    {
        return [
            'source panel-shell.css' => [(string) file_get_contents(self::root() . '/public/css/panel-shell.css')],
            'served css-ui bundle' => [self::servedCss()],
        ];
    }

    #[DataProvider('stylesheets')]
    public function test_the_content_is_as_tall_as_the_screen_whatever_the_engine_writes_inline(string $css): void
    {
        $d = self::declarations($css, '.wrapper .content-wrapper');

        $this->assertStringContainsString('min-height:100vh!important', $d, 'an inline min-height from AdminLTE layout.fix() (the height of the menu) must lose to the stylesheet');
        $this->assertStringContainsString('min-height:100dvh!important', $d, 'on a phone 100vh is taller than the visible screen');
    }

    #[DataProvider('stylesheets')]
    public function test_the_menu_is_as_tall_as_the_space_between_the_header_and_the_bottom_and_scrolls_inside_it(string $css): void
    {
        $d = self::declarations($css, '.wrapper .main-sidebar');

        $this->assertStringContainsString('bottom:0', $d);
        $this->assertStringContainsString('overflow-y:auto', $d);
        $this->assertStringContainsString('min-height:0', $d, 'the engine min-height:100% made it a screen tall from under the header: its last 60px were below the screen');
    }

    public function test_the_engine_still_writes_that_inline_height_so_the_rule_above_is_needed(): void
    {
        $js = (string) file_get_contents(self::root() . '/vendor/encore/laravel-admin/resources/assets/AdminLTE/dist/js/app.min.js');

        $this->assertStringContainsString('css("min-height"', $js, 'if the engine stopped writing it, the !important in panel-shell.css can go');
    }
}
