<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\FirstPartyCatalogue;
use App\Features\ReleaseRefused;
use App\Features\ReleaseSigner;
use PHPUnit\Framework\TestCase;

/**
 * The handover builds of 2026-11-30 were released outside this repository (one per client, with other content than any build of ours, in that
 * client's own signature.json). Their numbers are kept in tests/baselines/handover-versions.json and the release signer refuses them, so a market
 * release can never take one of them and silently miss those servers (same number, other content).
 */
final class HandoverVersionsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/handover-versions-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules/Demo', 0777, true);
        mkdir($this->root . '/app/tools', 0777, true);
        file_put_contents($this->root . '/app/tools/ui_kit_guard.py', '# stub');
        $dir = $this->root . '/Modules/Demo';
        foreach (['en', 'ar'] as $l) {
            mkdir("{$dir}/Resources/lang/{$l}", 0777, true);
            file_put_contents("{$dir}/Resources/lang/{$l}/feature.php", "<?php\nreturn ['name' => 'Demo', 'description' => 'd'];\n");
        }
        mkdir("{$dir}/Tests", 0777, true);
        file_put_contents("{$dir}/Tests/DemoTest.php", "<?php\nclass DemoTest { public function test_it() {} }\n");
        file_put_contents("{$dir}/feature.json", json_encode(['contract' => '2.1', 'slug' => 'demo', 'kind' => 'feature', 'version' => '1.0.1', 'name' => ['key' => 'demo::feature.name'], 'description' => ['key' => 'demo::feature.description']]));
        file_put_contents("{$dir}/CHANGELOG.md", "# Changelog: demo\n\n## [1.0.1] - 2026-11-30\n- a fix\n\n## [1.0.0] - 2026-11-01\n- the first release\n");
        ReleaseSigner::$handoverFile = $this->root . '/handover-versions.json';
    }

    protected function tearDown(): void
    {
        ReleaseSigner::$handoverFile = null;
        $this->rm($this->root);
    }

    private function rm(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rm("{$p}/{$f}");
                }
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }

    private function reserve(array $versions): void
    {
        file_put_contents(ReleaseSigner::$handoverFile, json_encode(['note' => 'test', 'versions' => $versions]));
    }

    private function sign(): array
    {
        $clean = fn (string $repo, string $slug): array => [0, json_encode(['covered' => true, 'commit' => 'abc', 'dirty' => false, 'violations' => []])];

        return ReleaseSigner::sign(FirstPartyCatalogue::none(), $this->root . '/Modules', 'demo', $this->root . '/app', $clean);
    }

    public function test_a_reserved_handover_version_is_never_signed_here(): void
    {
        $this->reserve(['Demo' => ['1.0.1']]);
        try {
            $this->sign();
            $this->fail('a handover version was signed');
        } catch (ReleaseRefused $e) {
            $this->assertStringContainsString('handover version', $e->getMessage());
        }

        $this->reserve(['Demo' => ['1.0.2'], 'Other' => ['1.0.1']]);
        $this->assertSame('1.0.1', $this->sign()['version'], 'another number, or the same number of another module, is free');
    }

    private const SUPERSEDED = [['module' => 'RoomPk', 'version' => '1.2.62', 'by' => '1.2.64', 'reason' => 'signed here, never installed, replaced by 1.2.64']];

    public function test_a_handover_number_in_our_ledger_without_a_superseded_line_is_a_problem(): void
    {
        $problems = ReleaseSigner::handoverInLedger('RoomPk', ['1.2.62' => 'a', '1.2.64' => 'b'], ['1.2.62'], [['module' => 'VoiceRooms', 'version' => '1.2.62', 'by' => '1.2.64', 'reason' => 'another module']]);

        $this->assertCount(1, $problems);
        $this->assertStringContainsString('Modules/RoomPk 1.2.62 is in our release ledger', $problems[0]);
    }

    public function test_a_superseded_number_whose_replacement_is_not_signed_is_a_problem(): void
    {
        $this->assertSame(['Modules/RoomPk 1.2.62 is superseded by 1.2.64, which is not in our release ledger'], ReleaseSigner::handoverInLedger('RoomPk', ['1.2.62' => 'a', '1.2.63' => 'b'], ['1.2.62'], self::SUPERSEDED));
    }

    public function test_a_superseded_number_whose_replacement_is_not_higher_is_a_problem(): void
    {
        $superseded = [['module' => 'RoomPk', 'version' => '1.2.62', 'by' => '1.2.61', 'reason' => 'pointing back']];

        $this->assertSame(['Modules/RoomPk 1.2.62 is superseded by 1.2.61, which is not higher'], ReleaseSigner::handoverInLedger('RoomPk', ['1.2.61' => 'a', '1.2.62' => 'b'], ['1.2.62'], $superseded));
    }

    public function test_a_superseded_number_replaced_by_a_signed_higher_release_is_accepted_and_still_never_signed(): void
    {
        $this->assertSame([], ReleaseSigner::handoverInLedger('RoomPk', ['1.2.62' => 'a', '1.2.64' => 'b'], ['1.2.62'], self::SUPERSEDED));

        // the signer reads `versions` only: a superseded number stays reserved
        file_put_contents(ReleaseSigner::$handoverFile, json_encode(['note' => 'test', 'versions' => ['Demo' => ['1.0.1']], 'superseded' => [['module' => 'Demo', 'version' => '1.0.1', 'by' => '1.0.2', 'reason' => 'replaced']]]));
        $this->expectException(ReleaseRefused::class);
        $this->expectExceptionMessage('handover version');
        $this->sign();
    }

    public function test_an_unreadable_list_refuses_every_release(): void
    {
        file_put_contents(ReleaseSigner::$handoverFile, '{not json');
        $this->expectException(ReleaseRefused::class);
        $this->expectExceptionMessage('cannot be read');
        $this->sign();
    }

    /** the repository's own list: real modules, and none of them sits at a reserved number (the next release of each is one above it) */
    #[\PHPUnit\Framework\Attributes\Group('monorepo')]
    public function test_no_module_of_ours_sits_at_a_handover_version(): void
    {
        ReleaseSigner::$handoverFile = null;
        $repo = dirname(__DIR__, 3);
        $reserved = ReleaseSigner::handoverVersions($repo);
        $superseded = ReleaseSigner::handoverSuperseded($repo);
        $this->assertNotSame([], $reserved, 'tests/baselines/handover-versions.json lists the handover builds');
        foreach ($reserved as $dir => $versions) {
            $manifest = json_decode((string) @file_get_contents("{$repo}/Modules/{$dir}/feature.json"), true);
            $this->assertIsArray($manifest, "{$dir} is a module of this repository");
            $this->assertNotContains($manifest['version'], $versions, "Modules/{$dir} is at {$manifest['version']}, a handover version: raise it above");
            // and none was ever released here: the ledger of our signature.json (append-only) never holds a handover number
            $ledger = json_decode((string) @file_get_contents("{$repo}/Modules/{$dir}/signature.json"), true);
            $this->assertIsArray($ledger['releases'] ?? null, "Modules/{$dir} carries our signature.json");
            // a handover number in our ledger is allowed only when `superseded` lists it and the release that replaced it is signed and higher
            $this->assertSame([], ReleaseSigner::handoverInLedger($dir, $ledger['releases'], $versions, $superseded));
        }
    }
}
