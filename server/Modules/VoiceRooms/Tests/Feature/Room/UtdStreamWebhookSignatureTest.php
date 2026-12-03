<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Services\StreamSettings;
use Tests\TestCase;

/**
 * The engine's webhook (POST /api/utd-stream-webhook) through its REAL signature middleware (the other webhook tests switch it off): the
 * HMAC-SHA256 of the raw body, keyed with the rooms' callback secret (`voice_rooms.utd_stream.callback_secret`), sent as `sha256=<hex>`.
 * No secret configured refuses every shape; a wrong key, a missing or unprefixed header, a tampered body and an upper-cased value are 401.
 */
class UtdStreamWebhookSignatureTest extends TestCase
{
    use DatabaseTransactions;

    private const KEY = 'voice_rooms.utd_stream.callback_secret';

    private function sendHook(string $body, array $headers)
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return $this->call('POST', '/api/utd-stream-webhook', [], [], [], $server, $body);
    }

    private function sign(string $body, string $secret): string
    {
        return 'sha256=' . hash_hmac('sha256', $body, $secret);
    }

    private function useSecret(?string $secret): void
    {
        DB::table('settings')->where('key', self::KEY)->delete();
        if ($secret !== null) {
            StreamSettings::set('callback_secret', $secret);
        }
        Cache::flush();
    }

    public function test_without_a_configured_secret_every_shape_is_refused(): void
    {
        $body = json_encode(['event' => 'signature_probe_unknown']);
        $this->useSecret(null);

        $this->assertSame(500, $this->sendHook($body, ['X-UTD-Stream-Signature' => $this->sign($body, '')])->getStatusCode(), 'a signature made with an empty key must not pass');
        $this->assertSame(401, $this->sendHook($body, [])->getStatusCode(), 'no header');
    }

    public function test_a_wrong_missing_or_tampered_signature_is_refused(): void
    {
        $body = json_encode(['event' => 'signature_probe_unknown']);
        $this->useSecret('s3cret');

        $this->assertSame(401, $this->sendHook($body, [])->getStatusCode(), 'missing');
        $this->assertSame(401, $this->sendHook($body, ['X-UTD-Stream-Signature' => $this->sign($body, 'other')])->getStatusCode(), 'wrong key');
        $this->assertSame(401, $this->sendHook($body, ['X-UTD-Stream-Signature' => hash_hmac('sha256', $body, 's3cret')])->getStatusCode(), 'no sha256= prefix');
        $this->assertSame(401, $this->sendHook($body . ' ', ['X-UTD-Stream-Signature' => $this->sign($body, 's3cret')])->getStatusCode(), 'tampered body');
        $this->assertSame(401, $this->sendHook($body, ['X-UTD-Stream-Signature' => strtoupper($this->sign($body, 's3cret'))])->getStatusCode(), 'upper-cased value');
    }

    public function test_a_valid_signature_passes_in_both_header_names(): void
    {
        $body = json_encode(['event' => 'signature_probe_unknown']);
        $this->useSecret('s3cret');

        $this->assertNotContains($this->sendHook($body, ['X-UTD-Stream-Signature' => $this->sign($body, 's3cret')])->getStatusCode(), [401, 404, 500]);
        $this->assertNotContains($this->sendHook($body, ['X-UTD-Voice-Signature' => $this->sign($body, 's3cret')])->getStatusCode(), [401, 404, 500], 'the legacy header name');
    }

    public function test_a_stored_placeholder_never_becomes_the_secret(): void
    {
        $body = json_encode(['event' => 'signature_probe_unknown']);
        $this->useSecret('s3cret');
        StreamSettings::set('callback_secret', '••••••••••••');
        Cache::flush();

        $this->assertSame(401, $this->sendHook($body, ['X-UTD-Stream-Signature' => $this->sign($body, '••••••••••••')])->getStatusCode());
        $this->assertSame('s3cret', DB::table('settings')->where('key', self::KEY)->value('value'), 'the stored secret survived the placeholder write');
    }
}
