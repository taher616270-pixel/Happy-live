<?php

namespace App\Services\Media;

use Illuminate\Http\UploadedFile;

/**
 * Single source of truth for detecting the media type of an uploaded asset by inspecting file CONTENT (magic bytes /
 * container structure), never the client extension. The base knows images, plain mp4 and animated webp; a feature that
 * owns another format (an animation) registers its detector and its mp4 refiner in MediaFormats.
 *
 * The client's file name is NEVER a source of truth, here or anywhere below: a name is typed by the sender, and a
 * detector that believes it lets any file be called something it is not. No function here takes a name.
 * - mp4: a real ftyp box (sane size, printable brand); a MediaFormats refiner may tell a kind of mp4 from a plain one.
 * - webp: RIFF/WEBP container; an ANIM chunk means animated (stored as
 *   "webp" - the emoji pipeline's value); static webp is an image.
 * - png/jpg/gif/bmp/tiff/svg: static images, stored as "png" (the panel's
 *   historical select value for "any image").
 */
final class MediaTypeDetector
{
    public const MP4 = 'mp4';
    public const WEBP = 'webp';
    public const IMAGE = 'png';

    public static function detect(UploadedFile $file, bool $allowArchives = false): ?string
    {
        return self::detectPath($file->getRealPath(), $allowArchives);
    }

