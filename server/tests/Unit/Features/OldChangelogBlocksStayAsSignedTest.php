<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\Changelog;
use App\Features\FirstPartyCatalogue;
use App\Features\ReleaseRefused;
use App\Features\ReleaseSignature;
use App\Features\ReleaseSigner;
use PHPUnit\Framework\TestCase;

/**
 * The signer compared the block of the version it signs only, so a block of an older version could be rewritten or removed and nobody was told (12-13:
 * 125 rewritten and 68 removed, in 46 of 95 feature repositories). Every change of a signed block is now declared or refused.
 */
final class OldChangelogBlocksStayAsSignedTest extends TestCase
{
    private const FIRST = ['version' => '1.0.0', 'date' => '2026-11-01', 'notes' => ['the first release']];

    private const SECOND = ['version' => '1.0.1', 'date' => '2026-12-01', 'notes' => ['a fix']];

    private const THIRD = ['version' => '1.0.2', 'date' => '2026-12-13', 'notes' => ['another fix']];

    private string $root;

    private string $dir;

    private string $secret;

    private string $public;

    protected function setUp(): void
    {
        $this->root = str_replace('\\', '/', sys_get_temp_dir()) . '/signer-changelog-' . bin2hex(random_bytes(5));
        $this->dir = $this->root . '/Modules/Demo';
        mkdir($this->dir . '/Tests', 0777, true);
        mkdir($this->root . '/app/tools', 0777, true);
        file_put_contents($this->root . '/app/tools/ui_kit_guard.py', '# stub');
        foreach (['en', 'ar'] as $l) {
            mkdir("{$this->dir}/Resources/lang/{$l}", 0777, true);
            file_put_contents("{$this->dir}/Resources/lang/{$l}/feature.php", "<?php\nreturn ['name' => 'Demo', 'description' => 'd'];\n");
        }
        file_put_contents("{$this->dir}/Tests/DemoTest.php", "<?php\nclass DemoTest { public function test_it() {} }\n");
        $this->version('1.0.2');
        ReleaseSigner::$handoverFile = $this->root . '/handover-versions.json';
        file_put_contents(ReleaseSigner::$handoverFile, json_encode(['note' => 'test', 'versions' => []]));

        $pair = sodium_crypto_sign_keypair();
        $this->secret = base64_encode(sodium_crypto_sign_secretkey($pair));
        $this->public = sodium_crypto_sign_publickey($pair);
        // the tool runs in this tree with the key of the test
        mkdir($this->root . '/app/Features', 0777, true);
        mkdir($this->root . '/tools/changelog', 0777, true);
        $base = dirname(__DIR__, 3);
        foreach (['ReleaseRefused', 'Changelog', 'ReleaseSignature', 'ChangelogAmendments'] as $class) {
            @copy("{$base}/app/Features/{$class}.php", "{$this->root}/app/Features/{$class}.php");
        }
        @copy("{$base}/tools/changelog/amendments.php", "{$this->root}/tools/changelog/amendments.php");
        file_put_contents($this->root . '/app/Features/signing.pub', base64_encode($this->public));
    }

    protected function tearDown(): void
    {
        ReleaseSigner::$handoverFile = null;
        $this->rm($this->root);
    }

