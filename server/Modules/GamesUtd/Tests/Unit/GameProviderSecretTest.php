<?php

namespace Modules\GamesUtd\Tests\Unit;

use Illuminate\Support\Facades\Crypt;
use Modules\GamesUtd\Entities\GameProviderSetting;
use Tests\TestCase;

/** The provider's app_key is a signing key: what cannot be opened is null, never the ciphertext. */
class GameProviderSecretTest extends TestCase
{
    private function read(?string $stored): ?string
    {
        $row = new GameProviderSetting();
        $row->setRawAttributes(['app_key' => $stored]);

        return $row->app_key;
    }

    public function test_an_encrypted_key_is_opened(): void
    {
        $this->assertSame('provider-signing-key', $this->read(Crypt::encryptString('provider-signing-key')));
    }

    public function test_a_plain_text_key_written_before_it_was_encrypted_is_read_as_it_is(): void
    {
        $this->assertSame('legacy-plain-key', $this->read('legacy-plain-key'));
        $this->assertNull($this->read(null));
        $this->assertNull($this->read(''));
    }

    public function test_a_plain_key_that_starts_like_a_payload_is_still_a_plain_key(): void
    {
        $this->assertSame('eyJ-not-a-payload-just-a-key', $this->read('eyJ-not-a-payload-just-a-key'));
        $this->assertSame('eyJhbGciOiJub25lIn0', $this->read('eyJhbGciOiJub25lIn0'), 'base64 JSON without iv/value/mac is not a Crypt payload');
    }

    public function test_a_payload_that_no_longer_opens_is_null_not_the_ciphertext(): void
    {
        $payload = Crypt::encryptString('provider-signing-key');

        config(['app.key' => 'base64:' . base64_encode(random_bytes(32))]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');

        $this->assertNull($this->read($payload), 'APP_KEY changed: the payload is not the secret and is not handed back');
        $this->assertNull($this->read(substr($payload, 0, -10)), 'a cut payload');
    }
}
