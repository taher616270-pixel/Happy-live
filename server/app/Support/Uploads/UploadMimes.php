<?php

namespace App\Support\Uploads;

use App\Services\Media\MediaFormats;

/**
 * The only mimes an UploadScope may name, and the one extension each is stored under. Active content (svg, html, php,
 * octet-stream) is not here, so no scope can allow it.
 */
final class UploadMimes
{
    /** mime => extension, for what the signed local receiver (LocalUploadController) accepts */
    public const PRESIGNABLE = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp',
        'video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm',
        'audio/mpeg' => 'mp3', 'audio/wav' => 'wav', 'audio/mp4' => 'm4a', 'audio/aac' => 'aac', 'audio/ogg' => 'ogg',
        'application/pdf' => 'pdf',
    ];

    /**
     * formats only the panel-side Uploads::store detects by content: the ones a feature registers in MediaFormats
     *
     * @return array<string, string> mime => extension
     */
    public static function storeOnly(): array
    {
        return MediaFormats::uploadOnlyMimes();
    }

    /** the receiver's reverse lookup (jpeg is jpg, m4v is a video/mp4 container) */
    public static function forExtension(string $ext): ?string
    {
        $ext = strtolower($ext);
        if ($ext === 'jpeg') {
            return 'image/jpeg';
        }
        if ($ext === 'm4v') {
            return 'video/mp4';
        }
        $found = array_search($ext, self::PRESIGNABLE, true);

        return $found === false ? null : $found;
    }

    public static function isKnown(string $mime): bool
    {
        return isset(self::PRESIGNABLE[$mime]) || isset(self::storeOnly()[$mime]);
    }

    public static function normalize(string $mime): string
    {
        return strtolower(trim(explode(';', $mime)[0]));
    }
}
