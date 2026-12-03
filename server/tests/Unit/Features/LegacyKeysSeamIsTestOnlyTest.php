<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use PHPUnit\Framework\TestCase;

/**
 * PanelSlotsApplier::useLegacyKeys() names the legacy slugs and settings keys a manifest may keep, instead of the ones a signed first-party module
 * declares. It exists for tests. Anything that runs in production and calls it would let an unsigned module plant a base permission slug, so
 * nothing outside the tests may: the only place that holds its name outside tests/ is the method itself.
 */
final class LegacyKeysSeamIsTestOnlyTest extends TestCase
{
    public function test_nothing_that_ships_calls_the_legacy_keys_seam(): void
    {
        $root = dirname(__DIR__, 3);
        $callers = [];
        foreach (['app', 'database', 'routes', 'config', 'bootstrap', 'Modules'] as $dir) {
            if (! is_dir("{$root}/{$dir}")) {
                continue;
            }
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$root}/{$dir}", \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                /** @var \SplFileInfo $file */
                if (! $file->isFile() || strtolower($file->getExtension()) !== 'php') {
                    continue;
                }
                $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                if (preg_match('#^Modules/[^/]+/Tests/#', $path) === 1 || str_contains($path, '/vendor/')) {
                    continue;   // the tests of a module are tests
                }
                if (preg_match('/useLegacyKeys\s*\(/', (string) file_get_contents($file->getPathname())) === 1) {
                    $callers[] = $path;
                }
            }
        }
        sort($callers);

        $this->assertSame(['app/Features/PanelSlotsApplier.php'], $callers, 'only its own definition names the seam outside tests/: ' . implode(', ', $callers));
    }

    public function test_the_guard_sees_a_caller(): void
    {
        // the control: the pattern the guard looks for matches the way the seam is called
        $this->assertSame(1, preg_match('/useLegacyKeys\s*\(/', 'PanelSlotsApplier::useLegacyKeys([\'permissions\' => []]);'));
        $this->assertSame(1, preg_match('/useLegacyKeys\s*\(/', "PanelSlotsApplier::useLegacyKeys (null);"));
    }
}
