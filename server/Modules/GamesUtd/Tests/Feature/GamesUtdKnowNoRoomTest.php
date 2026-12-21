<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature;

use Tests\TestCase;

/**
 * No file of the module names a room or a seat; the provider's own wire name for the session lives once, in
 * Support/ProviderFields.php.
 */
final class GamesUtdKnowNoRoomTest extends TestCase
{
    private const WORDS = '/(?<![a-z])rooms?(?![a-z])|room_|_room|roomid|غرف|mic[-_ ]?seat|game_seats|(?<![a-z])seats?(?![a-z])/iu';

    /** @return array<int, string> "file:word" of every mention */
    private function mentions(string $module): array
    {
        $hits = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($module), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! preg_match('/\.(php|json|md|yaml|yml|js|css)$/', $path)
                || preg_match('#/(Tests|Replays|Migrations)/|/CHANGELOG\.md$|/signature\.json$|/Database/migrations\.inventory\.json$|/Support/ProviderFields\.php$#', $path)) {
                continue;
            }
            $text = (string) file_get_contents($path);
            if (str_ends_with($path, '/feature.json')) {
                $json = json_decode($text, true);
                unset($json['slots']['data']);
                $text = (string) json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            if (str_ends_with($path, '/market/listing.json')) {
                // The market page may say where UTD Games works, in the fourth `what` line only.
                $json = json_decode($text, true);
                foreach ($json['t'] as $lang => $t) {
                    unset($json['t'][$lang]['what'][3]);
                }
                $text = (string) json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            $text = str_replace('voice-room/', '', $text);
            if (preg_match_all(self::WORDS, $text, $m)) {
                $hits[] = substr($path, strlen(str_replace('\\', '/', base_path())) + 1) . ' : ' . implode(', ', array_unique($m[0]));
            }
        }

        return $hits;
    }

    public function test_no_file_of_the_provider_add_on_names_a_room_a_seat_or_a_mic_seat(): void
    {
        $hits = $this->mentions('Modules/GamesUtd');
        $this->assertSame([], $hits, "words of the rooms in the add-on's files:\n" . implode("\n", $hits));
    }

    public function test_the_provider_session_reference_is_named_once_in_the_mapping(): void
    {
        $this->assertSame('roomId', \Modules\GamesUtd\Support\ProviderFields::SESSION_REF, 'the provider signs this name; it never changes on our side');
    }
}
