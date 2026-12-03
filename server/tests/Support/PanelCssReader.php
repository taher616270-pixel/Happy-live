<?php

namespace Tests\Support;

use App\Support\PanelPalette;

/**
 * Reads the panel's stylesheets the way a browser does, for a test that needs the colour a rule really paints: the declarations of a rule, and the colour of
 * a value (var() of a token, color-mix() of two colours, a colour with an alpha) worked out from the tokens of a look. A test that reads the rule fails when
 * the rule goes back to a token that does not show (a pill that is 1.05:1 of its bar), not only when a token is missing.
 */
final class PanelCssReader
{
    /** @var array<string, string> path (from the project root) => its text, comments removed */
    private static array $sheets = [];

    public static function sheet(string $path): string
    {
        return self::$sheets[$path] ??= (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path));
    }

    /**
     * The declarations a selector gets in a stylesheet: every flat rule whose selector list has $selector in it, in the order of the file (a later
     * declaration of the same property wins, !important dropped).
     *
     * @return array<string, string> property => value
     */
    public static function declarations(string $path, string $selector): array
    {
        $found = [];
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', self::sheet($path), $rules, PREG_SET_ORDER);
        foreach ($rules as [, $list, $body]) {
            $wanted = array_map(fn (string $s): string => (string) preg_replace('/\s+/', ' ', trim($s)), explode(',', $list));
            if (! in_array($selector, $wanted, true)) {
                continue;
            }
            foreach (explode(';', $body) as $declaration) {
                if (! str_contains($declaration, ':')) {
                    continue;
                }
                [$property, $value] = explode(':', $declaration, 2);
                $found[strtolower(trim($property))] = trim((string) preg_replace('/\s*!important\s*$/i', '', trim($value)));
            }
        }

        return $found;
    }

    /**
     * The tokens the token file works out from the others, for a look: "--accent-soft: color-mix(...)" and the like (the second block is what the dark look
     * changes).
     *
     * @return array<string, string> name => value
     */
    public static function derived(string $look): array
    {
        $css = self::sheet('resources/views/css/theme-token-values.blade.php');
        $blocks = [':root, .light-mode, .dark-mode {'];
        if ($look === 'dark') {
            $blocks[] = 'html.dark-mode, .dark-mode {';
        }
        $out = [];
        foreach ($blocks as $selector) {
            // the first block of the dark selector holds the values (the PHP echo), the last one what the dark look changes
            $start = strrpos($css, $selector);
            if ($start === false) {
                continue;
            }
            $body = substr($css, $start, (int) strpos($css, "\n    }", $start) - $start);
            preg_match_all('/(--[a-z0-9-]+):\s*([^;]+);/', $body, $m, PREG_SET_ORDER);
            foreach ($m as [, $name, $value]) {
                $out[$name] = trim((string) preg_replace('/\s+/', ' ', $value));
            }
        }

        return $out;
    }

    /**
     * The colour of a CSS value in a look, as r, g, b (0-255) and an alpha (0-1); null for anything this does not read.
     *
     * @param  array<string, string>  $tokens   PanelTheme::tokens()[$look]
     * @param  array<string, string>  $derived  self::derived($look)
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    public static function colour(string $value, array $tokens, array $derived): ?array
    {
        $value = trim($value);
        if ($value === 'transparent') {
            return [0.0, 0.0, 0.0, 0.0];
        }
        if (preg_match('/^#([0-9A-Fa-f]{6})([0-9A-Fa-f]{2})?$/', $value, $m)) {
            [$r, $g, $b] = PanelPalette::rgb($m[1]);

            return [(float) $r, (float) $g, (float) $b, isset($m[2]) && $m[2] !== '' ? hexdec($m[2]) / 255 : 1.0];
        }
        if (preg_match('/^var\(\s*(--[a-z0-9-]+)\s*(?:,\s*(.+))?\)$/s', $value, $m)) {
            $next = $tokens[$m[1]] ?? $derived[$m[1]] ?? ($m[2] ?? null);

            return $next === null ? null : self::colour($next, $tokens, $derived);
        }
        if (str_starts_with($value, 'color-mix(') && str_ends_with($value, ')')) {
            $args = self::split(substr($value, strlen('color-mix('), -1));
            if (count($args) !== 3 || ! preg_match('/^in\s+srgb$/', $args[0])) {
                return null;
            }
            $parts = array_map(fn (string $a): array => self::mixArg($a, $tokens, $derived), [$args[1], $args[2]]);
            if (in_array(null, array_map(fn (array $p): ?array => $p[0], $parts), true)) {
                return null;
            }
            [[$c1, $p1], [$c2, $p2]] = $parts;
            $p1 ??= $p2 === null ? 0.5 : 1 - $p2;
            $p2 ??= 1 - $p1;
            $sum = $p1 + $p2;
            [$p1, $p2] = [$p1 / $sum, $p2 / $sum];
            $alpha = $p1 * $c1[3] + $p2 * $c2[3];
            if ($alpha <= 0) {
                return [0.0, 0.0, 0.0, 0.0];
            }
            $channel = fn (int $i): float => ($p1 * $c1[3] * $c1[$i] + $p2 * $c2[3] * $c2[$i]) / $alpha;

            return [$channel(0), $channel(1), $channel(2), $alpha * min(1.0, $sum)];
        }

        return null;
    }

    /** a colour drawn at $alpha over an opaque $surface (#RRGGBB), as #RRGGBB the way the browser rounds it */
    public static function over(array $colour, string $surface): string
    {
        [$sr, $sg, $sb] = PanelPalette::rgb($surface);
        $a = $colour[3];

        return PanelPalette::hex([(int) round($colour[0] * $a + $sr * (1 - $a)), (int) round($colour[1] * $a + $sg * (1 - $a)), (int) round($colour[2] * $a + $sb * (1 - $a))]);
    }

    /** the opaque colour of a value over a surface: its alpha is composited; null when the value is not a colour this reads */
    public static function paint(string $value, array $tokens, array $derived, string $surface): ?string
    {
        $c = self::colour($value, $tokens, $derived);

        return $c === null ? null : self::over($c, $surface);
    }

    /** @return list<string> the comma-separated arguments of a function body, a comma inside a nested function does not split */
    private static function split(string $inside): array
    {
        $parts = [];
        $depth = 0;
        $from = 0;
        for ($i = 0, $n = strlen($inside); $i < $n; $i++) {
            $depth += $inside[$i] === '(' ? 1 : ($inside[$i] === ')' ? -1 : 0);
            if ($inside[$i] === ',' && $depth === 0) {
                $parts[] = trim(substr($inside, $from, $i - $from));
                $from = $i + 1;
            }
        }
        $parts[] = trim(substr($inside, $from));

        return $parts;
    }

    /**
     * One colour of a color-mix() with its share (0-1, null when it has none): "var(--accent) 12%", "var(--accent) var(--pill)", "transparent".
     *
     * @return array{0: array{0: float, 1: float, 2: float, 3: float}|null, 1: float|null}
     */
    private static function mixArg(string $arg, array $tokens, array $derived): array
    {
        $share = null;
        if (preg_match('/^(.*?)\s+(\d+(?:\.\d+)?)%$/s', $arg, $m)) {
            [$arg, $share] = [$m[1], (float) $m[2] / 100];
        } elseif (preg_match('/^(.*\))\s+var\(\s*(--[a-z0-9-]+)\s*\)$/s', $arg, $m) || preg_match('/^(\S+)\s+var\(\s*(--[a-z0-9-]+)\s*\)$/', $arg, $m)) {
            $of = $tokens[$m[2]] ?? $derived[$m[2]] ?? null;
            if ($of !== null && preg_match('/^(\d+(?:\.\d+)?)%$/', trim($of), $p)) {
                [$arg, $share] = [$m[1], (float) $p[1] / 100];
            }
        }

        return [self::colour($arg, $tokens, $derived), $share];
    }
}
