<?php

namespace Modules\Chat\Tests\Unit;

use Illuminate\Support\Facades\Storage;
use Modules\Chat\Traits\FfmpegTrait;
use Tests\TestCase;

final class ChatVideoFrameTest extends TestCase
{
    private function cutter(): object
    {
        return new class {
            use FfmpegTrait;
        };
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['filesystems.default' => 'public']);
    }

    public function test_the_frame_is_cut_from_a_stored_video_and_stored_beside_it(): void
    {
        $video = tempnam(sys_get_temp_dir(), 'tv') . '.mp4';
        exec('ffmpeg -y -loglevel error -f lavfi -i testsrc=size=160x120:rate=10 -t 3 -pix_fmt yuv420p ' . escapeshellarg($video) . ' 2>&1', $out, $code);
        if ($code !== 0) {
            $this->markTestSkipped('no ffmpeg on this machine');
        }
        Storage::disk('public')->put('pre-sign/v.mp4', file_get_contents($video));
        @unlink($video);

        $this->assertTrue($this->cutter()->extract_frame('pre-sign/v.mp4', 'pre-sign/v.jpg'));
        $this->assertGreaterThan(0, Storage::disk('public')->size('pre-sign/v.jpg'));
    }

    public function test_a_file_that_is_not_a_video_gives_false_and_no_exception(): void
    {
        Storage::disk('public')->put('pre-sign/not.mp4', 'plain words');

        $this->assertFalse($this->cutter()->extract_frame('pre-sign/not.mp4', 'pre-sign/not.jpg'));
        Storage::disk('public')->assertMissing('pre-sign/not.jpg');
    }

    public function test_a_missing_ffmpeg_or_a_missing_file_gives_false_not_a_500(): void
    {
        Storage::disk('public')->put('pre-sign/v2.mp4', 'x');
        putenv('FFMPEG_BINARIES=/no/such/ffmpeg');
        try {
            $this->assertFalse($this->cutter()->extract_frame('pre-sign/v2.mp4', 'pre-sign/v2.jpg'));
        } finally {
            putenv('FFMPEG_BINARIES');
        }
        $this->assertFalse($this->cutter()->extract_frame('pre-sign/absent.mp4', 'pre-sign/absent.jpg'));
        $this->assertFalse($this->cutter()->extract_frame('../../etc/passwd', 'pre-sign/x.jpg'));
    }
}
