<?php

namespace Tests\Support;

/**
 * Counts, per file, the two things the panel UI audit wants to stop growing:
 *
 *   colors_markup  colour values written into Blade and public/css instead of coming from the theme
 *   colors_php     the same in PHP that prints HTML (controllers, actions, grids)
 *   text_markup    visible English written straight into Blade (text nodes, title/placeholder/alt/aria-label,
 *                  Swal/alert/toastr strings) instead of __('...')
 *   text_php       the same in PHP: labels, titles, headers, toastr messages
 *
 * The rules are regexes, on purpose: cheap, deterministic, and the same code produces the baseline file and
 * checks against it, so the number only has to be consistent, not "true". Whatever they cannot see (text
 * built inside @php, long JS strings) they cannot count either; the audit says so too.
 *
 * Standalone (no framework): tests/Support/panel_ui_baseline.php uses it to write the baseline.
 */
final class PanelUiScanner
{
    /** The theme layer itself defines the colours; counting it would punish the one place they belong. */
    private const THEME_LAYER = [
        'resources/views/css/theme-token-values.blade.php',
        'resources/views/css/theme-tokens.blade.php',
    ];

    private const NAMED = 'white black red green blue yellow orange purple pink gray grey silver gold navy teal cyan magenta maroon lime olive aqua fuchsia brown crimson coral tomato salmon indigo violet orchid khaki lightgray lightgrey darkgray darkgrey lightblue lightgreen darkblue darkred darkgreen whitesmoke gainsboro beige ivory lavender skyblue steelblue royalblue dodgerblue slategray goldenrod';

    /**
     * Pages that are NOT panel chrome and keep a palette of their own: they are counted and
     * ratcheted like every other file (a count can still only go down), but they are listed here with the reason, and the panel
     * figure of the baseline (`totals.colors_markup_panel`) leaves them out. A new file never gets in without a written reason.
     */
    private const OWN_PALETTE_BASE = [
        'resources/views/general/deeplink.blade.php' => 'Public deep-link page (whole document)',
        'resources/views/public/layout.blade.php' => 'Layout of the public text pages (whole document)',
    ];

    /** the base's own entries */
    public static function ownPalette(): array
    {
        return self::OWN_PALETTE_BASE;
    }

    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return list<string> repo-relative paths, forward slashes, sorted */
    public static function files(string $metric): array
    {
        $found = [];

        $add = function (string $dir, string $suffix, ?callable $keep = null) use (&$found): void {
            $base = self::root() . '/' . $dir;
            if (! is_dir($base)) {
                return;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                $rel = substr($path, strlen(str_replace('\\', '/', self::root())) + 1);
                if (str_ends_with($rel, $suffix) && (! $keep || $keep($rel))) {
                    $found[] = $rel;
                }
            }
        };

        $notViews = fn (string $rel) => ! str_contains($rel, '/Tests/') && ! str_contains($rel, 'Resources/views/');

        switch ($metric) {
            case 'colors_markup':
                $add('resources/views', '.blade.php', fn ($rel) => ! in_array($rel, self::THEME_LAYER, true));
                $add('public/css', '.css');
                break;
            case 'text_markup':
                $add('resources/views', '.blade.php');
                break;
            case 'colors_php':
                $add('app/Admin', '.php', $notViews);
                break;
            case 'text_php':
                $add('app/Admin/Controllers', '.php');
                break;
            default:
                throw new \InvalidArgumentException($metric);
        }

        $found = array_values(array_unique($found));
        sort($found);

        return $found;
    }

    public static function count(string $metric, string $source): int
    {
        return match ($metric) {
            'colors_markup', 'colors_php' => self::colors($source),
            'text_markup' => self::markupText($source),
            'text_php' => self::phpText($source),
        };
    }

    /** @return array<string, array<string, int>> metric => path => count (zeros left out) */
    public static function measure(): array
    {
        $all = [];
        foreach (['colors_markup', 'colors_php', 'text_markup', 'text_php'] as $metric) {
            $all[$metric] = [];
            foreach (self::files($metric) as $path) {
                $n = self::count($metric, (string) file_get_contents(self::root() . '/' . $path));
                if ($n > 0) {
                    $all[$metric][$path] = $n;
                }
            }
        }

        return $all;
    }

    private static function colors(string $source): int
    {
        $source = preg_replace(['~/\*.*?\*/~s', '~\{\{--.*?--\}\}~s'], '', $source);

        $decl = '/(?<![\w-])((?:background(?:-color|-image)?|color|border(?:-(?:top|bottom|left|right|color))?|fill|stroke|box-shadow|text-shadow|outline(?:-color)?|caret-color|accent-color|--[\w-]+)\s*:\s*)([^;"\'}\n]+)/';
        $hex = '/#(?:[0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{3,4})\b/';
        $func = '/\b(?:rgba?|hsla?)\(/';
        $named = '/(?<![\w#-])(' . implode('|', explode(' ', self::NAMED)) . ')(?![\w-])/i';

        $total = 0;
        if (preg_match_all($decl, $source, $m, PREG_SET_ORDER)) {
            foreach ($m as $match) {
                if (str_starts_with(trim($match[1]), '--')) {
                    continue;   // a token definition, not a use
                }
                $value = $match[2];
                $total += preg_match_all($hex, $value) + preg_match_all($func, $value) + preg_match_all($named, $value);
            }
        }

        return $total;
    }

    private static function markupText(string $source): int
    {
        $total = 0;

        // Swal / alert / toastr strings live inside <script>; count them before the scripts are cut away.
        $total += preg_match_all('/\b(?:Swal\.fire|alert|toastr\.(?:success|error|info|warning))\(\s*[\'"][A-Z][A-Za-z\']*(?:\s+[A-Za-z\'!?.,-]+)+[\'"]/', $source);

        $plain = preg_replace(['~\{\{--.*?--\}\}~s', '~<!--.*?-->~s', '~<script\b.*?</script>~is', '~<style\b.*?</style>~is'], '', $source);
        $plain = preg_replace('~@php\b.*?@endphp~s', '', $plain);
        $plain = preg_replace(['~\{!!.*?!!\}~s', '~\{\{.*?\}\}~s'], '', $plain);
        $plain = preg_replace('~@\w+(\((?:[^()]++|(?1))*\))?~', '', $plain);

        if (preg_match_all('~>([^<>]+)<~', $plain, $nodes)) {
            foreach ($nodes[1] as $text) {
                if (preg_match('/^[A-Z][a-z]+(?:\s+[A-Za-z][A-Za-z\'-]*)+[.!?:]?$/', trim($text))) {
                    $total++;
                }
            }
        }

        $total += preg_match_all('/\b(?:title|placeholder|alt|aria-label)="[A-Z][A-Za-z\']*(?:\s+[A-Za-z\'-]+)+"/', $plain);

        return $total;
    }

    private static function phpText(string $source): int
    {
        $literal = "'[A-Z][^'\$\\\\]*\\s[^'\$\\\\]*'";

        $patterns = [
            // ->title('Two words') / header / description / label
            '/->(?:title|header|description|label)\(\s*' . $literal . '/',
            // admin_toastr('Message') and toastr-style helpers
            '/\badmin_toastr\(\s*' . $literal . '/',
            // $grid->column('field', 'Label') and the Form/Show/Filter equivalents with a literal label
            '/\$(?:grid|form|show|filter)->\w+\(\s*\'[a-z_.]+\'\s*,\s*' . $literal . '/',
        ];

        $total = 0;
        foreach ($patterns as $pattern) {
            $total += preg_match_all($pattern, $source);
        }

        return $total;
    }
}
