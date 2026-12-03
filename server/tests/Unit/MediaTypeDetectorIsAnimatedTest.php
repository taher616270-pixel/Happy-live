<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Media\MediaTypeDetector;
use PHPUnit\Framework\TestCase;

/** MediaTypeDetector::isAnimated reads the bytes: real files under tests/Fixtures/animated-picture, and a few hand-built headers. */
final class MediaTypeDetectorIsAnimatedTest extends TestCase
{
    private function fixture(string $name): string
    {
        return __DIR__ . '/../Fixtures/animated-picture/' . $name;
    }

    public static function moving(): iterable
    {
        foreach (['animated.webp', 'animated.apng', 'two-frames.gif', 'one-frame.gif'] as $f) {
            yield $f => [$f];
        }
    }

    public static function still(): iterable
    {
        foreach (['static.png', 'static.jpg', 'static.webp'] as $f) {
            yield $f => [$f];
        }
    }

    /** @dataProvider moving */
    public function test_a_moving_file_is_animated(string $f): void
    {
        $this->assertTrue(MediaTypeDetector::isAnimatedPath($this->fixture($f)));
        $this->assertTrue(MediaTypeDetector::isAnimatedBytes(file_get_contents($this->fixture($f))));
    }

    /** @dataProvider still */
    public function test_a_still_file_is_not(string $f): void
    {
        $this->assertFalse(MediaTypeDetector::isAnimatedPath($this->fixture($f)));
    }

    public function test_the_name_the_client_gives_changes_nothing(): void
    {
        $copy = tempnam(sys_get_temp_dir(), 'anim');
        copy($this->fixture('animated.apng'), $copy);
        $file = new \Illuminate\Http\UploadedFile($copy, 'cat.jpg', 'image/jpeg', null, true);
        $this->assertTrue(MediaTypeDetector::isAnimated($file));
        @unlink($copy);
    }

    public function test_a_webp_with_the_flag_clear_but_animation_chunks_is_animated(): void
    {
        $bytes = file_get_contents($this->fixture('animated.webp'));
        $this->assertSame("\x12", $bytes[20]);
        $bytes[20] = "\x10";
        $this->assertTrue(MediaTypeDetector::isAnimatedBytes($bytes), 'ANIM/ANMF chunks must count even when the flag byte lies');
    }

    public function test_a_webp_with_the_flag_set_and_no_chunk_is_animated(): void
    {
        $bytes = file_get_contents($this->fixture('static.webp'));
        $this->assertFalse(MediaTypeDetector::isAnimatedBytes($bytes));
        $c = 'VP8X' . pack('V', 10) . "\x02\0\0\0" . "\x07\0\0\x07\0\0";
        $body = 'WEBP' . $c . substr($bytes, 12);
        $this->assertTrue(MediaTypeDetector::isAnimatedBytes('RIFF' . pack('V', strlen($body)) . $body));
    }

    public function test_a_png_with_an_animation_chunk_after_the_data_is_animated(): void
    {
        $png = file_get_contents($this->fixture('static.png'));
        $iend = substr($png, -12);
        $actl = 'acTL' . pack('NN', 2, 0);
        $chunk = pack('N', 8) . $actl . pack('N', crc32($actl));
        $this->assertTrue(MediaTypeDetector::isAnimatedBytes(substr($png, 0, -12) . $chunk . $iend));
    }

    public function test_a_video_called_a_picture_is_animated(): void
    {
        $mp4 = pack('N', 24) . 'ftypisom' . "\0\0\2\0" . 'isomiso2';
        $this->assertTrue(MediaTypeDetector::isAnimatedBytes($mp4));
    }

    public function test_an_svg_is_animated_only_when_it_animates(): void
    {
        $still = '<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>';
        $moves = '<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"><animate attributeName="x" to="5" dur="1s"/></rect></svg>';
        $this->assertFalse(MediaTypeDetector::isAnimatedBytes($still));
        $this->assertTrue(MediaTypeDetector::isAnimatedBytes($moves));
        $prefixed = '<svg:svg xmlns:svg="http://www.w3.org/2000/svg"><svg:rect width="1" height="1"><svg:animate attributeName="x" to="5" dur="1s"/></svg:rect></svg:svg>';
        $this->assertTrue(MediaTypeDetector::isAnimatedBytes($prefixed), 'a prefixed animate element moves too');
    }

    public function test_a_webp_with_an_anim_chunk_alone_is_animated(): void
    {
        $bytes = file_get_contents($this->fixture('anim-chunk-only.webp'));
        $this->assertSame('ANIM', substr($bytes, 12, 4));
        $this->assertStringNotContainsString('ANMF', $bytes);
        $this->assertStringNotContainsString('VP8X', $bytes);
        $this->assertTrue(MediaTypeDetector::isAnimatedBytes($bytes));
    }

    public function test_what_cannot_be_read_counts_as_animated(): void
    {
        $this->assertTrue(MediaTypeDetector::isAnimatedBytes(''));
        $this->assertTrue(MediaTypeDetector::isAnimatedBytes('not a picture at all, just words'));
        $this->assertTrue(MediaTypeDetector::isAnimatedPath(__DIR__ . '/nope.png'));
    }
}
