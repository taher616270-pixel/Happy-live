<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature;

use App\Support\AppIcons;
use Tests\TestCase;

/**
 * The VIP row of the profile menu is an icon the admin may swap (Settings > App icons): the feature declares it, with its label and the
 * default picture the panel shows.
 */
final class VipDeclaresItsMenuIconTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        AppIcons::flush();
    }

    protected function tearDown(): void
    {
        AppIcons::flush();
        parent::tearDown();
    }

    public function test_the_menu_icon_is_declared_by_the_vip_feature_with_a_label_and_a_default(): void
    {
        $entry = AppIcons::entry('vip.menu.icon');

        $this->assertNotNull($entry, 'vip.menu.icon is not declared');
        $this->assertSame('vip', $entry['feature']);
        $this->assertSame('menu', $entry['surface']);
        $this->assertSame('none', $entry['tint']);
        $this->assertSame('VIP row icon (profile menu)', $entry['label']);
        $this->assertSame('app-icons/vip/menu_icon.webp', $entry['default']);
    }

    public function test_the_default_file_ships_with_the_feature_and_is_the_square_webp_the_app_bundles(): void
    {
        $file = module_path('Vip', 'Resources/public/app-icons/vip/menu_icon.webp');

        $this->assertFileExists($file);
        [$w, $h] = getimagesize($file);
        $this->assertSame(192, $w);
        $this->assertSame(192, $h);
    }
}
