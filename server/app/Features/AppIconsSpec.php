<?php

declare(strict_types=1);

namespace App\Features;

/**
 * slots.app_icons: the pictures of a feature inside the app that the admin may swap from the panel (Settings > App icons). The picture that
 * ships inside the app is the default; a file the admin uploads is shown instead, and "reset" brings the default back.
 *
 * Each item: {key, label_key, surface, default?, asset?, tint, states?, formats, max_kb?, size?, rtl_flip?, order?}
 *  - key        "<slug>.<surface>.<name>[.<state>]": lowercase letters, digits and _ in 3 or 4 parts, the first part is the feature's slug
 *  - label_key  a translation key of the feature ("<slug>::...") naming the icon in the panel
 *  - surface    the place of the app that draws it (nav, header, menu, home, app, ...): a lowercase word, the second part of the key
 *  - default    the file under public/ the panel shows as the current picture, published with FeatureAssets from Resources/public (app-icons/<slug>/...)
 *  - asset      the file bundled in the app (its path in the app repo): the contract tests compare its hash with `default`
 *  - tint       "none": a coloured picture the app never tints; "mono": a one-colour shape the app paints in the colour of the place
 *  - formats    webp, png, or svg (svg only with tint mono)
 *  - max_kb     the largest file taken (1..256, default 64; an svg 24)
 *  - size       the reference side in pixels of the square picture (96..512, default 192); with `ratio` it is the reference width (96..MAX_WIDTH_CAP)
 *  - ratio      [w, h] whole positive numbers between 1:8 and 8:1: the picture is w:h (within 1%) instead of a square; only webp and png (no svg).
 *               The widest picture it allows (max_width, and `size`) has at most MAX_PIXELS pixels: a 4096 x 4096 file is 64 MB once a phone opens it
 *  - min_width, max_width  with `ratio` only: the width in pixels a file may have (default 96..512, the cap is MAX_WIDTH_CAP)
 *  - hidden_in_base  true: the icon is kept and told to the app like any other, but Settings > App icons does not list it (the feature draws it on its own page)
 *  - row        a translation key of the feature ("<slug>::...") titling a row: the icons that name the same row are drawn in one row, by `order`
 *  - rtl_flip   true: a directional picture (an arrow) the app mirrors in a right-to-left language
 */
final class AppIconsSpec
{
    public const KEY = '/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*){2,3}$/D';

    public const TINTS = ['none', 'mono'];

    public const FORMATS = ['webp', 'png', 'svg'];

    public const MAX_KB_CAP = 256;

    public const MAX_ITEMS = 40;

    /** the widest picture a ratio icon may allow */
    public const MAX_WIDTH_CAP = 4096;

    /** the most pixels a picture of a ratio icon may have (4M: 16 MB opened as 32-bit bitmap) */
    public const MAX_PIXELS = 4_000_000;

    /** the longest side over the shortest a ratio may state */
    public const MAX_RATIO_SKEW = 8;

