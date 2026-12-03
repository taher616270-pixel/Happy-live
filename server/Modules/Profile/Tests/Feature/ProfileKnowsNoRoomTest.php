<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use PHPUnit\Framework\TestCase;

/**
 * The profile knows no room (owner 2026-11-06: "there is nothing called rooms"): no slot, call, push type, field, text or comment of the
 * profile names a room, a mic, a seat or the room boom. The rooms bring what they need to the profile's generic doors when they are
 * installed again. A chat "room" in the sense of a conversation is written as chat (`chatRoomsAsUser` is the chat feature's relation name).
 */
final class ProfileKnowsNoRoomTest extends TestCase
{
    private const WORDS = '/(?<![a-z])rooms?(?![a-z])|غرف|room_boom|enter-room|(?<![a-z])mic(?![a-z])|(?<![a-z])seats?(?![a-z])/iu';

    /** @return list<string> "<file> : <words>" */
    public static function hits(string $dir): array
    {
        $hits = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace(chr(92), '/', $file->getPathname());
            if (! preg_match('/\.(php|json|md)$/', $path)
                || preg_match('#/(Tests|Replays|Migrations)/|/CHANGELOG\.md$|/signature\.json$|/migrations\.inventory\.json$#', $path)) {
                continue;
            }
            if (preg_match_all(self::WORDS, str_replace('voice-room/', '', (string) file_get_contents($path)), $m)) {
                $hits[] = substr($path, strlen(str_replace(chr(92), '/', $dir)) + 1) . ' : ' . implode(', ', array_unique($m[0]));
            }
        }
        sort($hits);

        return $hits;
    }

    public function test_no_file_of_the_profile_names_a_room_a_mic_or_a_seat(): void
    {
        $hits = self::hits(dirname(__DIR__, 2));

        $this->assertSame([], $hits, "words of the rooms in the profile's files:\n" . implode("\n", $hits));
    }

    public function test_the_detector_sees_the_broken_shapes_and_not_the_chat(): void
    {
        $dir = sys_get_temp_dir() . '/profile-no-room-' . bin2hex(random_bytes(4));
        mkdir($dir . '/Tests', 0777, true);
        file_put_contents($dir . '/A.php', "<?php // the room cards\n'x' => 'enter-room';");
        file_put_contents($dir . '/B.json', '{"a": "الغرف"}');
        file_put_contents($dir . '/C.php', "<?php // chatRoomsAsUser, a roomy page, a seating plan, Micronesia");
        file_put_contents($dir . '/Tests/D.php', '<?php // room');

        try {
            $this->assertSame(['A.php : room, enter-room', 'B.json : غرف'], self::hits($dir));
        } finally {
            foreach (['/A.php', '/B.json', '/C.php', '/Tests/D.php'] as $f) {
                @unlink($dir . $f);
            }
            @rmdir($dir . '/Tests');
            @rmdir($dir);
        }
    }
}
