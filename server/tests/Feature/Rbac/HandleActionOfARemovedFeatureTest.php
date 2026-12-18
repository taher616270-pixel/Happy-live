<?php

declare(strict_types=1);

namespace Tests\Feature\Rbac;

use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use App\Features\FeatureInstaller;
use App\Features\FeatureRemover;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\Support\FeatureFixture;
use Tests\TestCase;

/**
 * A feature's actions are allowed by what its service provider registers in HandleActionRegistry, and the provider loads only while the module is on in
 * modules_statuses.json (the file the module loader reads). feature:remove switches the module off but leaves its folder, so the action classes still
 * load: what keeps them out of the panel's `_handle_action_` is the missing registry entry. This test removes a feature with the real remover and boots
 * "what the loader boots" the way the loader decides it (the installed modules of FeatureInstaller: module on and its switch row there), then asks the
 * policy the executor asks: installed = allowed, removed = refused with the panel's own wording, installed again = allowed.
 */
final class HandleActionOfARemovedFeatureTest extends TestCase
{
    use DatabaseTransactions;

    private const ACTION = 'Modules\GuardProbe\Actions\GuardProbeAction';

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/Fixtures/GuardProbeAction.php';
        Cache::flush();
        HandleActionRegistry::flush();
        $this->root = sys_get_temp_dir() . '/handle-removed-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules/GuardProbe', 0777, true);
        file_put_contents($this->root . '/Modules/GuardProbe/feature.json', json_encode([
            'contract' => '2.1', 'slug' => 'guard_probe', 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => 'guard_probe::feature.name'], 'description' => ['key' => 'guard_probe::feature.description'],
        ]));
        FeatureFixture::complete($this->root . '/Modules/GuardProbe');
        file_put_contents($this->root . '/modules_statuses.json', '{}');
    }

    protected function tearDown(): void
    {
        HandleActionRegistry::flush();
        \Illuminate\Support\Facades\Cache::flush();
        if (is_dir($this->root)) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $f) {
                $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
            }
            @rmdir($this->root);
        }
        parent::tearDown();
    }

    private function installer(): FeatureInstaller
    {
        return new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json');
    }

    private function install(): void
    {
        $installer = $this->installer();
        $plan = $installer->plan('guard_probe');
        $this->assertSame([], $plan['errors']);
        $installer->apply($plan);
    }

    private function remove(): void
    {
        (new FeatureRemover($this->root . '/Modules', $this->root . '/modules_statuses.json', $this->root . '/features.php'))->apply('guard_probe', false);
    }

    /** a process start: the registry is empty and only the modules the loader would load register what their provider says */
    private function boot(): void
    {
        HandleActionRegistry::flush();
        foreach (array_keys($this->installer()->installed()) as $slug) {
            if ($slug === 'guard_probe') {
                HandleActionRegistry::register('guard_probe', ['actions' => [self::ACTION => ['models' => null, 'permissions' => ['edit-guard-probe']]]]);
            }
        }
    }

    private function refusal(): ?string
    {
        $platform = new class extends Admin {
            public function isPlatformAdmin(): bool
            {
                return true;
            }
        };

        return HandleActionPolicy::refusal($platform, self::ACTION, null, fn () => false);
    }

    public function test_an_installed_feature_is_allowed_a_removed_one_has_no_entry_and_is_refused_and_a_reinstalled_one_is_allowed_again(): void
    {
        $this->install();
        $this->boot();
        $this->assertSame('guard_probe', HandleActionRegistry::listedBy('actions', self::ACTION), 'installed: its provider registered the action');
        $this->assertNull($this->refusal());

        $this->remove();
        $this->assertFileExists($this->root . '/Modules/GuardProbe/feature.json', 'feature:remove leaves the folder');
        $this->assertTrue(class_exists(self::ACTION), 'so the class of the action still loads');
        $this->boot();
        $this->assertNull(HandleActionRegistry::listedBy('actions', self::ACTION), 'removed: the next start registers nothing for it');
        $this->assertArrayNotHasKey(self::ACTION, HandleActionPolicy::actions());
        $this->assertSame('action is not rendered by any screen of this panel', $this->refusal());

        $this->install();
        $this->boot();
        $this->assertNull($this->refusal(), 'installed again: allowed again');
    }
}
