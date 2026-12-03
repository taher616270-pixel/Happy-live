<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstaller;
use App\Models\Setting;
use App\Support\FeatureRegistrations;
use Illuminate\Support\Facades\DB;
use Tests\Support\FeatureFixture;
use Tests\TestCase;

/**
 * The settings rows a feature declares in code (FeatureRegistrations::settingDefault) are planted by feature:install itself:
 * the module is not enabled yet when the installer runs, so its provider has not registered them in this process.
 */
final class FeatureInstallSeedsSettingDefaultsTest extends TestCase
{
    private const KEY = 'jt_default_probe_status';

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/feature-defaults-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules/JtDefaults', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
        file_put_contents($this->root . '/Modules/JtDefaults/feature.json', json_encode([
            'contract' => '2.1', 'slug' => 'jtdefaults', 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => 'jtdefaults::feature.name'], 'description' => ['key' => 'jtdefaults::feature.description'],
        ]));
        file_put_contents($this->root . '/Modules/JtDefaults/module.json', json_encode(['name' => 'JtDefaults', 'providers' => [JtDefaultsProbeProvider::class]]));
        FeatureFixture::complete($this->root . '/Modules/JtDefaults');
        Setting::where('key', self::KEY)->delete();
    }

    protected function tearDown(): void
    {
        Setting::where('key', self::KEY)->delete();
        DB::table('app_features')->where('slug', 'jtdefaults')->delete();
        $this->rm($this->root);
        parent::tearDown();
    }

    private function rm(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rm($p . '/' . $f);
                }
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }

    public function test_install_plants_the_setting_default_the_provider_declares_and_keeps_an_admins_choice(): void
    {
        $installer = fn () => new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json');
        $this->assertArrayNotHasKey(self::KEY, FeatureRegistrations::settingDefaults(), 'precondition: not registered in this process');

        $installer()->apply($installer()->plan('jtdefaults'));

        $this->assertSame('7', (string) Setting::where('key', self::KEY)->value('value'));

        Setting::where('key', self::KEY)->update(['value' => '0']);
        $installer()->apply($installer()->plan('jtdefaults'));
        $this->assertSame('0', (string) Setting::where('key', self::KEY)->value('value'), 'a second install never overwrites');
    }
}

final class JtDefaultsProbeProvider
{
    public static function registerFeatureRegistrations(): void
    {
        FeatureRegistrations::settingDefault('jtdefaults', 'jt_default_probe_status', '7');
    }
}
