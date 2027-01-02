<?php

declare(strict_types=1);

namespace Modules\Family\Tests\Feature\Admin;

use Tests\TestCase;

/** The family levels page title and its menu entry are one text in every language. */
final class FamilyLevelsTitleMatchesMenuTest extends TestCase
{
    public function test_the_page_title_and_the_menu_entry_read_the_same_arabic_text(): void
    {
        app()->setLocale('ar');
        $menu = null;
        foreach (json_decode(file_get_contents(base_path('Modules/Family/feature.json')), true)['slots']['panel_menu'] as $entry) {
            foreach ($entry['children'] ?? [] as $child) {
                if (($child['uri'] ?? null) === 'family_levels') {
                    $menu = $child['title'];
                }
            }
        }
        $this->assertNotNull($menu, 'the levels menu entry exists');

        $this->assertSame('مستويات العائلات', __('family levels'), 'the page title');
        $this->assertSame('مستويات العائلات', __($menu), 'the menu entry');
    }
}
