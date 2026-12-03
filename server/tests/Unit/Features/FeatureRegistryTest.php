<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\FeatureRegistry;
use PHPUnit\Framework\TestCase;

/**
 * F1: the registry reads feature.json of the enabled modules, never lets one broken feature drop the rest,
 * orders by dependency and freezes to a cache file that is then trusted without re-reading the folders.
 */
final class FeatureRegistryTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/feature-registry-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->rm($this->root);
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

    private function module(string $dir, array|string $manifest, bool $enabled = true): void
    {
        mkdir($this->root . '/Modules/' . $dir, 0777, true);
        file_put_contents($this->root . '/Modules/' . $dir . '/feature.json', is_array($manifest) ? json_encode($manifest) : $manifest);
        $statuses = is_file($this->root . '/modules_statuses.json') ? json_decode(file_get_contents($this->root . '/modules_statuses.json'), true) : [];
        $statuses[$dir] = $enabled;
        file_put_contents($this->root . '/modules_statuses.json', json_encode($statuses));
    }

    private function feat(string $slug, array $extra = []): array
    {
        return array_merge(['contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0'], $extra);
    }

    private function registry(array $disabled = [], bool $withCache = true): FeatureRegistry
    {
        return new FeatureRegistry(
            $this->root . '/Modules',
            $this->root . '/modules_statuses.json',
            $withCache ? $this->root . '/cache/features.php' : null,
            $disabled,
            \App\Features\FirstPartyCatalogue::none(),
        );
    }

    public function test_loads_enabled_modules_only(): void
    {
        $this->module('ExampleOne', $this->feat('example_one'));
        $this->module('ExampleTwo', $this->feat('example_two'), false);

        $r = $this->registry();

        $this->assertSame(['example_one'], array_keys($r->all()));
        $this->assertSame('ExampleOne', $r->get('example_one')['module']);
        $this->assertSame([], $r->failed(), 'a disabled module is not a failure');
    }

}
