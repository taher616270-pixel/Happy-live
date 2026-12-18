<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\FeatureChannel;
use App\Features\FirstPartyCatalogue;
use App\Features\ReleaseRefused;
use App\Features\ReleaseSignature;
use App\Features\ReleaseSigner;
use App\Features\ReservedSlugs;
use PHPUnit\Framework\TestCase;

/**
 * The local fork: a server owner who holds the source changes a module we released and signs the change with a key of their own
 * (signing-local.pub, signature.local.json). It is accepted only as a fork of a version WE released in that very folder; our signature.json
 * is checked exactly as before, so a market update (our signature, our content) is accepted and anything else stays refused.
 */
final class LocalForkTest extends TestCase
{
    private string $root;

    private string $releasePub;

    private string $releaseSecret;

    private string $localPub;

    private string $localSecret;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/local-fork-' . bin2hex(random_bytes(5));
        $this->module('Alpha', 'alpha');

        $kp = sodium_crypto_sign_keypair();
        $this->releasePub = sodium_crypto_sign_publickey($kp);
        $this->releaseSecret = base64_encode(sodium_crypto_sign_secretkey($kp));
        $kp = sodium_crypto_sign_keypair();
        $this->localPub = sodium_crypto_sign_publickey($kp);
        $this->localSecret = base64_encode(sodium_crypto_sign_secretkey($kp));
        file_put_contents($this->root . '/signing-local.pub', base64_encode($this->localPub));
        ReleaseSignature::$localKeyFile = $this->root . '/signing-local.pub';
        FeatureChannel::$override = FeatureChannel::RELEASE;

