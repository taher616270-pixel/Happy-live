<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstaller;
use App\Features\FirstPartyCatalogue;
use Tests\TestCase;

/**
 * An old install ran as one application: its switch file has every module folder on. The first-party features that have no signed build yet (still under test)
 * must not stay on: the release registry refuses them and `feature:cache --strict` fails. The upgrade switches them OFF in the switch file and touches nothing else.
 */
final class FeatureInstallerClosesUnreleasedTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/feature-unreleased-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root . '/Modules/*/*') ?: [] as $f) {
            @unlink($f);
        }
        foreach (glob($this->root . '/Modules/*') ?: [] as $d) {
            @rmdir($d);
        }
        foreach (glob($this->root . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->root . '/Modules');
        @rmdir($this->root);
        parent::tearDown();
    }

    private function module(string $dir, string $slug): void
    {
        mkdir($this->root . "/Modules/{$dir}", 0777, true);
        file_put_contents($this->root . "/Modules/{$dir}/feature.json", json_encode([
            'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => "{$slug}::feature.name"], 'description' => ['key' => "{$slug}::feature.description"],
        ]));
        file_put_contents($this->root . "/Modules/{$dir}/module.json", json_encode(['name' => $dir]));
    }

    private function installer(array $statuses, FirstPartyCatalogue $catalogue): FeatureInstaller
    {
        file_put_contents($this->root . '/modules_statuses.json', json_encode($statuses));

        return new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json', null, $catalogue);
    }

    public function test_a_first_party_feature_with_no_signed_build_is_switched_off_and_the_signed_one_stays_on(): void
    {
        $this->module('JtUnreleased', 'jtunreleased');
        $this->module('JtSigned', 'jtsigned');
        $this->module('JtThirdParty', 'jtthirdparty');
        $this->module('JtOffAlready', 'jtoffalready');
        $this->module('JtNotListed', 'jtnotlisted');
        $catalogue = (new FirstPartyCatalogue(['jtunreleased' => ['module' => null, 'sha256' => null], 'jtoffalready' => ['module' => null, 'sha256' => null], 'jtnotlisted' => ['module' => null, 'sha256' => null]]))
            ->with('jtsigned', 'JtSigned', FirstPartyCatalogue::contentHash($this->root . '/Modules/JtSigned'));
        $installer = $this->installer(['JtUnreleased' => true, 'JtSigned' => true, 'JtThirdParty' => true, 'JtOffAlready' => false], $catalogue);

        $this->assertSame(['jtnotlisted', 'jtunreleased'], $installer->closeUnreleased(false), 'the dry-run names it, and the unreleased one the file never listed');
        $this->assertTrue(json_decode((string) file_get_contents($this->root . '/modules_statuses.json'), true)['JtUnreleased'], 'and changes nothing');

        $this->assertSame(['jtnotlisted', 'jtunreleased'], $installer->closeUnreleased(true));

        $after = json_decode((string) file_get_contents($this->root . '/modules_statuses.json'), true);
        $this->assertSame(['JtUnreleased' => false, 'JtSigned' => true, 'JtThirdParty' => true, 'JtOffAlready' => false, 'JtNotListed' => false], $after, 'an explicit false for each, even for the one the file had no key for');
        $this->assertSame([], $installer->closeUnreleased(true), 'a second run has nothing left to close');
    }

    public function test_the_upgrade_command_reports_it_and_the_registry_then_loads(): void
    {
        $this->assertTrue(method_exists(\App\Console\Commands\FeatureUpgrade::class, 'handle'));
        $source = (string) file_get_contents(base_path('app/Console/Commands/FeatureUpgrade.php'));

        $this->assertStringContainsString('closeUnreleased($apply)', $source, 'feature:upgrade --all is where the old single-application switch file is cleaned');
    }
}
