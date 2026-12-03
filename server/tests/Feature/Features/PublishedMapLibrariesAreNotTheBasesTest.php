<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use PHPUnit\Framework\TestCase;

/**
 * public/vendor/jvectormap belongs to AdminPositions (Modules/AdminPositions/Resources/public, published by FeatureAssets and removed by
 * feature:remove). The base tracked a copy of it, so removing the feature deleted tracked files of the base repository. The base keeps no copy
 * and loads the library nowhere.
 */
final class PublishedMapLibrariesAreNotTheBasesTest extends TestCase
{
    public function test_the_published_copy_is_ignored_not_tracked_by_the_base(): void
    {
        $this->assertContains('/public/vendor/jvectormap/', array_map('trim', file(dirname(__DIR__, 3) . '/.gitignore')));
    }

    #[\PHPUnit\Framework\Attributes\Group('needs-features')]
    public function test_the_feature_owns_the_files_and_no_base_view_or_class_loads_them(): void
    {
        $root = dirname(__DIR__, 3);
        $this->assertFileExists($root . '/Modules/AdminPositions/Resources/public/vendor/jvectormap/world-mill.js');
        foreach (['app', 'resources'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile() && preg_match('/\.(php|js)$/', $file->getFilename()) && ! str_ends_with($file->getFilename(), '.min.js')) {
                    $this->assertStringNotContainsString('vendor/jvectormap', (string) file_get_contents($file->getPathname()), $file->getPathname());
                }
            }
        }
    }
}
