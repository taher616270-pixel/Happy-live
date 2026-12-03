<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureRegistry;
use App\Features\FirstPartyCatalogue;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * The frozen registry (bootstrap/cache/features.php) was trusted whatever statuses file the process runs with: an artisan started with another
 * MODULES_STATUSES_FILE saw the features as they were when `feature:cache` ran. The cache now keeps a hash of the statuses it was frozen from and is
 * not used when the statuses in force differ.
 */
final class FeatureRegistryFrozenCacheFollowsStatusesTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        FeatureRegistry::forgetStaleCacheWarning();
        $this->root = sys_get_temp_dir() . '/feature-registry-frozen-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules/ExampleOne', 0777, true);
        mkdir($this->root . '/Modules/ExampleTwo', 0777, true);
        foreach (['ExampleOne' => 'example_one', 'ExampleTwo' => 'example_two'] as $dir => $slug) {
            file_put_contents($this->root . "/Modules/{$dir}/feature.json", json_encode(['contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0']));
        }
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

    private function statuses(string $name, array $on): string
    {
        $file = $this->root . '/' . $name;
        file_put_contents($file, json_encode($on));

        return $file;
    }

    private function registry(string $statusesFile): FeatureRegistry
    {
        return new FeatureRegistry($this->root . '/Modules', $statusesFile, $this->root . '/cache/features.php', [], FirstPartyCatalogue::none());
    }

    public function test_a_process_with_other_statuses_does_not_read_the_frozen_answer(): void
    {
        $both = $this->statuses('both.json', ['ExampleOne' => true, 'ExampleTwo' => true]);
        $onlyOne = $this->statuses('one.json', ['ExampleOne' => true, 'ExampleTwo' => false]);
        $this->assertSame(2, $this->registry($both)->cache());

        $this->assertSame(['example_one', 'example_two'], $this->registry($both)->order(), 'the same statuses read the frozen answer');
        $this->assertSame(['example_one'], $this->registry($onlyOne)->order(), 'other statuses: the folders are read, example_two is off');
    }

    public function test_a_cache_frozen_without_the_hash_is_still_trusted(): void
    {
        $both = $this->statuses('both.json', ['ExampleOne' => true, 'ExampleTwo' => true]);
        $this->registry($both)->cache();
        $file = $this->root . '/cache/features.php';
        $data = include $file;
        unset($data['statuses_sha']);
        file_put_contents($file, "<?php\n\nreturn " . var_export($data, true) . ";\n");

        $this->assertSame(['example_one', 'example_two'], $this->registry($both)->order(), 'a cache of before the hash is not thrown away (it is rewritten by the next feature:cache)');
    }

    public function test_a_stale_frozen_cache_warns_once_per_process(): void
    {
        $both = $this->statuses('both.json', ['ExampleOne' => true, 'ExampleTwo' => true]);
        $onlyOne = $this->statuses('one.json', ['ExampleOne' => true, 'ExampleTwo' => false]);
        $this->registry($both)->cache();

        Log::shouldReceive('warning')->once()->with(\Mockery::pattern('/feature:cache/'));
        $this->registry($both)->order();
        $this->registry($onlyOne)->order();
        $this->registry($onlyOne)->order();
        $this->registry($onlyOne)->all();
    }

    public function test_a_frozen_cache_that_matches_the_statuses_never_warns(): void
    {
        $both = $this->statuses('both.json', ['ExampleOne' => true, 'ExampleTwo' => true]);
        $this->registry($both)->cache();

        Log::shouldReceive('warning')->never();
        $this->registry($both)->order();
        $this->registry($both)->all();
    }
}
