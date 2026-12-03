<?php

declare(strict_types=1);

namespace Modules\Mall\Tests\Feature;

use App\Support\AppIcons;
use Tests\TestCase;

/**
 * The store row of the profile menu is an icon the admin may swap (Settings > App icons): the feature declares it, with its label and the
 * default picture the panel shows.
 */
final class MallDeclaresItsMenuIconTest extends TestCase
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

    public function test_the_menu_icon_is_declared_by_the_mall_feature_with_a_label_and_a_default(): void
    {
        $entry = AppIcons::entry('mall.menu.icon');

        $this->assertNotNull($entry, 'mall.menu.icon is not declared');
        $this->assertSame('mall', $entry['feature']);
        $this->assertSame('menu', $entry['surface']);
        $this->assertSame('none', $entry['tint']);
        $this->assertSame('Store row icon (profile menu)', $entry['label']);
        $this->assertSame('app-icons/mall/menu_icon.webp', $entry['default']);
    }

    public function test_the_default_file_ships_with_the_feature_and_is_the_square_webp_the_app_bundles(): void
    {
        $file = module_path('Mall', 'Resources/public/app-icons/mall/menu_icon.webp');

        $this->assertFileExists($file);
        [$w, $h] = getimagesize($file);
        $this->assertSame(192, $w);
        $this->assertSame(192, $h);
    }
}
