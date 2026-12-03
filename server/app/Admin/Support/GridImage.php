<?php

namespace App\Admin\Support;

/**
 * The one way the panel draws a product's picture.
 *
 * Every product grid used to size its own <img> (30px, 50px, 101x50, 100x100 cover ...), so the same artwork
 * showed cropped or stretched at a different size on each screen. Here the picture keeps its own
 * proportions (object-fit: contain) inside one fixed box; the box and its look live in public/css/panel-kit.css
 * (.pnl-pi). Click opens the full size through the delegated [data-preview-src]
 * handler in public/js/panel-kit.js (a feature's own kind brings its own preview).
 *
 * Every animated kind (video, webp/gif, plain images) carries data-anim + data-autoplay="1":
 * public/js/panel-anim.js plays it by itself, looping, only while it is on screen and within a cap of simultaneous
 * players, so a 69-row grid does not freeze the browser. A feature that owns another animated format registers its
 * kind (extensions and the markup it draws) with GridImage::register(); a file of a kind nobody registered is drawn as an image.
 *
 * Grid columns call GridImage::product(); Blade pages use <x-panel.product-image>, which calls the same method.
 * ProductImageGuardTest fails when a product grid draws its own <img>.
 */
final class GridImage
{
    public const KIND_AUTO = 'auto';
    public const KIND_IMAGE = 'image';
    public const KIND_VIDEO = 'video';

    public const SIZE_MD = 'md';
    public const SIZE_SM = 'sm';
    public const SIZE_LG = 'lg';

    /** @var array<string, callable(string, string, ?string): string> kind => markup(class, escaped url, poster) */
    private static array $renderers = [];

    /** @var array<string, callable(string, string, int, int, int, string): string> extension => inline markup(unique id, escaped url, w, h, radius, fit) */
    private static array $inline = [];

    /** @var array<string, string> extension => kind of the extensions a feature registered */
    private static array $extensions = [];

    /**
     * A feature's animated format: the file extensions that mean `$kind`, and the markup it draws.
     * Without a renderer the extensions join a kind that already draws (a video format: `register('video', ['m4v'])`).
     *
     * @param list<string> $extensions
     * @param (callable(string, string, ?string): string)|null $render markup(class, escaped url, poster)
     * @param (callable(string, string, int, int, int, string): string)|null $inline the same file drawn inside a form or a Blade page: markup(unique id, escaped url, width, height, radius, object-fit)
     */
    public static function register(string $kind, array $extensions, ?callable $render = null, ?callable $inline = null): void
    {
        if ($render !== null) {
            self::$renderers[$kind] = $render;
        }
        foreach ($extensions as $ext) {
            self::$extensions[strtolower($ext)] = $kind;
            if ($inline !== null) {
                self::$inline[strtolower($ext)] = $inline;
            }
        }
    }

    /** the markup a registered format draws inline, or null when no feature registered the extension */
    public static function inline(string $extension, string $uniqueId, string $escapedUrl, int $w, int $h, int $r, string $objectFit): ?string
    {
        $draw = self::$inline[strtolower($extension)] ?? null;

        return $draw === null ? null : $draw($uniqueId, $escapedUrl, $w, $h, $r, $objectFit);
    }

    /** an extension the panel can draw: an image, a video, or a format a feature registered */
    public static function knowsExtension(string $extension): bool
    {
        $ext = strtolower($extension);

        return in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'bmp', 'mp4', 'webm', 'mov'], true) || isset(self::$extensions[$ext]);
    }

    public static function flush(): void
    {
        self::$renderers = [];
        self::$inline = [];
        self::$extensions = [];
    }

    /** @param string|int $id any value that is unique enough per row (kept for callers; the markup no longer needs it) */
    public static function product(?string $url, mixed $id = "", string $kind = self::KIND_AUTO, string $size = self::SIZE_MD, ?string $poster = null): string
    {
        $cls = 'pnl-pi' . match ($size) {
            self::SIZE_SM => ' pnl-pi--sm',
            self::SIZE_LG => ' pnl-pi--lg',
            default => '',
        };
        $url = $url === null ? '' : trim($url);

        if ($url === '') {
            return '<span class="' . $cls . ' pnl-pi--none">&ndash;</span>';
        }

        if ($kind === self::KIND_AUTO) {
            $kind = self::kindOf($url);
        }

        $safe = e($url);

        if ($kind === self::KIND_VIDEO) {
            return '<span class="' . $cls . '" data-anim="video" data-autoplay="1" data-src="' . $safe . '" data-label="' . e(__('Play animation')) . '">'
                . (trim((string) $poster) !== '' ? '<img class="pnl-anim__poster" src="' . e(trim((string) $poster)) . '" alt="" loading="lazy">' : '')
                . '<video muted loop playsinline preload="none"></video></span>';
        }

        if (isset(self::$renderers[$kind])) {
            return (self::$renderers[$kind])($cls, $safe, $poster);
        }

        return '<span class="' . $cls . '" data-preview-src="' . $safe . '" data-anim="image" data-autoplay="1" title="' . e(__('Open full size')) . '">'
            . '<img src="' . $safe . '" alt="" loading="lazy"></span>';
    }

    /** A stored column value: an absolute URL stays as it is, a storage path is resolved against the media disk. */
    public static function productPath(?string $path, mixed $id = '', string $kind = self::KIND_AUTO, string $size = self::SIZE_MD, ?string $poster = null): string
    {
        $path = $path === null ? '' : trim($path);
        $url = $path === '' ? null : (preg_match('#^(https?:)?//#i', $path) === 1 ? $path : getImagePath($path));

        return self::product($url, $id, $kind, $size, $poster);
    }

    public static function kindOf(string $url): string
    {
        $ext = strtolower((string) pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));

        if (isset(self::$extensions[$ext])) {
            return self::$extensions[$ext];
        }

        return match ($ext) {
            'mp4', 'webm', 'mov' => self::KIND_VIDEO,
            default => self::KIND_IMAGE,
        };
    }
}
