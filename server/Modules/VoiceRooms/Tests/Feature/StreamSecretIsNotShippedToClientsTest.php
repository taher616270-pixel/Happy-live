<?php

namespace Modules\VoiceRooms\Tests\Feature;

use App\Support\VersionPayload;
use Tests\TestCase;

/**
 * The cold-start answer is public: the engine's part of it carries the app id and the host, never a key or a secret. The room's kit takes no app key
 * (room_sends_no_app_key_test); its token comes from POST /stream/token, signed on the server.
 */
class StreamSecretIsNotShippedToClientsTest extends TestCase
{
    private const SOURCE = 'app/Http/Controllers/VersionController.php';

    public function test_the_settings_payload_does_not_carry_the_server_secret(): void
    {
        $source = file_get_contents(base_path(self::SOURCE));

        $this->assertStringNotContainsString(
            'utd_stream_app_secret',
            $source,
            self::SOURCE . ' ships the engine server secret to every logged-in user. '
            . 'That key authenticates this backend to the engine — it is not a client value.'
        );

        $this->assertStringNotContainsString(
            "'utd_stream_server_secret'",
            preg_replace('~//[^\n]*~', '', $source),
            'The server secret setting is being read into the client payload again.'
        );
    }

    public function test_the_engine_part_of_the_cold_start_answer_is_the_app_id_and_the_host_only(): void
    {
        // what the provider registered when the app booted (VoiceRoomsServiceProvider::boot)
        $parts = new \ReflectionProperty(VersionPayload::class, 'parts');
        $parts->setAccessible(true);
        $registered = $parts->getValue();

        $this->assertSame(['utd_stream_app_id', 'utd_stream_host'], array_keys(($registered['voice_rooms']['fn'])()), 'the rooms register no key and no secret under voice_rooms');
        foreach (['utd_stream_app_id', 'utd_stream_host'] as $flat) {
            $this->assertArrayHasKey($flat, $registered, "older apps still read the flat {$flat}");
        }
        $this->assertArrayNotHasKey('utd_stream_app_key', $registered, 'the rooms do not register the flat app key');
    }
}
