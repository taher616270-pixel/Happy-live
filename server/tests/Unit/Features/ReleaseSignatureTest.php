<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\FirstPartyCatalogue;
use App\Features\ReleaseSignature;
use PHPUnit\Framework\TestCase;

/**
 * The signature a first-party module carries (signature.json, outside the hash): ours verifies offline, a forged, edited, moved or
 * unsigned-but-pretending module does not. Each test builds the shape that attack would have.
 */
final class ReleaseSignatureTest extends TestCase
{
    private string $root;

    private string $pub;

    private string $secret;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/release-signature-' . bin2hex(random_bytes(5));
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

    private function catalogue(): FirstPartyCatalogue
    {
        return FirstPartyCatalogue::fromModules($this->root, $this->pub);
    }

    public function test_a_module_signed_by_our_key_passes_and_the_signature_file_is_outside_the_hash(): void
    {
        $c = $this->catalogue();
        $this->assertSame(['alpha'], $c->names());
        $this->assertNull($c->problem('alpha', $this->root . '/Alpha'));
        $this->assertSame(['1.0.0' => str_repeat('a', 64)], $c->releases('alpha'));
    }

    public function test_a_signature_made_with_another_key_is_refused_and_so_is_its_slug(): void
    {
        $other = base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
        $this->signFolder('Alpha', 'alpha', $other);
        $c = $this->catalogue();
        $this->assertSame([], $c->names());
        $this->assertStringContainsString('does not verify', (string) $c->problem('alpha', $this->root . '/Alpha'));
    }

    public function test_editing_a_signed_field_breaks_the_signature(): void
    {
        $f = $this->root . '/Alpha/signature.json';
        $d = json_decode((string) file_get_contents($f), true);
        $d['releases']['9.9.9'] = str_repeat('b', 64);
        file_put_contents($f, json_encode($d));
        $this->assertStringContainsString('does not verify', (string) $this->catalogue()->problem('alpha', $this->root . '/Alpha'));
    }

    public function test_changing_a_byte_of_the_module_after_signing_is_refused(): void
    {
        file_put_contents($this->root . '/Alpha/Http/A.php', "<?php\n// changed\n");
        $this->assertStringContainsString('does not match the signed hash', (string) $this->catalogue()->problem('alpha', $this->root . '/Alpha'));
    }

    public function test_a_tests_folder_changes_nothing_and_the_module_is_signed_without_one(): void
    {
        mkdir($this->root . '/Alpha/Tests');
        file_put_contents($this->root . '/Alpha/Tests/AT.php', "<?php\n");
        $this->assertNull($this->catalogue()->problem('alpha', $this->root . '/Alpha'));
    }

    public function test_a_signature_copied_into_another_folder_is_refused_there_and_only_there(): void
    {
        mkdir($this->root . '/Beta');
        file_put_contents($this->root . '/Beta/feature.json', "{\n\"slug\": \"alpha\"\n}\n");
        copy($this->root . '/Alpha/signature.json', $this->root . '/Beta/signature.json');
        $c = $this->catalogue();
        $this->assertStringContainsString("signed for the folder 'Alpha'", (string) $c->problem('alpha', $this->root . '/Beta'));
        $this->assertNull($c->problem('alpha', $this->root . '/Alpha'), 'a copy of the signature refuses the copy only: the real module still loads');
    }

    public function test_an_outside_feature_taking_a_signed_slug_from_another_folder_is_refused(): void
    {
        mkdir($this->root . '/Pretender');
        file_put_contents($this->root . '/Pretender/feature.json', "{\n\"slug\": \"alpha\"\n}\n");
        $this->assertStringContainsString("may only come from the signed module folder 'Alpha'", (string) $this->catalogue()->problem('alpha', $this->root . '/Pretender'));
    }

    public function test_an_outside_feature_with_its_own_slug_and_no_signature_is_not_first_party(): void
    {
        mkdir($this->root . '/Gamma');
        file_put_contents($this->root . '/Gamma/feature.json', "{\n\"slug\": \"gamma\"\n}\n");
        $c = $this->catalogue();
        $this->assertFalse($c->has('gamma'));
        $this->assertNull($c->problem('gamma', $this->root . '/Gamma'));
    }

    public function test_a_malformed_signature_file_refuses_the_slug_of_its_feature(): void
    {
        file_put_contents($this->root . '/Alpha/signature.json', '{"version":1}');
        $this->assertStringContainsString('malformed', (string) $this->catalogue()->problem('alpha', $this->root . '/Alpha'));
    }

    public function test_the_secret_key_must_be_the_pair_of_the_public_key(): void
    {
        $f = $this->root . '/key';
        file_put_contents($f, $this->secret);
        putenv('FEATURE_SIGNING_KEY=' . $f);
        try {
            $this->assertSame($this->secret, ReleaseSignature::secretKeyFromEnv($this->pub));
            $this->expectException(\App\Features\ReleaseRefused::class);
            ReleaseSignature::secretKeyFromEnv(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
        } finally {
            putenv('FEATURE_SIGNING_KEY');
        }
    }

    public function test_the_repository_holds_a_valid_public_key_and_no_private_one(): void
    {
        $this->assertSame(SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, strlen(ReleaseSignature::publicKey()));
        foreach (glob(dirname(__DIR__, 3) . '/app/Features/*') ?: [] as $file) {
            $this->assertStringNotContainsString('PRIVATE', (string) file_get_contents($file));
            $this->assertNotSame(SODIUM_CRYPTO_SIGN_SECRETKEYBYTES, strlen((string) base64_decode(trim((string) file_get_contents($file)), true)), basename($file) . ' looks like a secret key');
        }
    }
}
