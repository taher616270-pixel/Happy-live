<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use PHPUnit\Framework\TestCase;

/**
 * A bundled module travels inside the package of the feature that bundles it, so a new version of the module has to be a new version of that
 * feature. The top entry of the feature's CHANGELOG.md names the version it ships: `Bundles <slug> <version>`.
 */
final class BundledFeatureVersionIsInTheChangelogTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/bundled-changelog-' . bin2hex(random_bytes(5));
        mkdir($this->root, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root . '/*/*') ?: [] as $f) {
            @unlink($f);
        }
        foreach (glob($this->root . '/*') ?: [] as $d) {
            @rmdir($d);
        }
        @rmdir($this->root);
    }

    /** @return string[] */
    public static function problems(string $modules): array
    {
        $versions = [];
        $all = [];
        foreach (glob($modules . '/*/feature.json') ?: [] as $file) {
            $m = json_decode((string) file_get_contents($file), true);
            if (is_array($m) && is_string($m['slug'] ?? null)) {
                $versions[$m['slug']] = (string) ($m['version'] ?? '');
                $all[$file] = $m;
            }
        }
        $bad = [];
        foreach ($all as $file => $m) {
            foreach ((array) ($m['bundles'] ?? []) as $b) {
                if (! isset($versions[$b])) {
                    $bad[] = "{$m['slug']}: bundles '{$b}', which is not a module here";
                    continue;
                }
                $log = (string) @file_get_contents(dirname($file) . '/CHANGELOG.md');
                $top = explode("\n## [", "\n" . $log)[1] ?? '';
                if (! preg_match('/Bundles ' . preg_quote($b, '/') . ' ' . preg_quote($versions[$b], '/') . '(?![0-9]|\.[0-9])/', $top)) {
                    $bad[] = "{$m['slug']} {$m['version']}: the top CHANGELOG entry must say `Bundles {$b} {$versions[$b]}`";
                }
            }
        }

        return $bad;
    }

    private function module(string $dir, string $slug, string $version, array $extra, string $changelog): void
    {
        mkdir($this->root . '/' . $dir, 0777, true);
        file_put_contents($this->root . "/{$dir}/feature.json", json_encode(['slug' => $slug, 'version' => $version] + $extra));
        file_put_contents($this->root . "/{$dir}/CHANGELOG.md", $changelog);
    }

    public function test_a_new_version_of_the_bundled_module_with_an_old_changelog_line_is_reported(): void
    {
        $this->module('Hidden', 'hidden', '1.5.17', [], "# Changelog: hidden\n");
        $this->module('Visible', 'visible', '2.1.26', ['bundles' => ['hidden']], "# Changelog: visible\n\n## [2.1.26] - 2026-12-02\n- Bundles hidden 1.5.16.\n\n## [2.1.25] - 2026-12-01\n- Bundles hidden 1.5.17.\n");

        $this->assertSame(['visible 2.1.26: the top CHANGELOG entry must say `Bundles hidden 1.5.17`'], self::problems($this->root));
    }

    public function test_the_line_in_the_top_entry_with_the_current_version_passes_and_a_longer_version_does_not_count(): void
    {
        $this->module('Hidden', 'hidden', '1.5.1', [], '');
        $this->module('Visible', 'visible', '2.1.26', ['bundles' => ['hidden']], "## [2.1.26] - 2026-12-02\n- Bundles hidden 1.5.1.\n");
        $this->assertSame([], self::problems($this->root));

        file_put_contents($this->root . '/Visible/CHANGELOG.md', "## [2.1.26] - 2026-12-02\n- Bundles hidden 1.5.12.\n");
        $this->assertCount(1, self::problems($this->root));
    }

    public function test_the_real_modules_name_their_bundled_version(): void
    {
        $this->assertSame([], self::problems(dirname(__DIR__, 3) . '/Modules'));
    }
}
