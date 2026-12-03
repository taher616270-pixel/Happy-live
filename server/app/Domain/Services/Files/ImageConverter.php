<?php

namespace App\Domain\Services\Files;

use App\Helpers\Common;
use Illuminate\Http\UploadedFile;

class ImageConverter
{
    /**
     * Convert an uploaded image to WebP and store it.
     *
     * The returned path is the FINAL one: the conversion has already happened,
     * so whatever the caller writes into a row is the file that exists.
     *
     * There used to be an `$async` mode here - default true - that uploaded the
     * original, returned its path and queued the conversion. The conversion
     * then re-encoded under a new name and deleted the original, so every
     * caller that stored the returned path ended up naming a deleted file. It
     * is gone rather than fixed: converting off the request needs the row to
     * carry along, and that is ConvertImageToWebPJob's contract now, dispatched
     * by the caller that owns the row (the profile update).
     *
     * @param  UploadedFile  $file  The uploaded file
     * @param  string  $folder  Folder to save file on it (e.g., "images")
     * @param  int  $qScale  Quality scale (0–100, default 80)
     * @return string|false Storage path or false on failure
     */
    public static function toWebpAndUpload(UploadedFile $file, string $folder, int $qScale = 80): false|string
    {
        if (! $file->isValid()) {
            return false;
        }

        return self::convertAndUploadSync($file, $folder, $qScale);
    }

    /**
     * Convert to WebP synchronously, then upload.
     * Tries Intervention Image first, falls back to ffmpeg if needed.
     */
    private static function convertAndUploadSync(UploadedFile $file, string $folder, int $qScale): false|string
    {
        $tempInput = $file->getPathname();
        $tempOutput = sys_get_temp_dir().'/'.uniqid('webp_', true).'.webp';
        $conversionMethod = 'unknown';

        try {
            // Try Intervention Image first
            try {
                file_put_contents($tempOutput, \App\Support\Media\WebpEncoder::encode($tempInput, null, $qScale));
                $conversionMethod = 'intervention';

            } catch (\Throwable $interventionError) {
                // Intervention failed (Error or Exception) - try ffmpeg as fallback silently

                // Check if ffmpeg is available
                exec('which ffmpeg 2>&1', $ffmpegCheck, $ffmpegExists);

                if ($ffmpegExists !== 0) {
                    \Log::error('WebP sync: Neither Intervention nor ffmpeg available');
                    return false;
                }

                // Use ffmpeg
                $cmd = sprintf(
                    'ffmpeg -y -i %s -c:v libwebp -lossless 0 -q:v %d -preset picture %s 2>&1',
                    escapeshellarg($tempInput),
                    $qScale,
                    escapeshellarg($tempOutput)
                );

                exec($cmd, $output, $returnCode);

                if ($returnCode !== 0) {
                    return false;
                }

                $conversionMethod = 'ffmpeg';
            }

            if (!file_exists($tempOutput)) {
                return false;
            }

            // Prepare filename
            $pathInfo = pathinfo($file->getClientOriginalName());
            $webpFilename = $pathInfo['filename'] . '.webp';

            // Convert file path into UploadedFile
            $uploadedFile = new UploadedFile(
                $tempOutput,
                $webpFilename,
                'image/webp',
                null,
                true
            );

            $path = Common::upload($folder, $uploadedFile);

            // Delete temp file
            @unlink($tempOutput);

            // Return public URL
            return $path;

        } catch (\Exception $e) {
            @unlink($tempOutput);
            return false;
        }
    }
}
