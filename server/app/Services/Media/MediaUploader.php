<?php

namespace App\Services\Media;

use App\Helpers\Common;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Panel-wide upload entry point for media assets (images, mp4, animated webp, and the formats a feature registers in
 * MediaFormats): server-side content sniffing, hashed filename, client extension never
 * trusted. The stored extension comes from MediaTypeDetector so the file
 * on GCS matches what it really is, and the caller gets the detected type back for the *_type column.
 */
final class MediaUploader
{
    public const MAX_SIZE_MB = 50;

    /** Detected type -> stored extension for non-image assets (a feature's own formats come from MediaFormats). */
    private const TYPE_EXTENSIONS = [
        MediaTypeDetector::MP4 => 'mp4',
        MediaTypeDetector::WEBP => 'webp',
    ];

    /** finfo mime -> extension for plain images (detector returns IMAGE). */
    private const IMAGE_MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/bmp' => 'bmp',
        'image/tiff' => 'tiff',
    ];

    /**
     * @return array{path: string, detected_type: ?string}
     */
    public static function upload(UploadedFile $file, string $folder = 'files'): array
    {
        if (!$file->isValid()) {
            throw new \Exception('Invalid file upload');
        }

        $maxSize = self::MAX_SIZE_MB * 1024 * 1024;
        if ($file->getSize() > $maxSize) {
            throw new HttpException(422, __('File size exceeds maximum allowed size of :max', ['max' => self::MAX_SIZE_MB . 'MB']));
        }

        $detected = MediaTypeDetector::detect($file);

        if ($detected === null) {
            \Illuminate\Support\Facades\Log::warning('MediaUploader rejected undetectable file', [
                'mime' => $file->getMimeType(),
                'extension' => $file->getClientOriginalExtension(),
                'size' => $file->getSize(),
            ]);
            throw new HttpException(422, MediaFormats::refusal());
        }

        $extension = self::extensionFor($file);
        if ($extension === null) {
            throw new HttpException(422, MediaFormats::refusal());
        }

        $hash = hash('sha256', Str::random(40) . microtime(true));
        $fileName = substr($hash, 0, 32) . '.' . $extension;

        // Common::webDisk(), never config('filesystems.default') directly: the
        // default disk on every white-label is 'local'
        // (storage/app, private, no `url`) - anything stored there 404s
        // (app_logo written to storage/app/images instead of
        // storage/app/public/images) - see Common::upload() for the same rule.
        $file->storeAs(MediaFileService::joinPath($folder), $fileName, Common::webDisk());

        return [
            'path' => MediaFileService::joinPath($folder, $fileName),
            'detected_type' => $detected,
        ];
    }

    /**
     * The extension a file is stored under, from its content - or null when the
     * file is not a media type the panel serves. Never the client's extension:
     * uploads are served from public/storage on the panel's own domain with a
     * Content-Type taken from the extension, so a stored .svg or .html runs
     * script in an admin's session. SVG is refused outright - it is
     * active content, and no media surface needs it.
     */
    public static function extensionFor(UploadedFile $file): ?string
    {
        $detected = MediaTypeDetector::detect($file);

        if ($detected === null) {
            return null;
        }

        if ($detected === MediaTypeDetector::IMAGE) {
            // Sniffed from the bytes, not UploadedFile::getMimeType(), which a
            // test double answers from the client's file name.
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());

            return self::IMAGE_MIME_EXTENSIONS[$mime] ?? null;
        }

        return self::TYPE_EXTENSIONS[$detected] ?? MediaFormats::extensionOf($detected);
    }

    /**
     * The stored name of every laravel-admin upload field
     * (App\Admin\Fields\NamesUploadsByContent).
     * The fields refuse non-media at validation, before any of them writes; this
     * refusal is the backstop for callers that skip it.
     */
    public static function storedName(UploadedFile $file, string $prefix): string
    {
        $extension = self::extensionFor($file);

        if ($extension === null) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'file' => [__(MediaFormats::refusal())],
            ]);
        }

        return $prefix . Str::random(12) . '.' . $extension;
    }
}