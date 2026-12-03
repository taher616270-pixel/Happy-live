<?php

namespace Tests\Feature\Regression;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Every ->paginate() / ->simplePaginate() / ->cursorPaginate() in the base code (app/) must be ordered: a page split with
 * no ORDER BY repeats and drops rows between pages (the 2026-09-02 sweep). The guard reads whatever is on disk (no list of files); a feature that wants the same cover adds its own folder to the roots below, and
 * nothing in this test names a feature.
 *
 * A call is ordered when an order call sits in its own fluent chain, or in the chain that built the variable it is called on (same
 * function). A grid ($grid->paginate() in an Encore file) orders by the model's own key and is skipped.
 *
 * A site that is ordered inside a relation defined elsewhere (invisible to a scan of this file) is written as `// order: <why>` on the
 * line of the call or the line before it.
 */
class EveryPaginateIsOrderedTest extends TestCase
{
    private const PAGINATE_METHODS = ['paginate', 'simplePaginate', 'cursorPaginate'];
    private const ORDER_METHODS = ['orderBy', 'orderByDesc', 'orderByRaw', 'latest', 'oldest', 'reorder'];

    /**
     * @return list<array{file: string, line: int, root: ?string}> unordered
     *   ->paginate() call sites found in $file.
     */
    private static function findUnorderedPaginateCalls(string $file): array
    {
        $src = file_get_contents($file);
        if ($src === false || !str_contains($src, 'paginate')) {
            return [];
        }

        $usesEncoreGrid = str_contains($src, 'Encore\\Admin\\Grid');

        $norm = [];
        foreach (token_get_all($src) as $tok) {
            if (is_array($tok)) {
                [$id, $text, $line] = $tok;
                if ($id === T_WHITESPACE || $id === T_COMMENT || $id === T_DOC_COMMENT) {
                    continue;
                }
                $norm[] = ['id' => $id, 'text' => $text, 'line' => $line];
            } else {
                $norm[] = ['id' => null, 'text' => $tok, 'line' => $norm ? end($norm)['line'] : 0];
            }
        }
        $n = count($norm);

        $funcRanges = [];
        for ($i = 0; $i < $n; $i++) {
            if ($norm[$i]['id'] !== T_FUNCTION) {
                continue;
            }
            $bodyStart = null;
            for ($j = $i; $j < $n; $j++) {
                if ($norm[$j]['text'] === '{') { $bodyStart = $j; break; }
                if ($norm[$j]['text'] === ';') { break; }
            }
            if ($bodyStart === null) {
                continue;
            }
            $depth = 0;
            $end = $bodyStart;
            for (; $end < $n; $end++) {
                if ($norm[$end]['text'] === '{') $depth++;
                elseif ($norm[$end]['text'] === '}') { $depth--; if ($depth === 0) break; }
            }
            $funcRanges[] = ['start' => $bodyStart, 'end' => $end];
        }

        $findChainRoot = function (int $arrowIdx) use ($norm): array {
            $i = $arrowIdx - 1;
            $rootText = null;
            $methods = [];
            while ($i >= 0) {
                $t = $norm[$i];
                if ($t['text'] === ')' || $t['text'] === ']') {
                    $close = $t['text'];
                    $open = $close === ')' ? '(' : '[';
                    $depth = 1;
                    $i--;
                    while ($i >= 0 && $depth > 0) {
                        if ($norm[$i]['text'] === $close) $depth++;
                        elseif ($norm[$i]['text'] === $open) $depth--;
                        $i--;
                    }
                    continue;
                }
                if ($t['id'] === T_STRING || $t['id'] === T_VARIABLE) {
                    $rootText = $t['text'];
                    $i--;
                    if ($i >= 0 && $norm[$i]['text'] === '->') { $methods[] = $rootText; $i--; continue; }
                    if ($i >= 0 && $norm[$i]['id'] === T_DOUBLE_COLON) { $methods[] = $rootText; $i--; continue; }
                    break;
                }
                break;
            }
            return ['text' => $rootText, 'methods' => $methods];
        };

        $results = [];
        for ($i = 0; $i < $n; $i++) {
            if ($norm[$i]['id'] !== T_STRING || !in_array($norm[$i]['text'], self::PAGINATE_METHODS, true)) {
                continue;
            }
            if ($i === 0 || $norm[$i - 1]['text'] !== '->') {
                continue;
            }
            if (!isset($norm[$i + 1]) || $norm[$i + 1]['text'] !== '(') {
                continue;
            }

            $arrowIdx = $i - 1;
            $chain = $findChainRoot($arrowIdx);
            $rootText = $chain['text'];

            if ($usesEncoreGrid && $rootText === '$grid') {
                continue;
            }

            $isVariableRoot = $rootText !== null && $rootText[0] === '$';
            $hasOrder = false;

            // An order call anywhere in the immediate fluent chain counts
            // regardless of root kind: "$var->relation()->orderBy()->paginate()"
            // is just as ordered as "Model::orderBy()->paginate()".
            foreach ($chain['methods'] as $m) {
                if (in_array($m, self::ORDER_METHODS, true)) { $hasOrder = true; break; }
            }

            if (!$hasOrder && $isVariableRoot) {
                $range = null;
                foreach ($funcRanges as $r) {
                    if ($i >= $r['start'] && $i <= $r['end']) {
                        if ($range === null || ($r['end'] - $r['start']) < ($range['end'] - $range['start'])) {
                            $range = $r;
                        }
                    }
                }
                $scanStart = $range ? $range['start'] : max(0, $i - 1000);
                for ($k = $scanStart; $k < $i && !$hasOrder; $k++) {
                    if ($norm[$k]['id'] !== T_VARIABLE || $norm[$k]['text'] !== $rootText) {
                        continue;
                    }
                    $nx = $norm[$k + 1] ?? null;
                    if (!$nx) {
                        continue;
                    }
                    if ($nx['text'] === '->') {
                        $m = $norm[$k + 2] ?? null;
                        $p = $norm[$k + 3] ?? null;
                        if ($m && $p && $m['id'] === T_STRING && in_array($m['text'], self::ORDER_METHODS, true) && $p['text'] === '(') {
                            $hasOrder = true;
                        }
                        continue;
                    }
                    if ($nx['text'] === '=') {
                        $depth = 0;
                        for ($j = $k + 2; $j < $i; $j++) {
                            $tj = $norm[$j];
                            if (in_array($tj['text'], ['(', '[', '{'], true)) $depth++;
                            elseif (in_array($tj['text'], [')', ']', '}'], true)) {
                                if ($depth === 0) break;
                                $depth--;
                            } elseif ($tj['text'] === ';' && $depth === 0) {
                                break;
                            } elseif ($tj['id'] === T_STRING && in_array($tj['text'], self::ORDER_METHODS, true)) {
                                $pv = $norm[$j - 1] ?? null;
                                $nx2 = $norm[$j + 1] ?? null;
                                if ($pv && ($pv['text'] === '->' || $pv['id'] === T_DOUBLE_COLON) && $nx2 && $nx2['text'] === '(') {
                                    $hasOrder = true;
                                }
                            }
                        }
                    }
                }
            }

            if (!$hasOrder) {
                $results[] = ['file' => $file, 'line' => $norm[$i]['line'], 'root' => $rootText];
            }
        }

        return $results;
    }

