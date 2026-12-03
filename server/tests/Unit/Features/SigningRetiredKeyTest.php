<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\ReleaseSignature;
use PHPUnit\Framework\TestCase;

/**
 * Key rotation (2026-10-31: the private key was lost with the disk incident and a new pair was generated). A module signed
 * with the previous key keeps verifying while that public key is listed in app/Features/signing-retired.pub; it is re-signed
 * with the current key at its next release. A retired key is never a signing key, and a document that does not name its key
 * is checked against the current key only.
 */
final class SigningRetiredKeyTest extends TestCase
{
    private string $retiredFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->retiredFile = sys_get_temp_dir() . '/signing-retired-' . bin2hex(random_bytes(4)) . '.pub';
        ReleaseSignature::$retiredFile = $this->retiredFile;
    }

    protected function tearDown(): void
    {
        ReleaseSignature::$retiredFile = null;
        @unlink($this->retiredFile);
        parent::tearDown();
    }

    /** @return array{0:string,1:string} [base64 secret, raw public] */
    private function pair(): array
    {
        $kp = sodium_crypto_sign_keypair();

        return [base64_encode(sodium_crypto_sign_secretkey($kp)), sodium_crypto_sign_publickey($kp)];
    }

    private function docSignedBy(string $secret): array
    {
        // written as JSON and read back, as signature.json is on disk
        return json_decode((string) json_encode(ReleaseSignature::sign('demo', 'Demo', '1.0.0', str_repeat('a', 64), ['1.0.0' => str_repeat('a', 64)], ['1.0.0' => str_repeat('b', 64)], $secret)), true);
    }

    public function test_a_document_signed_by_a_retired_key_it_names_still_verifies(): void
    {
        [$oldSecret, $oldPublic] = $this->pair();
        [, $newPublic] = $this->pair();
        $doc = $this->docSignedBy($oldSecret);

        $this->assertStringContainsString('does not verify', (string) ReleaseSignature::problem($doc, $newPublic, 'Demo'), 'without the retired list the old signature is refused');

        file_put_contents($this->retiredFile, base64_encode($oldPublic) . "\n");
        $this->assertNull(ReleaseSignature::problem($doc, $newPublic, 'Demo'));
    }

    public function test_a_document_that_names_another_key_is_not_matched_against_the_retired_one(): void
    {
        [$oldSecret, $oldPublic] = $this->pair();
        [, $newPublic] = $this->pair();
        file_put_contents($this->retiredFile, base64_encode($oldPublic) . "\n");

        $doc = $this->docSignedBy($oldSecret);
        $doc['key_id'] = ReleaseSignature::keyId($newPublic);
        $this->assertNotNull(ReleaseSignature::problem($doc, $newPublic, 'Demo'), 'a key id that is not the retired key\'s is not matched against it');
    }

    /** the 39 modules signed before key ids existed (2026-10) carry no key_id: they are tried against every retired key */
    public function test_a_document_signed_before_key_ids_existed_is_tried_against_the_retired_keys(): void
    {
        [$oldSecret, $oldPublic] = $this->pair();
        [, $newPublic] = $this->pair();
        file_put_contents($this->retiredFile, base64_encode($oldPublic) . "\n");

        $sk = base64_decode($oldSecret, true);
        $fields = ['slug' => 'demo', 'module' => 'Demo', 'feature_version' => '1.0.0', 'sha256' => str_repeat('a', 64), 'releases' => ['1.0.0' => str_repeat('a', 64)], 'changelog' => ['1.0.0' => str_repeat('b', 64)]];
        $doc = ['version' => 1] + $fields + ['signature' => base64_encode(sodium_crypto_sign_detached(ReleaseSignature::payload($fields), $sk))];

        $this->assertNull(ReleaseSignature::problem($doc, $newPublic, 'Demo'));
        file_put_contents($this->retiredFile, '');
        $this->assertNotNull(ReleaseSignature::problem($doc, $newPublic, 'Demo'), 'without the retired key it is refused as before');
    }

    public function test_a_key_that_is_not_listed_as_retired_is_refused(): void
    {
        [$strangerSecret] = $this->pair();
        [$oldSecret, $oldPublic] = $this->pair();
        [, $newPublic] = $this->pair();
        file_put_contents($this->retiredFile, base64_encode($oldPublic) . "\n");

        $this->assertNotNull(ReleaseSignature::problem($this->docSignedBy($strangerSecret), $newPublic, 'Demo'));
        $this->assertNull(ReleaseSignature::problem($this->docSignedBy($oldSecret), $newPublic, 'Demo'));
    }

    public function test_the_shipped_retired_list_holds_the_previous_base_key_only(): void
    {
        ReleaseSignature::$retiredFile = null;
        $keys = ReleaseSignature::retiredPublicKeys();
        $this->assertCount(1, $keys);
        $this->assertSame('a1912af31ab05dcf', ReleaseSignature::keyId($keys[0]));
        $this->assertNotSame(ReleaseSignature::keyId(ReleaseSignature::publicKey()), ReleaseSignature::keyId($keys[0]), 'the current key is not retired');
    }
}
