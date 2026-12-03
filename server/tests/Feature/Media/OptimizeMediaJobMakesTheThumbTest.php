<?php

namespace Tests\Feature\Media;

use App\Jobs\OptimizeMediaJob;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The job was written against Intervention v3 (Drivers\Gd\Driver, ->read(), ->toWebp()) while composer
 * installs v2 (^2.1). The v3 call always threw, so every picture fell to ffmpeg, and where there is no
 * ffmpeg the original was kept and no _thumb.webp was ever written: cards downloaded the full picture.
 * These tests run the job for real on the installed library, so they fail if the call is wrong again.
 */
class OptimizeMediaJobMakesTheThumbTest extends TestCase
{
    private const TABLE = 'thumb_job_pictures';

    /** @var list<string> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.default' => 'public', 'filesystems.disks.public.url' => 'http://localhost/storage']);
        Storage::fake('public');
        Schema::dropIfExists(self::TABLE);
        Schema::create(self::TABLE, function (Blueprint $t) {
            $t->id();
            $t->string('picture')->nullable();
            $t->string('avatar_thumb')->nullable();
            $t->string('avatar_medium')->nullable();
            $t->string('avatar_large')->nullable();
        });
        $this->logged = [];
        Event::listen(MessageLogged::class, fn (MessageLogged $e) => $this->logged[] = $e->message);
    }

    protected function tearDown(): void
    {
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

    private function runJob(string $bytes, string $name = 'avatars/pic1.png', string $context = 'general'): ThumbJobPicture
    {
        $row = ThumbJobPicture::create(['picture' => $name]);
        Storage::disk('public')->put($name, $bytes);
        (new OptimizeMediaJob($name, 'avatars', $context, ThumbJobPicture::class, $row->id, 'picture'))->handle();

        return $row->refresh();
    }

    public function test_the_job_converts_with_the_installed_library_not_the_ffmpeg_fallback(): void
    {
        $row = $this->runJob($this->png(800));

        $this->assertSame('avatars/pic1.webp', $row->picture);
        $this->assertNotContains('Intervention Image not available, trying FFmpeg', $this->logged);
        $this->assertNotContains('OptimizeMediaJob: No conversion tool available, keeping original', $this->logged);
    }

    public function test_the_thumb_medium_and_large_files_are_real_webp_at_their_widths(): void
    {
        $this->runJob($this->png(1600));
        $disk = Storage::disk('public');

        foreach (['thumb' => 150, 'medium' => 512, 'large' => 1024] as $name => $width) {
            $path = "avatars/versions/pic1_{$name}.webp";
            $this->assertTrue($disk->exists($path), "$path was not written");
            $info = getimagesizefromstring($disk->get($path));
            $this->assertSame(IMAGETYPE_WEBP, $info[2]);
            $this->assertSame($width, $info[0]);
        }
        $this->assertSame(1024, getimagesizefromstring($disk->get('avatars/pic1.webp'))[0], 'the general context caps the original at 1024');
    }

    public function test_a_png_avatar_gets_its_thumb_and_the_row_names_it(): void
    {
        $row = $this->runJob($this->png(900), 'avatars/pngavatar.png', 'avatar');

        $this->assertSame('avatars/pngavatar.webp', $row->picture);
        $this->assertSame('avatars/versions/pngavatar_thumb.webp', $row->avatar_thumb);
        $this->assertSame('avatars/versions/pngavatar_medium.webp', $row->avatar_medium);
        $this->assertSame(150, getimagesizefromstring(Storage::disk('public')->get($row->avatar_thumb))[0]);
    }

    public function test_the_avatar_context_caps_the_original_at_512(): void
    {
        $this->runJob($this->png(1600), 'avatars/pic1.png', 'avatar');

        $this->assertSame(512, getimagesizefromstring(Storage::disk('public')->get('avatars/pic1.webp'))[0]);
    }

    public function test_a_small_picture_is_not_enlarged(): void
    {
        $this->runJob($this->png(100));

        $this->assertSame(100, getimagesizefromstring(Storage::disk('public')->get('avatars/versions/pic1_thumb.webp'))[0]);
    }

    public function test_the_url_the_media_service_gives_for_thumb_is_the_file_the_job_wrote(): void
    {
        $row = $this->runJob($this->png(800));

        $this->assertStringEndsWith(
            '/avatars/versions/pic1_thumb.webp',
            \App\Services\Media\MediaFileService::getImageUrl($row->picture, 'thumb')
        );
    }

    public function test_a_file_nothing_can_decode_keeps_the_original_and_the_row(): void
    {
        $row = $this->runJob('this is not a picture', 'avatars/broken.png');

        $this->assertSame('avatars/broken.png', $row->picture);
        $this->assertTrue(Storage::disk('public')->exists('avatars/broken.png'));
        $this->assertFalse(Storage::disk('public')->exists('avatars/versions/broken_thumb.webp'));
    }
}

class ThumbJobPicture extends Model
{
    protected $table = 'thumb_job_pictures';
    protected $guarded = [];
    public $timestamps = false;
}
