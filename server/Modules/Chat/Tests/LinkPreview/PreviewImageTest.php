<?php

namespace Modules\Chat\Tests\LinkPreview;

use Modules\Chat\Support\LinkPreview\PreviewImage;
use PHPUnit\Framework\TestCase;

/** A picture a page names is only decoded when the worker can afford it: a small file that announces a huge canvas is refused before GD allocates anything. */
final class PreviewImageTest extends TestCase
{
    private static function png(int $w, int $h): string
    {
        $image = imagecreate($w, $h);
        imagecolorallocate($image, 255, 255, 255);
        ob_start();
        imagepng($image, null, 9);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    public function test_a_small_png_that_announces_five_thousand_by_five_thousand_is_refused_without_being_decoded(): void
    {
        $bomb = self::png(5000, 5000);
        $this->assertLessThan(200 * 1024, strlen($bomb), 'the file itself is small, far under the 2 MB cap');

        gc_collect_cycles();
        memory_reset_peak_usage();
        $before = memory_get_peak_usage();
        $this->assertNull(PreviewImage::asJpeg($bomb));
        $grew = memory_get_peak_usage() - $before;

        $this->assertLessThan(20 * 1024 * 1024, $grew, 'nothing close to the 100 MB a decode takes was allocated');
    }

    public function test_an_animated_gif_with_a_big_canvas_is_refused_the_same_way(): void
    {
        // GIF89a, logical screen 5000x5000, two frames of 1x1: the canvas is what the decoder sizes itself for
        $frame = "\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02\x44\x01\x00";
        $gif = "GIF89a" . pack('vv', 5000, 5000) . "\x80\x00\x00\xff\xff\xff\x00\x00\x00" . $frame . $frame . "\x3B";

        $this->assertNull(PreviewImage::asJpeg($gif));
    }

    public function test_a_picture_of_an_ordinary_size_becomes_a_jpeg_no_wider_than_the_card(): void
    {
        $jpeg = PreviewImage::asJpeg(self::png(1600, 900));

        $this->assertNotNull($jpeg);
        $info = getimagesizefromstring($jpeg);
        $this->assertSame('image/jpeg', $info['mime']);
        $this->assertSame(PreviewImage::WIDTH, $info[0]);
    }

    public function test_the_memory_check_counts_what_is_left_and_lets_an_unlimited_worker_through(): void
    {
        $this->assertFalse(PreviewImage::fitsInMemory(4000, 4000, 128 * 1024 * 1024, 60 * 1024 * 1024), '4000x4000 needs about 80 MB plus the margin: not with 68 MB left');
        $this->assertTrue(PreviewImage::fitsInMemory(1000, 1000, 128 * 1024 * 1024, 20 * 1024 * 1024));
        $this->assertTrue(PreviewImage::fitsInMemory(2000, 2000, -1, 999_999_999), 'no limit, nothing to run out of');
    }

    public function test_a_picture_under_the_pixel_cap_is_still_refused_when_the_worker_has_no_room_for_it(): void
    {
        $png = self::png(1900, 1900);
        $old = ini_get('memory_limit');
        ini_set('memory_limit', (string) (memory_get_usage() + 30 * 1024 * 1024));
        try {
            $refused = PreviewImage::asJpeg($png);
        } finally {
            ini_set('memory_limit', $old);
        }

        $this->assertNull($refused, 'the decode would not fit in what is left: refused, not a fatal error');
        $this->assertNotNull(PreviewImage::asJpeg($png), 'the same picture is fine when there is room');
    }

    public function test_something_that_is_not_a_picture_is_refused(): void
    {
        $this->assertNull(PreviewImage::asJpeg('<html>not a picture</html>'));
        $this->assertNull(PreviewImage::asJpeg(''));
    }
}
