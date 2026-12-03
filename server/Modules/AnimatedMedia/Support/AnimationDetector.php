<?php

namespace Modules\AnimatedMedia\Support;

/**
 * Tells the animation formats apart by what is IN the file (magic bytes / container structure), never by the client's name.
 * The base's MediaTypeDetector only knows images, plain mp4 and animated webp; this registers the rest through MediaFormats:
 *
 * - pag (libpag): the ASCII bytes "PAG" then a version byte 1..9 (the sample shipped in app/packages/pag/assets/sample.pag
 *   starts 50 41 47 01 01).
 * - svga  v2: a zlib stream whose first decoded bytes are the protobuf version field (0x0A, length, "2.0"): a bare
 *   zlib header proves nothing and is not enough. v1: a zip whose FIRST entry is movie.spec; a zip is an archive
 *   (it can hold anything), so it is REFUSED unless the caller passes $allowArchives.
 * - mp4 family: walk TOP-LEVEL boxes. A `vapc` box (Tencent VAP opengl metadata) marks a VAP file. Its position varies:
 *   right after `ftyp` on some encoders, after `moov` on others, so the whole box chain is walked (mdat is skipped by
 *   size, never read).
 * - mp4 without `vapc`: legacy "alpha" videos are side-by-side RGB|A frames, so a display width >= 1.9x height (from
 *   moov, trak, tkhd) classifies as alpha; anything else is a plain mp4 (unreadable dimensions = plain mp4).
 */
final class AnimationDetector
{
    /**
     * @param resource $handle seekable read stream
     * @return string|null|false the type, null for claimed-but-refused bytes, false when the bytes are not an animation format
     */
    public static function detect(string $head, $handle, bool $allowArchives): string|null|false
    {
        // --- pag: "PAG" + version byte -----------------------------------
        if (str_starts_with($head, 'PAG') && ord($head[3]) >= 1 && ord($head[3]) <= 9) {
            return AnimatedTypes::PAG;
        }

        // --- svga ----------------------------------------------------------
        // v2: zlib whose decoded start is the protobuf version field. v1: a zip whose first entry is movie.spec.
        if ($head[0] === "\x78" && in_array($head[1], ["\x01", "\x5E", "\x9C", "\xDA"], true)) {
            return self::zlibIsSvga($handle) ? AnimatedTypes::SVGA : null;
        }
        if (str_starts_with($head, "PK\x03\x04")) {
            return $allowArchives && self::zipStartsWithMovieSpec($handle) ? AnimatedTypes::SVGA : null;
        }

        // --- lottie: a JSON document with the keys a Lottie animation always has ---------------------------------------------
        if (str_starts_with(ltrim($head), '{')) {
            return self::isLottie($handle) ? AnimatedTypes::LOTTIE : false;
        }

        return false;
    }

    /**
     * @param resource $handle an mp4 file
     * @return string|null vap or alpha; null for a plain mp4
     */
    public static function refineMp4($handle): ?string
    {
        $moovOffset = null;
        $moovSize = null;
        $hasVapc = false;

        // Walk top-level boxes; mdat is skipped by seeking, never read.
        $offset = 0;
        fseek($handle, 0, SEEK_END);
        $fileSize = ftell($handle);

        while ($offset + 8 <= $fileSize) {
            fseek($handle, $offset);
            $header = (string) fread($handle, 16);
            if (strlen($header) < 8) {
                break;
            }

            $size = unpack('N', substr($header, 0, 4))[1];
            $type = substr($header, 4, 4);

            if ($size === 1) {
                // 64-bit largesize
                $parts = unpack('Nhigh/Nlow', substr($header, 8, 8));
                $size = ($parts['high'] << 32) | $parts['low'];
            } elseif ($size === 0) {
                $size = $fileSize - $offset; // box extends to EOF
            }

            if ($size < 8) {
                break; // corrupt box, stop walking
            }

            if ($type === 'vapc') {
                $hasVapc = true;
            } elseif ($type === 'moov') {
                $moovOffset = $offset;
                $moovSize = $size;
            }

            $offset += $size;
        }

        // some muxers put the vapc config inside the track's sample entry instead of at the top level: look inside moov too
        if (! $hasVapc && $moovOffset !== null && $moovSize !== null && $moovSize <= 32 * 1024 * 1024) {
            fseek($handle, $moovOffset);
            $hasVapc = str_contains((string) fread($handle, $moovSize), 'vapc');
        }

        if ($hasVapc) {
            return AnimatedTypes::VAP;
        }

        // No vapc: side-by-side dimensions mean a legacy alpha video.
        [$width, $height] = self::readTrackDimensions($handle, $moovOffset, $moovSize);
        if ($width !== null && $height !== null && $height > 0 && $width >= $height * 1.9) {
            return AnimatedTypes::ALPHA;
        }

        return null;
    }

