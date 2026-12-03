<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Copy-paste meter for the UI code (a feature or add-on with duplication is not shipped).
 * No dependencies, deterministic, same idea as jscpd: lines are normalised (whitespace squeezed, blank lines, comments and
 * one-token lines such as `}` or `</div>` dropped), every run of WINDOW consecutive kept lines is hashed, and a line is "in a clone"
 * when some window through it appears at least twice in the scanned set (same file or another file). A file's clone ratio is
 * cloned lines / kept lines. Two files with the same normalised content are reported as identical.
 * The Dart twin is test/support/clone_scanner.dart in the app: keep the two rules identical.
 */
final class CloneScanner
{
    public const WINDOW = 8;

    private const MIN_LINE = 6;

    /**
     * @param  list<string>  $files  absolute paths
     * @return array{files: array<string, array{kept: int, cloned: int}>, identical: list<list<string>>, pairs: array<string, int>}
     */
    public static function scan(array $files, string $root, int $window = self::WINDOW): array
    {
        $root = rtrim(str_replace(chr(92), '/', $root), '/') . '/';
        $kept = [];
        foreach ($files as $path) {
            $rel = str_replace($root, '', str_replace(chr(92), '/', $path));
            $kept[$rel] = self::normalise((string) file_get_contents($path), $rel);
        }

        $seen = [];
        foreach ($kept as $rel => $lines) {
            $n = count($lines);
            for ($i = 0; $i + $window <= $n; $i++) {
                $h = md5(implode("\n", array_slice($lines, $i, $window)));
                $seen[$h][] = [$rel, $i];
            }
        }

        $out = ['files' => [], 'identical' => [], 'pairs' => []];
        $cloned = [];
        foreach ($seen as $occ) {
            if (count($occ) < 2) {
                continue;
            }
            foreach ($occ as [$rel, $i]) {
                for ($k = $i; $k < $i + $window; $k++) {
                    $cloned[$rel][$k] = true;
                }
            }
            $rels = array_values(array_unique(array_column($occ, 0)));
            sort($rels);
            for ($a = 0; $a < count($rels); $a++) {
                for ($b = $a + 1; $b < count($rels); $b++) {
                    $out['pairs'][$rels[$a] . ' <> ' . $rels[$b]] = ($out['pairs'][$rels[$a] . ' <> ' . $rels[$b]] ?? 0) + 1;
                }
            }
        }
        foreach ($kept as $rel => $lines) {
            $out['files'][$rel] = ['kept' => count($lines), 'cloned' => count($cloned[$rel] ?? [])];
        }
        $byHash = [];
        foreach ($kept as $rel => $lines) {
            if (count($lines) >= $window) {
                $byHash[md5(implode("\n", $lines))][] = $rel;
            }
        }
        foreach ($byHash as $group) {
            if (count($group) > 1) {
                $out['identical'][] = $group;
            }
        }
        arsort($out['pairs']);

        return $out;
    }


    /** @return list<string> the UI code the rule covers: panel views, panel JS/CSS, panel controllers */
    public static function uiFiles(string $root): array
    {
        $root = rtrim(str_replace(chr(92), '/', $root), '/');
        $dirs = ['resources/views', 'public/css', 'public/js', 'app/Admin'];
        $out = [];
        foreach ($dirs as $d) {
            if (! is_dir($root . '/' . $d)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $d, \FilesystemIterator::SKIP_DOTS)) as $f) {
                $p = str_replace(chr(92), '/', $f->getPathname());
                if (preg_match('#\.(php|js|css)$#', $p) && ! preg_match('#(/app\.js$|\.min\.|/vendor/|LICENSE)#', $p)) {
                    $out[(string) realpath($p)] = $p;
                }
            }
        }
        sort($out);

        return array_values($out);
    }

    /** @return list<string> */
    public static function normalise(string $src, string $rel): array
    {
        $isBlade = str_ends_with($rel, '.blade.php');
        $src = (string) preg_replace('~/\*.*?\*/~s', '', $src);
        if ($isBlade) {
            $src = (string) preg_replace('~\{\{--.*?--\}\}|<!--.*?-->~s', '', $src);
        }
        $lines = [];
        foreach (preg_split('~\R~', $src) ?: [] as $l) {
            $l = trim((string) preg_replace('~\s+~', ' ', $l));
            if ($l === '' || str_starts_with($l, '//') || str_starts_with($l, '#') && ! $isBlade || strlen($l) < self::MIN_LINE) {
                continue;
            }
            if (str_starts_with($l, 'use ') || str_starts_with($l, 'namespace ') || str_starts_with($l, '@endsection') || str_starts_with($l, '@endforeach') || str_starts_with($l, '@endif')) {
                continue;
            }
            $lines[] = $l;
        }

        return $lines;
    }

    /** @return array{kept: int, cloned: int, ratio: float} */
    public static function total(array $files): array
    {
        $k = $c = 0;
        foreach ($files as $f) {
            $k += $f['kept'];
            $c += $f['cloned'];
        }

        return ['kept' => $k, 'cloned' => $c, 'ratio' => $k ? round(100 * $c / $k, 1) : 0.0];
    }
}
