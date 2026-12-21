<?php

namespace Modules\GamesUtd\Tests\Feature;

use Tests\TestCase;

/**
 * No file or folder of the module has a name outside ASCII: a ZIP opened without UTF-8 names would write it wrong,
 * and the module's hash would no longer match its signature.
 */
final class ModuleFilesAreAsciiNamedTest extends TestCase
{
    private const MODULES = ['GamesUtd'];

    /** @return list<string> the paths under $dir (relative) with a byte above 127 in any part of the name */
    private function nonAscii(string $dir): array
    {
        $found = [];
        if (! is_dir($dir)) {
            return $found;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($it as $item) {
            $relative = str_replace('\\', '/', substr($item->getPathname(), strlen(rtrim($dir, '/\\')) + 1));
            if (preg_match('/[^\x00-\x7F]/', $relative) === 1) {
                $found[] = $relative;
            }
        }
        sort($found);

        return $found;
    }

    public function test_no_file_or_folder_of_the_games_modules_has_a_name_outside_ascii(): void
    {
        foreach (self::MODULES as $module) {
            $dir = base_path('Modules/' . $module);
            $this->assertDirectoryExists($dir);
            $found = $this->nonAscii($dir);
            $this->assertSame([], $found, "{$module}: names outside ASCII (they break in a ZIP opened without UTF-8):\n" . implode("\n", $found));
        }
    }

    public function test_the_eleven_fish_pictures_are_there_under_ascii_names(): void
    {
        $dir = base_path('Modules/GamesUtd/Resources/public/images/game');
        foreach (['gold', 'yellow-blue-a', 'clown', 'blue', 'orange', 'shark', 'purple', 'yellow-blue-b', 'starfish', 'sea-background', 'cannon'] as $name) {
            $this->assertFileExists("{$dir}/fish-{$name}.png", $name);
        }
        $this->assertFileExists("{$dir}/fish8.png");
    }

    public function test_the_check_itself_sees_a_name_outside_ascii(): void
    {
        $tmp = sys_get_temp_dir() . '/ascii_names_' . bin2hex(random_bytes(4));
        mkdir($tmp . '/sub', 0775, true);
        file_put_contents($tmp . '/ok.png', 'x');
        file_put_contents($tmp . '/sub/' . "\xD8\xA7\xD9\x84\xD8\xB9\xD9\x86\xD9\x88\xD8\xA7\xD9\x86 (1).png", 'x');
        try {
            $this->assertSame([], $this->nonAscii($tmp . '/nothing'));
            $found = $this->nonAscii($tmp);
            $this->assertCount(1, $found);
            $this->assertStringStartsWith('sub/', $found[0]);
        } finally {
            foreach (glob($tmp . '/sub/*') ?: [] as $f) {
                @unlink($f);
            }
            @unlink($tmp . '/ok.png');
            @rmdir($tmp . '/sub');
            @rmdir($tmp);
        }
    }
}
