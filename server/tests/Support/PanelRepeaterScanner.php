<?php

namespace Tests\Support;

/**
 * Counts, per file, the places a panel page builds its OWN "many rows" list instead of using <x-panel.repeater> (owner, 2026-11-13: one
 * way for the whole kit, not one per page):
 *  - an add-row function or variable in script: `function addRow(`, `function addLevel(`, `function addField(`, `function addSection(`, `const addRow =`
 *  - the placeholder a page clones a row template by: `__INDEX__`
 *  - a constant of blank rows a controller appends to a form: `BLANK_FIELDS = 3`, `BLANK_ROWS`...
 *
 * The component itself (resources/views/components/panel/repeater*.blade.php) and its block of public/js/panel-kit.js
 * (between "<x-panel.repeater>" and "end repeater") are the one place these belong. Standalone: tests/Support/panel_repeater_baseline.php uses it.
 */
final class PanelRepeaterScanner
{
    private const OWN = ['resources/views/components/panel/repeater.blade.php', 'resources/views/components/panel/repeater-row.blade.php'];

    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return list<string> repo-relative, forward slashes, sorted */
    public static function files(string $root): array
    {
        $found = [];
        $root = str_replace('\\', '/', $root);
        foreach (['resources/views' => ['.blade.php'], 'app' => ['.php'], 'Modules' => ['.blade.php', '.php', '.js'], 'public/js' => ['.js']] as $dir => $suffixes) {
            if (! is_dir($root . '/' . $dir)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $rel = substr(str_replace('\\', '/', $file->getPathname()), strlen($root) + 1);
                if (preg_match('#(^|/)(Tests?|tests|vendor|node_modules|database)/#', $rel) || str_ends_with($rel, '.min.js') || in_array($rel, self::OWN, true)) {
                    continue;
                }
                foreach ($suffixes as $suffix) {
                    if (str_ends_with($rel, $suffix)) {
                        $found[] = $rel;
                        break;
                    }
                }
            }
        }
        sort($found);

        return $found;
    }

    public const BLOCK_START = '/* ---- <x-panel.repeater>';

    public const BLOCK_END = '/* end repeater */';

    /** the exempt block is one short stretch: more than this and it is not the component's script any more */
    public const BLOCK_MAX = 9000;

    /**
     * The one block of panel-kit.js that is the component. Its markers must each appear exactly once, in order, with the block no longer than
     * BLOCK_MAX: otherwise nothing is exempt (and the baseline test fails), so a second or a stretched marker cannot hide a page's own add-row.
     *
     * @return array{0: int, 1: int}|null start offset, end offset (after the end marker)
     */
    public static function ownBlock(string $js): ?array
    {
        if (substr_count($js, self::BLOCK_START) !== 1 || substr_count($js, self::BLOCK_END) !== 1) {
            return null;
        }
        $start = strpos($js, self::BLOCK_START);
        $end = strpos($js, self::BLOCK_END) + strlen(self::BLOCK_END);

        return $end > $start && $end - $start <= self::BLOCK_MAX ? [$start, $end] : null;
    }

    public static function withoutOwnBlock(string $js): string
    {
        $block = self::ownBlock($js);

        return $block === null ? $js : substr($js, 0, $block[0]) . substr($js, $block[1]);
    }

    /**
     * What is above the baseline: a file not in the baseline has a ceiling of ZERO.
     *
     * @param  array<string, int>  $measured
     * @param  array<string, int>  $baseline
     * @return list<string>
     */
    public static function exceeding(array $measured, array $baseline): array
    {
        $over = [];
        foreach ($measured as $file => $count) {
            if ($count > ($baseline[$file] ?? 0)) {
                $over[] = $file . ' has ' . $count . ' (ceiling ' . ($baseline[$file] ?? 0) . ')';
            }
        }

        return $over;
    }

    public static function count(string $source, string $rel = ''): int
    {
        if ($rel === 'public/js/panel-kit.js') {
            $source = self::withoutOwnBlock($source);
        }
        // PHP has its own add...() methods (the form engine's addField($form)): only script and views are looked at for those.
        // Only the names a page gives its own add-row (a cart's addItem is not one): declared (function addRow, addRow = , addRow: , window['addRow'] = )
        $patterns = [
            '/\bconst\s+BLANK_[A-Z_]+\s*=/',
            '/__INDEX__/',
        ];
        if (! str_ends_with($rel, '.php') || str_ends_with($rel, '.blade.php')) {
            $patterns[] = '/\bfunction\s+add(?:Row|Level|Field|Section)\b/';
            $patterns[] = '/\baddRow\s*[:=](?!=)/';
            $patterns[] = '/(?:\b(?:const|let|var)\s+|\bwindow\s*\.\s*)add(?:Level|Field|Section)\s*=(?!=)/';
            $patterns[] = '/\[\s*[\'"]add(?:Row|Level|Field|Section)[\'"]\s*\]\s*=(?!=)/';
        }
        $total = 0;
        foreach ($patterns as $pattern) {
            $total += (int) preg_match_all($pattern, $source);
        }

        return $total;
    }

    /** @return array<string, int> path => sites (zeros left out) */
    public static function measure(?string $root = null): array
    {
        $root ??= self::root();
        $all = [];
        foreach (self::files($root) as $rel) {
            $n = self::count((string) file_get_contents($root . '/' . $rel), $rel);
            if ($n > 0) {
                $all[$rel] = $n;
            }
        }
        ksort($all);

        return $all;
    }
}
