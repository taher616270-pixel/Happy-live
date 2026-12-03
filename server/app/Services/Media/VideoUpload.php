<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Helpers\Common;

/**
 * A directly uploaded video.
 *
 * The stored name is derived from the VERIFIED mime, never from getClientOriginalExtension(): 'videos' lives on the public disk
 * and is served same-origin, so trusting the client extension let any authenticated user drop a .html (stored XSS on the app
 * origin) or a .php into the web root. Common::upload is the project's sniff-then-hash uploader; the disk stays 'public'
 * because the video job reads the source back from that exact disk.
 */
final class VideoUpload
{
    /**
     * Container MIME types a video may be, read from the file's own bytes: what the shipped clients produce (mp4 from the
     * trimmer/compressor, the device's native mov/m4v/webm/3gp) and the ogg group, which the entity application endpoint
     * has always accepted ('video' => 'mimes:mp4,ogx,oga,ogv,ogg,webm') and narrowing it would reject applications that pass
     * its validator.
     */
    public const ALLOWED_MIMES = [
        'video/mp4',
        'video/quicktime',
        'video/x-m4v',
        'video/webm',
        'video/3gpp',
        'video/ogg',
        'application/ogg',
        'audio/ogg',
    ];

    /** Matches the app's own client-side ceiling (50 MB) with a wide margin. */
    public const MAX_MB = 256;

    public static function store($file): ?string
    {
        // Reject files with non-ASCII characters (Arabic, emoji, etc.) in the original name.
        // This prevents ffprobe failures caused by encoding issues in GCS URLs.
        $originalName = $file->getClientOriginalName();
        if (! mb_check_encoding($originalName, 'ASCII')) {
            throw new \InvalidArgumentException(
                'File name must contain only English letters, numbers, and common symbols. Arabic or special characters are not allowed.'
            );
        }

        return Common::upload('videos', $file, 'public', self::ALLOWED_MIMES, self::MAX_MB);
    }
}
