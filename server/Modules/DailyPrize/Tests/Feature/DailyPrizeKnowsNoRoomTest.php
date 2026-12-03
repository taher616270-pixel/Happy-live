<?php

declare(strict_types=1);

namespace Modules\DailyPrize\Tests\Feature;

use Tests\TestCase;

/**
 * The daily check-in knows no room (owner 2026-11-06: nothing here names the rooms, the mic, the seats or the broadcast; the rooms bring
 * their own words when they are installed). No file of the feature names one, except the migrations, the replays, the changelog, the
 * signature and the migration inventory (what already ran on a live server cannot be renamed).
 */
final class DailyPrizeKnowsNoRoomTest extends TestCase
{
    public function test_no_file_of_the_feature_names_a_room_the_mic_or_the_broadcast(): void
    {
        $hits = [];
        $root = str_replace('\\', '/', base_path()) . '/';
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('Modules/DailyPrize'), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! preg_match('/\.(php|json|md|yaml|yml|txt)$/', $path)
                || preg_match('#/Database/(Migrations|Replays)/|/CHANGELOG\.md$|/signature\.json$|/Database/migrations\.inventory\.json$#', $path)
                || basename($path) === basename(__FILE__)) {
                continue;
            }
            // the repository is called voice-room
            $text = str_replace('voice-room/', '', (string) file_get_contents($path));
            if (preg_match_all('/(?<![a-z])rooms?(?![a-z])|voice_rooms|(?<![a-z])mic(?![a-z])|microphone|غرف|مايك|ميك/iu', $text, $m)) {
                $hits[] = substr($path, strlen($root)) . ' : ' . implode(', ', array_unique($m[0]));
            }
        }

        $this->assertSame([], $hits, "words of the rooms in the feature's files:\n" . implode("\n", $hits));
    }
}