    /** @return array<string,array{string}> */
    private static function sourceFiles(): array
    {
        $root = str_replace(chr(92), '/', dirname(__DIR__, 3));
        $files = [];
        foreach (['app'] as $top) {
            if (! is_dir($root . '/' . $top)) {
                continue;
            }
            $walker = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $top, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($walker as $file) {
                $path = str_replace(chr(92), '/', $file->getPathname());
                if ($file->getExtension() !== 'php' || str_contains($path, '/Tests/') || str_contains($path, '/Database/')) {
                    continue;
                }
                $files[ltrim(substr($path, strlen($root)), '/')] = [$path];
            }
        }
        ksort($files);

        return $files;
    }

    public function test_every_paginate_has_an_order(): void
    {
        $offenders = [];
        foreach (self::sourceFiles() as $relative => [$path]) {
            $lines = null;
            foreach (self::findUnorderedPaginateCalls($path) as $hit) {
                $lines ??= file($path, FILE_IGNORE_NEW_LINES) ?: [];
                $here = $lines[$hit['line'] - 1] ?? '';
                $before = $lines[$hit['line'] - 2] ?? '';
                if (str_contains($here, '// order:') || str_contains($before, '// order:')) {
                    continue;
                }
                $offenders[] = "{$relative}:{$hit['line']} (root={$hit['root']})";
            }
        }

        $this->assertSame([], $offenders, "unordered paginate:\n  " . implode("\n  ", $offenders));
    }
}
