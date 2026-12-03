<?php

namespace Tests\Support;

/**
 * Counts, per file, the CSS rules that style a table with a LOCAL class (.sa-table, .am-table, .modern-table,
 * .empty-table, a second .data-table, ...). There is one table in the panel: `.data-table` (and `.empty-table` for its empty
 * state), styled once in resources/views/css/theme-tokens.blade.php (the kit table's own block in resources/views/css/panel-table.blade.php). A page that needs a table uses those classes; a page that
 * wants its own look has to change the one rule set, not add a copy.
 *
 * Not counted: the Bootstrap vocabulary (`table`, `table-striped`, `table-hover`, `table-responsive`, ...) and laravel-admin's
 * own `grid-table` and `table-has-many` (the hasMany form's table); those are the framework's classes, styled centrally too.
 *
 * Standalone (no framework): tests/Support/panel_table_baseline.php uses it to write the baseline.
 */
final class PanelTableScanner
{
    /** The one place the table rules live. */
    public const CENTRAL = 'resources/views/css/theme-tokens.blade.php';

    /** The kit table's block, split out of the theme so standalone documents can include it. */
    public const CENTRAL_TABLE = 'resources/views/css/panel-table.blade.php';

    private const FRAMEWORK = ['table', 'grid-table', 'table-has-many', 'table-striped', 'table-hover', 'table-bordered', 'table-condensed', 'table-responsive', 'table-sm', 'table-dark', 'table-active', 'table-success', 'table-info', 'table-warning', 'table-danger', 'table-primary', 'table-secondary', 'table-light'];

    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return list<string> the table classes a selector list styles that are not the framework's */
    public static function localTableClasses(string $selector): array
    {
        preg_match_all('/\.((?:[A-Za-z0-9]+[_-])*table(?:[_-][A-Za-z0-9]+)*)(?![A-Za-z0-9_-])/', $selector, $m);

        return array_values(array_unique(array_filter($m[1], fn (string $c) => ! in_array($c, self::FRAMEWORK, true))));
    }

    /** @return list<array{line: int, selector: string, classes: list<string>}> */
    public static function rules(string $source): array
    {
        $source = preg_replace('~/\*.*?\*/~s', '', $source) ?? $source;
        $source = preg_replace('/\{\{--.*?--\}\}/s', '', $source) ?? $source;
        $found = [];
        $pending = '';
        $pendingLine = 0;
        foreach (preg_split('/\R/', $source) as $i => $line) {
            $trim = trim(preg_replace('~^(?:<style\b[^>]*>\s*)+|\s*</style>\s*$~i', '', trim($line)));
            if ($trim === '') {
                continue;
            }
            // `selector { declarations }` on one line, or a selector line that ends with `{`, or a selector list line ending with `,`
            if (preg_match('/^([^{};]*?)\s*\{/', $trim, $m) && self::looksLikeSelector($pending . ' ' . $m[1])) {
                $selector = trim($pending . ' ' . $m[1]);
                $classes = self::localTableClasses($selector);
                if ($classes) {
                    $found[] = ['line' => $pendingLine ?: $i + 1, 'selector' => $selector, 'classes' => $classes];
                }
                $pending = '';
                $pendingLine = 0;

                continue;
            }
            if (str_ends_with($trim, ',') && self::looksLikeSelector($pending . ' ' . rtrim($trim, ','))) {
                $pendingLine = $pendingLine ?: $i + 1;
                $pending = trim($pending . ' ' . $trim);

                continue;
            }
            // a selector whose `{` is on the next line
            if (! str_contains($trim, '{') && ! str_contains($trim, '}') && self::looksLikeSelector($pending . ' ' . $trim)) {
                $pendingLine = $pendingLine ?: $i + 1;
                $pending = trim($pending . ' ' . $trim);

                continue;
            }
            // a selector whose `{` is on the next line
            if (! str_contains($trim, '{') && ! str_contains($trim, '}') && self::looksLikeSelector($pending . ' ' . $trim)) {
                $pendingLine = $pendingLine ?: $i + 1;
                $pending = trim($pending . ' ' . $trim);

                continue;
            }
            $pending = '';
            $pendingLine = 0;
        }

        return $found;
    }

    private static function looksLikeSelector(string $text): bool
    {
        $text = trim($text);
        if ($text === '' || preg_match('/(^|[\s(])(function|foreach|if|for|while|else|switch|match|return|new|fn)\b|=>|\$|@php|@if|@foreach|@include|{{|}}|;/', $text)) {
            return false;
        }

        return (bool) preg_match('/^[.#A-Za-z*\[:>+~][\w\s.#>+~:*,()\[\]="\'^|-]*$/', $text);
    }

    /** @return list<string> repo-relative paths, forward slashes, sorted */
    public static function files(): array
    {
        $found = [];
        $base = self::root();
        foreach (['resources/views', 'public/css'] as $dir) {
            $found = array_merge($found, self::walk($base, $dir));
        }
        sort($found);

        return array_values(array_unique($found));
    }

    /** @return list<string> */
    private static function walk(string $base, string $dir): array
    {
        if (! is_dir($base . '/' . $dir)) {
            return [];
        }
        $out = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base . '/' . $dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $rel = substr(str_replace('\\', '/', $file->getPathname()), strlen(str_replace('\\', '/', $base)) + 1);
            if (preg_match('/\.(blade\.php|css)$/', $rel) && ! str_contains($rel, '/vendor/') && $rel !== self::CENTRAL && $rel !== self::CENTRAL_TABLE) {
                $out[] = $rel;
            }
        }

        return $out;
    }

    /** @return array<string, int> file => number of rules that style a local table class (only files with at least one) */
    public static function measure(): array
    {
        $out = [];
        foreach (self::files() as $rel) {
            $n = count(self::rules((string) file_get_contents(self::root() . '/' . $rel)));
            if ($n > 0) {
                $out[$rel] = $n;
            }
        }
        ksort($out);

        return $out;
    }
}
