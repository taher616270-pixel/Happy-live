<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\AppKitGuard;
use App\Features\FirstPartyCatalogue;
use App\Features\ReleaseRefused;
use App\Features\ReleaseSigner;
use PHPUnit\Framework\TestCase;

/**
 * The app side of ui_kit is checked where a feature is signed: no app checkout, an unmapped slug, a dirty checkout, a guard that does not answer
 * or any app violation means no signature. The runner is faked with the exact JSON shape tools/ui_kit_guard.py --backend-slug prints.
 */
final class AppKitGuardTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/AppKitGuard' . bin2hex(random_bytes(5));
        mkdir($this->root . '/app/tools', 0777, true);
        file_put_contents($this->root . '/app/tools/ui_kit_guard.py', '# stub');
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

    /** a module that owes the contract nothing (name and description translated, one real test) */
    private function completeDemo(string $dir): void
    {
        foreach (['en', 'ar'] as $l) {
            mkdir($dir . '/Resources/lang/' . $l, 0777, true);
            file_put_contents($dir . '/Resources/lang/' . $l . '/feature.php', "<?php
return ['name' => 'Demo', 'description' => 'd'];
");
        }
        mkdir($dir . '/Tests', 0777, true);
        file_put_contents($dir . '/Tests/DemoTest.php', "<?php
class DemoTest { public function test_it() {} }
");
        file_put_contents($dir . '/feature.json', json_encode(['contract' => '2.1', 'slug' => 'demo', 'kind' => 'feature', 'version' => '1.0.0', 'name' => ['key' => 'demo::feature.name'], 'description' => ['key' => 'demo::feature.description']]));
    }

    private function says(array $answer, int $exit = 0): callable
    {
        return fn (string $repo, string $slug): array => [$exit, json_encode($answer)];
    }

    private function refusal(callable $runner, ?string $repo = null): string
    {
        try {
            AppKitGuard::check($repo ?? $this->root . '/app', 'demo', $runner);
        } catch (ReleaseRefused $e) {
            return $e->getMessage();
        }
        $this->fail('the check must refuse');
    }

    public function test_a_clean_covered_commit_passes_and_names_the_commit(): void
    {
        $r = AppKitGuard::check($this->root . '/app', 'demo', $this->says(['covered' => true, 'commit' => 'abc123', 'dirty' => false, 'violations' => []]));
        $this->assertSame('abc123', $r['commit']);
    }

    public function test_violations_refuse_with_file_and_line(): void
    {
        $m = $this->refusal($this->says(['covered' => true, 'commit' => 'abc123', 'dirty' => false, 'violations' => [['file' => 'lib/a.dart', 'line' => 12, 'rule' => 'dialog', 'message' => 'ui_kit: dialog outside the kit']]]));
        $this->assertStringContainsString('lib/a.dart:12', $m);
        $this->assertStringContainsString('abc123', $m);
    }

    public function test_an_unmapped_slug_a_dirty_checkout_and_a_silent_guard_refuse(): void
    {
        $this->assertStringContainsString('no mapping', $this->refusal($this->says(['covered' => false, 'commit' => 'c', 'dirty' => false, 'violations' => []])));
        $this->assertStringContainsString('uncommitted', $this->refusal($this->says(['covered' => true, 'commit' => 'c', 'dirty' => true, 'violations' => []])));
        $this->assertStringContainsString('uncommitted', $this->refusal($this->says(['covered' => true, 'commit' => 'c', 'violations' => []])), 'a missing dirty flag is not clean');
        $this->assertStringContainsString('did not answer', $this->refusal(fn () => [1, '']));
        $this->assertStringContainsString('did not answer', $this->refusal($this->says(['covered' => true, 'commit' => 'c', 'dirty' => false, 'violations' => []], 1)));
        $this->assertStringContainsString('not the app repository', $this->refusal(fn () => [0, '{}'], $this->root . '/nowhere'));
    }

    public function test_the_signer_refuses_without_an_app_checkout_before_anything_else_is_signed(): void
    {
        $modules = $this->root . '/Modules';
        mkdir($modules . '/Demo', 0777, true);
        $this->completeDemo($modules . '/Demo');
        $this->expectException(ReleaseRefused::class);
        $this->expectExceptionMessage('--app-repo');
        ReleaseSigner::sign(FirstPartyCatalogue::none(), $modules, 'demo');
    }

    public function test_the_signer_refuses_a_changelog_that_opens_with_an_unreleased_block(): void
    {
        $modules = $this->root . '/Modules';
        mkdir($modules . '/Demo', 0777, true);
        $this->completeDemo($modules . '/Demo');
        $clean = $this->says(['covered' => true, 'commit' => 'abc', 'dirty' => false, 'violations' => []]);

        // the work not released yet has no version and no date: no release is signed over it, however clean the app side is
        file_put_contents($modules . '/Demo/CHANGELOG.md', "# Changelog: demo\n\n## [Unreleased]\n- not released yet\n\n## [1.0.0] - 2026-11-01\n- the first release\n");
        try {
            ReleaseSigner::sign(FirstPartyCatalogue::none(), $modules, 'demo', $this->root . '/app', $clean);
            $this->fail('a release was signed over a changelog that opens with Unreleased');
        } catch (ReleaseRefused $e) {
            $this->assertStringContainsString('is not a release', $e->getMessage());
        }

        // the control: the same module without that block is not refused for it
        file_put_contents($modules . '/Demo/CHANGELOG.md', "# Changelog: demo\n\n## [1.0.0] - 2026-11-01\n- the first release\n");
        try {
            ReleaseSigner::sign(FirstPartyCatalogue::none(), $modules, 'demo', $this->root . '/app', $clean);
        } catch (ReleaseRefused $e) {
            $this->assertStringNotContainsString('is not a release', $e->getMessage());
        }
        $this->addToAssertionCount(1);
    }

    public function test_the_signer_stops_on_an_app_violation_and_goes_on_when_clean(): void
    {
        $modules = $this->root . '/Modules';
        mkdir($modules . '/Demo', 0777, true);
        $this->completeDemo($modules . '/Demo');
        try {
            ReleaseSigner::sign(FirstPartyCatalogue::none(), $modules, 'demo', $this->root . '/app', $this->says(['covered' => true, 'commit' => 'abc', 'dirty' => false, 'violations' => [['file' => 'lib/x.dart', 'line' => 3, 'rule' => 'hex_color', 'message' => 'raw colour']]]));
            $this->fail('an app violation must stop the signing');
        } catch (ReleaseRefused $e) {
            $this->assertStringContainsString('lib/x.dart:3', $e->getMessage());
        }
        try {
            ReleaseSigner::sign(FirstPartyCatalogue::none(), $modules, 'demo', $this->root . '/app', $this->says(['covered' => true, 'commit' => 'abc', 'dirty' => false, 'violations' => []]));
        } catch (ReleaseRefused $e) {
            $this->assertStringNotContainsString('app screen', $e->getMessage(), 'a clean app side is not what stops it (the changelog, the name ledger... still may)');
            $this->assertStringNotContainsString('--app-repo', $e->getMessage());
        }
    }
}
