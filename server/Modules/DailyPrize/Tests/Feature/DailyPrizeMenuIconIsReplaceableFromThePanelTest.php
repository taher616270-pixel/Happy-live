<?php

declare(strict_types=1);

namespace Modules\DailyPrize\Tests\Feature;

use App\Features\AppIconsSpec;
use App\Support\AppIcons;
use App\Support\AppIconsContract;
use Tests\TestCase;

/**
 * The picture of this feature's row in the profile menu is an icon the panel can replace (slots.app_icons): it is declared under the feature's own
 * key, its name resolves, the default file ships with the feature (a square 192 webp inside the limit) and the contract with the app lists it with
 * the hash of that file.
 */
final class DailyPrizeMenuIconIsReplaceableFromThePanelTest extends TestCase
{
    private const KEY = 'daily_prize.menu.icon';

    public function test_the_icon_is_declared_in_the_manifest_and_the_panel_lists_it_with_a_name(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/DailyPrize/feature.json')), true);
        $this->assertSame([], AppIconsSpec::problems($manifest['slots']['app_icons'] ?? null, 'daily_prize', base_path('Modules/DailyPrize')));

        AppIcons::flush();
        $entry = AppIcons::entry(self::KEY);
        $this->assertNotNull($entry, 'the panel lists the icon while the feature is on');
        $this->assertSame('daily_prize', $entry['feature']);
        $this->assertSame('menu', $entry['surface']);
        $this->assertNotSame('daily_prize::app_icons.menu_icon', $entry['label'], 'the label key resolves to a text');
        $this->assertNotSame('', trim((string) $entry['label']));
    }

    public function test_the_default_file_ships_with_the_feature_as_a_square_webp_inside_the_limit(): void
    {
        $file = base_path('Modules/DailyPrize/Resources/public/app-icons/daily_prize/menu_icon.webp');
        $this->assertFileExists($file);
        [$w, $h, $type] = getimagesize($file);
        $this->assertSame([192, 192, IMAGETYPE_WEBP], [$w, $h, $type]);
        $this->assertLessThanOrEqual(64 * 1024, filesize($file));
    }

    public function test_the_contract_with_the_app_lists_the_icon_with_the_hash_of_its_default(): void
    {
        $icon = collect(AppIconsContract::build(base_path())['icons'])->firstWhere('key', self::KEY);
        $this->assertNotNull($icon);
        $this->assertSame(hash_file('sha256', base_path('Modules/DailyPrize/Resources/public/app-icons/daily_prize/menu_icon.webp')), $icon['sha256']);
        $this->assertSame('lib/src/features/daily_prize/assets/icons/daily_prize.webp', $icon['asset']);
        $this->assertSame('none', $icon['tint']);
        $written = collect(json_decode((string) file_get_contents(base_path(AppIconsContract::FILE)), true)['icons'])->firstWhere('key', self::KEY);
        $this->assertSame($icon, $written, 'docs/app-icons.json says what the files say (php tools/app-icons-contract.php writes it)');
    }
}
