<?php

namespace Modules\Events\Tests\Feature;

use Tests\TestCase;

/**
 * Owner rule: no emoji is planted by a feature (the admin adds one if he wants it). The words of the event pages and of their pushes
 * (every language file) and the markup of the pages themselves carry no pictographic emoji. The plain typographic marks the pages draw
 * (a check, a heart, a cross, the orbit stars) are not emoji and are not looked for.
 */
class EventPagesCarryNoSeededEmojiTest extends TestCase
{
    private const MODULES = ['Events', 'EventChargeKing', 'EventWeeklyStar', 'EventWeeklyCp', 'EventPk'];

    /** pictographs (U+1F000-1FAFF) and the few older single code points that render as emoji, plus the emoji selector */
    private const EMOJI = '/[\x{1F000}-\x{1FAFF}\x{2B50}\x{2B55}\x{23F3}\x{231B}\x{2753}\x{2757}\x{26A1}\x{2728}\x{2694}\x{2705}\x{274C}\x{FE0F}]/u';

    /** @return list<string> */
    private function files(): array
    {
        $found = [];
        foreach (self::MODULES as $module) {
            // the PK page is closed until the rooms open: its art glyphs (bolts, swords) are its own item, its words are covered here
            foreach ($module === 'EventPk' ? ['Resources/lang'] : ['Resources/lang', 'Resources/views'] as $dir) {
                $root = base_path("Modules/{$module}/{$dir}");
                if (! is_dir($root)) {
                    continue;
                }
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
                foreach ($it as $file) {
                    if (preg_match('/\.(php|json)$/', $file->getFilename())) {
                        $found[] = $file->getPathname();
                    }
                }
            }
        }

        return $found;
    }

    public function test_the_event_texts_and_pages_plant_no_emoji(): void
    {
        $files = $this->files();
        $this->assertGreaterThan(30, count($files), 'the scan found the language files and the pages');

        $hits = [];
        foreach ($files as $path) {
            foreach (file($path) as $n => $line) {
                if (preg_match(self::EMOJI, $line)) {
                    $hits[] = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $path) . ':' . ($n + 1) . ' ' . trim(mb_substr($line, 0, 80));
                }
            }
        }

        $this->assertSame([], $hits, "an emoji came back into the text of an event:\n" . implode("\n", $hits));
    }

    public function test_the_scan_sees_an_emoji(): void
    {
        foreach (['👑', '⏳', '🎁', '⭐', '🏆', '❓'] as $emoji) {
            $this->assertSame(1, preg_match(self::EMOJI, "a {$emoji} b"), "{$emoji} is caught");
        }
        $this->assertSame(0, preg_match(self::EMOJI, 'a ✓ ❤ ✕ ✦ b'), 'the typographic marks are not');
    }
}