        $this->releaseSign('Alpha', 'alpha', '1.0.0');
    }

    protected function tearDown(): void
    {
        ReleaseSignature::$localKeyFile = null;
        FeatureChannel::$override = null;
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

    /** a module the validator passes: lang files, a test, a full manifest */
    private function module(string $folder, string $slug, string $version = '1.0.0'): void
    {
        $dir = $this->root . '/Modules/' . $folder;
        foreach (['en', 'ar'] as $l) {
            @mkdir("{$dir}/Resources/lang/{$l}", 0777, true);
            file_put_contents("{$dir}/Resources/lang/{$l}/feature.php", "<?php
return ['name' => '{$slug}', 'description' => 'd'];
");
        }
        @mkdir("{$dir}/Tests", 0777, true);
        @mkdir("{$dir}/Http", 0777, true);
        file_put_contents("{$dir}/Tests/ATest.php", "<?php
class ATest { public function test_it() {} }
");
        file_put_contents("{$dir}/Http/A.php", "<?php
// a
");
        $this->manifest($folder, $slug, $version);
    }

    private function manifest(string $folder, string $slug, string $version): void
    {
        file_put_contents($this->root . "/Modules/{$folder}/feature.json", json_encode(['contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => $version, 'name' => ['key' => "{$slug}::feature.name"], 'description' => ['key' => "{$slug}::feature.description"]]));
    }

    private function modules(): string
    {
        return $this->root . '/Modules';
    }

    private function dir(string $folder = 'Alpha'): string
    {
        return "{$this->modules()}/{$folder}";
    }

    /** our release of $folder: the version is added to the ledger already in its signature.json */
    private function releaseSign(string $folder, string $slug, string $version): void
    {
        $hash = FirstPartyCatalogue::contentHash($this->dir($folder));
        $old = is_file($this->dir($folder) . '/signature.json') ? json_decode((string) file_get_contents($this->dir($folder) . '/signature.json'), true) : null;
        $releases = (is_array($old) ? $old['releases'] : []) + [$version => $hash];
        $notes = (is_array($old) ? $old['changelog'] : []) + [$version => str_repeat('b', 64)];
        $doc = ReleaseSignature::sign($slug, $folder, $version, $hash, $releases, $notes, $this->releaseSecret);
        file_put_contents($this->dir($folder) . '/signature.json', json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    private function localSign(string $folder, string $slug, string $baseVersion = '1.0.0', ?string $secret = null, int $build = 1): array
    {
        $hash = FirstPartyCatalogue::contentHash($this->dir($folder));
        $doc = ReleaseSignature::signLocal($slug, $folder, $baseVersion, $hash, $build, $secret ?? $this->localSecret);
        file_put_contents($this->dir($folder) . '/signature.local.json', json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $doc;
    }

    private function change(string $folder = 'Alpha'): void
    {
        file_put_contents($this->dir($folder) . '/Http/A.php', "<?php\n// changed by the owner " . bin2hex(random_bytes(3)) . "\n");
    }

    private function catalogue(?string $reserved = null, ?string $channel = null): FirstPartyCatalogue
    {
        return FirstPartyCatalogue::fromModules($this->modules(), $this->releasePub, $reserved, $channel);
    }

    // ------------------------------------------------------------------ accepted

    public function test_the_owners_change_signed_with_the_local_key_is_accepted_and_known_as_local(): void
    {
        $this->change();
        $this->assertNotNull($this->catalogue()->problem('alpha', $this->dir()), 'changed and not signed: refused as before');

        $this->localSign('Alpha', 'alpha');
        $c = $this->catalogue();

        $this->assertNull($c->problem('alpha', $this->dir()));
        $this->assertNull($c->problemInFull('alpha', $this->dir()));
        $this->assertTrue($c->isLocalFork('alpha', $this->dir()));
        $this->assertSame(['sha256' => FirstPartyCatalogue::contentHash($this->dir()), 'build' => 1, 'base_version' => '1.0.0', 'slug' => 'alpha'], $c->localBuild('alpha'));
    }

    public function test_the_local_signature_does_not_count_in_the_hash_and_our_release_is_still_our_release(): void
    {
        $before = FirstPartyCatalogue::contentHash($this->dir());
        $this->localSign('Alpha', 'alpha');

        $this->assertSame($before, FirstPartyCatalogue::contentHash($this->dir()));
        $this->assertNull($this->catalogue()->problem('alpha', $this->dir()));
        $this->assertFalse($this->catalogue()->isLocalFork('alpha', $this->dir()), 'our very content is our release, not a fork');
    }

    // ------------------------------------------------------------------ the market update

    public function test_a_market_update_signed_by_us_is_accepted_over_a_local_fork_and_the_old_local_file_counts_for_nothing(): void
    {
        $this->change();
        $this->localSign('Alpha', 'alpha');

        // the update: our new content and our signature.json (1.1.0 in the ledger); the owner's old signature.local.json was left in the folder
        file_put_contents($this->dir() . '/Http/A.php', "<?php\n// our 1.1.0\n");
        $this->manifest('Alpha', 'alpha', '1.1.0');
        $this->releaseSign('Alpha', 'alpha', '1.1.0');
        $c = $this->catalogue();

        $this->assertNull($c->problem('alpha', $this->dir()), 'our signed update loads');
        $this->assertFalse($c->isLocalFork('alpha', $this->dir()));
        $this->assertSame('1.1.0', $c->latestVersion('alpha'));

        // an "update" that is not ours: the content changed and nobody re-signed it - the local key does not help
        $this->change();
        $this->assertStringContainsString('does not match the signed hash', (string) $this->catalogue()->problem('alpha', $this->dir()));
    }

    // ------------------------------------------------------------------ refused

    public function test_a_change_after_the_local_signature_is_refused(): void
    {
        $this->change();
        $this->localSign('Alpha', 'alpha');
        $this->change();

        $this->assertStringContainsString('does not match the signed hash', (string) $this->catalogue()->problem('alpha', $this->dir()));
    }

    public function test_a_forged_or_foreign_local_signature_is_refused(): void
    {
        $this->change();
        $other = base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
        $this->localSign('Alpha', 'alpha', '1.0.0', $other);
        $this->assertNotNull($this->catalogue()->problem('alpha', $this->dir()), 'signed with a key this server does not hold');

        $doc = $this->localSign('Alpha', 'alpha');
        foreach (['sha256' => str_repeat('a', 64), 'slug' => 'beta', 'base_version' => '1.0.1', 'build' => 9, 'module' => 'Beta'] as $field => $value) {
            $this->assertNotNull(ReleaseSignature::localProblem([$field => $value] + $doc, $this->localPub, 'Alpha'), "a changed {$field} breaks the signature");
        }
        $doc['signature'] = base64_encode(str_repeat("\0", SODIUM_CRYPTO_SIGN_BYTES));
        file_put_contents($this->dir() . '/signature.local.json', json_encode($doc));
        $this->assertNotNull($this->catalogue()->problem('alpha', $this->dir()), 'a forged signature');
    }

    public function test_our_release_key_or_our_dev_key_cannot_stand_in_for_the_local_signature(): void
    {
        $this->change();
        $hash = FirstPartyCatalogue::contentHash($this->dir());
        // a dev document dropped in as the local file (another domain, another channel)
        $dev = ReleaseSignature::signDev('alpha', 'Alpha', '1.0.0', $hash, 1, $this->localSecret);
        file_put_contents($this->dir() . '/signature.local.json', json_encode($dev));
        $this->assertNotNull($this->catalogue()->problem('alpha', $this->dir()));
        $this->assertNotNull(ReleaseSignature::localProblem($dev, $this->localPub, 'Alpha'));

        // a local-shaped document whose payload is signed as a dev one by the same key
        $forged = ['channel' => 'local'] + $dev;
        $this->assertNotNull(ReleaseSignature::localProblem($forged, $this->localPub, 'Alpha'));
    }

    public function test_without_a_local_key_on_the_server_nothing_local_is_trusted(): void
    {
        $this->change();
        $this->localSign('Alpha', 'alpha');
        ReleaseSignature::$localKeyFile = $this->root . '/none.pub';

        $this->assertNotNull($this->catalogue()->problem('alpha', $this->dir()));
        $this->assertNull($this->catalogue()->localBuild('alpha'));
    }

    public function test_a_forged_signature_json_of_ours_is_not_rescued_by_a_valid_local_signature(): void
    {
        // somebody edits OUR ledger/hash and signs the folder with the local key: our signature does not verify, the folder is refused
        $doc = json_decode((string) file_get_contents($this->dir() . '/signature.json'), true);
        $this->change();
        $hash = FirstPartyCatalogue::contentHash($this->dir());
        $doc['sha256'] = $hash;
        $doc['releases']['1.0.0'] = $hash;
        file_put_contents($this->dir() . '/signature.json', json_encode($doc));
        $this->localSign('Alpha', 'alpha');

        $why = (string) $this->catalogue()->problem('alpha', $this->dir());
        $this->assertStringContainsString('does not verify against the base public key', $why);
        $this->assertNull($this->catalogue()->localBuild('alpha'));
    }

    public function test_a_new_slug_without_our_signature_gets_nothing_from_a_local_signature(): void
    {
        $this->module('Mine', 'mine');
        $this->localSign('Mine', 'mine');
        $c = $this->catalogue();

        $this->assertNull($c->localBuild('mine'), 'a local signature never makes a first-party name');
        $this->assertFalse($c->has('mine'));

        // a first-party name we reserved and did not ship in this folder: still refused with a local signature
        $reserved = $this->root . '/reserved.json';
        file_put_contents($reserved, json_encode(ReservedSlugs::sign(['mine', 'alpha'], ['mine' => 'mine', 'alpha' => 'alpha'], $this->releaseSecret)));
        $this->assertStringContainsString('reserved first-party name', (string) $this->catalogue($reserved)->problem('mine', $this->dir('Mine')));
    }

    public function test_a_local_signature_cannot_carry_our_slug_into_another_folder(): void
    {
        $this->module('Beta', 'alpha');
        $this->localSign('Beta', 'alpha');

        $this->assertStringContainsString("may only come from the signed module folder 'Alpha'", (string) $this->catalogue()->problem('alpha', $this->dir('Beta')));
        $this->assertNull($this->catalogue()->localBuild('alpha'), 'the copy in another folder is not a local build of our slug');
    }

    public function test_a_fork_of_a_version_we_never_released_is_refused(): void
    {
        $this->change();
        $this->localSign('Alpha', 'alpha', '1.0.5');

        $this->assertNotNull($this->catalogue()->problem('alpha', $this->dir()));
        $this->assertNull($this->catalogue()->localBuild('alpha'));
    }

    public function test_a_dev_only_build_on_the_dev_channel_cannot_be_forked_locally(): void
    {
        $this->module('Gamma', 'gamma');
        $this->localSign('Gamma', 'gamma');

        $this->assertNull($this->catalogue(null, FeatureChannel::DEV)->localBuild('gamma'));
    }

    // ------------------------------------------------------------------ the signer

    public function test_the_signer_signs_only_a_changed_fork_of_a_released_version(): void
    {
        $sign = fn () => ReleaseSigner::signLocal($this->catalogue(), $this->modules(), 'alpha', $this->localPub);
        $this->assertRefused($sign, 'nothing to sign locally');

        $this->change();
        $first = $sign();
        $this->assertSame(['dir' => 'Alpha', 'base_version' => '1.0.0', 'hash' => FirstPartyCatalogue::contentHash($this->dir()), 'build' => 1], $first);
        $this->localSign('Alpha', 'alpha', '1.0.0', null, $first['build']);
        $this->assertSame(1, $sign()['build'], 'the same content keeps its build');
        $this->change();
        $this->assertSame(2, $sign()['build'], 'changed content is the next build');

        $this->manifest('Alpha', 'alpha', '2.0.0');
        $this->assertRefused($sign, 'which we never released');

        $this->module('Mine', 'mine');
        $this->assertRefused(fn () => ReleaseSigner::signLocal($this->catalogue(), $this->modules(), 'mine', $this->localPub), 'does not carry a release of ours');
    }

    /** our repository only: a client tree carries the client's own key (export-base drops the method's group from the published base) */
    #[\PHPUnit\Framework\Attributes\Group('monorepo')]
    public function test_our_base_ships_no_local_key(): void
    {
        ReleaseSignature::$localKeyFile = null;   // the base's own file, as the catalogue reads it
        $this->assertNull(ReleaseSignature::localPublicKey(), 'a local key in our base would let whoever holds its secret change every customer module');
        $this->assertFileDoesNotExist(dirname(__DIR__, 3) . '/app/Features/' . ReleaseSignature::LOCAL_KEY_FILE);
    }

    public function test_the_export_of_our_base_refuses_local_signing_files(): void
    {
        require_once dirname(__DIR__, 3) . '/tools/lib/local-signing-leftovers.php';
        $tree = $this->root . '/export';
        mkdir("{$tree}/app/Features", 0777, true);
        mkdir("{$tree}/somewhere/deep", 0777, true);
        $this->assertSame([], local_signing_leftovers($tree), 'a clean tree has none');

        file_put_contents("{$tree}/app/Features/signing-local.pub", base64_encode($this->localPub));
        file_put_contents("{$tree}/somewhere/deep/signature.local.json", '{}');
        $this->assertSame(['app/Features/signing-local.pub', 'somewhere/deep/signature.local.json'], local_signing_leftovers($tree));

        $export = (string) file_get_contents(dirname(__DIR__, 3) . '/tools/export-base.php');
        $this->assertMatchesRegularExpression('~if \(\(\$leftovers = local_signing_leftovers\(\$target\)\) !== \[\]\) \{\s+fwrite\(STDERR[^;]+;\s+exit\(1\);~', $export, 'the export stops on them');
    }

    public function test_a_local_fork_loads_but_is_not_our_release(): void
    {
        $this->assertTrue($this->catalogue()->isOurRelease('alpha', $this->dir()), 'our very content');

        $this->change();
        $this->localSign('Alpha', 'alpha');
        $c = $this->catalogue();
        $this->assertNull($c->problemInFull('alpha', $this->dir()), 'the fork loads');
        $this->assertFalse($c->isOurRelease('alpha', $this->dir()), 'but it is not ours: no review exemption');

        $this->assertFalse($this->catalogue()->isOurRelease('nosuch', $this->dir()));
        $this->change();
        $this->assertFalse($this->catalogue()->isOurRelease('alpha', $this->dir()), 'changed after the local signature: neither');
    }

    private function assertRefused(callable $fn, string $needle): void
    {
        try {
            $fn();
        } catch (ReleaseRefused $e) {
            $this->assertStringContainsString($needle, $e->getMessage());

            return;
        }
        $this->fail("expected a refusal containing '{$needle}'");
    }
}