    /** @return list<array{code:string,path:string,message:string}> */
    public static function problems(mixed $value, string $slug, ?string $modulePath = null): array
    {
        $v = [];
        if (! is_array($value) || ($value !== [] && ! array_is_list($value))) {
            return [self::v('slots.app_icons', 'app_icons must be a list')];
        }
        if (count($value) > self::MAX_ITEMS) {
            $v[] = self::v('slots.app_icons', 'at most ' . self::MAX_ITEMS . ' icons per feature');
        }
        $seen = [];
        foreach ($value as $i => $item) {
            $p = "slots.app_icons.{$i}";
            if (! is_array($item)) {
                $v[] = self::v($p, 'each icon must be an object');
                continue;
            }
            $key = $item['key'] ?? null;
            if (! is_string($key) || preg_match(self::KEY, $key) !== 1) {
                $v[] = self::v("{$p}.key", 'key must be <slug>.<surface>.<name>[.<state>] in lowercase letters, digits and _');
            } else {
                if (explode('.', $key)[0] !== $slug) {
                    $v[] = self::v("{$p}.key", "key '{$key}' must start with '{$slug}.'");
                }
                if (isset($seen[$key])) {
                    $v[] = self::v("{$p}.key", "key '{$key}' appears twice");
                }
                $seen[$key] = true;
                if (is_string($item['surface'] ?? null) && explode('.', $key)[1] !== $item['surface']) {
                    $v[] = self::v("{$p}.surface", 'surface must be the second part of the key');
                }
            }
            if (! is_string($item['surface'] ?? null) || preg_match('/^[a-z][a-z0-9_]*$/D', $item['surface']) !== 1) {
                $v[] = self::v("{$p}.surface", 'surface must be a lowercase word');
            }
            if (! is_string($item['label_key'] ?? null) || ! str_starts_with($item['label_key'], $slug . '::')) {
                $v[] = self::v("{$p}.label_key", "label_key must be a translation key like '{$slug}::...'");
            }
            $tint = $item['tint'] ?? null;
            if (! in_array($tint, self::TINTS, true)) {
                $v[] = self::v("{$p}.tint", 'tint must be none or mono');
            }
            $formats = $item['formats'] ?? null;
            if (! is_array($formats) || $formats === [] || array_diff($formats, self::FORMATS) !== []) {
                $v[] = self::v("{$p}.formats", 'formats must be a non-empty list of webp, png, svg');
            } elseif (in_array('svg', $formats, true) && $tint !== 'mono') {
                $v[] = self::v("{$p}.formats", 'svg is taken only for a mono icon');
            }
            if (isset($item['max_kb']) && (! is_int($item['max_kb']) || $item['max_kb'] < 1 || $item['max_kb'] > self::MAX_KB_CAP)) {
                $v[] = self::v("{$p}.max_kb", 'max_kb must be 1..' . self::MAX_KB_CAP);
            }
            $sizeCap = array_key_exists('ratio', $item) ? self::MAX_WIDTH_CAP : 512;
            if (isset($item['size']) && (! is_int($item['size']) || $item['size'] < 96 || $item['size'] > $sizeCap)) {
                $v[] = self::v("{$p}.size", 'size must be 96..' . $sizeCap);
            }
            if (array_key_exists('ratio', $item)) {
                $ratio = $item['ratio'];
                if (! is_array($ratio) || count($ratio) !== 2 || ! array_is_list($ratio) || ! is_int($ratio[0]) || ! is_int($ratio[1]) || $ratio[0] < 1 || $ratio[1] < 1) {
                    $v[] = self::v("{$p}.ratio", 'ratio must be [w, h], two whole numbers above 0');
                } else {
                    if (is_array($formats) && array_diff($formats, ['webp', 'png']) !== []) {
                        $v[] = self::v("{$p}.formats", 'an icon with a ratio takes webp and png only');
                    }
                    if ($ratio[0] > self::MAX_RATIO_SKEW * $ratio[1] || $ratio[1] > self::MAX_RATIO_SKEW * $ratio[0]) {
                        $v[] = self::v("{$p}.ratio", 'ratio must be between 1:' . self::MAX_RATIO_SKEW . ' and ' . self::MAX_RATIO_SKEW . ':1');
                    } else {
                        foreach (['max_width' => $item['max_width'] ?? 512, 'size' => $item['size'] ?? 192] as $f => $w) {
                            if (is_int($w) && $w >= 1 && $w <= self::MAX_WIDTH_CAP && $w * (int) ceil($w * $ratio[1] / $ratio[0]) > self::MAX_PIXELS) {
                                $v[] = self::v("{$p}.{$f}", "a {$f} of {$w} with ratio {$ratio[0]}:{$ratio[1]} is more than " . self::MAX_PIXELS . ' pixels');
                            }
                        }
                    }
                }
            }
            if (array_key_exists('hidden_in_base', $item) && ! is_bool($item['hidden_in_base'])) {
                $v[] = self::v("{$p}.hidden_in_base", 'hidden_in_base must be true or false');
            }
            foreach (['min_width', 'max_width'] as $f) {
                if (! array_key_exists($f, $item)) {
                    continue;
                }
                if (! array_key_exists('ratio', $item)) {
                    $v[] = self::v("{$p}.{$f}", "{$f} is allowed only with ratio");
                } elseif (! is_int($item[$f]) || $item[$f] < 1 || $item[$f] > self::MAX_WIDTH_CAP) {
                    $v[] = self::v("{$p}.{$f}", "{$f} must be 1.." . self::MAX_WIDTH_CAP);
                }
            }
            if (is_int($item['min_width'] ?? null) && is_int($item['max_width'] ?? null) && $item['min_width'] > $item['max_width']) {
                $v[] = self::v("{$p}.min_width", 'min_width must not be above max_width');
            }
            if (array_key_exists('row', $item) && (! is_string($item['row']) || ! str_starts_with($item['row'], $slug . '::') || strlen($item['row']) <= strlen($slug) + 2)) {
                $v[] = self::v("{$p}.row", "row must be a translation key like '{$slug}::...'");
            }
            foreach (['default', 'asset'] as $f) {
                if (isset($item[$f]) && (! is_string($item[$f]) || $item[$f] === '' || str_contains($item[$f], '..') || str_starts_with($item[$f], '/') || str_contains($item[$f], chr(92)) || preg_match('/^[A-Za-z]:/', $item[$f]) === 1)) {
                    $v[] = self::v("{$p}.{$f}", "{$f} must be a relative path");
                }
            }
            if (is_string($item['default'] ?? null) && ! str_starts_with($item['default'], "app-icons/{$slug}/")) {
                $v[] = self::v("{$p}.default", "default must be under app-icons/{$slug}/");
            }
            if (is_string($item['default'] ?? null) && $modulePath !== null && ! is_file($modulePath . '/' . FeatureAssets::SOURCE . '/' . $item['default'])) {
                $v[] = self::v("{$p}.default", "the default file is not in {$modulePath}/" . FeatureAssets::SOURCE);
            }
        }

        return $v;
    }

    /** @return array{code:string,path:string,message:string} */
    private static function v(string $path, string $message): array
    {
        return ['code' => 'app_icons', 'path' => $path, 'message' => $message];
    }
}
