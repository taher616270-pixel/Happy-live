<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use PHPUnit\Framework\TestCase;

/**
 * The chat, its groups, channels and status know no voice room (owner 2026-11-06): no class, table, column, permission, route or sentence of
 * the rooms feature, in the code, the tests, the fixtures or the docs. "room" as a conversation (`chat_rooms`, `chat_room_id`, `/sync/rooms`)
 * is the chat's own word and stays. The migrations, the replays, the changelogs and the signatures are history and are not read.
 * ChatNamesNoClosedFeatureTest reads the code; this one reads what it skips, the tests, and the room words that one does not list.
 */
final class ChatKnowsNoVoiceRoomTest extends TestCase
{
    private const MODULES = ['Chat', 'ChatGroups', 'ChatChannels', 'ChatStories'];

    private const SKIP = '#/(Database/(Migrations|Replays)|vendor)/|CHANGELOG\.md$|signature\.json$|migrations\.inventory\.json$|ChatKnowsNoVoiceRoomTest\.php$|ChatNamesNoClosedFeatureTest\.php$#';

    private const WORDS = '/VoiceRooms?\b|voice[_ -]?rooms?|RoomsForChat|now_room_uid|room_boom|room_target|room_level|roomowner|edit-rooms|browse-rooms|دعوة (ل)?غرفة|دعوة غرفة|غرفة صوتية|الغرف الصوتية|زرار الدردشة في الغرفة/iu';

    public function test_no_file_of_the_chat_and_its_add_ons_names_a_voice_room(): void
    {
        $root = dirname(__DIR__, 4);
        $hits = [];
        foreach (self::MODULES as $module) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/Modules/' . $module, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = str_replace(DIRECTORY_SEPARATOR, '/', $file->getPathname());
                if (! $file->isFile() || preg_match(self::SKIP, $path) || ! preg_match('/\.(php|json|md)$/', $path)) {
                    continue;
                }
                foreach (file($path) as $n => $line) {
                    if (preg_match(self::WORDS, $line, $m)) {
                        $hits[] = substr($path, strlen(str_replace(DIRECTORY_SEPARATOR, '/', $root)) + 1) . ':' . ($n + 1) . ' [' . $m[0] . ']';
                    }
                }
            }
        }

        $this->assertSame([], $hits, "the chat names a voice room:\n" . implode("\n", $hits));
    }
}