    /**
     * Lottie (bodymovin): a JSON object with the frame rate (fr), the in/out frames (ip, op), the size (w, h) and a list of layers.
     * A file over 5MB is not read (it is no gift animation): its bytes are not claimed.
     *
     * @param resource $handle
     */
    private static function isLottie($handle): bool
    {
        $size = (int) (fstat($handle)['size'] ?? 0);
        if ($size < 20 || $size > 5 * 1024 * 1024) {
            return false;
        }
        rewind($handle);
        $doc = json_decode((string) stream_get_contents($handle), true);

        return is_array($doc) && isset($doc['fr'], $doc['ip'], $doc['op'], $doc['w'], $doc['h']) && is_array($doc['layers'] ?? null);
    }

    /**
     * SVGA 2.x: inflate the first chunk and read the protobuf version field (tag 0x0A, length, "<d>.<d>").
     * Any file can start with a zlib header; only a real SVGA decodes to this.
     *
     * @param resource $handle
     */
    private static function zlibIsSvga($handle): bool
    {
        rewind($handle);
        $chunk = (string) fread($handle, 4096);
        $ctx = @inflate_init(ZLIB_ENCODING_DEFLATE);
        if ($ctx === false) {
            return false;
        }
        $out = @inflate_add($ctx, $chunk, ZLIB_SYNC_FLUSH);
        if (! is_string($out) || strlen($out) < 5 || $out[0] !== "\x0A") {
            return false;
        }
        $len = ord($out[1]);

        return $len >= 3 && $len <= 8 && preg_match('/\A\d{1,2}(\.\d{1,2}){1,2}\z/', substr($out, 2, $len)) === 1;
    }

    /**
     * A legacy SVGA 1.x archive: the first local-file header names movie.spec.
     *
     * @param resource $handle
     */
    private static function zipStartsWithMovieSpec($handle): bool
    {
        rewind($handle);
        $h = (string) fread($handle, 30 + 64);
        if (strlen($h) < 30) {
            return false;
        }
        $nameLen = unpack('v', substr($h, 26, 2))[1];

        return $nameLen === strlen('movie.spec') && substr($h, 30, $nameLen) === 'movie.spec';
    }

    /**
     * Extract the max track display dimensions from moov→trak→tkhd
     * (width/height are 16.16 fixed point at tkhd offsets 76/80 for
     * version 0, 88/92 for version 1).
     *
     * @param resource $handle
     * @return array{0: ?float, 1: ?float}
     */
    private static function readTrackDimensions($handle, ?int $moovOffset, ?int $moovSize): array
    {
        if ($moovOffset === null || $moovSize === null || $moovSize > 32 * 1024 * 1024) {
            return [null, null];
        }

        fseek($handle, $moovOffset);
        $moov = (string) fread($handle, $moovSize);
        if (strlen($moov) < 16) {
            return [null, null];
        }

        $maxW = null;
        $maxH = null;

        // tkhd boxes are rare and small — a signature scan inside moov is
        // simpler and safer than a full nested box parser.
        $pos = 0;
        while (($pos = strpos($moov, 'tkhd', $pos)) !== false) {
            $boxStart = $pos - 4; // size precedes the type
            if ($boxStart < 0) {
                $pos += 4;
                continue;
            }

            $version = ord($moov[$pos + 4] ?? "\x00");
            $dimOffset = $boxStart + ($version === 1 ? 96 : 84);

            if ($dimOffset + 8 <= strlen($moov)) {
                $w = unpack('N', substr($moov, $dimOffset, 4))[1] / 65536;
                $h = unpack('N', substr($moov, $dimOffset + 4, 4))[1] / 65536;
                if ($w > 0 && $h > 0) {
                    $maxW = max($maxW ?? 0, $w);
                    $maxH = max($maxH ?? 0, $h);
                }
            }

            $pos += 4;
        }

        return [$maxW, $maxH];
    }
}