    private function rm(string $p): void
    {
        if (is_dir($p)) {
            foreach (array_diff((array) scandir($p), ['.', '..']) as $f) {
                $this->rm("{$p}/{$f}");
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }

    private function version(string $version): void
    {
        file_put_contents("{$this->dir}/feature.json", json_encode(['contract' => '2.1', 'slug' => 'demo', 'kind' => 'feature', 'version' => $version, 'name' => ['key' => 'demo::feature.name'], 'description' => ['key' => 'demo::feature.description']]));
    }

    private function changelog(array ...$blocks): void
    {
        $text = "# Changelog: demo\n";
        foreach ($blocks as $b) {
            $text .= "\n## [{$b['version']}] - {$b['date']}\n- " . implode("\n- ", $b['notes']) . "\n";
        }
        file_put_contents("{$this->dir}/CHANGELOG.md", $text);
    }

    private function edited(array $block): array
    {
        return ['notes' => ['another wording']] + $block;
    }

    /** @param list<array> $hashed the released blocks the ledger holds a hash for */
    private function ledger(array $hashed): FirstPartyCatalogue
    {
        $catalogue = FirstPartyCatalogue::none();
        foreach ([self::FIRST, self::SECOND] as $b) {
            $catalogue = $catalogue->with('demo', 'Demo', hash('sha256', $b['version']), $b['version'], in_array($b, $hashed, true) ? Changelog::blockHash($b) : null);
        }
        $e = $catalogue->entry('demo');
        file_put_contents("{$this->dir}/signature.json", json_encode(ReleaseSignature::sign('demo', 'Demo', '1.0.1', $e['sha256'], $e['releases'], $e['changelog'], $this->secret)));

        return $catalogue;
    }

    private function sign(FirstPartyCatalogue $catalogue): FirstPartyCatalogue
    {
        $clean = fn (string $repo, string $slug): array => [0, json_encode(['covered' => true, 'commit' => 'abc', 'dirty' => false, 'violations' => []])];

        return ReleaseSigner::sign($catalogue, $this->root . '/Modules', 'demo', $this->root . '/app', $clean)['catalogue'];
    }

    private function refusal(FirstPartyCatalogue $catalogue): string
    {
        try {
            $this->sign($catalogue);
        } catch (ReleaseRefused $e) {
            return $e->getMessage();
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
        $this->fail('the release was signed');
    }

    private function declare(string $version, string $before, ?string $after): void
    {
        $file = "{$this->dir}/CHANGELOG.amendments.json";
        $doc = is_file($file) ? json_decode((string) file_get_contents($file), true) : ['amendments' => []];
        $doc['amendments'][] = ['version' => $version, 'before' => $before, 'after' => $after, 'reason' => 'the text was wrong'];
        file_put_contents($file, json_encode($doc));
    }

    /** @return array{int, string} exit code, output */
    private function tool(string ...$args): array
    {
        $p = proc_open([PHP_BINARY, $this->root . '/tools/changelog/amendments.php', '--module=Demo', ...$args], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
        $out = (string) stream_get_contents($pipes[1]);

        return [proc_close($p), $out];
    }

    public function test_untouched_old_blocks_are_signed_without_a_file(): void
    {
        $this->changelog(self::THIRD, self::SECOND, self::FIRST);
        $ledger = $this->sign($this->ledger([self::FIRST, self::SECOND]))->entry('demo')['changelog'];

        $this->assertSame(['1.0.0', '1.0.1', '1.0.2'], array_keys($ledger));
        $this->assertSame([0, "Demo: every signed block is as it was signed or declared.\n"], $this->tool());
    }

    public function test_an_old_block_that_changed_refuses_the_release_and_says_the_version_and_the_command(): void
    {
        $this->changelog(self::THIRD, self::SECOND, $this->edited(self::FIRST));

        $why = $this->refusal($this->ledger([self::FIRST, self::SECOND]));
        $this->assertStringContainsString('[1.0.0] changed after it was signed', $why);
        $this->assertStringContainsString('php tools/changelog/amendments.php --module=Demo --write --reason=', $why);
        $this->assertStringNotContainsString('[1.0.1]', $why, 'an untouched block is not named');
    }

    public function test_an_old_block_that_is_gone_refuses_the_release(): void
    {
        $this->changelog(self::THIRD, self::SECOND);

        $this->assertStringContainsString('[1.0.0] is gone from CHANGELOG.md after it was signed', $this->refusal($this->ledger([self::FIRST, self::SECOND])));
    }

    public function test_the_tool_declares_the_changes_and_the_release_is_signed_with_the_new_hash(): void
    {
        $edited = $this->edited(self::SECOND);
        $this->changelog(self::THIRD, $edited);
        $catalogue = $this->ledger([self::FIRST, self::SECOND]);

        $this->assertSame(1, $this->tool()[0], 'read-only: it reports, it writes nothing');
        $this->assertFileDoesNotExist("{$this->dir}/CHANGELOG.amendments.json");
        $this->assertSame(2, $this->tool('--write')[0], 'no reason, no line');
        $this->assertSame(2, $this->tool('--write', '--reason=...')[0], 'the placeholder of the refusal is not a reason');
        [$code, $out] = $this->tool('--write', '--reason=before 1.1.6');
        $this->assertSame(0, $code, $out);
        $this->assertSame(['amendments' => [
            ['version' => '1.0.0', 'before' => Changelog::blockHash(self::FIRST), 'after' => null, 'reason' => 'before 1.1.6'],
            ['version' => '1.0.1', 'before' => Changelog::blockHash(self::SECOND), 'after' => Changelog::blockHash($edited), 'reason' => 'before 1.1.6'],
        ]], json_decode((string) file_get_contents("{$this->dir}/CHANGELOG.amendments.json"), true));

        $ledger = $this->sign($catalogue)->entry('demo')['changelog'];
        $this->assertSame(Changelog::blockHash($edited), $ledger['1.0.1']);
        $this->assertSame(Changelog::blockHash(self::FIRST), $ledger['1.0.0'], 'a block that is gone keeps the hash it was signed with');
    }

    public function test_a_block_that_is_gone_cannot_come_back_with_another_text(): void
    {
        $catalogue = $this->ledger([self::FIRST, self::SECOND]);
        $this->declare('1.0.0', Changelog::blockHash(self::FIRST), null);
        $this->changelog(self::THIRD, self::SECOND);
        $catalogue = $this->sign($catalogue);

        $this->version('1.0.3');
        $next = ['version' => '1.0.3', 'date' => '2026-12-14', 'notes' => ['more']];
        $this->changelog($next, self::THIRD, self::SECOND);
        $this->assertSame('1.0.3', $this->sign($catalogue)->latestVersion('demo'), 'the line of the removal stays good for the next release');

        $this->changelog($next, self::THIRD, self::SECOND, $this->edited(self::FIRST));
        $this->assertStringContainsString('[1.0.0] changed after it was signed, and its line', $this->refusal($catalogue));
    }

    public function test_a_line_the_ledger_already_took_is_history_and_a_later_edit_needs_its_own(): void
    {
        $edited = $this->edited(self::FIRST);
        $this->declare('1.0.0', Changelog::blockHash(self::FIRST), Changelog::blockHash($edited));
        $this->changelog(self::THIRD, self::SECOND, $edited);
        $catalogue = $this->sign($this->ledger([self::FIRST, self::SECOND]));

        $this->version('1.0.3');
        $next = ['version' => '1.0.3', 'date' => '2026-12-14', 'notes' => ['more']];
        $this->changelog($next, self::THIRD, self::SECOND, $edited);
        $this->assertSame('1.0.3', $this->sign($catalogue)->latestVersion('demo'));

        $again = ['notes' => ['a third wording']] + self::FIRST;
        $this->changelog($next, self::THIRD, self::SECOND, $again);
        $this->assertStringContainsString('[1.0.0] changed', $this->refusal($catalogue));
        $this->declare('1.0.0', Changelog::blockHash($edited), Changelog::blockHash($again));
        $this->assertSame(Changelog::blockHash($again), $this->sign($catalogue)->entry('demo')['changelog']['1.0.0']);
    }

    public function test_a_line_that_declares_another_change_does_not_cover_this_one(): void
    {
        $this->declare('1.0.0', Changelog::blockHash(self::FIRST), hash('sha256', 'another text'));
        $this->changelog(self::THIRD, self::SECOND, $this->edited(self::FIRST));

        $this->assertStringContainsString('[1.0.0] changed after it was signed, and its line in CHANGELOG.amendments.json declares another change', $this->refusal($this->ledger([self::FIRST, self::SECOND])));
    }

    public function test_no_line_excuses_the_version_being_signed(): void
    {
        $this->version('1.0.1');
        $edited = $this->edited(self::SECOND);
        $this->changelog($edited, self::FIRST);
        $this->declare('1.0.1', Changelog::blockHash(self::SECOND), Changelog::blockHash($edited));

        $this->assertStringContainsString('the CHANGELOG.md block of a released version cannot be edited', $this->refusal($this->ledger([self::FIRST, self::SECOND])));
    }

    public function test_an_old_block_without_a_hash_gets_one_and_the_document_still_verifies(): void
    {
        $this->changelog(self::THIRD, self::SECOND, self::FIRST);
        $e = $this->sign($this->ledger([self::SECOND]))->entry('demo');
        $this->assertSame(Changelog::blockHash(self::FIRST), $e['changelog']['1.0.0']);

        $doc = json_decode((string) json_encode(ReleaseSignature::sign('demo', 'Demo', '1.0.2', $e['sha256'], $e['releases'], $e['changelog'], $this->secret)), true);
        $this->assertNull(ReleaseSignature::problem($doc, $this->public, 'Demo'));
    }

    public function test_a_file_that_is_not_in_the_declared_form_refuses_the_release(): void
    {
        $this->changelog(self::THIRD, self::SECOND, self::FIRST);
        $catalogue = $this->ledger([self::FIRST, self::SECOND]);
        $line = ['version' => '1.0.0', 'before' => str_repeat('a', 64), 'after' => null, 'reason' => 'r'];
        foreach ([[], ['amendments' => 'x'], ['amendments' => [['reason' => ' '] + $line]], ['amendments' => [array_diff_key($line, ['after' => 1])]], ['amendments' => [['before' => 'x'] + $line]]] as $bad) {
            file_put_contents("{$this->dir}/CHANGELOG.amendments.json", json_encode($bad));
            $this->assertStringContainsString('CHANGELOG.amendments.json', $this->refusal($catalogue));
        }
    }
}
