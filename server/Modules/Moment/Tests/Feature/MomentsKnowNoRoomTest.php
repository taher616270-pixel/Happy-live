<?php

declare(strict_types=1);

namespace Modules\Moment\Tests\Feature;

use Tests\TestCase;

/**
 * The moments know no room (owner 2026-11-06): no class, call, route, text or doc of this feature names a room, a seat or a stage broadcast.
 * The migrations and replays keep the names they ran under, the changelog is history.
 */
final class MomentsKnowNoRoomTest extends TestCase
{
    public function test_no_file_of_the_moments_names_a_room_or_a_seat(): void
    {
        $root = str_replace(chr(92), '/', base_path()) . '/';
        $hits = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('Modules/Moment'), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace(chr(92), '/', $file->getPathname());
            if (! preg_match('/\.(php|json|md)$/', $path) || preg_match('#/(Tests|Replays|Migrations)/|/CHANGELOG\.md$|/signature\.json$|/migrations\.inventory\.json$#', $path)) {
                continue;
            }
            // the org name voice-room is not a room; chatRoomsAsUser is a chat conversation and has no word boundary
            $text = str_replace('voice-room/', '', (string) file_get_contents($path));
            if (preg_match_all('/(?<![a-z])(?:rooms?|seats?)(?![a-z])|غرف|مقعد|مقاعد|getRoomsShow/iu', $text, $m)) {
                $hits[] = substr($path, strlen($root)) . ' : ' . implode(', ', array_unique($m[0]));
            }
        }

        $this->assertSame([], $hits, "words of the rooms in the moments' files:\n" . implode("\n", $hits));
    }
}
