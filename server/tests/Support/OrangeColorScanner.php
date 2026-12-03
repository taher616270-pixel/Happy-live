<?php

namespace Tests\Support;

/**
 * Finds orange in panel CSS in ANY spelling: #rgb / #rrggbb / #rrggbbaa, rgb()/rgba() (comma or space syntax), hsl()/hsla(),
 * and the keywords orange / darkorange / orangered / coral-ish are judged by hue like everything else.
 *
 * "Orange" = hue 14..46 degrees, saturation >= 0.6, lightness 0.30..0.72. That covers #FF9428, #ff9a2a, #f39c12, #e67e22,
 * #fd7e14, rgb(255,148,40), hsl(30 100% 55%) and the keyword `orange`, and leaves the semantic amber/red tokens alone only
 * because those are written as var(--warning) / var(--danger), not as a literal.
 */
final class OrangeColorScanner
{
    private const NAMED = ['orange' => [255, 165, 0], 'darkorange' => [255, 140, 0], 'orangered' => [255, 69, 0], 'sandybrown' => [244, 164, 96], 'peru' => [205, 133, 63]];

    /** @return array{h: float, s: float, l: float} */
    private static function hsl(float $r, float $g, float $b): array
    {
        [$r, $g, $b] = [$r / 255, $g / 255, $b / 255];
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        $h = 0.0;
        $s = 0.0;
        if ($max !== $min) {
            $d = $max - $min;
            $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
            $h = match (true) {
                $max === $r => ($g - $b) / $d + ($g < $b ? 6 : 0),
                $max === $g => ($b - $r) / $d + 2,
                default => ($r - $g) / $d + 4,
            } * 60;
        }

        return ['h' => $h, 's' => $s, 'l' => $l];
    }

    public static function isOrange(float $r, float $g, float $b): bool
    {
        $x = self::hsl($r, $g, $b);

        return $x['h'] >= 14 && $x['h'] <= 46 && $x['s'] >= 0.6 && $x['l'] >= 0.30 && $x['l'] <= 0.72;
    }

    /** @return list<string> every orange colour literal found in $css */
    public static function find(string $css): array
    {
        $css = preg_replace('#/\*.*?\*/#s', '', $css);
        $css = preg_replace('#\{\{.*?\}\}|\{!!.*?!!\}#s', 'X', $css);
        $hits = [];

        if (preg_match_all('/#([0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{3,4})\b/', $css, $m)) {
            foreach ($m[1] as $hex) {
                if (strlen($hex) <= 4) {
                    $hex = preg_replace('/(.)/', '$1$1', substr($hex, 0, 3));
                }
                if (self::isOrange(hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)))) {
                    $hits[] = '#' . $hex;
                }
            }
        }
        if (preg_match_all('/\brgba?\(\s*(\d+(?:\.\d+)?)\s*[, ]\s*(\d+(?:\.\d+)?)\s*[, ]\s*(\d+(?:\.\d+)?)/i', $css, $m, PREG_SET_ORDER)) {
            foreach ($m as $c) {
                if (self::isOrange((float) $c[1], (float) $c[2], (float) $c[3])) {
                    $hits[] = $c[0] . ')';
                }
            }
        }
        if (preg_match_all('/\bhsla?\(\s*(-?\d+(?:\.\d+)?)(?:deg)?\s*[, ]\s*(\d+(?:\.\d+)?)%\s*[, ]\s*(\d+(?:\.\d+)?)%/i', $css, $m, PREG_SET_ORDER)) {
            foreach ($m as $c) {
                $h = fmod(fmod((float) $c[1], 360) + 360, 360);
                $s = (float) $c[2] / 100;
                $l = (float) $c[3] / 100;
                if ($h >= 14 && $h <= 46 && $s >= 0.6 && $l >= 0.30 && $l <= 0.72) {
                    $hits[] = $c[0] . ')';
                }
            }
        }
        foreach (self::NAMED as $name => $rgb) {
            if (preg_match_all('/(?<![\w-])' . $name . '(?![\w-])(?=$|[\s;,)}!])/i', $css, $m) && self::isOrange(...$rgb)) {
                array_push($hits, ...array_fill(0, count($m[0]), $name));
            }
        }

        return $hits;
    }

    /** @return array<string, int> file => orange literals, over the panel's CSS (Blade views, public/css, panel controllers' CSS strings) */
    public static function measure(): array
    {
        $root = dirname(__DIR__, 2);
        $out = [];
        foreach (['resources/views', 'app', 'public/css'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $name = $f->getFilename();
                if (!str_ends_with($name, '.blade.php') && !str_ends_with($name, '.css') && !str_ends_with($name, 'Controller.php')) {
                    continue;
                }
                $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($root))), '/');
                $n = count(self::find((string) file_get_contents($f->getPathname())));
                if ($n > 0) {
                    $out[$rel] = $n;
                }
            }
        }
        ksort($out);

        return $out;
    }
}
