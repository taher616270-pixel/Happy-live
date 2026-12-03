<?php

namespace Modules\Levels\Tests\Feature;

use App\Support\AppIcons;
use App\Support\AppIconsContract;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\TestCase;

/**
 * levels.menu.icon: the picture of the levels row of the "me" menu. The feature declares it (slots.app_icons), the picture that ships in the app is the
 * default and the server keeps a copy of it for the panel, and the admin may put another one in its place and bring the default back.
 */
class LevelsMenuIconTest extends TestCase
{
    use DatabaseTransactions, IsolatesAppSettingsFile;

    private const KEY = 'levels.menu.icon';

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupAppSettingsFiles((string) json_encode(['colors_updated_at' => 1793280987, 'icons_updated_at' => 1793280987]));
        AppIcons::flush();
    }

    protected function tearDown(): void
    {
        AppIcons::flush();
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    public function test_the_feature_declares_its_menu_icon_with_a_square_default_it_ships(): void
    {
        $entry = AppIcons::entry(self::KEY);

        $this->assertNotNull($entry, 'levels declares no levels.menu.icon');
        $this->assertSame('levels', $entry['feature']);
        $this->assertSame('menu', $entry['surface']);
        $this->assertSame('none', $entry['tint'], 'a coloured picture the app never tints');
        $file = module_path('Levels', 'Resources/public/' . $entry['default']);
        $this->assertFileExists($file);
        [$w, $h] = getimagesize($file);
        $this->assertSame([192, 192], [$w, $h]);
        $this->assertNotSame(self::KEY, $entry['label'], 'the panel names the icon with a translated text, not its key');
    }

    public function test_the_contract_the_app_copies_lists_it_with_the_hash_of_the_shipped_default(): void
    {
        $icon = collect(AppIconsContract::build(base_path())['icons'])->firstWhere('key', self::KEY);

        $this->assertNotNull($icon);
        $this->assertSame('lib/src/features/levels/assets/icons/levels.webp', $icon['asset']);
        $this->assertSame(hash_file('sha256', module_path('Levels', 'Resources/public/' . $icon['default'])), $icon['sha256']);
    }

    public function test_the_admin_changes_the_icon_and_the_default_comes_back(): void
    {
        $im = imagecreatetruecolor(192, 192);
        ob_start();
        imagepng($im);
        $png = (string) ob_get_clean();
        $path = tempnam(sys_get_temp_dir(), 'lvl');
        file_put_contents($path, $png);

        AppIcons::store(self::KEY, new UploadedFile($path, 'icon.png', 'image/png', null, true));
        $this->assertSame(1, DB::table('app_icons')->where('key', self::KEY)->count());
        $this->assertArrayHasKey(self::KEY, AppIcons::uploads());

        AppIcons::reset(self::KEY);
        $this->assertSame(0, DB::table('app_icons')->where('key', self::KEY)->count());
        $this->assertArrayNotHasKey(self::KEY, AppIcons::uploads());
        @unlink($path);
    }
}
