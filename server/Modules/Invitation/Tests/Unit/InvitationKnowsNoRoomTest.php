<?php

namespace Modules\Invitation\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The invitation code knows no room, no live broadcast, no PK, no mic and no seat (owner 2026-11-06: "I have nothing called rooms"). The
 * rooms name themselves when they are opened. The history (CHANGELOG), the migrations and their replays are not read: they are what ran.
 *
 * @group i18n
 */
class InvitationKnowsNoRoomTest extends TestCase
{
    public function test_no_file_of_the_feature_names_a_room_a_broadcast_a_pk_a_mic_or_a_seat(): void
    {
        $root = dirname(__DIR__, 2);
        $hits = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            $rel = substr($path, strlen(str_replace('\\', '/', $root)) + 1);
            if (preg_match('#^(Tests|Database)/|^CHANGELOG\.md$|^signature\.json$#', $rel) || ! preg_match('/\.(php|json|md)$/', $rel)) {
                continue;
            }
            // `voice-room/` is the name of the GitHub organisation in an issue link
            $text = str_replace('voice-room/', '', (string) file_get_contents($path));
            if (preg_match_all('/(?<![a-z])(rooms?|broadcasts?|mics?|seats?|pk)(?![a-z])|غرف|بث|مايك|مقعد/iu', $text, $m)) {
                $hits[] = $rel . ' : ' . implode(', ', array_unique($m[0]));
            }
        }

        $this->assertSame([], $hits, "words of the rooms in the invitation's files:\n" . implode("\n", $hits));
    }
}
