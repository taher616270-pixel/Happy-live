<?php

namespace Tests\Unit\Admin;

use Tests\TestCase;

/** Small fixes of the roles list and the pickers: no "view" column on roles, "Roles" never reads "rules", an open picker list stays on screen in a right-to-left page. */
class PanelListFixesTest extends TestCase
{
    public function test_roles_are_called_roles_in_arabic(): void
    {
        $admin = require base_path('resources/lang/ar/admin.php');
        $this->assertSame('الأدوار', $admin['roles']);
        $this->assertSame('الدور', $admin['role']);
        $json = json_decode(file_get_contents(base_path('resources/lang/ar.json')), true);
        $this->assertSame('الأدوار', $json['Roles']);
    }

    public function test_the_roles_list_has_no_preview_column(): void
    {
        $source = file_get_contents(base_path('app/Admin/Controllers/RoleControllerNew.php'));
        $this->assertStringNotContainsString("column('preview'", $source);
        $this->assertStringContainsString('$actions->disableView()', $source);
    }

    public function test_an_open_picker_list_hangs_from_the_physical_left_of_its_input(): void
    {
        $css = file_get_contents(base_path('public/css/panel-widgets.css'));
        $this->assertMatchesRegularExpression('/\.select2-container--open \.select2-dropdown\{left:0;right:auto\}/', $css);
        $this->assertDoesNotMatchRegularExpression('/\.select2-container--open \.select2-dropdown\{inset-inline-start/', $css);
    }
}
