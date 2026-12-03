<?php

namespace Modules\VoiceRooms\Tests\Feature;

use App\Support\Secrets\SecretInventory;
use Tests\TestCase;

/**
 * The vault encrypts only the settings keys a feature.json declares in slots.data.secrets.settings. The rooms keep the engine's server and
 * callback secrets in the settings table, so the manifest declares them, or a server that turns the encryption on keeps them in the clear
 * (secrets:encrypt refuses to run with an undeclared secret).
 */
class EngineSecretsAreDeclaredTest extends TestCase
{
    public function test_the_manifest_declares_the_engine_secrets(): void
    {
        $declared = SecretInventory::declaredBy(base_path('Modules/VoiceRooms/feature.json'));

        $this->assertArrayHasKey('voice_rooms.utd_stream.server_secret', $declared);
        $this->assertArrayHasKey('voice_rooms.utd_stream.callback_secret', $declared);
    }

    public function test_no_secret_of_the_rooms_is_left_undeclared(): void
    {
        $this->assertArrayNotHasKey('VoiceRooms', SecretInventory::undeclared());
    }
}
