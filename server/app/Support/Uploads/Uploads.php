<?php

namespace App\Support\Uploads;

use App\Helpers\LocalUpload;
use App\Services\Media\MediaFormats;
use App\Services\Media\MediaTypeDetector;
use App\Services\Media\MediaUploader;
use App\Support\UploadObjectName;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * UP-1: the one way a feature writes an upload (sig/F3F4). The scope decides the folder, the cap and the content types; the
 * stored extension always comes from the bytes (store) or the declared mime (presign), never from the client's file name.
 */
final class Uploads
{
    public static function store(UploadedFile $file, UploadScope $scope): StoredFile
    {
        if (! $file->isValid()) {
            throw new UploadRejected(__('Invalid file upload'));
        }
        if ((int) $file->getSize() > $scope->maxBytes) {
            throw new UploadRejected(__('File exceeds the size allowed for :scope', ['scope' => $scope->slug]));
        }

        $detected = MediaTypeDetector::detect($file);
        $mime = $detected === null ? null : self::mimeOf($detected, $file);
        if ($mime === null || ! $scope->allows($mime)) {
            throw new UploadRejected(__('File type is not allowed for :scope', ['scope' => $scope->slug]));
        }

        // Same active-content rule the signed receiver applies: the type sniff reads the leading bytes only, so a valid image
        // with PHP/markup appended passes it.
        $real = $file->getRealPath();
        if ($real === false || ActiveContent::inFile($real, self::isBinaryMedia($mime))) {
            throw new UploadRejected(__('File type is not allowed for :scope', ['scope' => $scope->slug]));
        }

        try {
            $r = MediaUploader::upload($file, $scope->prefix);
        } catch (HttpException $e) {
            throw new UploadRejected($e->getMessage());
        }

        return new StoredFile(str_replace('\\', '/', $r['path']), $mime, $r['detected_type'], $scope->slug);
    }

    public static function presign(UploadScope $scope, string $filename, string $mime): PresignedUpload
    {
        $mime = UploadMimes::normalize($mime);
        $ext = UploadMimes::PRESIGNABLE[$mime] ?? null;
        if ($ext === null || ! $scope->allows($mime)) {
            throw new UploadRejected(__('File type is not allowed for :scope', ['scope' => $scope->slug]));
        }

        $stem = pathinfo(UploadObjectName::sanitise($filename, $mime), PATHINFO_FILENAME);
        $key = UploadObjectName::build($scope->prefix, $stem . '.' . $ext, $mime);

        return new PresignedUpload(
            LocalUpload::uploadUrl($key),
            [],
            $key,
            now()->addMinutes(LocalUpload::TTL_MINUTES),
        );
    }

    private static function isBinaryMedia(string $mime): bool
    {
        return $mime !== 'image/svg+xml' && preg_match('#^(image|video|audio)/#', $mime) === 1;
    }

    private static function mimeOf(string $detected, UploadedFile $file): ?string
    {
        return match ($detected) {
            MediaTypeDetector::WEBP => 'image/webp',
            MediaTypeDetector::MP4 => 'video/mp4',
            MediaTypeDetector::IMAGE => (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()) ?: null,
            default => MediaFormats::mimeOf($detected),
        };
    }
}
