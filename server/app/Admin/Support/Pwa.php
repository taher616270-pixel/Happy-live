<?php

declare(strict_types=1);

namespace App\Admin\Support;

/**
 * The panel as an installable app (PWA): the web manifest read from the brand settings (name, logo, colours) and the two square icons it points at.
 * Nothing private is in the manifest, so it is public; the service worker (public/pwa-sw.js) caches nothing: a panel page or any data of an
 * administrator never lands in a browser cache because of it.
 */
final class Pwa
{
    public const SIZES = [192, 512];

    /** a logo bigger than this (bytes or pixels a side) is not resized on a request: the original is served instead */
    private const MAX_BYTES = 5_000_000;

    private const MAX_SIDE = 4096;

    /**
     * @param  string  $name  the brand name
     * @param  string  $startUrl  the panel's home, relative to the host
     * @param  bool  $hasLogo  a logo or favicon is set: the icons are its resized copies (png); else the neutral placeholder (svg, any size)
     * @param  array<string, string>  $icons  size => url of the resized copy
     * @return array<string, mixed>
     */
    public static function manifest(string $name, string $startUrl, bool $hasLogo, array $icons, string $placeholder, string $themeColor, string $backgroundColor, string $lang, string $dir): array
    {
        $name = trim($name) !== '' ? trim($name) : 'App Go';

        $list = [];
        if ($hasLogo) {
            foreach (self::SIZES as $size) {
                $list[] = ['src' => $icons[(string) $size], 'sizes' => $size . 'x' . $size, 'type' => 'image/png', 'purpose' => 'any'];
            }
        } else {
            $list[] = ['src' => $placeholder, 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'];
        }

        return [
            'id' => $startUrl,
            'name' => $name,
            'short_name' => mb_substr($name, 0, 12),
            'start_url' => $startUrl,
            'scope' => rtrim($startUrl, '/'),
            'display' => 'standalone',
            'lang' => $lang,
            'dir' => $dir,
            'theme_color' => $themeColor,
            'background_color' => $backgroundColor,
            'icons' => $list,
        ];
    }

    /**
     * The logo as a square png of one side, the picture inside it as large as it fits and centred, the rest transparent. Null when it cannot be done
     * (an svg, a broken or huge file, no GD): the caller then sends the original.
     */
    public static function square(string $bytes, int $side): ?string
    {
        if (! in_array($side, self::SIZES, true) || strlen($bytes) > self::MAX_BYTES || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $info = @getimagesizefromstring($bytes);
        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE) {
            return null;
        }

        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            return null;
        }

        $scale = min($side / $info[0], $side / $info[1]);
        $width = max(1, (int) round($info[0] * $scale));
        $height = max(1, (int) round($info[1] * $scale));

        $canvas = imagecreatetruecolor($side, $side);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagealphablending($canvas, true);
        imagecopyresampled($canvas, $source, intdiv($side - $width, 2), intdiv($side - $height, 2), 0, 0, $width, $height, $info[0], $info[1]);

        ob_start();
        imagepng($canvas);
        $png = (string) ob_get_clean();

        return $png === '' ? null : $png;
    }
}
