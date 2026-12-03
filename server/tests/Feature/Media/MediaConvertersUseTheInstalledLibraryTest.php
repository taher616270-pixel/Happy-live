<?php

namespace Tests\Feature\Media;

use App\Domain\Services\Files\ImageConverter;
use App\Jobs\ConvertImageToWebPJob;
use App\Services\Media\MediaFileService;
use App\Support\Media\WebpEncoder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ImageConverter and ConvertImageToWebPJob were written against Intervention v3 while composer installs v2: the library call always threw, so
 * they lived on ffmpeg alone (ImageConverter answered false and ConvertImageToWebPJob threw where there is none). Every conversion here runs
 * with the PATH emptied, so ffmpeg cannot be reached and only the installed library can do the work.
 *
 * getImageUrl looked for the sized file on the framework's default disk while uploads and the optimise job write to webDisk().
 */
class MediaConvertersUseTheInstalledLibraryTest extends TestCase
{
    private const TABLE = 'converter_test_pictures';

    private string|false $path = false;

    private string $memoryLimit = '';

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.default' => 'public', 'filesystems.disks.public.url' => 'http://localhost/storage']);
        Storage::fake('public');
        Schema::dropIfExists(self::TABLE);
        Schema::create(self::TABLE, function (Blueprint $t) {
            $t->id();
            $t->string('picture')->nullable();
        });
        // no ffmpeg reachable: a green test cannot owe its result to the fallback
        $this->path = getenv('PATH');
        putenv('PATH=');
    }

    protected function tearDown(): void
    {
        $this->path === false ? putenv('PATH') : putenv('PATH=' . $this->path);
        if ($this->memoryLimit !== '') {
            ini_set('memory_limit', $this->memoryLimit);
        }
        Schema::dropIfExists(self::TABLE);
        parent::tearDown();
    }

    private function png(int $size): string
    {
        $im = imagecreatetruecolor($size, $size);
        imagefilledrectangle($im, 0, 0, intdiv($size, 2), $size, imagecolorallocate($im, 200, 30, 30));
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }

    private function isWebp(string $bytes): bool
    {
        return (getimagesizefromstring($bytes)[2] ?? null) === IMAGETYPE_WEBP;
    }

    /** only this much more memory than is used now: a picture GD would open whole dies here as a fatal error, which is what the worker would see */
    private function tightMemory(int $spare = 100_000_000): void
    {
        $this->memoryLimit = (string) ini_get('memory_limit');
        ini_set('memory_limit', (string) (memory_get_usage() + $spare));
    }

    /** a grayscale PNG of w x h whose pixels are all zero: a few dozen KB on disk, hundreds of MB once opened (the same shape as a decompression bomb) */
    private function bombPng(int $w, int $h): string
    {
        $chunk = fn (string $t, string $d) => pack('N', strlen($d)) . $t . $d . pack('N', crc32($t . $d));
        $ctx = deflate_init(ZLIB_ENCODING_DEFLATE, ['level' => 9]);
        $row = str_repeat("\0", $w + 1);
        $z = '';
        for ($y = 0; $y < $h; $y++) {
            $z .= deflate_add($ctx, $row, $y == $h - 1 ? ZLIB_FINISH : ZLIB_NO_FLUSH);
        }

        return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 0, 0, 0, 0)) . $chunk('IDAT', $z) . $chunk('IEND', '');
    }

    /** a JPEG of 400 x 200 that says in its EXIF it is to be shown turned 90 degrees (Orientation 6) */
    private function exifRotatedJpeg(): string
    {
        $im = imagecreatetruecolor(400, 200);
        ob_start();
        imagejpeg($im);
        $jpeg = (string) ob_get_clean();
        $tiff = 'II' . pack('v', 42) . pack('V', 8) . pack('v', 1) . pack('v', 0x0112) . pack('v', 3) . pack('V', 1) . pack('v', 6) . pack('v', 0) . pack('V', 0);
        $app1 = "Exif\0\0" . $tiff;

        return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpeg, 2);
    }

    public function test_the_encoder_turns_a_picture_by_its_exif_orientation(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'exif');
        file_put_contents($file, $this->exifRotatedJpeg());
        try {
            $this->assertSame(6, exif_read_data($file)['Orientation'] ?? null, 'the test picture carries the orientation');
            $size = getimagesizefromstring(WebpEncoder::encode($file, null, 70));
            $this->assertSame([200, 400], [$size[0], $size[1]]);
        } finally {
            @unlink($file);
        }
    }

    public function test_the_encoder_refuses_a_big_picture_with_an_exception_before_opening_it(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'bomb');
        file_put_contents($file, $this->bombPng(8000, 8000));
        $this->assertLessThan(200_000, filesize($file));
        $this->tightMemory();
        try {
            WebpEncoder::encode($file, null, 70);
            $this->fail('a 64 million pixel picture must be refused');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('too large', $e->getMessage());
        } finally {
            @unlink($file);
        }
    }

    public function test_the_encoder_refuses_a_picture_the_memory_left_cannot_hold_though_it_is_under_the_cap(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'bomb');
        file_put_contents($file, $this->bombPng(4000, 4000)); // 16 million pixels: under the cap
        $this->tightMemory(40_000_000);
        try {
            WebpEncoder::encode($file, null, 70);
            $this->fail('80 MB of pixels do not fit 40 MB');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('memory', $e->getMessage());
        } finally {
            @unlink($file);
        }
    }

    public function test_a_big_picture_does_not_kill_the_image_converter_and_nothing_is_stored(): void
    {
        $bomb = $this->bombPng(8000, 8000);
        $this->tightMemory();

        $stored = ImageConverter::toWebpAndUpload(UploadedFile::fake()->createWithContent('big.png', $bomb), 'banners', 80);

        $this->assertFalse($stored);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_big_picture_keeps_the_original_in_the_convert_job_and_the_optimise_job(): void
    {
        $bomb = $this->bombPng(8000, 8000);
        $row = ConverterTestPicture::create(['picture' => 'gallery/big.png']);
        Storage::disk('public')->put('gallery/big.png', $bomb);
        unset($bomb);
        $this->tightMemory();

        try {
            (new ConvertImageToWebPJob('gallery/big.png', ConverterTestPicture::class, $row->id, 'picture', 80))->handle();
            $this->fail('nothing can convert it: the job says so');
        } catch (\Exception $e) {
            $this->assertStringContainsString('Neither Intervention Image nor ffmpeg', $e->getMessage());
        }
        (new \App\Jobs\OptimizeMediaJob('gallery/big.png', 'gallery', 'general', ConverterTestPicture::class, $row->id, 'picture'))->handle();

        $this->assertSame('gallery/big.png', $row->refresh()->picture);
        $this->assertSame(['gallery/big.png'], Storage::disk('public')->allFiles());
    }

    public function test_the_encoder_makes_webp_brings_a_wide_picture_down_and_never_enlarges(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'enc');
        file_put_contents($file, $this->png(800));
        try {
            $this->assertSame(300, getimagesizefromstring(WebpEncoder::encode($file, 300, 70))[0]);
            $this->assertSame(800, getimagesizefromstring(WebpEncoder::encode($file, 2000, 70))[0], 'not enlarged');
            $kept = WebpEncoder::encode($file, null, 70);
            $this->assertTrue($this->isWebp($kept));
            $this->assertSame(800, getimagesizefromstring($kept)[0], 'null keeps the size');
        } finally {
            @unlink($file);
        }
    }

    public function test_the_image_converter_stores_a_webp_without_ffmpeg(): void
    {
        $upload = UploadedFile::fake()->createWithContent('photo.png', $this->png(400));

        $stored = ImageConverter::toWebpAndUpload($upload, 'banners', 80);

        $this->assertIsString($stored);
        $this->assertStringEndsWith('.webp', $stored);
        $this->assertTrue($this->isWebp(Storage::disk('public')->get($stored)));
    }

    public function test_the_convert_job_moves_the_row_onto_a_real_webp_without_ffmpeg(): void
    {
        $row = ConverterTestPicture::create(['picture' => 'gallery/p1.png']);
        Storage::disk('public')->put('gallery/p1.png', $this->png(400));

        (new ConvertImageToWebPJob('gallery/p1.png', ConverterTestPicture::class, $row->id, 'picture', 80))->handle();

        $this->assertSame('gallery/p1.webp', $row->refresh()->picture);
        $this->assertTrue($this->isWebp(Storage::disk('public')->get('gallery/p1.webp')));
        $this->assertFalse(Storage::disk('public')->exists('gallery/p1.png'), 'the original goes once the row names the webp');
    }

    public function test_a_file_nothing_can_decode_leaves_the_convert_job_failing_and_the_row_alone(): void
    {
        $row = ConverterTestPicture::create(['picture' => 'gallery/bad.png']);
        Storage::disk('public')->put('gallery/bad.png', 'not a picture');

        try {
            (new ConvertImageToWebPJob('gallery/bad.png', ConverterTestPicture::class, $row->id, 'picture', 80))->handle();
            $this->fail('the job has nothing to convert with and must say so');
        } catch (\Throwable $e) {
            $this->assertSame('gallery/bad.png', $row->refresh()->picture);
            $this->assertTrue(Storage::disk('public')->exists('gallery/bad.png'));
        }
    }

    public function test_get_image_url_finds_the_webp_thumb_of_a_png_original(): void
    {
        Storage::disk('public')->put('avatars/versions/p1_thumb.webp', 'w');

        $this->assertStringEndsWith('/avatars/versions/p1_thumb.webp', MediaFileService::getImageUrl('avatars/p1.png', 'thumb'));
        $this->assertStringEndsWith('/avatars/p2.png', MediaFileService::getImageUrl('avatars/p2.png', 'thumb'));
    }

    public function test_get_image_url_finds_the_size_on_the_disk_the_files_are_written_to(): void
    {
        // an install whose default disk is the private root: the web disk is 'public' (no url on the default)
        config(['filesystems.default' => 'local', 'filesystems.disks.local.url' => null]);
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('public')->put('avatars/versions/a1_thumb.webp', 'w');

        $this->assertSame('public', MediaFileService::webDisk());
        $this->assertStringEndsWith('/avatars/versions/a1_thumb.webp', MediaFileService::getImageUrl('avatars/a1.webp', 'thumb'));
        $this->assertStringEndsWith('/avatars/a1.webp', MediaFileService::getImageUrl('avatars/a1.webp', 'original'));
        $this->assertStringEndsWith('/avatars/a2.webp', MediaFileService::getImageUrl('avatars/a2.webp', 'thumb'), 'no version: the original');
    }
}

class ConverterTestPicture extends Model
{
    protected $table = 'converter_test_pictures';
    protected $guarded = [];
    public $timestamps = false;
}
