<?php

namespace Modules\VoiceRooms\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The engine is "UTD Stream" to everyone outside the company (owner rule 11-29): no file of the module, and no file name, may carry
 * the name of the engine's vendor. The word is built here so this file does not carry it either.
 */
class NoEngineVendorNameTest extends TestCase
{
    public function test_no_file_or_file_name_of_the_module_names_the_engine_vendor(): void
    {
        $needle = 'live' . 'kit';
        $root = dirname(__DIR__, 2);
        $hits = [];

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = str_replace(chr(92), '/', $file->getPathname());
            $rel = substr($path, strlen(str_replace(chr(92), '/', $root)) + 1);
            if (stripos($rel, $needle) !== false) {
                $hits[] = $rel . ' (name)';
                continue;
            }
            if ($file->isFile() && stripos((string) file_get_contents($path), $needle) !== false) {
                $hits[] = $rel;
            }
        }

        $this->assertSame([], $hits, 'The engine vendor name must not appear in the module: ' . implode(', ', $hits));
    }
}
