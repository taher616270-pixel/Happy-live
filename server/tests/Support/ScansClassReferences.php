<?php

namespace Tests\Support;

/**
 * The class names a PHP file mentions (use, new, ::, extends, implements, catch, instanceof), read from its tokens and resolved by
 * PHP's rules, for OrphanClassReferenceTest. The using class names SCAN_DIRS (the files read).
 */
trait ScansClassReferences
{
    private static ?array $references = null;

    /**
     * @return array<int, array{file: string, line: int, kind: string, class: string}>
     */
    private function references(): array
    {
        if (self::$references !== null) {
            return self::$references;
        }

        $root = str_replace('\\', '/', base_path()) . '/';
        $refs = [];

        foreach ($this->sourceFiles(self::SCAN_DIRS) as $file) {
            if (str_contains($file, '/Tests/')) {
                continue;   // a test that reads another feature carries its needs: group; the guard is for the code that ships
            }
            foreach ($this->referencesIn($file) as $ref) {
                $ref['file'] = substr($file, strlen($root));
                $refs[] = $ref;
            }
        }

        return self::$references = $refs;
    }

    /**
     * @return array<int, array{line: int, kind: string, class: string}>
     */
    private function referencesIn(string $file): array
    {
        $tokens = @token_get_all((string) file_get_contents($file));
        $count = count($tokens);

        $namespace = '';
        $imports = [];
        $raw = [];
        $depth = 0;

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if (!is_array($token)) {
                if ($token === '{') {
                    $depth++;
                } elseif ($token === '}') {
                    $depth--;
                }
                continue;
            }

            if (in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)) {
                $depth++;
                continue;
            }

            $line = $token[2];

            switch ($token[0]) {
                case T_NAMESPACE:
                    [$name, $next] = $this->readName($tokens, $i + 1);
                    if ($name !== '') {
                        $namespace = trim($name, '\\');
                        $i = $next - 1;
                    }
                    break;

                case T_USE:
                    $before = $i - 1;
                    while ($before >= 0 && is_array($tokens[$before])
                        && in_array($tokens[$before][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                        $before--;
                    }
                    if ($before >= 0 && $tokens[$before] === ')') {
                        break;   // closure `use (...)`
                    }

                    [$clauses, $next, $isFunctionOrConst] = $this->readUseClauses($tokens, $i + 1);
                    $i = $next;
                    if ($isFunctionOrConst) {
                        break;
                    }

                    foreach ($clauses as $clause) {
                        $alias = null;
                        if (preg_match('/^(.*?)\s+as\s+([A-Za-z0-9_]+)$/i', $clause, $m)) {
                            $target = trim($m[1]);
                            $alias = $m[2];
                        } else {
                            $target = $clause;
                        }

                        $target = trim($target);
                        $bare = ltrim($target, '\\');

                        if ($bare === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\]*$/', $bare)) {
                            continue;
                        }

                        if ($depth === 0) {
                            // Import: always absolute, regardless of the current namespace.
                            $parts = explode('\\', $bare);
                            $imports[strtolower($alias ?? end($parts))] = $bare;
                            $raw[] = ['line' => $line, 'kind' => 'use', 'name' => $bare, 'absolute' => true];
                        } else {
                            // Trait use inside a class body: normal name resolution.
                            $raw[] = ['line' => $line, 'kind' => 'use-trait', 'name' => $target, 'absolute' => false];
                        }
                    }
                    break;

                case T_NEW:
                    [$name, $next] = $this->readName($tokens, $i + 1);
                    if ($name !== '') {
                        $raw[] = ['line' => $line, 'kind' => 'new', 'name' => $name, 'absolute' => false];
                    }
                    break;

                case T_EXTENDS:
                case T_IMPLEMENTS:
                    $kind = $token[0] === T_EXTENDS ? 'extends' : 'implements';
                    $j = $i + 1;
                    while ($j < $count) {
                        [$name, $next] = $this->readName($tokens, $j);
                        if ($name !== '') {
                            $raw[] = ['line' => $line, 'kind' => $kind, 'name' => $name, 'absolute' => false];
                            $j = $next;
                        }
                        while ($j < $count && is_array($tokens[$j])
                            && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                            $j++;
                        }
                        if ($j < $count && $tokens[$j] === ',') {
                            $j++;
                            continue;
                        }
                        break;
                    }
                    $i = max($i, $j - 1);
                    break;

                case T_INSTANCEOF:
                    [$name, $next] = $this->readName($tokens, $i + 1);
                    if ($name !== '') {
                        $raw[] = ['line' => $line, 'kind' => 'instanceof', 'name' => $name, 'absolute' => false];
                    }
                    break;

                case T_CATCH:
                    $j = $i + 1;
                    while ($j < $count && $tokens[$j] !== '(') {
                        $j++;
                    }
                    $j++;
                    while ($j < $count && $tokens[$j] !== ')') {
                        [$name, $next] = $this->readName($tokens, $j);
                        if ($name !== '') {
                            $raw[] = ['line' => $line, 'kind' => 'catch', 'name' => $name, 'absolute' => false];
                            $j = $next;
                            continue;
                        }
                        $j++;
                    }
                    $i = $j;
                    break;

                case T_DOUBLE_COLON:
                    $k = $i - 1;
                    $name = '';
                    while ($k >= 0 && is_array($tokens[$k])
                        && in_array($tokens[$k][0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NS_SEPARATOR], true)) {
                        $name = $tokens[$k][1] . $name;
                        $k--;
                    }
                    $previous = $k >= 0 ? $tokens[$k] : null;
                    $dynamic = $previous === '$'
                        || (is_array($previous) && in_array(
                            $previous[0],
                            [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_VARIABLE],
                            true
                        ));
                    if ($name !== '' && !$dynamic) {
                        $raw[] = ['line' => $line, 'kind' => '::', 'name' => $name, 'absolute' => false];
                    }
                    break;
            }
        }

