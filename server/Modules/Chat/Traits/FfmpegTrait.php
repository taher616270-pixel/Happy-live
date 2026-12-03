<?php
namespace Modules\Chat\Traits;

use App\Services\Media\MediaFileService;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

trait FfmpegTrait {
    function extract_frame($videoPath, $thumbnailPath): bool
    {
        $source = tempnam(sys_get_temp_dir(), 'chatv');
        $target = tempnam(sys_get_temp_dir(), 'chatf');
        $target .= '.jpg';

        try {
            $disk = Storage::disk(MediaFileService::webDisk());
            $stream = $disk->readStream(ltrim((string) $videoPath, '/'));
            if (! is_resource($stream)) {
                return false;
            }
            file_put_contents($source, $stream);
            fclose($stream);

            $binary = (string) (getenv('FFMPEG_BINARIES') ?: 'ffmpeg');
            foreach (['1', '0'] as $second) {
                $process = new Process([$binary, '-nostdin', '-y', '-loglevel', 'error', '-ss', $second, '-i', $source, '-frames:v', '1', '-q:v', '3', $target]);
                $process->setTimeout(30);
                $process->run();
                if ($process->isSuccessful() && is_file($target) && filesize($target) > 0) {
                    return (bool) $disk->put(ltrim((string) $thumbnailPath, '/'), file_get_contents($target));
                }
            }

            return false;
        } catch (\Throwable $e) {
            \Modules\Chat\Support\ChatLog::logger()->warning('Chat video frame could not be cut', ['msg' => $e->getMessage(), 'class' => get_class($e)]);

            return false;
        } finally {
            @unlink($source);
            @unlink($target);
            @unlink(substr($target, 0, -4));
        }
    }
}
