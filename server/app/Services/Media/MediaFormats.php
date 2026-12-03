<?php

namespace App\Services\Media;

/**
 * The media formats a feature adds to the ones the base knows (images, plain mp4, animated webp).
 *
 * MediaTypeDetector names only what the base itself serves. A feature that owns another file format registers it here, from
 * its provider: a content detector (run after the image and webp signatures, before mp4), a refiner of the mp4 family (the
 * feature may tell one kind of mp4 from another), and for each type it can return the extension a file is stored under and
 * the mime the panel-side Uploads::store answers. With nothing registered the base accepts exactly images, mp4 and webp.
 */
final class MediaFormats
{
    /** Where a type sits in the "Allowed: ..." sentence: images, then the registered kinds, then mp4, webp. */
    public const RANK_BEFORE_MP4 = 10;
    public const RANK_AFTER_WEBP = 50;

    /** @var list<callable(string, resource, bool): (string|null|false)> */
    private static array $detectors = [];

    /** @var list<callable(resource): ?string> */
    private static array $mp4Refiners = [];

    /** @var array<string, array{extension: string, mime: string, label: string, rank: int, upload_only: bool}> */
    private static array $types = [];

    /**
     * A content detector. Called with the first bytes, the seekable handle and the allow-archives flag; answers the type,
     * null when the bytes are claimed but are not a file the feature accepts, or false when they are not its format at all.
     *
     * @param callable(string, resource, bool): (string|null|false) $detector
     */
    public static function detector(callable $detector): void
    {
        self::$detectors[] = $detector;
    }

    /** @param callable(resource): ?string $refiner answers a more precise type for an mp4 file, or null for a plain mp4 */
    public static function mp4Refiner(callable $refiner): void
    {
        self::$mp4Refiners[] = $refiner;
    }

    /**
     * @param string $extension the extension the stored file gets
     * @param string $mime      what Uploads::store answers for this type
     * @param string $label     the name shown under a file input ("File format: ...")
     * @param bool   $uploadOnly true for a mime only the panel-side Uploads::store detects (not presignable)
     */
    public static function type(string $type, string $extension, string $mime, string $label, int $rank, bool $uploadOnly = false): void
    {
        self::$types[$type] = ['extension' => $extension, 'mime' => $mime, 'label' => $label, 'rank' => $rank, 'upload_only' => $uploadOnly];
    }

    /** @param resource $handle */
    public static function detect(string $head, $handle, bool $allowArchives): string|null|false
    {
        foreach (self::$detectors as $detector) {
            $result = $detector($head, $handle, $allowArchives);
            if ($result !== false) {
                return $result;
            }
        }

        return false;
    }

    /** @param resource $handle */
    public static function refineMp4($handle): ?string
    {
        foreach (self::$mp4Refiners as $refiner) {
            $type = $refiner($handle);
            if ($type !== null) {
                return $type;
            }
        }

        return null;
    }

    public static function extensionOf(string $type): ?string
    {
        return self::$types[$type]['extension'] ?? null;
    }

    public static function mimeOf(string $type): ?string
    {
        return self::$types[$type]['mime'] ?? null;
    }

    public static function labelOf(string $type): ?string
    {
        return self::$types[$type]['label'] ?? null;
    }

    /** @return array<string, string> mime => extension of the registered types only the panel-side upload detects */
    public static function uploadOnlyMimes(): array
    {
        $out = [];
        foreach (self::$types as $t) {
            if ($t['upload_only']) {
                $out[$t['mime']] = $t['extension'];
            }
        }

        return $out;
    }

    /** The English sentence the panel answers for a file it does not accept (it is also the translation key). */
    public static function refusal(): string
    {
        $names = [0 => ['images'], 20 => ['mp4'], 30 => ['webp']];
        foreach (self::$types as $type => $t) {
            $names[$t['rank']][] = (string) $type;
        }
        ksort($names);

        return 'Invalid file type. Allowed: ' . implode(', ', array_merge(...array_values($names)));
    }

    public static function flush(): void
    {
        self::$detectors = [];
        self::$mp4Refiners = [];
        self::$types = [];
    }
}
