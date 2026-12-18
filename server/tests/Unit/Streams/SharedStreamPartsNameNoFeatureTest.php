<?php

declare(strict_types=1);

namespace Tests\Unit\Streams;

use PHPUnit\Framework\TestCase;

/**
 * The parts of the engine's data channel, webhook event and ports that live in the base (D2 12-12) name no feature and no module: a feature plugs in through
 * the contracts and the class name it hands to StreamData. The words are matched in code and docblocks alike.
 */
final class SharedStreamPartsNameNoFeatureTest extends TestCase
{
    private const FILES = [
        'app/Support/StreamData.php',
        'app/Jobs/PushStreamDataJob.php',
        'app/Events/UtdStreamWebhookReceived.php',
        'app/Contracts/StreamEngine.php',
        'app/Contracts/StreamPkBattles.php',
        'app/Contracts/GiftRooms.php',
        'app/Support/Gifts/GiftRoom.php',
        'app/Support/NullPorts/NullStreamEngine.php',
        'app/Support/NullPorts/NullStreamPkBattles.php',
        'app/Support/NullPorts/NullGiftRooms.php',
    ];

    public function test_no_file_names_a_module_or_a_feature_slug(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (self::FILES as $file) {
            $code = (string) file_get_contents($root . '/' . $file);
            $this->assertNotSame('', $code, $file . ' exists');
            $this->assertSame(0, preg_match('/Modules\\\\|voice[_ ]?rooms|VoiceRooms|room_data|pk_room|pk_live|\bLivePk\b/i', $code, $m), $file . ' names ' . ($m[0] ?? ''));
        }
    }
}
