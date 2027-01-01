<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use Tests\TestCase;

/**
 * The VIP names no room, broadcast, PK, mic, seat, boom or kick anywhere (owner 2026-11-06): the code, the calls it makes, the translations, the
 * documents and the tests. That is for a feature that is not open, and it brings its own words when it opens. Migrations and replays that already
 * ran on live servers, the changelog (history) and the signature are the only files left out. The words are built from pieces so this file does not
 * name them itself.
 */
final class VipKnowsNoRoomTest extends TestCase
{
    public function test_no_file_of_the_vip_names_a_room_a_broadcast_a_pk_a_mic_a_seat_a_boom_or_a_kick(): void
    {
        $words = '/(?<![a-z])(' . implode('|', [
            'ro' . 'oms?', 'sea' . 'ts?', 'mi' . 'cs?', 'p' . 'k', 'boo' . 'm', 'broad' . 'cast', 'anti_?' . 'ban',
        ]) . ')(?![a-z])|kic' . 'k|microph' . 'one|غرف|مايك|مقعد/iu';
        // the same words glued into a class or a method name (VoiceRooms, RoomBoom, SeatCards, MicWave): this one is case sensitive
        $glued = '/(Ro' . 'om|Boo' . 'm|Sea' . 't[A-Z]|Mi' . 'c[A-Z]|Pk[A-Z_]|Broad' . 'cast)/u';

        $root = str_replace('\\', '/', base_path('Modules/Vip'));
        $hits = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            $rel = substr($path, strlen($root) + 1);
            if (! preg_match('/\.(php|json|md|sql|sh|txt|yaml|yml)$/', $rel)
                || preg_match('#^(Database/Migrations/|Database/Replays/|CHANGELOG\.md$|signature\.json$|Database/migrations\.inventory\.json$)#', $rel)
                || $rel === 'Tests/Feature/Vip/VipKnowsNoRoomTest.php') {
                continue;
            }
            // the org name in a link, and the chat's own conversation relations (a chat "room" is a conversation, not a room)
            $text = str_replace(['voice-room', 'chatRoomsAsUser2', 'chatRoomsAsUser'], '', (string) file_get_contents($path));
            $found = [];
            foreach ([$words, $glued] as $pattern) {
                if (preg_match_all($pattern, $text, $m)) {
                    $found = array_merge($found, $m[0]);
                }
            }
            if ($found) {
                $hits[] = $rel . ' : ' . implode(', ', array_unique($found));
            }
        }

        $this->assertSame([], $hits, "words of the rooms in the VIP's files:\n" . implode("\n", $hits));
    }
}
