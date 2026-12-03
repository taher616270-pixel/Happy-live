<?php

namespace Modules\Live\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** The mic wave left the store (Mall 2.1.43) and a stream has no mic: nothing under this feature asks for it. */
class LiveAsksForNoMicWaveTest extends TestCase
{
    public function test_no_php_file_of_the_feature_names_the_mic_wave(): void
    {
        $bad = [];
        $root = realpath(__DIR__ . '/../..');
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
        foreach ($it as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php' || str_starts_with(substr($file->getPathname(), strlen($root) + 1), 'Tests')) {
                continue;
            }
            if (str_contains((string) file_get_contents($file->getPathname()), 'mic_wave')) {
                $bad[] = $file->getFilename();
            }
        }

        $this->assertSame([], $bad);
    }
}
