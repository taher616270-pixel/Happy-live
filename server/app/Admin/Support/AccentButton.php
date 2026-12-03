<?php

declare(strict_types=1);

namespace App\Admin\Support;

use App\Support\PanelTheme;

/**
 * The contrast verdict the colour field shows under a colour that text sits on: the light text when it reaches 4.5:1 (WCAG AA), else the dark text
 * when that does. The two texts are not typed here: they are the palette's (PanelTheme::textOnFill), so they follow Settings > App colors.
 * Pure arithmetic over the two it is given.
 */
final class AccentButton
{
    /**
     * The verdict x-panel.color-field shows under a colour that text sits on: the light text when it reaches 4.5:1, otherwise the dark text when
     * that does, otherwise unreadable. Accepts #RGB and #RRGGBB.
     *
     * @param  array{light: string, dark: string}|null  $texts  the two texts to judge by, #RRGGBB; null = the panel's own (PanelTheme::textOnFill)
     * @return array{light: float, dark: float, on: string|null, text: 'light'|'dark'|null}|null null for a value that is not a colour; `on` is the
     *         text colour that reads (null when neither does) and `text` says which of the two it is
     */
    public static function verdict(string $hex, ?array $texts = null): ?array
    {
        $rgb = self::rgb(self::longHex($hex));
        if ($rgb === null) {
            return null;
        }
        $texts ??= PanelTheme::textOnFill();
        $light = self::contrast($rgb, self::text($texts['light']));
        $dark = self::contrast($rgb, self::text($texts['dark']));
        $text = $light >= 4.5 ? 'light' : ($dark >= 4.5 ? 'dark' : null);   // decided on the exact ratio: 4.48 does not pass as "4.5"

        return ['light' => floor($light * 10) / 10, 'dark' => floor($dark * 10) / 10, 'on' => $text === null ? null : $texts[$text], 'text' => $text];
    }

    /** True when the value is a colour the field accepts: #RGB or #RRGGBB. */
    public static function isColour(string $hex): bool
    {
        return self::rgb(self::longHex($hex)) !== null;
    }

    /** The WCAG contrast ratio of two colours (#RGB or #RRGGBB); null when either is not a colour. */
    public static function ratio(string $a, string $b): ?float
    {
        $rgbA = self::rgb(self::longHex($a));
        $rgbB = self::rgb(self::longHex($b));

        return $rgbA === null || $rgbB === null ? null : self::contrast($rgbA, $rgbB);
    }

    /** #RGB written as #RRGGBB; anything else is returned as it is. */
    public static function longHex(string $hex): string
    {
        return preg_match('/^#([0-9a-fA-F])([0-9a-fA-F])([0-9a-fA-F])$/', trim($hex), $m) ? strtolower("#{$m[1]}{$m[1]}{$m[2]}{$m[2]}{$m[3]}{$m[3]}") : trim($hex);
    }

    /** @return array{0: int, 1: int, 2: int} the text colour a caller gave; it must be a colour */
    private static function text(string $hex): array
    {
        return self::rgb(self::longHex($hex)) ?? throw new \InvalidArgumentException("The text colour must be #RGB or #RRGGBB, got [{$hex}]");
    }

    /** @return array{0: int, 1: int, 2: int}|null */
    private static function rgb(string $hex): ?array
    {
        if (! preg_match('/^#([0-9a-fA-F]{6})$/', $hex, $m)) {
            return null;
        }

        return [hexdec(substr($m[1], 0, 2)), hexdec(substr($m[1], 2, 2)), hexdec(substr($m[1], 4, 2))];
    }

    /** WCAG relative luminance. @param array{0: int, 1: int, 2: int} $rgb */
    private static function luminance(array $rgb): float
    {
        $lin = array_map(function (int $c): float {
            $v = $c / 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
    }

    /** @param array{0: int, 1: int, 2: int} $a @param array{0: int, 1: int, 2: int} $b */
    private static function contrast(array $a, array $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }
}
