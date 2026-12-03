<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureActivator;
use App\Features\FeatureRegistry;
use App\Features\FirstPartyCatalogue;
use Illuminate\Filesystem\Filesystem;
use Nwidart\Modules\Activators\FileActivator;
use Nwidart\Modules\Contracts\ActivatorInterface;
use Nwidart\Modules\Laravel\LaravelFileRepository;
use Nwidart\Modules\Laravel\Module;
use Nwidart\Modules\ModuleManifest;
use Tests\TestCase;

/**
 * The module loader starts the modules that modules_statuses.json switches on. The feature registry reads the same modules and refuses the ones it cannot
 * trust (failed(): a broken feature.json, a requirement that is not installed, ...), but the loader never asked it, so the provider of a module the platform had
 * just refused still ran. The activator the loader uses now asks the registry: a refused module is off for everything the loader decides.
 *
 * The modules here are fixtures in a folder of their own: one good, one that requires a feature nobody installed, one whose feature.json is not JSON, one that is
 * valid but switched off.
 */
final class FeatureActivatorTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/feature-activator-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);

        $this->module('Good', ['slug' => 'probe_good'], true);
        $this->module('Needy', ['slug' => 'probe_needy', 'requires' => ['probe_nobody_installed_this']], true);
        $this->module('Broken', '{ this is not json', true);
        $this->module('Off', ['slug' => 'probe_off'], false);
    }

    protected function tearDown(): void
    {
        // only the folder this test made, never a path it was not given
        if (isset($this->root) && str_starts_with($this->root, sys_get_temp_dir() . '/feature-activator-') && is_dir($this->root)) {
            (new Filesystem())->deleteDirectory($this->root);
        }
        parent::tearDown();
    }

    private function module(string $dir, array|string $feature, bool $on): void
    {
        mkdir($this->root . '/Modules/' . $dir, 0777, true);
        file_put_contents($this->root . '/Modules/' . $dir . '/feature.json', is_array($feature) ? json_encode(array_merge(['contract' => '2.1', 'kind' => 'feature', 'version' => '1.0.0'], $feature)) : $feature);
        file_put_contents($this->root . '/Modules/' . $dir . '/module.json', json_encode([
            'name' => $dir, 'alias' => strtolower($dir), 'priority' => 0, 'files' => [], 'providers' => ["Modules\\{$dir}\\Providers\\{$dir}ServiceProvider"],
        ]));
        $file = $this->root . '/modules_statuses.json';
        $statuses = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
        $statuses[$dir] = $on;
        file_put_contents($file, json_encode($statuses));
    }

    private function registry(): FeatureRegistry
    {
        return new FeatureRegistry($this->root . '/Modules', $this->root . '/modules_statuses.json', null, [], FirstPartyCatalogue::none());
    }

    /** the activator reads its switch file from the config key the application sets */
    private function pointTheLoaderAtTheFixtures(): void
    {
        config(['modules.activators.file.statuses-file' => $this->root . '/modules_statuses.json']);
    }

    // ------------------------------------------------------------ the shape that was wrong

    public function test_the_switch_file_alone_starts_a_module_the_registry_refuses(): void
    {
        $this->pointTheLoaderAtTheFixtures();

        $this->assertSame(['Broken', 'Needy'], array_keys($this->registry()->failed()), 'the registry refuses these two (and nothing else)');
        $plain = new FileActivator($this->app);

        $this->assertTrue($plain->hasStatus('Needy', true), 'the vendor activator reads the switch file only: a refused module is on');
        $this->assertTrue($plain->hasStatus('Broken', true));
    }

    public function test_the_activator_turns_a_module_the_registry_refuses_off(): void
    {
        $this->pointTheLoaderAtTheFixtures();
        $activator = new FeatureActivator($this->app, $this->registry());

        $this->assertTrue($activator->hasStatus('Good', true));
        $this->assertFalse($activator->hasStatus('Good', false));
        foreach (['Needy', 'Broken'] as $refused) {
            $this->assertFalse($activator->hasStatus($refused, true), "{$refused} is refused by the registry: not on");
            $this->assertTrue($activator->hasStatus($refused, false), "{$refused} is refused by the registry: off");
        }
        // what the switch file says for itself is untouched: a module that is off, and one it does not list at all
        $this->assertFalse($activator->hasStatus('Off', true));
        $this->assertTrue($activator->hasStatus('Off', false));
        $this->assertFalse($activator->hasStatus('Ghost', true));
        $this->assertTrue($activator->hasStatus('Ghost', false));
    }

    public function test_the_providers_the_loader_starts_are_the_good_modules_only(): void
    {
        $this->pointTheLoaderAtTheFixtures();
        $providersOf = fn ($activator): array => array_values((new ModuleManifest(new Filesystem(), [$this->root . '/Modules/*'], $this->root . '/manifest.php', $activator))->getProviders());

        $this->assertEqualsCanonicalizing(
            ['Modules\\Good\\Providers\\GoodServiceProvider', 'Modules\\Needy\\Providers\\NeedyServiceProvider', 'Modules\\Broken\\Providers\\BrokenServiceProvider'],
            $providersOf(new FileActivator($this->app)),
            'the vendor activator starts every module the file switches on'
        );
        $this->assertSame(
            ['Modules\\Good\\Providers\\GoodServiceProvider'],
            $providersOf(new FeatureActivator($this->app, $this->registry()))
        );
    }

    // ------------------------------------------------------------ what asks with a Module object, not a name

    /**
     * Everything the loader decides for a module that is made of a Module object - the migrations it registers and the translations it loads, the module.on
     * middleware, the permission groups, the seeders of the enabled features, Module::allEnabled() - asks the activator with the object, not with the name:
     * a Module takes the activator from the container when it is made, and Module::isEnabled() hands it itself.
     */
    private function repositoryWith(ActivatorInterface $activator): LaravelFileRepository
    {
        $this->app->instance(ActivatorInterface::class, $activator);

        return new LaravelFileRepository($this->app, $this->root . '/Modules');
    }

    public function test_a_module_object_is_on_only_when_the_switch_file_says_so_and_the_registry_admits_it(): void
    {
        $this->pointTheLoaderAtTheFixtures();
        $this->app->instance(ActivatorInterface::class, new FeatureActivator($this->app, $this->registry()));
        $module = fn (string $folder): Module => new Module($this->app, $folder, "{$this->root}/Modules/{$folder}");

        $this->assertTrue($module('Good')->isEnabled());
        $this->assertFalse($module('Good')->isDisabled());
        $this->assertTrue($module('Good')->isStatus(true));
        foreach (['Needy' => 'the registry refuses it', 'Broken' => 'the registry refuses it', 'Off' => 'the switch file has it off'] as $folder => $why) {
            $this->assertFalse($module($folder)->isEnabled(), "{$folder}: {$why}, so it is not enabled");
            $this->assertTrue($module($folder)->isDisabled(), "{$folder}: {$why}, so it is disabled");
            $this->assertTrue($module($folder)->isStatus(false), "{$folder}: {$why}, so its status is off");
        }
    }

    public function test_the_same_module_object_is_on_or_off_by_the_activator_the_container_holds_when_it_is_made(): void
    {
        $this->pointTheLoaderAtTheFixtures();

        $this->app->instance(ActivatorInterface::class, new FileActivator($this->app));
        $madeWithTheVendorsActivator = new Module($this->app, 'Needy', "{$this->root}/Modules/Needy");
        $this->app->instance(ActivatorInterface::class, new FeatureActivator($this->app, $this->registry()));
        $madeWithOurs = new Module($this->app, 'Needy', "{$this->root}/Modules/Needy");

        $this->assertTrue($madeWithTheVendorsActivator->isEnabled(), 'the switch file alone: a module the registry refuses is on');
        $this->assertFalse($madeWithOurs->isEnabled(), 'the registry refuses it: the module object is told so');
    }

    public function test_the_modules_the_loader_walks_as_enabled_are_the_good_one_only(): void
    {
        $this->pointTheLoaderAtTheFixtures();

        $vendors = $this->repositoryWith(new FileActivator($this->app));
        $this->assertEqualsCanonicalizing(['good', 'needy', 'broken'], array_keys($vendors->allEnabled()), 'the switch file alone: every module it switches on');

        $ours = $this->repositoryWith(new FeatureActivator($this->app, $this->registry()));
        $this->assertCount(4, $ours->all(), 'the four fixtures were found');
        $this->assertSame(['good'], array_keys($ours->allEnabled()));
        $this->assertEqualsCanonicalizing(['needy', 'broken', 'off'], array_keys($ours->allDisabled()));
    }

    // ------------------------------------------------------------ the application uses it

    public function test_the_loader_of_this_application_is_the_feature_activator(): void
    {
        $this->assertSame(FeatureActivator::class, config('modules.activators.file.class'));
        $this->assertInstanceOf(FeatureActivator::class, $this->app->make(ActivatorInterface::class));
    }

    // ------------------------------------------------------------ the boot does not pay for it

    public function test_everything_that_asks_for_a_registry_while_the_application_boots_gets_the_same_one_and_nothing_after_the_boot(): void
    {
        // the child boots a base alone whatever the tree has on: the sharing does not depend on a module, and a boot with every module on takes minutes
        file_put_contents($this->root . '/none.json', '{}');
        $script = $this->root . '/boot.php';
        file_put_contents($script, <<<'PHP'
        <?php
        chdir($argv[1]);
        require $argv[1] . '/vendor/autoload.php';
        $app = require $argv[1] . '/bootstrap/app.php';
        $same = null;
        $weak = null;
        $app->booting(function () use (&$same, &$weak) {
            $first = \App\Features\FeatureRegistry::make();
            $same = $first === \App\Features\FeatureRegistry::make();
            $weak = WeakReference::create($first);
        });
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        gc_collect_cycles();
        $after = [\App\Features\FeatureRegistry::make(), \App\Features\FeatureRegistry::make()];
        echo json_encode([
            'during_is_one' => $same,
            'let_go_after_the_boot' => $weak->get() === null,
            'after_is_fresh_each_time' => $after[0] !== $after[1],
        ]);
        PHP);

        $process = proc_open(
            [PHP_BINARY, $script, base_path()],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            array_merge(getenv(), [...$this->childCacheEnv(), 'MODULES_STATUSES_FILE' => $this->root . '/none.json'])
        );
        $this->assertIsResource($process);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        proc_close($process);

        $this->assertSame(
            ['during_is_one' => true, 'let_go_after_the_boot' => true, 'after_is_fresh_each_time' => true],
            json_decode(trim($out), true),
            "child output: {$out} {$err}"
        );
    }
}