    /**
     * @param bool $allowArchives true only for a caller that really accepts an archive format (the detector a feature registered decides which)
     */
    public static function detectPath(string $path, bool $allowArchives = false): ?string
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }

        try {
            return self::detectStream($handle, $allowArchives);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param resource $handle seekable read stream positioned anywhere
     */
    public static function detectStream($handle, bool $allowArchives = false): ?string
    {
        rewind($handle);
        $head = (string) fread($handle, 16);
        if (strlen($head) < 8) {
            return null;
        }

        // --- Static image signatures -------------------------------------
        if (str_starts_with($head, "\x89PNG\r\n\x1a\n")) {
            return self::IMAGE;
        }
        if (str_starts_with($head, "\xFF\xD8\xFF")) {
            return self::IMAGE; // jpeg
        }
        if (str_starts_with($head, 'GIF87a') || str_starts_with($head, 'GIF89a')) {
            return self::IMAGE;
        }
        if (str_starts_with($head, 'BM')) {
            return self::IMAGE; // bmp
        }
        if (str_starts_with($head, "II*\x00") || str_starts_with($head, "MM\x00*")) {
            return self::IMAGE; // tiff
        }

        // --- webp: animated => webp, static => image ----------------------
        if (str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP') {
            return self::webpIsAnimated($handle) ? self::WEBP : self::IMAGE;
        }

        // --- formats a feature registered (an animation): after the image signatures, before mp4 ---
        $registered = MediaFormats::detect($head, $handle, $allowArchives);
        if ($registered !== false) {
            return $registered;
        }

        // --- mp4 family ------------------------------------------------------
        if (substr($head, 4, 4) === 'ftyp' && self::ftypLooksReal($head)) {
            return MediaFormats::refineMp4($handle) ?? self::MP4;
        }

        // --- svg (xml text) --------------------------------------------------
        rewind($handle);
        $textProbe = (string) fread($handle, 512);
        if (stripos($textProbe, '<svg') !== false || stripos($textProbe, '<?xml') !== false) {
            return self::IMAGE;
        }

        return null;
    }

    public static function isAnimated(UploadedFile $file): bool
    {
        return self::isAnimatedPath($file->getRealPath() ?: $file->getPathname());
    }

    public static function isAnimatedPath(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return true;
        }

        try {
            return self::isAnimatedStream($handle);
        } finally {
            fclose($handle);
        }
    }

    public static function isAnimatedBytes(string $bytes): bool
    {
        $handle = fopen('php://memory', 'r+b');
        fwrite($handle, $bytes);

        try {
            return self::isAnimatedStream($handle);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Does the file MOVE (or may it), read from its bytes, never from a name or a mime a client sent? The door that keeps an animated picture
     * to those who may have one. The answer leans to "yes" on purpose: any gif (one frame or many), a webp with an animation flag or an
     * ANIM/ANMF chunk, a png with an animation chunk (APNG: acTL, fcTL, fdAT, anywhere before IEND), an mp4, a format a feature registered
     * (svga and the like), an svg that carries an animation, and anything this class cannot read. Static png/jpeg/bmp/tiff are "no".
     *
     * @param resource $handle seekable read stream positioned anywhere
     */
    public static function isAnimatedStream($handle): bool
    {
        rewind($handle);
        $head = (string) fread($handle, 16);
        if (strlen($head) < 8) {
            return true;
        }

        if (str_starts_with($head, 'GIF87a') || str_starts_with($head, 'GIF89a')) {
            return true;
        }
        if (str_starts_with($head, "\x89PNG\r\n\x1a\n")) {
            return self::pngHasAnimationChunk($handle);
        }
        if (str_starts_with($head, "\xFF\xD8\xFF") || str_starts_with($head, 'BM')
            || str_starts_with($head, "II*\x00") || str_starts_with($head, "MM\x00*")) {
            return false;
        }
        if (str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP') {
            return self::webpHasAnimation($handle);
        }

        // what is left: svg (an image that may carry an animation), mp4, a registered animation format, or nothing known
        if (self::detectStream($handle, true) === self::IMAGE) {
            rewind($handle);

            return preg_match('/<\s*(?:[\w.-]+:)?(animate|animateTransform|animateMotion|set)\b|@keyframes|animation\s*:|animation-name/i', (string) fread($handle, 2097152)) === 1;
        }

        return true;
    }

    /** @param resource $handle */
    private static function pngHasAnimationChunk($handle): bool
    {
        fseek($handle, 8);
        for ($i = 0; $i < 20000; $i++) {
            $header = (string) fread($handle, 8);
            if (strlen($header) < 8) {
                return false;
            }
            $type = substr($header, 4, 4);
            if ($type === 'acTL' || $type === 'fcTL' || $type === 'fdAT') {
                return true;
            }
            if ($type === 'IEND') {
                return false;
            }
            $length = unpack('N', substr($header, 0, 4))[1];
            if (fseek($handle, $length + 4, SEEK_CUR) !== 0) {
                return false;
            }
        }

        return true;
    }

    /** @param resource $handle */
    private static function webpHasAnimation($handle): bool
    {
        fseek($handle, 12);
        for ($i = 0; $i < 20000; $i++) {
            $header = (string) fread($handle, 8);
            if (strlen($header) < 8) {
                return false;
            }
            $type = substr($header, 0, 4);
            $size = unpack('V', substr($header, 4, 4))[1];
            if ($type === 'ANIM' || $type === 'ANMF') {
                return true;
            }
            if ($type === 'VP8X') {
                $flags = (string) fread($handle, 1);
                if ($flags !== '' && (ord($flags) & 0x02) !== 0) {
                    return true;
                }
                fseek($handle, -1, SEEK_CUR);
            }
            if (fseek($handle, $size + ($size & 1), SEEK_CUR) !== 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * The first box is an ftyp of sane size with a printable four-character brand: four arbitrary bytes followed
     * by the letters ftyp is not enough to call a file a video.
     *
     * @param string $head the first 16 bytes
     */
    private static function ftypLooksReal(string $head): bool
    {
        if (strlen($head) < 12) {
            return false;
        }
        $size = unpack('N', substr($head, 0, 4))[1];

        return $size >= 12 && $size <= 4096 && preg_match('/\A[\x20-\x7E]{4}\z/', substr($head, 8, 4)) === 1;
    }

    /**
     * @param resource $handle positioned anywhere; RIFF/WEBP already confirmed
     */
    private static function webpIsAnimated($handle): bool
    {
        rewind($handle);
        $chunk = (string) fread($handle, 4096);

        // VP8X extended header: byte 20 carries the feature flags; bit 1
        // (0x02) is the Animation flag per the WebP container spec.
        if (substr($chunk, 12, 4) === 'VP8X' && strlen($chunk) > 20) {
            return (ord($chunk[20]) & 0x02) !== 0;
        }

        // Simple lossy/lossless webp has no VP8X header and cannot animate,
        // but scan for an ANIM chunk defensively.
        return str_contains($chunk, 'ANIM');
    }

    /** Human label shown under the file input ("File format: …"). */
    public static function label(?string $type): string
    {
        return match ($type) {
            self::MP4 => 'MP4',
            self::WEBP => 'WebP (animated)',
            self::IMAGE => __('image:(jpeg,png,jpg,svg,etc)'),
            default => ($type === null ? null : MediaFormats::labelOf($type)) ?? __('unknown'),
        };
    }
}
