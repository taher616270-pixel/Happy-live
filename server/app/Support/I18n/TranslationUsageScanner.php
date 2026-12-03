<?php

namespace App\Support\I18n;

/**
 * I18N-2: which literal translation keys the code asks for, split by where it asks. Used to put a key in the panel tab, the
 * app tab, or both. It reads literals only (single AND double quoted, so Blade's {{ __("..") }} counts): a key built at runtime
 * is invisible here and ends up "unclassified", which the panel shows with its own filter instead of guessing.
 */
final class TranslationUsageScanner
{
    /** a path (relative, forward slashes) that is panel code; everything else under the scanned roots is API/app code */
    private const PANEL_PATHS = [
        '#^app/Admin/#',
        '#^app/Http/Controllers/Dashboard/#',
        '#^resources/views/#',
        '#^Modules/[^/]+/Resources/views/#',
        '#^Modules/[^/]+/Http/Controllers/(Dashboard|Admin|web|Web|Portal|Panel)/#',
        '#^app/Http/Controllers/(Web|General)/#',
        '#^app/(Selectables)/#',
        '#^Modules/[^/]+/(Screens|Exports|Actions|Presenters)/#',
        '#^Modules/[^/]+/(?!Http/|Resources/|Admin/|Screens/|Tests/|Database/)[A-Z][A-Za-z]*/(Http|Resources|Actions)/#',
        '#^Modules/[^/]+/Admin/#',
    ];

    private const CALL = '/(?:@lang|\btrans_choice|\btrans|\b__|\bLang::get|\bLang::choice)\(\s*(?:(\')((?:\\\\.|[^\'\\\\])*)\'|(")((?:\\\\.|[^"\\\\])*)")/s';

    /**
     * @param  list<string>  $roots  absolute directories to scan
     * @param  string  $base  absolute project root, so panel paths can be matched relatively
     * @return array{panel: array<string, true>, api: array<string, true>}
     */
    public static function scan(array $roots, string $base): array
    {
        $found = ['panel' => [], 'api' => []];
        $base = rtrim(str_replace('\\', '/', $base), '/') . '/';

        foreach ($roots as $root) {
            if (! is_dir($root)) {
                continue;
            }
            $files = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                fn (\SplFileInfo $f) => ! in_array($f->getFilename(), ['vendor', 'node_modules', 'storage', '.git'], true)
            ));

            foreach ($files as $file) {
                if (! $file->isFile() || ! preg_match('/\.(php|blade\.php)$/', $file->getFilename())) {
                    continue;
                }
                $relative = ltrim(str_replace($base, '', str_replace('\\', '/', $file->getPathname())), '/');
                if (preg_match('#(^|/)Tests/#', $relative)) {
                    continue; // a test is not a screen: the keys it names are asked for by the code it tests
                }
                $area = self::isPanel($relative) ? 'panel' : 'api';
                $source = (string) file_get_contents($file->getPathname());

                if (preg_match_all(self::CALL, $source, $m, PREG_SET_ORDER)) {
                    foreach ($m as $hit) {
                        $single = ($hit[1] ?? '') === "'";
                        $literal = $single ? $hit[2] : ($hit[4] ?? '');
                        if (! $single && preg_match('/(?<!\\\\)\$|\{\$/', $literal)) {
                            continue; // interpolated: not a literal key
                        }
                        $literal = stripslashes($literal);
                        if ($literal !== '') {
                            $found[$area][$literal] = true;
                        }
                    }
                }
            }
        }

        return $found;
    }

    private static function isPanel(string $relative): bool
    {
        foreach (self::PANEL_PATHS as $rx) {
            if (preg_match($rx, $relative)) {
                return true;
            }
        }

        return false;
    }
}
