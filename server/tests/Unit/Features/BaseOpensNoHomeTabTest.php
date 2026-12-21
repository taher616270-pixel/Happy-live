<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Support\HomeTabs;
use PHPUnit\Framework\TestCase;

/**
 * Owner's decision: the base has ONE tab, "me". Every other home tab is opened by the feature that draws it, from its own provider
 * (HomeTabs::open), and the rooms register theirs when they open. So a base alone answers no tab, and nothing under app/, config/,
 * routes/ or database/ opens one or names a tab key such as 'room' for it.
 */
final class BaseOpensNoHomeTabTest extends TestCase
{
    protected function setUp(): void
    {
        HomeTabs::flush();
    }

    protected function tearDown(): void
    {
        HomeTabs::flush();
    }

    public function test_a_base_alone_answers_no_tab(): void
    {
        $this->assertSame([], HomeTabs::answer());
        $this->assertFalse(HomeTabs::isOpen('room'));
    }

    public function test_a_tab_is_open_only_after_a_feature_opens_it(): void
    {
        HomeTabs::open('gifts');

        $this->assertSame(['gifts' => true], HomeTabs::answer());
        $this->assertFalse(HomeTabs::isOpen('room'));
    }

    public function test_the_answer_never_carries_a_discover_tab(): void
    {
        HomeTabs::open('gifts', true);

        $this->assertSame(['gifts' => true], HomeTabs::answer());
        $this->assertArrayNotHasKey('discover', HomeTabs::answer());
    }

    /** @return list<string> "<file>:<line>" of every place in the base that opens a home tab */
    public static function opens(string $root): array
    {
        $found = [];
        foreach (['app', 'config', 'routes', 'database'] as $dir) {
            if (! is_dir($root . '/' . $dir)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $rel = substr(str_replace('\\', '/', $f->getPathname()), strlen($root) + 1);
                if (! $f->isFile() || ! str_ends_with($rel, '.php') || $rel === 'app/Support/HomeTabs.php') {
                    continue;
                }
                foreach (preg_split('/\R/', (string) file_get_contents($f->getPathname())) ?: [] as $i => $line) {
                    if (preg_match('/HomeTabs::open\(|homeTabs\s*\[|[\'"]home_tabs[\'"]\s*=>\s*\[\s*[\'"]/', $line)) {
                        $found[] = $rel . ':' . ($i + 1);
                    }
                }
            }
        }

        return $found;
    }

    public function test_nothing_in_the_base_opens_a_home_tab(): void
    {
        $this->assertSame([], self::opens(dirname(__DIR__, 3)), 'The base has one tab, "me": a tab is opened by the feature that draws it, in its own provider.');
    }

    public function test_the_scan_sees_a_tab_the_base_opens(): void
    {
        $root = sys_get_temp_dir() . '/home-tabs-' . bin2hex(random_bytes(5));
        mkdir($root . '/app/Providers', 0777, true);
        file_put_contents($root . '/app/Providers/AppServiceProvider.php', "<?php\n\n\\App\\Support\\HomeTabs::open('room', true);\n");

        try {
            $this->assertSame(['app/Providers/AppServiceProvider.php:3'], self::opens($root));
        } finally {
            @unlink($root . '/app/Providers/AppServiceProvider.php');
            @rmdir($root . '/app/Providers');
            @rmdir($root . '/app');
            @rmdir($root);
        }
    }
}
