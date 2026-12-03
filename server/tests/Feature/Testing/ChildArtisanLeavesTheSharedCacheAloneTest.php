<?php

declare(strict_types=1);

namespace Tests\Feature\Testing;

use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * A test that runs a child `php artisan` with other module switches (MODULES_STATUSES_FILE) must not rewrite bootstrap/cache of the tree: the
 * module loader keeps its provider list in bootstrap/cache/modules.php, and a child that wrote the list of ITS switches into the shared file
 * broke whatever test ran next to it (`decrementUserCoins undefined`, the model of a module that the other file switched off).
 * TestCase::childCacheEnv() gives the child a cache folder of its own.
 */
final class ChildArtisanLeavesTheSharedCacheAloneTest extends TestCase
{
    private const SHARED = ['modules.php', 'services.php', 'packages.php'];

    /** @return array<string, ?string> file => its hash, null when the file is not there */
    private function shared(): array
    {
        $out = [];
        foreach (self::SHARED as $file) {
            $path = base_path('bootstrap/cache/' . $file);
            $out[$file] = is_file($path) ? sha1_file($path) : null;
        }

        return $out;
    }

    public function test_a_child_with_other_switches_writes_its_cache_in_the_folder_of_the_test(): void
    {
        $dir = sys_get_temp_dir() . '/child-cache-probe-' . bin2hex(random_bytes(5));
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/modules_statuses.json', '{}');
        $before = $this->shared();

        $child = new Process([PHP_BINARY, base_path('artisan'), 'env'], base_path(), [
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $dir . '/modules_statuses.json',
            'APP_ENV' => 'testing',
        ], null, 120);
        $child->run();

        $this->assertSame(0, $child->getExitCode(), $child->getErrorOutput() . $child->getOutput());
        $this->assertSame($before, $this->shared(), 'the shared cache files are as they were');
        $this->assertFileExists($this->childCacheDir() . '/services.php', 'the child wrote its manifest in the cache folder of this test');
        $this->assertFileExists($this->childCacheDir() . '/modules.php', 'and its module provider list');

        @unlink($dir . '/modules_statuses.json');
        @rmdir($dir);
    }

    public function test_the_cache_paths_are_written_without_a_drive_letter_and_the_folder_goes_with_the_test(): void
    {
        $env = $this->childCacheEnv();
        $folder = $this->childCacheDir();

        foreach (['APP_SERVICES_CACHE', 'APP_PACKAGES_CACHE'] as $key) {
            $this->assertMatchesRegularExpression('~^/~', $env[$key], "{$key} starts with a slash, so Laravel does not put base_path() in front of it");
        }
        $this->assertDirectoryExists($folder);

        $this->removeTheChildCacheDirForTheProbe();
        $this->assertDirectoryDoesNotExist($folder);
    }

    private function removeTheChildCacheDirForTheProbe(): void
    {
        $method = new \ReflectionMethod(TestCase::class, 'removeTheChildCacheDir');
        $method->invoke($this);
    }
}
