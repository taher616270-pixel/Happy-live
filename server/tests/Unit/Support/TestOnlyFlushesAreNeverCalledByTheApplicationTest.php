<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Services\Settings\SensitiveKeyGuard;
use App\Support\Routing\ResourceDeleteGuards;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\CreatesApplication;

/**
 * SensitiveKeyGuard::flush() and ResourceDeleteGuards::flush() exist so that a test that ends leaves empty registries behind
 * (Tests\Support\ProviderRegistries). Called by the application they would take the protection of the feature keys / the delete guards of the
 * panel away. So: nothing under app/ or in a module outside its Tests/ may call them, and they refuse to run in production.
 */
final class TestOnlyFlushesAreNeverCalledByTheApplicationTest extends BaseTestCase
{
    use CreatesApplication;

    private const CALLS = ['SensitiveKeyGuard::flush(', 'ResourceDeleteGuards::flush('];

    public function test_no_code_of_the_application_or_of_a_module_calls_them(): void
    {
        $root = dirname(__DIR__, 3);
        $found = [];
        $dirs = array_merge([$root . '/app'], glob($root . '/Modules/*') ?: []);
        foreach ($dirs as $dir) {
            if (! is_dir($dir)) {
                continue;
            }
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if ($file->getExtension() !== 'php' || str_contains($path, '/Tests/') || str_contains($path, '/vendor/')) {
                    continue;
                }
                $code = (string) file_get_contents($path);
                foreach (self::CALLS as $call) {
                    // the definition itself is `function flush(`, not a call on the class
                    if (str_contains($code, $call)) {
                        $found[] = substr($path, strlen(str_replace('\\', '/', $root)) + 1) . ' calls ' . $call;
                    }
                }
            }
        }

        $this->assertSame([], $found, "These must stay test-only:\n" . implode("\n", $found));
    }

    public function test_both_refuse_to_run_in_production(): void
    {
        $this->app['env'] = 'production';
        SensitiveKeyGuard::protect('jt_prod_guard', ['jt_prod_key']);

        try {
            foreach ([fn () => SensitiveKeyGuard::flush(), fn () => ResourceDeleteGuards::flush()] as $flush) {
                try {
                    $flush();
                    $this->fail('a flush ran in production');
                } catch (\LogicException $e) {
                    $this->assertStringContainsString('refuses to run in production', $e->getMessage());
                }
            }
            $this->assertTrue(SensitiveKeyGuard::isProtected('jt_prod_key'), 'the protected key was dropped in production');
        } finally {
            $this->app['env'] = 'testing';
            SensitiveKeyGuard::flush();
        }
    }
}
