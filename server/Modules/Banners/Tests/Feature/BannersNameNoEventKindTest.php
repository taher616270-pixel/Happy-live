<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use PHPUnit\Framework\TestCase;

/**
 * The banners feature knows the name of no kind of event: the features that own the pages announce their kinds (App\Support\BannerEventTargets)
 * and the forms and the link read them from there. Nothing under Modules/Banners (but its tests, its data migrations and its market text) may
 * write one.
 */
final class BannersNameNoEventKindTest extends TestCase
{
    public function test_no_file_of_the_feature_names_a_kind_of_event_or_the_relation_one_of_them_adds(): void
    {
        $root = dirname(__DIR__, 2);
        $hits = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! $file->isFile() || preg_match('~/(Tests|Database|market)/~', $path) === 1 || preg_match('~\.(php|json|js|md)$~', $path) !== 1 || str_ends_with($path, 'signature.json') || str_ends_with($path, 'CHANGELOG.md')) {
                continue;
            }
            if (preg_match('~weekly_star|weekly_cp|charge_event|event_period|cp_event|generalRole~i', (string) file_get_contents($path), $found) === 1) {
                $hits[] = $path . ' names ' . $found[0];
            }
        }

        $this->assertSame([], $hits);
    }
}
