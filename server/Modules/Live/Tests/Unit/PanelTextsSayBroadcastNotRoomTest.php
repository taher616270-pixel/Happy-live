<?php

namespace Modules\Live\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Live is a feature of its own: its panel screens say broadcast (stream), never room. A label the live panel code reads through __() / trans()
 * has no "room" in its key, and the Arabic of it (from this feature's own texts) has no «غرفة».
 */
class PanelTextsSayBroadcastNotRoomTest extends TestCase
{
    /** @return array<string, string> label key => file */
    private function labels(): array
    {
        $found = [];
        $dir = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../Admin'));
        foreach ($dir as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            preg_match_all('/(?:__|trans)\(\x27([^\x27]*)\x27/', (string) file_get_contents($file->getPathname()), $m);
            foreach ($m[1] as $key) {
                $found[$key] = basename($file->getPathname());
            }
        }

        return $found;
    }

    public function test_the_labels_read_by_the_live_panel_name_no_room(): void
    {
        $labels = $this->labels();
        $this->assertNotEmpty($labels);
        $bad = [];
        foreach ($labels as $key => $file) {
            if (preg_match('/\broom/i', $key)) {
                $bad[] = "{$file}: '{$key}'";
            }
        }

        $this->assertSame([], $bad);
    }

    public function test_the_arabic_of_those_labels_has_no_room_word(): void
    {
        $ar = (array) json_decode((string) file_get_contents(__DIR__ . '/../../Resources/lang/ar.json'), true, 512, JSON_THROW_ON_ERROR);
        $bad = [];
        foreach ($this->labels() as $key => $file) {
            if (isset($ar[$key]) && preg_match('/غرف/u', $ar[$key])) {
                $bad[] = "'{$key}' => '{$ar[$key]}'";
            }
        }

        $this->assertSame([], $bad);
    }
}
