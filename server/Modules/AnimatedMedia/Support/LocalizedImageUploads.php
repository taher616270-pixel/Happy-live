<?php

namespace Modules\AnimatedMedia\Support;

use Modules\AnimatedMedia\Enums\ImageType;
use App\Helpers\Common;
use App\Services\Media\MediaTypeDetector;
use App\Services\Media\MediaUploader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\MessageBag;

/**
 * The per-language image pair of the forms that carry one
 * (each form has its own localizedImages view): images[lang][image] is the
 * presentation file - still image, svga, vap or alpha - and
 * images[lang][default_image] is the still shown where animation is not.
 *
 * Both forms used to upload inside saved(), after the row was written, through
 * Common::upload()'s image-only MIME list, so an animation answered 422 and
 * left a row without images.
 */
final class LocalizedImageUploads
{
    /** Detector type -> the ImageType a row stores. */
    private const PRESENTATION_TYPES = [
        AnimatedTypes::SVGA  => ImageType::Svga,
        AnimatedTypes::VAP   => ImageType::Vap,
        AnimatedTypes::ALPHA => ImageType::Alpha,
        MediaTypeDetector::IMAGE => ImageType::Image,
        MediaTypeDetector::WEBP  => ImageType::Image,
    ];

    /** What storeStill() hands Common::upload(): the check and the store read the same list. */
    private const STILL_MIMES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    private const STILL_MAX_MB = 10;

    /**
     * Checks every uploaded file of the request against exactly what its
     * uploader will accept (type and size). Call from saving(): a response
     * returned there stops the save before the row is written.
     */
    public static function rejection(): ?RedirectResponse
    {
        foreach ((array) request()->file('images', []) as $lang => $files) {
            // A value that is present but is not one file (images[lang][image][]=)
            // passed the check and failed as a TypeError after the row was written.
            if (! is_array($files)) {
                return self::refuse(__('Presentation file') . " ({$lang}): " . __('upload an image, svga, vap or alpha file.'));
            }

            $presentation = $files['image'] ?? null;
            if ($presentation !== null && (! $presentation instanceof UploadedFile || ! self::presentationAccepted($presentation))) {
                return self::refuse(__('Presentation file') . " ({$lang}): " . __('upload an image, svga, vap or alpha file.'));
            }

            $still = $files['default_image'] ?? null;
            if ($still !== null && (! $still instanceof UploadedFile || ! self::stillAccepted($still))) {
                return self::refuse(__('Default Image') . " ({$lang}): " . __('upload a still image (jpg, png, gif, webp) up to 10MB.'));
            }
        }

        return null;
    }

    /**
     * Stores a presentation file under its real extension.
     *
     * @return array{path: string, image_type: string}
     */
    public static function storePresentation(UploadedFile $file, string $folder): array
    {
        $stored = MediaUploader::upload($file, $folder);

        return [
            'path' => $stored['path'],
            'image_type' => self::PRESENTATION_TYPES[$stored['detected_type']]->value,
        ];
    }

    public static function storeStill(UploadedFile $file, string $folder): string
    {
        return Common::upload($folder, $file, null, self::STILL_MIMES, self::STILL_MAX_MB);
    }

    /** Mirrors MediaUploader::upload(): valid, within its size cap, a type it can detect. */
    private static function presentationAccepted(UploadedFile $file): bool
    {
        return $file->isValid()
            && $file->getSize() <= MediaUploader::MAX_SIZE_MB * 1024 * 1024
            && isset(self::PRESENTATION_TYPES[MediaTypeDetector::detect($file)])
            && MediaUploader::extensionFor($file) !== null;
    }

    /** Mirrors Common::upload() with STILL_MIMES / STILL_MAX_MB. */
    private static function stillAccepted(UploadedFile $file): bool
    {
        return $file->isValid()
            && $file->getSize() <= self::STILL_MAX_MB * 1024 * 1024
            && in_array($file->getMimeType(), self::STILL_MIMES, true);
    }

    private static function refuse(string $message): RedirectResponse
    {
        $error = new MessageBag(['title' => __('Invalid file'), 'message' => $message]);

        return back()->withInput()->with(compact('error'));
    }
}