        return $this->resolve($raw, $namespace, $imports);
    }

    /**
     * @return array<int, array{line: int, kind: string, class: string}>
     */
    private function resolve(array $raw, string $namespace, array $imports): array
    {
        static $reserved = [
            'self', 'static', 'parent', 'class', 'true', 'false', 'null', 'int', 'float', 'string',
            'bool', 'array', 'object', 'mixed', 'void', 'never', 'callable', 'iterable', 'fn', 'list',
        ];

        $out = [];

        foreach ($raw as $ref) {
            $name = $ref['name'];

            if (in_array(strtolower($name), $reserved, true)) {
                continue;
            }

            if ($ref['absolute']) {
                $fqcn = $name;
            } elseif ($name[0] === '\\') {
                $fqcn = ltrim($name, '\\');
            } else {
                $parts = explode('\\', $name);
                $first = strtolower($parts[0]);

                if (isset($imports[$first])) {
                    $parts[0] = $imports[$first];
                    $fqcn = implode('\\', $parts);
                } elseif ($namespace !== '') {
                    $fqcn = $namespace . '\\' . $name;
                } else {
                    $fqcn = $name;
                }
            }

            // `\Admin::js()` and friends: a root-level name may be an alias the
            // AliasLoader resolves at runtime.
            if (!str_contains(ltrim($name, '\\'), '\\')) {
                $target = $this->aliasTarget(ltrim($name, '\\'));
                if ($target !== null && $this->classIsKnown($target)) {
                    continue;
                }
            }

            $out[] = ['line' => $ref['line'], 'kind' => $ref['kind'], 'class' => $fqcn];
        }

        return $out;
    }

    /**
     * Reads a possibly-qualified name starting at $i.
     *
     * @return array{0: string, 1: int}
     */
    private function readName(array $tokens, int $i): array
    {
        $count = count($tokens);
        $name = '';

        while ($i < $count) {
            $token = $tokens[$i];

            if (!is_array($token)) {
                break;
            }

            if (in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE, T_NS_SEPARATOR], true)) {
                $name .= $token[1];
                $i++;
                continue;
            }

            if (in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                if ($name !== '') {
                    break;
                }
                $i++;
                continue;
            }

            break;
        }

        return [$name, $i];
    }

    /**
     * Collects the clauses of a `use` statement, expanding `A\{B, C as D}`.
     *
     * @return array{0: array<int, string>, 1: int, 2: bool}
     */
    private function readUseClauses(array $tokens, int $i): array
    {
        $count = count($tokens);
        $buffer = '';
        $group = 0;
        $isFunctionOrConst = false;

        while ($i < $count) {
            $token = $tokens[$i];

            if (is_array($token)) {
                if (in_array($token[0], [T_FUNCTION, T_CONST], true)) {
                    $isFunctionOrConst = true;
                }
                if (in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    $buffer .= ' ';
                    $i++;
                    continue;
                }
                $buffer .= $token[1];
                $i++;
                continue;
            }

            if ($token === ';' && $group === 0) {
                break;
            }

            if ($token === '{') {
                $group++;
                $buffer .= '{';
                $i++;
                continue;
            }

            if ($token === '}') {
                $group--;
                $buffer .= '}';
                $i++;
                if ($group === 0) {
                    // The trailing `;` after a group use.
                    break;
                }
                continue;
            }

            $buffer .= $token;
            $i++;
        }

        $buffer = trim($buffer);
        $clauses = [];

        if (preg_match('/^(.*?)\\\\?\{(.*)\}$/s', $buffer, $m)) {
            $prefix = rtrim(trim($m[1]), '\\');
            foreach (explode(',', $m[2]) as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $clauses[] = $prefix . '\\' . $part;
                }
            }
        } else {
            foreach (explode(',', $buffer) as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $clauses[] = $part;
                }
            }
        }

        return [$clauses, $i, $isFunctionOrConst];
    }

    /**
     * @param  array<int, string>  $dirs
     * @return array<int, string>
     */
    private function sourceFiles(array $dirs): array
    {
        static $cache = [];

        $key = implode(',', $dirs);
        if (isset($cache[$key])) {
            return $cache[$key];
        }

        $files = [];

        foreach ($dirs as $dir) {
            $path = base_path($dir);
            if (!is_dir($path)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
                    continue;
                }

                $name = str_replace('\\', '/', $file->getPathname());

                if (str_contains($name, '/vendor/') || str_contains($name, '/node_modules/')) {
                    continue;
                }
                if (str_ends_with($name, '.blade.php')) {
                    continue;
                }

                $files[] = $name;
            }
        }

        sort($files);

        return $cache[$key] = $files;
    }
}
