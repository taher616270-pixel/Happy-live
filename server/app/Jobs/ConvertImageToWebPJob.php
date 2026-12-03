<?php

namespace App\Jobs;

use App\Helpers\Common;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Re-encode an already-uploaded image as WebP and move the row that names it
 * onto the new file.
 *
 * The conversion is the point: the original is uploaded first so the user sees
 * the picture immediately, and the heavy encode happens off the request. What
 * this job must never do is separate the two halves - the file on disk and the
 * row that names it.
 *
 * That is exactly what it used to do. It wrote the WebP through
 * Common::upload(), which mints a fresh random filename, then deleted the
 * original and touched no row at all. Every caller's row was left naming a file
 * this job had just deleted, and the WebP sat on disk under a name nothing
 * knew. Most gallery rows ended up naming a deleted file, and
 * no row ever reached a .webp path.
 *
 * So two rules hold here, and the order of the writes is the fix:
 *   1. the WebP keeps the original's name and changes only the extension, so
 *      the pairing is derivable instead of coincidental;
 *   2. the row is moved onto the WebP BEFORE the original is deleted, and only
 *      while it still names the original - a reader in between finds a file
 *      either way, and a cover replaced while this sat in the queue is not
 *      dragged back onto the old picture.
 */
class ConvertImageToWebPJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $backoff = [10, 30, 60];
    public $timeout = 120;
    public $maxExceptions = 2;

    protected string $originalPath;
    protected string $modelClass;
    protected int $modelId;
    protected string $column;
    protected int $quality;
    protected ?string $disk;

    /**
     * The model target is required, not optional: a conversion with nothing to
     * keep in step is the bug this class was built out of.
     *
     * @param string      $originalPath Path of the uploaded original on storage
     * @param string      $modelClass   Model that holds the path (a feature's model)
     * @param int         $modelId      Row id
     * @param string      $column       Column that stores the path
     * @param int         $quality      WebP quality (0-100)
     * @param string|null $disk         Storage disk (null = the web-served disk)
     */
    public function __construct(
        string $originalPath,
        string $modelClass,
        int $modelId,
        string $column,
        int $quality = 80,
        ?string $disk = null
    ) {
        $this->originalPath = $originalPath;
        $this->modelClass = $modelClass;
        $this->modelId = $modelId;
        $this->column = $column;
        $this->quality = $quality;
        // Same disk Common::upload() writes to (see Common::webDisk()): on a
        // white-label install the default disk is the private 'local' root,
        // where the original never exists - handle() would then return silently
        // and no image was ever converted.
        $this->disk = $disk ?? Common::webDisk();
    }

    /**
     * Execute the job.
     *
     * @return void
     * @throws \Exception
     */
    public function handle(): void
    {
        $storage = Storage::disk($this->disk);

        // Check if original file exists
        if (!$storage->exists($this->originalPath)) {
            return;
        }

        // The row was deleted, or a newer upload already moved it. Converting
        // now would only mint a file nothing reads.
        if (!$this->rowStillNamesTheOriginal()) {
            return;
        }

        $tempInput = sys_get_temp_dir() . '/' . uniqid('webp_input_', true);
        $tempOutput = sys_get_temp_dir() . '/' . uniqid('webp_output_', true) . '.webp';

        try {
            // Download original file to temp location first
            file_put_contents($tempInput, $storage->get($this->originalPath));

            if (!file_exists($tempInput)) {
                throw new \Exception('Failed to download original file from storage');
            }

            // Try Intervention Image first, fallback to ffmpeg if it fails
            try {
                // Try using Intervention Image (requires GD/Imagick with proper support)
                file_put_contents($tempOutput, \App\Support\Media\WebpEncoder::encode($tempInput, null, $this->quality));

            } catch (\Throwable $interventionError) {
                // Intervention failed (Error or Exception) - try ffmpeg as fallback silently

                // Check if ffmpeg is available
                exec('which ffmpeg 2>&1', $ffmpegCheck, $ffmpegExists);

                if ($ffmpegExists !== 0) {
                    throw new \Exception('Neither Intervention Image nor ffmpeg is available for conversion');
                }

                // Use ffmpeg
                $cmd = sprintf(
                    'ffmpeg -y -i %s -c:v libwebp -lossless 0 -q:v %d -preset picture %s 2>&1',
                    escapeshellarg($tempInput),
                    $this->quality,
                    escapeshellarg($tempOutput)
                );

                exec($cmd, $output, $returnCode);

                if ($returnCode !== 0) {
                    throw new \Exception('FFmpeg conversion failed: ' . implode("\n", $output));
                }
            }

            if (!file_exists($tempOutput)) {
                throw new \Exception('WebP conversion failed - output file not created');
            }

            // Same folder, same name, extension only. A fresh random name is
            // what made the orphans: nothing outside this job could pair the
            // WebP with the row it belonged to.
            $pathInfo = pathinfo($this->originalPath);
            $webpPath = $pathInfo['dirname'] . '/' . $pathInfo['filename'] . '.webp';

            if ($webpPath === $this->originalPath) {
                return;
            }

            $storage->put($webpPath, file_get_contents($tempOutput));

            // Move the row first, and only while it is still on the original -
            // then the delete below can never strand it. A replace that landed
            // during the conversion loses this race by design.
            $moved = $this->modelClass::query()
                ->whereKey($this->modelId)
                ->where($this->column, $this->originalPath)
                ->update([$this->column => $webpPath]);

            if (!$moved) {
                $storage->delete($webpPath);

                return;
            }

            // Delete original only now that a row names the WebP
            $storage->delete($this->originalPath);

        } catch (\Exception $e) {
            throw $e;

        } finally {
            // Cleanup temp files
            @unlink($tempInput);
            @unlink($tempOutput);
        }
    }

    private function rowStillNamesTheOriginal(): bool
    {
        return $this->modelClass::query()
            ->whereKey($this->modelId)
            ->where($this->column, $this->originalPath)
            ->exists();
    }

    /**
     * Handle job failure.
     */
    public function failed(\Throwable $exception): void
    {
        // Log the failure with details for debugging (most common: missing GD/Imagick, corrupt images, disk space)
        Log::error('ConvertImageToWebPJob failed permanently', [
            'path' => $this->originalPath,
            'model' => $this->modelClass,
            'id' => $this->modelId,
            'column' => $this->column,
            'disk' => $this->disk,
            'error' => $exception->getMessage(),
            'file' => $exception->getFile() . ':' . $exception->getLine(),
        ]);
        // Keep original file if conversion fails - better to have original than nothing
    }
}
