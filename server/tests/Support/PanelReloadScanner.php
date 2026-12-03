<?php

namespace Tests\Support;

/**
 * Counts, per file, the places a panel file reloads the whole document from script: `location.reload(...)`
 * (also window./document. prefixed), and the spellings that do the same thing without that word: `location.href = location.href`
 * (and `location = location`), `location.replace(...)` (a full navigation to a URL), `history.go(0)` / `history.go()`,
 * `window['location'].reload()` and `location['reload']()`. Every one of them throws away the page the pjax navigation just kept, so the panel
 * answers a click with a full document (see PanelClickCostTest). The way to refresh a panel page is
 * `$.pjax.reload('#pjax-container')` / `$.admin.reload()`.
 *
 * Comment lines (`//`, `{{-- --}}`, `/* *\/`, `<!-- -->`) are not counted. Standalone (no framework): the baseline
 * script tests/Support/panel_location_reload_baseline.php uses it.
 */
final class PanelReloadScanner
{
    /**
     * The only files allowed to reload the document, with how many times and why. A reload that is the point (the
     * language of the whole page changes, a sign-in changes who the page is for) is not a navigation to avoid.
     * Anything else goes to the per-file ceiling in tests/baselines/panel-location-reload-ratchet.json.
     */
    private const ALLOWED_BASE = [
        'resources/views/panel/login.blade.php' => [1, 'sign-in page: after the locale is posted the page must render in the new language'],
        'resources/views/vendor/multi-language/language-menu.blade.php' => [1, 'locale switch: every string of the page changes language'],
        'resources/views/panel/password.blade.php' => [1, 'sign-in-style page (whole document, no panel layout): after the locale is posted the page must render in the new language'],
        'resources/views/vendor/admin/partials/header.blade.php' => [4, 'preview country/region switch (set and unset): the header selectors and the data scope of the whole panel change, and the header sits outside #pjax-container'],
    ];

    /** the base's own entries */
    public static function allowed(): array
    {
        return self::ALLOWED_BASE;
    }

    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return list<string> repo-relative, forward slashes, sorted */
    public static function files(): array
    {
        $found = [];
        $root = str_replace('\\', '/', self::root());

        $add = function (string $dir, array $suffixes, ?callable $keep = null) use (&$found, $root): void {
            $base = self::root() . '/' . $dir;
            if (! is_dir($base)) {
                return;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $rel = substr(str_replace('\\', '/', $file->getPathname()), strlen($root) + 1);
                foreach ($suffixes as $suffix) {
                    if (str_ends_with($rel, $suffix) && (! $keep || $keep($rel))) {
                        $found[] = $rel;
                    }
                }
            }
        };

        $add('resources/views', ['.blade.php']);
        $add('app/Admin', ['.php']);
        $add('app/ShippingAdmin', ['.php']);
        $add('public/js', ['.js'], fn ($rel) => ! str_ends_with($rel, '.min.js') && $rel !== 'public/js/app.js');

        $found = array_values(array_unique($found));
        sort($found);

        return $found;
    }

    public static function count(string $source): int
    {
        $source = preg_replace(['~\{\{--.*?--\}\}~s', '~<!--.*?-->~s', '~(?<![\w\'"\\\\/*])/\*.*?\*/~s'], '', $source);
        $source = preg_replace('~^\s*(?://|#).*$~m', '', $source);

        $patterns = [
            '/\blocation\s*\.\s*reload\s*\(/',
            // window['location'].reload() / document["location"].reload()
            '/\[\s*[\'"]location[\'"]\s*\]\s*\.\s*reload\s*\(/',
            // location['reload']()
            '/\blocation\s*\[\s*[\'"]reload[\'"]\s*\]\s*\(/',
            // location.href = location.href; location = location; window.location.href = window.location.href
            '/\blocation(?:\s*\.\s*href)?\s*=\s*(?:(?:window|document)\s*\.\s*)?location(?:\s*\.\s*href)?\s*(?=[;\n)}]|$)/',
            // location.replace(url): a full navigation, the document is thrown away just the same
            '/\blocation\s*\.\s*replace\s*\(/',
            // location.reload handed over without calling it: setTimeout(location.reload, 500), p.then(location.reload)
            '/\blocation\s*\.\s*reload\b(?!\s*\()/',
            // location.assign(location.href): the same page again
            '/\blocation\s*\.\s*assign\s*\(\s*(?:(?:window|document)\s*\.\s*)?location(?:\s*\.\s*href)?\s*\)/',
            // history.go(0) and history.go() reload the page
            '/\bhistory\s*\.\s*go\s*\(\s*0?\s*\)/',
        ];

        $total = 0;
        foreach ($patterns as $pattern) {
            $total += preg_match_all($pattern, $source);
        }

        return $total;
    }

    /** @return array<string, int> path => sites (zeros left out) */
    public static function measure(): array
    {
        $all = [];
        foreach (self::files() as $path) {
            $n = self::count((string) file_get_contents(self::root() . '/' . $path));
            if ($n > 0) {
                $all[$path] = $n;
            }
        }
        ksort($all);

        return $all;
    }
}
