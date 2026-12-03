<?php

declare(strict_types=1);

namespace Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;

/** The fly-out of the collapsed sidebar: named, readable (the copies of the submenu items start clean), and reachable across the gap. */
class CollapsedMenuPopoverTest extends TestCase
{
    private function file(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/' . $path);
    }

    public function test_the_popover_is_named_and_its_items_do_not_keep_the_animation_styles(): void
    {
        $js = $this->file('public/js/admin-menu.js');
        $this->assertStringContainsString("heading.className = 'crs-popover__title'", $js);
        $this->assertStringContainsString("popover.querySelectorAll('[style]').forEach(el => el.removeAttribute('style'))", $js);
        $this->assertLessThan(strpos($js, 'document.body.appendChild(popover)'), strpos($js, "removeAttribute('style')"), 'the styles go before the panel is measured');
    }

    public function test_the_gap_between_the_icon_and_the_panel_belongs_to_the_panel_in_the_shipped_bundle(): void
    {
        $manifest = json_decode($this->file('public/build/panel/manifest.json'), true);
        $css = $this->file('public/build/panel/' . ($manifest['bundles']['css-ui']['file']));
        $this->assertMatchesRegularExpression('/\.crs-popover\.from-left::?before\{[^}]*left:-16px/', preg_replace('/\s+/', '', $css) ?? '');
        $this->assertMatchesRegularExpression('/\.crs-popover\.from-right::?before\{[^}]*right:-16px/', preg_replace('/\s+/', '', $css) ?? '');
        $this->assertStringContainsString('crs-popover__title', $css);
    }
}
