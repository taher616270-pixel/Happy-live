<?php

declare(strict_types=1);

namespace Modules\AnimatedMedia\Support;

use App\Services\Media\MediaFormats;
use App\Services\Media\MediaTypeDetector;
use Illuminate\Http\UploadedFile;

/**
 * The one port a feature uses for the animation kinds of an upload: which kinds there are, which one a file is, and the options of the
 * "animation file type" select. A feature that carries a picture/animation field requires `animated_media` and calls this; it keeps no list
 * of kinds, no detector and no label of its own.
 */
final class AnimatedMedia
{
    public const IMAGE = 'image';

    /** The official kinds, in the order a select shows them. A still picture is `image` here; the value a column stores for it is the caller's ($imageKey). */
    private const KINDS = [
        AnimatedTypes::SVGA,
        AnimatedTypes::VAP,
        AnimatedTypes::ALPHA,
        MediaTypeDetector::MP4,
        AnimatedTypes::PAG,
        AnimatedTypes::LOTTIE,
        self::IMAGE,
    ];

    /** The kinds a select can offer: types() plus an animated webp (a kind only the emoji pipeline stores). */
    private const SELECTABLE = [
        AnimatedTypes::SVGA,
        AnimatedTypes::VAP,
        AnimatedTypes::ALPHA,
        MediaTypeDetector::MP4,
        MediaTypeDetector::WEBP,
        AnimatedTypes::PAG,
        AnimatedTypes::LOTTIE,
        self::IMAGE,
    ];

    /** @return list<string> svga, vap, alpha, mp4, pag, lottie, image */
    public static function types(): array
    {
        return self::KINDS;
    }

    /**
     * What a file IS, told by its bytes (never its name): one of types(), or `webp` for an animated webp (the emoji pipeline's own kind),
     * null when the bytes are no media this panel accepts.
     */
    public static function detect(UploadedFile|string $file, bool $allowArchives = false): ?string
    {
        $type = $file instanceof UploadedFile
            ? MediaTypeDetector::detect($file, $allowArchives)
            : MediaTypeDetector::detectPath($file, $allowArchives);

        return $type === MediaTypeDetector::IMAGE ? self::IMAGE : $type;
    }

    /**
     * The options of an animation-type select, [stored value => label].
     *
     * @param list<string>|null $only   the kinds the field offers (types() entries, or `webp`); null = all of types()
     * @param string            $imageKey the value the column stores for a still picture (`png` for most columns, `image` for the medal and badge pictures)
     * @return array<string, string>
     */
    public static function formOptions(?array $only = null, string $imageKey = MediaTypeDetector::IMAGE): array
    {
        $kinds = $only === null ? self::KINDS : array_values(array_intersect(self::SELECTABLE, $only));

        $options = [];
        foreach ($kinds as $kind) {
            $options[$kind === self::IMAGE ? $imageKey : $kind] = self::label($kind);
        }

        return $options;
    }

    public static function label(string $kind): string
    {
        return $kind === self::IMAGE
            ? __('image:(jpg, jpeg, png,gif, bmp, tiff, svg, webp, mov, avi, wmv, flv, mkv, webm)')
            : __($kind);
    }
    /**
     * The preview of an upload field, one line in any form: the picture, or the animation played in the browser (svga with its web player,
     * vap / alpha / mp4 as a video); a kind with no web player (pag) says so. It also follows the file the admin picks in the field `$field`
     * (the format is detected by the panel's detect endpoint and shown under the preview).
     *
     * @param string      $field the name of the file input to follow
     * @param string|null $url   the stored file, when the row has one
     * @param string|null $type  the stored kind of $url (a column value: svga, vap, alpha, mp4, pag, png, image, webp)
     */
    public static function preview(string $field, ?string $url = null, ?string $type = null): string
    {
        $url = trim((string) $url);
        if ($url !== '' && ! preg_match('~\A(?:https?://|/)[^\s"\'<>]*\z~i', $url)) {
            $url = '';
        }
        $kind = $type === null || $type === '' ? null : ($type === MediaTypeDetector::IMAGE || $type === MediaTypeDetector::WEBP ? self::IMAGE : $type);

        return view('animated_media::preview', [
            'field' => $field,
            'url' => $url,
            'mode' => self::previewMode($kind),
            'label' => $kind === null || $url === '' ? '' : (string) (MediaFormats::labelOf($kind) ?? ($kind === self::IMAGE ? __('Image') : strtoupper($kind))),
            'uid' => bin2hex(random_bytes(4)),
            'endpoint' => function_exists('admin_url') ? admin_url('media-type/detect') : '',
        ])->render();
    }

    /** How a kind is drawn: image, svga, video, or none (no web player: the preview says so). A stored file of no known kind is drawn as a picture. */
    public static function previewMode(?string $kind): string
    {
        return match ($kind) {
            null, self::IMAGE => 'image',
            AnimatedTypes::SVGA => 'svga',
            AnimatedTypes::VAP, AnimatedTypes::ALPHA, MediaTypeDetector::MP4 => 'video',
            default => 'none',
        };
    }}
