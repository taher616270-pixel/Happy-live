<?php

declare(strict_types=1);

namespace App\Admin\Support;

/**
 * Where each piece of the panel UI kit is used (the Kit Library page shows it beside the piece): a scan of the views and of the PHP that draws a
 * view from a string, done at build time (tools/panel-assets/kit-usage.php writes resources/kit-library/usage.json, which is not in the repository; KitLibrary::usage()
 * writes it when it is missing), so the page reads a file and scans nothing.
 *
 * A component is used where a file writes <x-panel.NAME or <x-panel::NAME; a pattern (a class pair the kit draws without a component) where a file
 * writes its class. A "screen" is the file: a view of the base is named by its path under resources/views, a feature's by its path under Modules/.
 * The kit's own files (components/panel, the library page, the catalogue) do not count as a use, except one component drawing another.
 */
final class KitUsage
{
    /** the files of the page and of the catalogue: describing a piece is not using it */
    private const NOT_A_USE = ['resources/views/admin/kit_library', 'resources/kit-library/'];

    /**
     * @param  array<string, string>  $classes  entry key => regex of the class(es) a pattern writes (entries that are not components)
     * @return array<string, array{count: int, screens: list<string>}>
     */
    public static function scan(string $root, array $components, array $classes = []): array
    {
        $files = self::files($root);
        $out = [];

        foreach ($components as $name) {
            $out[$name] = ['count' => 0, 'screens' => []];
        }
        foreach ($classes as $key => $_) {
            $out[$key] = ['count' => 0, 'screens' => []];
        }

        foreach ($files as $rel => $src) {
            foreach ($components as $name) {
                if (preg_match('/<x-panel(?:\.|::)' . preg_quote($name, '/') . '(?![\w-])/', $src) === 1 && ! self::isItself($rel, $name)) {
                    $out[$name]['screens'][] = $rel;
                }
            }
            foreach ($classes as $key => $pattern) {
                if (preg_match($pattern, $src) === 1) {
                    $out[$key]['screens'][] = $rel;
                }
            }
        }

        foreach ($out as $key => $row) {
            sort($row['screens']);
            $out[$key] = ['count' => count($row['screens']), 'screens' => $row['screens']];
        }
        ksort($out);

        return $out;
    }

    /** @return array<string, string> relative path => contents, for every view of the base and of the features and the PHP that renders a view from a string */
    private static function files(string $root): array
    {
        $found = [];
        foreach (['resources/views', 'Modules', 'app'] as $dir) {
            if (! is_dir($root . '/' . $dir)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $name = $file->getFilename();
                $path = str_replace(DIRECTORY_SEPARATOR, '/', $file->getPathname());
                $rel = ltrim(substr($path, strlen(str_replace(DIRECTORY_SEPARATOR, '/', $root))), '/');
                if (str_contains($rel, '/vendor/') && ! str_starts_with($rel, 'resources/views/vendor/admin/')) {
                    continue;
                }
                $isBlade = str_ends_with($name, '.blade.php');
                $isPhp = str_ends_with($name, '.php') && ! $isBlade && ! str_starts_with($rel, 'resources/');
                if (! $isBlade && ! $isPhp) {
                    continue;
                }
                foreach (self::NOT_A_USE as $skip) {
                    if (str_starts_with($rel, $skip)) {
                        continue 2;
                    }
                }
                $src = (string) file_get_contents($path);
                if ($isPhp && ! str_contains($src, '<x-panel')) {
                    continue;
                }
                $found[$rel] = preg_replace('/\{\{--.*?--\}\}/s', '', $src) ?? $src;
            }
        }
        ksort($found);

        return $found;
    }

    private static function isItself(string $rel, string $name): bool
    {
        return $rel === 'resources/views/components/panel/' . $name . '.blade.php';
    }
}
