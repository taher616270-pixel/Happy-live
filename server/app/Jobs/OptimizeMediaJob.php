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
use Illuminate\Support\Str;

class OptimizeMediaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [2, 5, 10];

    /** @var array<string, array{max_width:int, quality:int}> the contexts features registered; an unknown context is optimised as 'general' */
    private static array $contexts = [];

    /** A feature gives its pictures their own size and quality (from its provider). */
    public static function registerContext(string $context, int $maxWidth, int $quality): void
    {
        self::$contexts[$context] = ['max_width' => $maxWidth, 'quality' => $quality];
    }

    /**
     * @param string $storagePath  Path on default storage (e.g. "avatars/abc123.jpg")
     * @param string $folder       Target folder
     * @param string $context      Optimization context: avatar|general, or one a feature registered (registerContext)
     * @param string|null $modelClass  Model class to update (a model with a picture column)
     * @param int|null $modelId        Model ID to update
     * @param string|null $column      Column to update with new path
     */
    public function __construct(
        public string $storagePath,
        public string $folder = 'avatars',
        public string $context = 'avatar',
        public ?string $modelClass = null,
        public ?int $modelId = null,
        public ?string $column = null,
    ) {}

    public function handle(): void
    {
        // The disk Common::upload() actually wrote to, not the framework default.
        //
        // These two are not the same disk and never were: the default is 'local'
        // (rooted at storage/app) while every upload goes to Common::webDisk()
        // (storage/app/public, or a bucket). So this job looked for
        // storage/app/avatars/x.jpg while the file sat in
        // storage/app/public/avatars/x.jpg, found nothing, logged one warning
        // line and returned successfully. Avatar and space-cover optimisation had
        // therefore never run once - the queue reported nothing wrong, because
        // as far as the queue was concerned nothing was.
        $diskName = Common::webDisk();
        $disk = Storage::disk($diskName);

        if (!$disk->exists($this->storagePath)) {
            // Naming the disk is the point: without it the line above reads as
            // "the upload is missing" when it means "I looked in the wrong place".
            Log::error('OptimizeMediaJob: file not found', [
                'path' => $this->storagePath,
                'disk' => $diskName,
            ]);

            return;
        }

        $ext = strtolower(pathinfo($this->storagePath, PATHINFO_EXTENSION));

        try {
            if ($ext === 'gif') {
                $this->processGif($disk);
            } else {
                $this->processImage($disk, $ext);
            }
        } catch (\Throwable $e) {
            Log::error('OptimizeMediaJob failed', [
                'path' => $this->storagePath,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * ─────────────────────────────────────────────
     *  🖼️ IMAGE: Resize + Compress + Convert WebP
     * ─────────────────────────────────────────────
     */
    private function processImage($disk, string $ext): void
    {
        $tempInput  = sys_get_temp_dir() . '/' . uniqid('opt_in_', true) . '.' . $ext;
        $tempOutput = sys_get_temp_dir() . '/' . uniqid('opt_out_', true) . '.webp';

        try {
            // Download from storage to temp
            file_put_contents($tempInput, $disk->get($this->storagePath));

            $config  = $this->getContextConfig();
            $maxW    = $config['max_width'];
            $quality = $config['quality'];

            // ── Try Intervention Image → FFmpeg → Skip ──
            $converted = false;

            // Method 1: Intervention Image
            try {
                file_put_contents($tempOutput, \App\Support\Media\WebpEncoder::encode($tempInput, $maxW, $quality));
                $converted = true;
            } catch (\Throwable $e) {
                Log::info('Intervention Image not available, trying FFmpeg', ['error' => $e->getMessage()]);
            }

            // Method 2: FFmpeg fallback
            if (!$converted) {
                $ffmpeg = $this->findFfmpeg();
                if ($ffmpeg) {
                    $cmd = sprintf(
                        '%s -y -i %s -vf "scale=\'min(%d,iw)\':-1" -c:v libwebp -q:v %d -preset picture %s 2>&1',
                        escapeshellarg($ffmpeg),
                        escapeshellarg($tempInput),
                        $maxW,
                        $quality,
                        escapeshellarg($tempOutput)
                    );
                    exec($cmd, $output, $returnCode);
                    $converted = ($returnCode === 0 && file_exists($tempOutput));

                    if (!$converted) {
                        Log::warning('FFmpeg conversion failed', ['output' => implode("\n", $output)]);
                    }
                }
            }

            // If nothing worked, skip optimization — keep original file but still update model
            if (!$converted) {
                Log::warning('OptimizeMediaJob: No conversion tool available, keeping original', [
                    'path' => $this->storagePath,
                ]);
                // Still update model with original path
                $this->updateModel($this->storagePath);
                return;
            }

            // Save in SAME location, just change extension to .webp
            $pathInfo = pathinfo($this->storagePath);
            $newPath  = $pathInfo['dirname'] . '/' . $pathInfo['filename'] . '.webp';

            $disk->put($newPath, file_get_contents($tempOutput));

            // ── Generate multiple versions (thumb, medium, large) ──
            $versions = $this->generateMultipleVersions($disk, $tempOutput, $pathInfo['filename'] . '.webp');

            // Move the row FIRST, and delete the original only once something
            // names the WebP.
            //
            // The original was being deleted here, before the update. Anything
            // that stopped the row from moving — no model passed to the job, a
            // deleted row, a failure in between — left the file gone and the row
            // still naming it. Gallery rows ended up
            // pointing at a .jpg that no longer existed, and the only ones
            // still rendering were the .webp ones that had already moved. The
            // sibling ConvertImageToWebPJob carries a comment about learning
            // exactly this; the lesson never reached this job.
            $moved = $this->updateModel($newPath, $versions);

            if ($newPath !== $this->storagePath) {
                if ($moved) {
                    $disk->delete($this->storagePath);
                } else {
                    // Nothing points at the WebP, so it is unreachable. Drop it
                    // and leave the original where the row can still find it.
                    $disk->delete($newPath);
                }
            }
        } finally {
            @unlink($tempInput);
            @unlink($tempOutput);
        }
    }

    /**
     * ─────────────────────────────────────────────
     *  🎬 GIF: Optimize + Convert to MP4
     * ─────────────────────────────────────────────
     */
    private function processGif($disk): void
    {
        $tempInput     = sys_get_temp_dir() . '/' . uniqid('gif_in_', true) . '.gif';
        $tempOptGif    = sys_get_temp_dir() . '/' . uniqid('gif_opt_', true) . '.gif';
        $tempMp4       = sys_get_temp_dir() . '/' . uniqid('gif_mp4_', true) . '.mp4';

        try {
            file_put_contents($tempInput, $disk->get($this->storagePath));

            $pathInfo = pathinfo($this->storagePath);
            $optimizedPath = null;

            $ffmpeg = $this->findFfmpeg();
            if (!$ffmpeg) {
                Log::warning('OptimizeMediaJob: FFmpeg not found, skipping GIF optimization');
                return;
            }

            // ── Step 1: Optimize GIF via FFmpeg ──
            //    Resize to 480px, reduce to 15fps, limit to 128 colors
            $gifCmd = sprintf(
                '%s -y -i %s -vf "fps=15,scale=480:-1:flags=lanczos,split[s0][s1];[s0]palettegen=max_colors=128[p];[s1][p]paletteuse=dither=bayer" %s 2>&1',
                escapeshellarg($ffmpeg),
                escapeshellarg($tempInput),
                escapeshellarg($tempOptGif)
            );
            exec($gifCmd, $gifOutput, $gifReturn);

            // Base name for the optimized output. A NEW random name (same
            // hashing scheme as Common::upload) — clients cache by file name,
            // so writing the optimized GIF over the same path would leave every
            // client that already cached the original stuck on the old bytes.
            $newFileName = substr(hash('sha256', Str::random(40) . microtime(true)), 0, 32);
            $baseName    = $pathInfo['filename'];

            if ($gifReturn === 0 && file_exists($tempOptGif)) {
                // Save optimized GIF under the new name, point the model at it,
                // and delete the stale original.
                $newPath = $pathInfo['dirname'] . '/' . $newFileName . '.gif';
                $disk->put($newPath, file_get_contents($tempOptGif));
                $optimizedPath = $newPath;
                $baseName      = $newFileName;
            }

            // ── Step 2: Convert GIF → MP4 (much smaller, saved alongside) ──
            $mp4Cmd = sprintf(
                '%s -y -i %s -vf "fps=15,scale=480:-1:flags=lanczos" -c:v libx264 -pix_fmt yuv420p -movflags +faststart -preset fast -crf 23 %s 2>&1',
                escapeshellarg($ffmpeg),
                escapeshellarg($tempInput),
                escapeshellarg($tempMp4)
            );
            exec($mp4Cmd, $mp4Output, $mp4Return);

            if ($mp4Return === 0 && file_exists($tempMp4)) {
                // Save MP4 version alongside the GIF (same base name, .mp4 extension)
                $mp4Path = $pathInfo['dirname'] . '/' . $baseName . '.mp4';
                $disk->put($mp4Path, file_get_contents($tempMp4));
            }

            // Point the model at the renamed optimized GIF, then delete the
            // stale original (same flow as the webp path in processImage).
            if ($optimizedPath) {
                // Same rule as the image path: the original goes only once the
                // row is on the new file.
                if ($this->updateModel($optimizedPath)) {
                    if ($optimizedPath !== $this->storagePath) {
                        $disk->delete($this->storagePath);
                    }
                } elseif ($optimizedPath !== $this->storagePath) {
                    $disk->delete($optimizedPath);
                }
            }
        } finally {
            @unlink($tempInput);
            @unlink($tempOptGif);
            @unlink($tempMp4);
        }
    }

    /**
     * ─────────────────────────────────────────────
     *  🔲 Generate Multiple Versions (thumb, medium, large)
     * ─────────────────────────────────────────────
     *  Storage structure:
     *    avatars/abc123.webp                       ← Original optimized
     *    avatars/versions/abc123_thumb.webp        ← 150px
     *    avatars/versions/abc123_medium.webp       ← 512px
     *    avatars/versions/abc123_large.webp        ← 1024px
     */
    private function generateMultipleVersions($disk, string $sourcePath, string $fileName): array
    {
        $sizes = [
            'thumb'  => 150,
            'medium' => 512,
            'large'  => 1024,
        ];

        $paths = [];
        foreach ($sizes as $name => $width) {
            $path = $this->generateVersion($disk, $sourcePath, $fileName, $name, $width);
            if ($path) {
                $paths[$name] = $path;
            }
        }

        return $paths;
    }

    /**
     * Generate a single version at a specific width
     */
    private function generateVersion($disk, string $sourcePath, string $fileName, string $versionName, int $width): ?string
    {
        $tempFile = sys_get_temp_dir() . '/' . uniqid("ver_{$versionName}_", true) . '.webp';

        try {
            $generated = false;

            // Method 1: Intervention Image
            try {
                file_put_contents($tempFile, \App\Support\Media\WebpEncoder::encode($sourcePath, $width, 70));
                $generated = true;
            } catch (\Throwable $e) {
                // Intervention not available
            }

            // Method 2: FFmpeg fallback
            if (!$generated) {
                $ffmpeg = $this->findFfmpeg();
                if ($ffmpeg) {
                    $cmd = sprintf(
                        '%s -y -i %s -vf "scale=\'min(%d,iw)\':-1" -c:v libwebp -q:v 70 -preset picture %s 2>&1',
                        escapeshellarg($ffmpeg),
                        escapeshellarg($sourcePath),
                        $width,
                        escapeshellarg($tempFile)
                    );
                    exec($cmd, $output, $returnCode);
                    $generated = ($returnCode === 0 && file_exists($tempFile));
                }
            }

            if (!$generated) {
                return null;
            }

            // Build version path: folder/versions/filename_thumb.webp
            $nameWithoutExt = pathinfo($fileName, PATHINFO_FILENAME);
            $versionPath = $this->folder . '/versions/' . $nameWithoutExt . '_' . $versionName . '.webp';

            $disk->put($versionPath, file_get_contents($tempFile));

            return $versionPath;
        } catch (\Throwable $e) {
            Log::warning("Version generation failed: {$versionName}", ['error' => $e->getMessage()]);
            return null;
        } finally {
            @unlink($tempFile);
        }
    }

    /**
     * Find FFmpeg binary path
     */
    private function findFfmpeg(): ?string
    {
        // Check laravel-ffmpeg config first
        $configPath = config('laravel-ffmpeg.ffmpeg.binaries');
        if ($configPath && file_exists($configPath)) {
            return $configPath;
        }

        // Check common paths
        $paths = PHP_OS_FAMILY === 'Windows'
            ? ['ffmpeg', 'C:\\ffmpeg\\bin\\ffmpeg.exe']
            : ['/usr/bin/ffmpeg', '/usr/local/bin/ffmpeg', 'ffmpeg'];

        foreach ($paths as $path) {
            exec(escapeshellarg($path) . ' -version 2>&1', $out, $code);
            if ($code === 0) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Get optimization config based on context
     */
    private function getContextConfig(): array
    {
        $defaults = [
            'avatar'  => ['max_width' => 512,  'quality' => 75],
            'general' => ['max_width' => 1024, 'quality' => 75],
        ] + self::$contexts;

        return $defaults[$this->context] ?? $defaults['general'];
    }

    /**
     * Point the row at [$newPath].
     *
     * Returns whether a row actually took it. The caller deletes the original
     * on the strength of this answer, so "no model was passed to this job" and
     * "the row is gone" both have to come back false — silently returning as if
     * the move had happened is what stranded the files.
     */
    private function updateModel(string $newPath, array $versions = []): bool
    {
        if ($this->modelClass && $this->modelId && $this->column) {
            $model = $this->modelClass::find($this->modelId);
            if ($model) {
                // Original path
                $model->{$this->column} = $newPath;

                // Save version paths to dedicated columns:
                // avatar_thumb, avatar_medium, avatar_large
                foreach ($versions as $size => $path) {
                    $colName = 'avatar_' . $size; // avatar_thumb, avatar_medium, avatar_large
                    if ($model->getConnection()->getSchemaBuilder()->hasColumn($model->getTable(), $colName)) {
                        $model->{$colName} = $path;
                    }
                }

                $model->save();

                Log::info('OptimizeMediaJob: Model updated', [
                    'model'    => $this->modelClass,
                    'id'       => $this->modelId,
                    'column'   => $this->column,
                    'newPath'  => $newPath,
                    'versions' => $versions,
                ]);

                return true;
            }

            // The row is gone. Say so loudly: the caller is about to decide
            // whether a user's file can be deleted on the strength of it.
            Log::error('OptimizeMediaJob: row vanished, keeping the original', [
                'model' => $this->modelClass,
                'id'    => $this->modelId,
                'path'  => $this->storagePath,
            ]);

            return false;
        }

        // No model was handed to this job, so nothing will ever be pointed at
        // the optimized file. Reported as "not moved" so the original survives.
        Log::error('OptimizeMediaJob: no model to update, keeping the original', [
            'path' => $this->storagePath,
        ]);

        return false;
    }

    /**
     * Handle job failure — keep original file
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('OptimizeMediaJob permanently failed', [
            'path'  => $this->storagePath,
            'error' => $exception->getMessage(),
        ]);
    }
}
