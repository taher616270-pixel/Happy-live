<?php

namespace Modules\VoiceRooms\Tests\Feature;

use Tests\TestCase;

/**
 * The engine server secret must never leave this backend.
 *
 * `utd_stream_server_secret` is what UtdStreamTrait::streamRequest sends as
 * X-App-Secret. Whoever holds it can mint tokens, kick, ban, manage rooms and
 * spend the account's quota while presenting as us. It used to be included in
 * the public settings payload as `utd_stream_app_secret`, which every logged-in
 * user of every install receives.
 *
 * The kits need the app key, not the secret; the app only ever read the secret
 * as a fallback for a missing key.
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

    public function test_the_app_key_is_still_delivered(): void
    {
        $source = file_get_contents(base_path('Modules/VoiceRooms/Providers/VoiceRoomsServiceProvider.php'));

        $this->assertStringContainsString(
            "'utd_stream_app_key' => (string) (" . chr(92) . "Modules" . chr(92) . "VoiceRooms" . chr(92) . "Services" . chr(92) . "StreamSettings::get('app_key')",
            $source,
            'Removing the secret must not take the app key with it - the kits need the key (the rooms register it in the app-check payload).'
        );
        $this->assertStringNotContainsString('server_secret', substr($source, (int) strpos($source, "'utd_stream_app_id' =>"), 900), 'the secret is never part of that payload');
    }
}
