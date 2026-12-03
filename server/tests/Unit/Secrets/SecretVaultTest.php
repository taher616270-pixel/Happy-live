<?php

namespace Tests\Unit\Secrets;

use App\Support\Secrets\SecretKeys;
use App\Support\Secrets\SecretVault;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** SecretVault: the envelope binds the key name, a value that does not open is null and never the ciphertext, a rotation opens the old envelopes. */
class SecretVaultTest extends TestCase
{
    private function key(): string
    {
        return base64_encode(random_bytes(32));
    }

    protected function setUp(): void
    {
        parent::setUp();
        SecretVault::flush();
        SecretKeys::flush();
        SecretKeys::declare('qa_vault', ['stripe_secret_key', 'stripe_webhook_secret']);
        config(['secrets.key' => $this->key(), 'secrets.previous_keys' => null, 'secrets.derive_from_app_key' => false]);
    }

    protected function tearDown(): void
    {
        SecretVault::flush();
        SecretKeys::flush();
        parent::tearDown();
    }

    public function test_a_value_round_trips_with_its_awkward_shapes(): void
    {
        foreach (['sk_live_abc123', "\xEF\xBB\xBFwith a bom", "has\0a nul", str_repeat('k', 5120), 'مفتاح سري ✓', ' padded '] as $secret) {
            $envelope = SecretVault::encrypt('stripe_secret_key', $secret);

            $this->assertStringStartsWith('enc:v1:', $envelope);
            $this->assertStringNotContainsString(substr($secret, 0, 6), $envelope);
            $this->assertSame($secret, SecretVault::decrypt('stripe_secret_key', $envelope));
        }
    }

    public function test_each_envelope_is_different_for_the_same_value(): void
    {
        $this->assertNotSame(SecretVault::encrypt('k', 'same'), SecretVault::encrypt('k', 'same'));
    }

    public function test_a_wrong_key_or_a_cut_envelope_reads_null_and_never_the_ciphertext(): void
    {
        $envelope = SecretVault::encrypt('stripe_secret_key', 'the-secret');

        config(['secrets.key' => $this->key()]);
        SecretVault::flush();
        $this->assertNull(SecretVault::decrypt('stripe_secret_key', $envelope));

        config(['secrets.key' => $this->key()]);
        SecretVault::flush();
        $mine = SecretVault::encrypt('stripe_secret_key', 'the-secret');
        $this->assertNull(SecretVault::decrypt('stripe_secret_key', substr($mine, 0, -12)));
        $this->assertNull(SecretVault::reveal('stripe_secret_key', substr($mine, 0, 30)));
        $this->assertNull(SecretVault::reveal('stripe_secret_key', 'enc:v1:not-base64-at-all'));
    }

    public function test_a_cipher_moved_to_another_row_does_not_open_there(): void
    {
        $webhook = SecretVault::encrypt('stripe_webhook_secret', 'whsec_known_to_the_attacker');

        $this->assertNull(SecretVault::decrypt('stripe_secret_key', $webhook), 'the name is inside the ciphertext');
        $this->assertSame('whsec_known_to_the_attacker', SecretVault::decrypt('STRIPE_WEBHOOK_SECRET', $webhook), 'the key is compared in lower case');
        $this->assertNull(SecretVault::decrypt(null, $webhook), 'a value read alone has no row key to check, so it does not open');
        $this->assertNull(SecretVault::reveal(null, $webhook));
    }

    public function test_plain_text_is_read_as_it_is(): void
    {
        $this->assertSame('legacy-plain', SecretVault::reveal('stripe_secret_key', 'legacy-plain'));
        $this->assertNull(SecretVault::reveal('stripe_secret_key', null));
        $this->assertSame('', SecretVault::reveal('stripe_secret_key', ''));
    }

    public function test_a_rotation_opens_the_envelopes_of_the_previous_key(): void
    {
        $old = $this->key();
        config(['secrets.key' => $old]);
        SecretVault::flush();
        $envelope = SecretVault::encrypt('pusher_secret', 'before-rotation');

        $new = $this->key();
        config(['secrets.key' => $new, 'secrets.previous_keys' => $old]);
        SecretVault::flush();

        $this->assertSame('before-rotation', SecretVault::decrypt('pusher_secret', $envelope));
        $fresh = SecretVault::encrypt('pusher_secret', 'after');
        config(['secrets.key' => $new, 'secrets.previous_keys' => null]);
        SecretVault::flush();
        $this->assertSame('after', SecretVault::decrypt('pusher_secret', $fresh));
        $this->assertNull(SecretVault::decrypt('pusher_secret', $envelope), 'without the previous key the old envelope is unreadable');
    }

    public function test_production_without_a_secrets_key_refuses_to_write(): void
    {
        config(['secrets.key' => null]);
        SecretVault::flush();
        // no key, and the derived one is not asked for (setUp): the vault refuses in any environment, so no environment is set here

        $this->expectException(\RuntimeException::class);
        SecretVault::encrypt('stripe_secret_key', 'x');
    }

    public function test_a_derived_key_is_used_only_when_it_is_asked_for(): void
    {
        config(['secrets.key' => null, 'secrets.derive_from_app_key' => true]);
        SecretVault::flush();

        $this->assertSame('x', SecretVault::decrypt('k', SecretVault::encrypt('k', 'x')));
    }

    public function test_a_value_with_the_prefix_that_does_not_open_is_null_never_text(): void
    {
        $this->assertNull(SecretVault::reveal('qa_not_a_secret', 'enc:v1:just-a-title'));
    }

    public function test_a_key_of_the_wrong_length_is_refused(): void
    {
        config(['secrets.key' => base64_encode('too short')]);
        SecretVault::flush();

        $this->expectException(\RuntimeException::class);
        SecretVault::encrypt('k', 'x');
    }

    public function test_an_unreadable_secret_is_logged_by_name_once_and_never_by_value(): void
    {
        $mine = SecretVault::encrypt('twilio_auth_token', 'super-secret-token');
        config(['secrets.key' => $this->key()]);
        SecretVault::flush();

        Log::spy();
        SecretVault::decrypt('twilio_auth_token', $mine);
        SecretVault::decrypt('twilio_auth_token', $mine);

        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($message, $context) => $context === ['key' => 'twilio_auth_token'] && ! str_contains($message . json_encode($context), 'super-secret-token'));
    }

    public function test_what_needs_encrypting(): void
    {
        $this->assertTrue(SecretVault::needsEncrypting('a-value'));
        foreach ([null, '', '   ', \App\Support\SettingsGuard::SECRET_PLACEHOLDER, SecretVault::encrypt('k', 'v'), 12] as $value) {
            $this->assertFalse(SecretVault::needsEncrypting($value));
        }
    }
}
