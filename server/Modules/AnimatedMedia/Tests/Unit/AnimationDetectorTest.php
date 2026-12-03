<?php

namespace Modules\AnimatedMedia\Tests\Unit;

use Modules\AnimatedMedia\Support\AnimatedTypes;
use Modules\AnimatedMedia\Support\AnimationDetector;
use PHPUnit\Framework\TestCase;

/** The animation kind is decided by the BYTES, never by the file name; bytes of a plain image are not claimed. */
class AnimationDetectorTest extends TestCase
{
    private function detect(string $bytes, bool $archives = true): string|null|false
    {
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $bytes);
        rewind($handle);

        try {
            return AnimationDetector::detect(substr($bytes, 0, 8), $handle, $archives);
        } finally {
            fclose($handle);
        }
    }

    public function test_a_pag_header_is_pag(): void
    {
        $this->assertSame(AnimatedTypes::PAG, $this->detect("PAG\x01" . str_repeat("\0", 16)));
    }

    public function test_a_pag_header_with_version_zero_is_not_claimed(): void
    {
        $this->assertFalse($this->detect("PAG\x00" . str_repeat("\0", 16)));
    }

    public function test_a_png_is_not_an_animation(): void
    {
        $this->assertFalse($this->detect("\x89PNG\r\n\x1a\n" . str_repeat("\0", 16)));
    }

    public function test_a_zlib_stream_that_is_not_svga_is_refused_not_accepted(): void
    {
        $this->assertNull($this->detect(gzcompress(str_repeat('not a movie', 20))));
    }

    public function test_a_zip_without_the_movie_spec_is_refused(): void
    {
        $zip = tempnam(sys_get_temp_dir(), 'am');
        $z = new \ZipArchive();
        $z->open($zip, \ZipArchive::OVERWRITE);
        $z->addFromString('readme.txt', 'x');
        $z->close();
        $bytes = file_get_contents($zip);
        unlink($zip);

        $this->assertNull($this->detect($bytes));
    }

    public function test_a_zip_with_the_movie_spec_first_is_svga_only_where_archives_are_allowed(): void
    {
        $zip = tempnam(sys_get_temp_dir(), 'am');
        $z = new \ZipArchive();
        $z->open($zip, \ZipArchive::OVERWRITE);
        $z->addFromString('movie.spec', '{}');
        $z->close();
        $bytes = file_get_contents($zip);
        unlink($zip);

        $this->assertSame(AnimatedTypes::SVGA, $this->detect($bytes, true));
        $this->assertNull($this->detect($bytes, false));
    }
}
