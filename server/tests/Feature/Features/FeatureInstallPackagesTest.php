<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstaller;
use Tests\TestCase;

/**
 * feature:install plans first: a module whose composer package is missing stops the plan with the command, instead of failing with
 * "Class not found" when the feature runs. In composer.lock is the contract item `packages`; installed in vendor is the installer's own check.
 */
final class FeatureInstallPackagesTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/feature-packages-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
    }

    protected function tearDown(): void
    {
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

    /** a complete module `JtPkg` whose composer.json requires $package */
    private function module(string $package): void
    {
        $dir = $this->root . '/Modules/JtPkg';
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/feature.json', json_encode([
            'contract' => '2.1', 'slug' => 'jtpkg', 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => 'jtpkg::feature.name'], 'description' => ['key' => 'jtpkg::feature.description'],
        ]));
        \Tests\Support\FeatureFixture::complete($dir);
        file_put_contents($dir . '/composer.json', json_encode(['name' => 'nwidart/jtpkg', 'require' => [$package => '*']], JSON_PRETTY_PRINT));
    }

    private function plan(?callable $installed = null): array
    {
        return (new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json', null, null, $installed))->plan('jtpkg');
    }

    public function test_a_package_that_composer_lock_does_not_list_stops_the_plan_with_the_command(): void
    {
        $this->module('acme/not-in-this-lock');

        $plan = $this->plan(static fn (string $p) => true);

        $errors = implode("\n", $plan['errors']);
        $this->assertStringContainsString('contract_packages', $errors);
        $this->assertStringContainsString('Modules/JtPkg/composer.json:', $errors);
        $this->assertStringContainsString('composer update acme/not-in-this-lock --no-scripts', $errors);
    }

    public function test_a_locked_package_that_vendor_lacks_stops_the_plan_and_an_installed_one_does_not(): void
    {
        $this->module('guzzlehttp/guzzle');

        $missing = implode("\n", $this->plan(static fn (string $p) => false)['errors']);
        $this->assertStringContainsString('[packages] Modules/JtPkg/composer.json:', $missing);
        $this->assertStringContainsString('composer install --no-scripts', $missing);
        $this->assertStringNotContainsString('contract_packages', $missing, 'the package is locked: one message, not two');

        $this->assertSame([], $this->plan(static fn (string $p) => true)['errors']);
    }

    public function test_the_message_is_translated_for_the_operator(): void
    {
        $this->module('guzzlehttp/guzzle');
        $this->app->setLocale('ar');

        $errors = implode("\n", $this->plan(static fn (string $p) => false)['errors']);

        $this->assertStringContainsString('غير مثبتة في vendor', $errors);
        $this->assertStringContainsString('guzzlehttp/guzzle', $errors);
    }
}
