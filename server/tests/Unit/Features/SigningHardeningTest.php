<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\FirstPartyCatalogue;
use App\Features\InstalledVersions;
use App\Features\ReleaseRefused;
use App\Features\ReleaseSignature;
use App\Features\ReleaseSigner;
use App\Features\ReservedSlugs;
use PHPUnit\Framework\TestCase;

/**
 * Second security review of the signing path (10-30): a bad signature.json refuses its own folder only, the reserved first-party names
 * travel with the base, a key id is part of what is signed, the signer will not erase a committed ledger, and an older build does not
 * install over a newer one. Each test builds the shape the attack has.
 */
final class SigningHardeningTest extends TestCase
{
    private string $root;

    private string $pub;

    private string $secret;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/signing-hardening-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Alpha/Http', 0777, true);
        file_put_contents($this->root . '/Alpha/feature.json', "{\n\"slug\": \"alpha\"\n}\n");
        file_put_contents($this->root . '/Alpha/Http/A.php', "<?php\n// a\n");
        $kp = sodium_crypto_sign_keypair();
        $this->pub = sodium_crypto_sign_publickey($kp);
        $this->secret = base64_encode(sodium_crypto_sign_secretkey($kp));
        $this->signFolder('Alpha', 'alpha');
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

    private function signFolder(string $folder, string $slug, ?string $secret = null): void
    {
        $doc = ReleaseSignature::sign($slug, $folder, '1.0.0', FirstPartyCatalogue::contentHash("{$this->root}/{$folder}"), ['1.0.0' => str_repeat('a', 64)], [], $secret ?? $this->secret);
        file_put_contents("{$this->root}/{$folder}/signature.json", json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    private function otherSecret(): string
    {
        return base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
    }

    private function folder(string $name, string $slug, array $extra = []): void
    {
        mkdir("{$this->root}/{$name}");
        file_put_contents("{$this->root}/{$name}/feature.json", json_encode(['slug' => $slug] + $extra));
    }

    private function catalogue(?string $reserved = null): FirstPartyCatalogue
    {
        return FirstPartyCatalogue::fromModules($this->root, $this->pub, $reserved);
    }

    public function test_the_catalogue_a_market_reads_lists_the_releases_and_never_the_unreleased_block(): void
    {
        file_put_contents("{$this->root}/Alpha/CHANGELOG.md", "# Changelog: alpha\n\n## [Unreleased]\n- work nobody released\n\n## [1.0.0] - 2026-11-01\n- the first release\n");
        $this->signFolder('Alpha', 'alpha');   // the changelog is part of the module: the signature follows it

        $command = new \App\Console\Commands\FeatureCatalogue();
        $document = new \ReflectionMethod($command, 'document');
        $document->setAccessible(true);
        $doc = $document->invoke($command, $this->catalogue(), $this->root);

        $alpha = collect($doc['features'])->firstWhere('slug', 'alpha');
        $this->assertNotNull($alpha, 'the signed module is in the catalogue');
        $this->assertSame(['1.0.0'], array_column($alpha['changelog'], 'version'), 'only the release is listed');
    }

    // ------------------------------------------------------------------ P2-3: refusal is per folder

    public function test_a_copied_signature_refuses_the_copy_and_not_the_real_module(): void
    {
        $this->folder('Beta', 'alpha');
        copy($this->root . '/Alpha/signature.json', $this->root . '/Beta/signature.json');
        $c = $this->catalogue();

        $this->assertNull($c->problem('alpha', $this->root . '/Alpha'), 'the real module still loads');
        $this->assertStringContainsString("signed for the folder 'Alpha'", (string) $c->problem('alpha', $this->root . '/Beta'));
        $this->assertSame(['alpha'], $c->names());
    }

    public function test_a_forged_signature_in_a_pretender_folder_does_not_hold_the_real_module_back(): void
    {
        $this->folder('Evil', 'alpha');
        $this->signFolder('Evil', 'alpha', $this->otherSecret());
        $c = $this->catalogue();

        $this->assertNull($c->problem('alpha', $this->root . '/Alpha'));
        $this->assertStringContainsString('does not verify', (string) $c->problem('alpha', $this->root . '/Evil'));
    }

    public function test_a_bad_signature_file_refuses_its_folder_whatever_slug_the_folder_claims(): void
    {
        $this->folder('Loose', 'gamma');
        $this->signFolder('Loose', 'gamma', $this->otherSecret());

        $this->assertStringContainsString('is not ours', (string) $this->catalogue()->problem('gamma', $this->root . '/Loose'));
    }

    public function test_a_slug_signed_by_two_folders_is_refused_in_both(): void
    {
        $this->folder('Twin', 'alpha');
        $this->signFolder('Twin', 'alpha');
        $c = $this->catalogue();

        $this->assertSame([], $c->names());
        $this->assertStringContainsString('two folders', (string) $c->problem('alpha', $this->root . '/Alpha'));
        $this->assertStringContainsString('two folders', (string) $c->problem('alpha', $this->root . '/Twin'));
    }

    public function test_a_released_version_cannot_be_recorded_with_other_content_nor_another_changelog_block(): void
    {
        $c = (new FirstPartyCatalogue([]))->with('x', 'X', str_repeat('a', 64), '1.0.0', str_repeat('c', 64));
        try {
            $c->with('x', 'X', str_repeat('b', 64), '1.0.0', str_repeat('c', 64));
            $this->fail('the same version with other content was accepted');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('already released with other content', $e->getMessage());
        }
        try {
            $c->with('x', 'X', str_repeat('a', 64), '1.0.0', str_repeat('d', 64));
            $this->fail('the same version with another changelog block was accepted');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('cannot be edited', $e->getMessage());
        }
        $this->assertSame(['1.0.0' => str_repeat('a', 64)], $c->with('x', 'X', str_repeat('a', 64), '1.0.0', str_repeat('c', 64))->releases('x'), 'the identical release is accepted again');
    }

    // ------------------------------------------------------------------ P2-4: reserved names travel with the base

    private function reservedFile(array $slugs, array $switches): string
    {
        $file = $this->root . '/reserved-slugs.json';
        file_put_contents($file, json_encode(ReservedSlugs::sign($slugs, $switches, $this->secret), JSON_UNESCAPED_SLASHES));

        return $file;
    }

    public function test_an_unsigned_module_cannot_take_a_reserved_slug_or_app_switch_in_a_base_without_modules(): void
    {
        $file = $this->reservedFile(['wallet', 'beta'], ['wallet' => 'wallet', 'beta.pay' => 'beta']);
        $empty = sys_get_temp_dir() . '/signing-empty-' . bin2hex(random_bytes(4));
        mkdir($empty . '/Mods/Pretender', 0777, true);
        try {
            file_put_contents($empty . '/Mods/Pretender/feature.json', '{"slug":"wallet"}');
            $c = FirstPartyCatalogue::fromModules($empty . '/Mods', $this->pub, $file);
            $this->assertSame([], $c->names());
            $this->assertStringContainsString('reserved first-party name', (string) $c->problem('wallet', $empty . '/Mods/Pretender'));

            file_put_contents($empty . '/Mods/Pretender/feature.json', '{"slug":"gamma","app_switch":"beta.pay"}');
            $this->assertStringContainsString("app_switch 'beta.pay' is reserved", (string) $c->problem('gamma', $empty . '/Mods/Pretender'));

            file_put_contents($empty . '/Mods/Pretender/feature.json', '{"slug":"gamma"}');
            $this->assertNull($c->problem('gamma', $empty . '/Mods/Pretender'), 'a name nobody reserved is free');
        } finally {
            $this->rm($empty);
        }
    }

    public function test_the_verified_signed_build_may_use_its_own_reserved_names(): void
    {
        $file = $this->reservedFile(['alpha'], ['alpha' => 'alpha']);
        $this->assertNull($this->catalogue($file)->problem('alpha', $this->root . '/Alpha'));
    }

    public function test_a_reserved_list_that_does_not_verify_refuses_what_cannot_be_verified(): void
    {
        $file = $this->reservedFile(['alpha'], ['alpha' => 'alpha']);
        $doc = json_decode((string) file_get_contents($file), true);
        $doc['slugs'][] = 'gamma';
        file_put_contents($file, json_encode($doc));
        $this->folder('Gamma', 'gamma');

        $this->assertStringContainsString('cannot be trusted', (string) $this->catalogue($file)->problem('gamma', $this->root . '/Gamma'));
        $this->assertSame(['slugs' => [], 'switches' => [], 'problem' => 'reserved-slugs.json does not verify against the base public key'], ReservedSlugs::read($file, $this->pub));
    }

    public function test_the_reserved_list_that_ships_verifies_and_names_every_signed_module(): void
    {
        $read = ReservedSlugs::read(ReservedSlugs::FILE, ReleaseSignature::publicKey());
        $this->assertNull($read['problem'], 'app/Features/reserved-slugs.json does not verify: php artisan feature:catalogue --reserve');
        $this->assertNotSame([], $read['slugs']);
        $catalogue = FirstPartyCatalogue::fromModules(dirname(__DIR__, 3) . '/Modules', ReleaseSignature::publicKey());
        foreach ($catalogue->names() as $slug) {
            $this->assertArrayHasKey($slug, $read['slugs'], "{$slug} is signed but not reserved: php artisan feature:catalogue --reserve");
            $m = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/Modules/' . $catalogue->entry($slug)['module'] . '/feature.json'), true);
            $switch = is_string($m['app_switch'] ?? null) ? $m['app_switch'] : $slug;
            $this->assertSame($slug, $read['switches'][$switch] ?? null, "app switch {$switch} of {$slug} is not reserved");
        }
    }

    public function test_the_export_ships_the_reserved_list(): void
    {
        $export = (string) file_get_contents(dirname(__DIR__, 3) . '/tools/export-base.php');
        $this->assertStringContainsString('reserved-slugs.json', $export, 'the export script must say the list ships');
        $this->assertDoesNotMatchRegularExpression('~removeTree\([^)]*reserved-slugs~', $export);
        $this->assertDoesNotMatchRegularExpression('~unlink\([^)]*reserved-slugs~', $export);
    }

    // ------------------------------------------------------------------ P3-13: key id and secret handling

    public function test_the_signature_names_its_key_and_the_name_is_signed(): void
    {
        $doc = json_decode((string) file_get_contents($this->root . '/Alpha/signature.json'), true);
        $this->assertSame(ReleaseSignature::keyId($this->pub), $doc['key_id']);
        $this->assertNull(ReleaseSignature::problem($doc, $this->pub, 'Alpha'));

        $stripped = $doc;
        unset($stripped['key_id']);
        $this->assertStringContainsString('does not verify', (string) ReleaseSignature::problem($stripped, $this->pub, 'Alpha'));

        $renamed = $doc;
        $renamed['key_id'] = str_repeat('0', 16);
        $this->assertStringContainsString('names key', (string) ReleaseSignature::problem($renamed, $this->pub, 'Alpha'));
    }

    public function test_a_signature_made_before_key_ids_existed_still_verifies(): void
    {
        $sk = base64_decode($this->secret, true);
        $d = ['slug' => 'alpha', 'module' => 'Alpha', 'feature_version' => '1.0.0', 'sha256' => str_repeat('a', 64), 'releases' => [], 'changelog' => []];
        $old = ['version' => 1] + $d + ['signature' => base64_encode(sodium_crypto_sign_detached(ReleaseSignature::payload($d), $sk))];
        $old['releases'] = [];
        $old['changelog'] = [];
        $this->assertNull(ReleaseSignature::problem($old, $this->pub, 'Alpha'));
    }

    public function test_the_secret_key_is_a_redacted_parameter_and_never_shows_in_a_trace(): void
    {
        foreach ([[ReleaseSignature::class, 'sign', 'secretKey'], [ReservedSlugs::class, 'sign', 'secretKey'], [ReleaseSignature::class, 'pairOf', 'secret']] as [$class, $method, $param]) {
            $found = false;
            foreach ((new \ReflectionMethod($class, $method))->getParameters() as $p) {
                if ($p->getName() === $param) {
                    $found = $p->getAttributes(\SensitiveParameter::class) !== [];
                }
            }
            $this->assertTrue($found, "{$class}::{$method}(\${$param}) must carry #[\\SensitiveParameter]");
        }

        $old = ini_set('zend.exception_ignore_args', '0');
        try {
            ReleaseSignature::sign('alpha', 'Alpha', '1.0.0', str_repeat('a', 64), [], [], 'not-a-key-SECRET-MARKER');
            $this->fail('a bad key was accepted');
        } catch (ReleaseRefused $e) {
            $this->assertStringNotContainsString('SECRET-MARKER', $e->getTraceAsString());
        } finally {
            ini_set('zend.exception_ignore_args', (string) $old);
        }
    }

    // ------------------------------------------------------------------ P3-12: the signer does not erase a committed ledger

    public function test_signing_over_a_committed_signature_that_does_not_verify_is_refused(): void
    {
        $this->signFolder('Alpha', 'alpha', $this->otherSecret());
        $catalogue = $this->catalogue();
        $this->assertNull($catalogue->entry('alpha'));

        try {
            ReleaseSigner::sign($catalogue, $this->root, 'alpha', null, null, $this->pub, fn (string $f): bool => true);
            $this->fail('signing over a tampered committed ledger was allowed');
        } catch (ReleaseRefused $e) {
            $this->assertStringContainsString('committed in git and does not verify', $e->getMessage());
        }

        // a file git has never seen is not a ledger worth keeping: the signer goes on (and stops at the next rule, the app repo)
        try {
            ReleaseSigner::sign($catalogue, $this->root, 'alpha', null, null, $this->pub, fn (string $f): bool => false);
            $this->fail('expected the app-repo rule to stop the signer');
        } catch (ReleaseRefused $e) {
            $this->assertStringNotContainsString('committed in git', $e->getMessage());
        }
    }

    public function test_a_verified_signature_does_not_block_re_signing(): void
    {
        try {
            ReleaseSigner::sign($this->catalogue(), $this->root, 'alpha', null, null, $this->pub, fn (string $f): bool => true);
        } catch (ReleaseRefused $e) {
            $this->assertStringNotContainsString('committed in git', $e->getMessage());
        }
        $this->addToAssertionCount(1);
    }

    // ------------------------------------------------------------------ P2-5: no silent downgrade

    public function test_an_older_version_than_the_recorded_one_is_a_problem_and_equal_or_newer_is_not(): void
    {
        $file = $this->root . '/versions.json';
        $v = new InstalledVersions($file);
        $this->assertNull($v->downgradeProblem('alpha', '1.0.0'), 'nothing recorded yet');

        $v->record('alpha', '1.2.0');
        $this->assertSame(['alpha' => '1.2.0'], $v->all());
        $this->assertNull($v->downgradeProblem('alpha', '1.2.0'));
        $this->assertNull($v->downgradeProblem('alpha', '1.10.0'), 'versions compare as numbers, not text');
        $this->assertStringContainsString('OLDER than the 1.2.0', (string) $v->downgradeProblem('alpha', '1.1.9'));
        $this->assertNull($v->downgradeProblem('beta', '0.0.1'), 'another feature has its own record');

        $v->record('alpha', '1.3.0');
        $this->assertSame('1.3.0', (new InstalledVersions($file))->all()['alpha']);
    }
}
