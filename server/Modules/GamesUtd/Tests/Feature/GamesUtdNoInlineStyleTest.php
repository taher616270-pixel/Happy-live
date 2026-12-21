<?php

namespace Modules\GamesUtd\Tests\Feature;

use Tests\TestCase;

/** The code draws no inline style or colour, only the panel kit's classes. */
final class GamesUtdNoInlineStyleTest extends TestCase
{
    public function test_the_add_ons_code_has_no_inline_style_or_colour(): void
    {
        foreach ([base_path('Modules/GamesUtd')] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $path = str_replace('\\', '/', (string) $file);
                if (! preg_match('/\.(php|blade\.php)$/', $path) || str_contains($path, '/Tests/') || str_contains($path, '/Database/')) {
                    continue;
                }
                $this->assertDoesNotMatchRegularExpression("/style\s*=\s*['\"]|color\s*:\s*[#a-z]|#[0-9a-fA-F]{6}\b/", (string) file_get_contents($path), $path);
            }
        }
    }
}
