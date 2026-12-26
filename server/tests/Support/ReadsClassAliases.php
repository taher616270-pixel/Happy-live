<?php

namespace Tests\Support;

use Illuminate\Foundation\AliasLoader;

/**
 * The class aliases of the tree and the lookup of a name (declared, aliased, in composer's classmap or in PHP itself), for
 * OrphanClassReferenceTest. The using class names ALIAS_DIRS (where aliases are read) and DECLARING_DIRS (where classes are declared).
 */
trait ReadsClassAliases
{
    // --------------------------------------------------------- class aliases

    /** @var array<string, array{old: string, new: string, file: string}>|null keyed by lowercased old name */
    private static ?array $aliasPairs = null;

    /**
     * Every `old => new` pair the tree makes literal: `class_alias(X::class, 'Old\Name')`,
     * `class_alias(X::class, __NAMESPACE__ . '\Name')`, `class_alias('New', 'Old')`, and the
     * `'Old' => 'New'` / `'Old' => X::class` maps of the files that call class_alias (MovedClasses,
     * Mall/legacy_names.php, the providers' LEGACY_NAMES). An alias made from a variable
     * (`class_alias($new, $old)`) is read through the map that feeds it.
     *
     * @return array<string, array{old: string, new: string}> keyed by lowercased old name
     */
    private function aliasPairsIn(string $source): array
    {
        if (!str_contains($source, 'class_alias(')) {
            return [];
        }

        $namespace = '';
        if (preg_match('/^[ \t]*namespace[ \t]+([A-Za-z0-9_\\\\]+)[ \t]*;/mi', $source, $m)) {
            $namespace = $m[1];
        }

        $imports = [];
        if (preg_match_all('/^use[ \t]+([A-Za-z0-9_\\\\]+?)(?:[ \t]+as[ \t]+([A-Za-z0-9_]+))?[ \t]*;/mi', $source, $uses, PREG_SET_ORDER)) {
            foreach ($uses as $u) {
                $parts = explode('\\', $u[1]);
                $imports[strtolower($u[2] ?? end($parts))] = $u[1];
            }
        }
        if (preg_match_all('/^use[ \t]+([A-Za-z0-9_\\\\]+)\\\\\{([^}]*)\}[ \t]*;/mi', $source, $groups, PREG_SET_ORDER)) {
            foreach ($groups as $g) {
                foreach (explode(',', $g[2]) as $part) {
                    if (preg_match('/^\s*([A-Za-z0-9_\\\\]+)(?:\s+as\s+([A-Za-z0-9_]+))?\s*$/i', $part, $p)) {
                        $parts = explode('\\', $p[1]);
                        $imports[strtolower($p[2] ?? end($parts))] = $g[1] . '\\' . $p[1];
                    }
                }
            }
        }

        $unquote = static fn (string $s): string => strtr($s, ['\\\\' => '\\', "\\'" => "'"]);
        $classRef = static function (string $name) use ($namespace, $imports): string {
            if ($name[0] === '\\') {
                return ltrim($name, '\\');
            }
            $parts = explode('\\', $name);
            $first = strtolower($parts[0]);
            if (isset($imports[$first])) {
                $parts[0] = $imports[$first];

                return implode('\\', $parts);
            }

            return $namespace !== '' ? $namespace . '\\' . $name : $name;
        };

        $str = "'((?:[^'\\\\]|\\\\.)*)'";
        $name = '\\\\?[A-Za-z_][A-Za-z0-9_\\\\]*';
        // one operand: 1 = X::class, 2 = '...', 3 = __NAMESPACE__ . '...'
        $operand = "(?:({$name})::class|__NAMESPACE__\\s*\\.\\s*{$str}|{$str})";
        $read = static function (array $m, int $at) use ($classRef, $unquote, $namespace): ?string {
            if (($m[$at] ?? '') !== '') {
                return in_array(strtolower($m[$at]), ['self', 'static', 'parent'], true) ? null : $classRef($m[$at]);
            }
            if (($m[$at + 1] ?? '') !== '') {
                return $namespace . $unquote($m[$at + 1]);
            }
            if (($m[$at + 2] ?? '') !== '') {
                return ltrim($unquote($m[$at + 2]), '\\');
            }

            return null;
        };

        $pairs = [];
        $add = static function (?string $old, ?string $new) use (&$pairs): void {
            $valid = '/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)+$/';
            if ($old !== null && $new !== null && preg_match($valid, $old) && preg_match($valid, $new)) {
                $pairs[strtolower($old)] = ['old' => $old, 'new' => $new];
            }
        };

        // `class_alias(NEW, OLD)`: the new name comes first.
        if (preg_match_all("/class_alias\\(\\s*{$operand}\\s*,\\s*{$operand}\\s*\\)/", $source, $calls, PREG_SET_ORDER)) {
            foreach ($calls as $c) {
                $add($read($c, 4), $read($c, 1));
            }
        }

        // `'Old' => 'New'` and `'Old' => X::class` maps: only in a file that aliases.
        if (preg_match_all("/(?:{$str})\\s*=>\\s*{$operand}/", $source, $maps, PREG_SET_ORDER)) {
            foreach ($maps as $c) {
                $add(ltrim($unquote($c[1]), '\\'), $read($c, 2));
            }
        }

        return $pairs;
    }

    /**
     * @param  callable(string): bool  $isKnown
     * @param  array<string, array{old: string, new: string}>  $pairs
     * @return array<int, string> "Old => New" of every alias whose target is not a known class
     */
    private function aliasesWithMissingTarget(array $pairs, callable $isKnown): array
    {
        $out = [];
        foreach ($pairs as $pair) {
            $new = $pair['new'];
            if ((str_starts_with($new, 'App\\') || str_starts_with($new, 'Modules\\')) && !$isKnown($new)) {
                $out[] = $pair['old'] . ' => ' . $new;
            }
        }
        sort($out);

        return $out;
    }

    /** @return array<string, array{old: string, new: string, file: string}> */
    private function aliasPairs(): array
    {
        if (self::$aliasPairs !== null) {
            return self::$aliasPairs;
        }

        $root = str_replace('\\', '/', base_path()) . '/';
        $all = [];
        $self = str_replace('\\', '/', (string) (new \ReflectionClass(static::class))->getFileName());
        foreach ($this->sourceFiles(self::ALIAS_DIRS) as $file) {
            // the test's own fixtures are aliases on purpose
            if (str_replace('\\', '/', $file) === $self) {
                continue;
            }
            $source = @file_get_contents($file);
            if ($source === false) {
                continue;
            }
            foreach ($this->aliasPairsIn($source) as $key => $pair) {
                $all[$key] = $pair + ['file' => substr($file, strlen($root))];
            }
        }

        return self::$aliasPairs = $all;
    }

    // ---------------------------------------------------------------- lookup

    /** @var array<string, true>|null lowercased FQCN => true, first-party tree scan */
    private static ?array $declared = null;

    /** @var array<string, true>|null lowercased FQCN => true, composer's classmap */
    private static ?array $classmap = null;

    private function classIsKnown(string $fqcn): bool
    {
        if (self::$declared === null) {
            $known = [];

            foreach ($this->sourceFiles(self::DECLARING_DIRS) as $file) {
                $source = @file_get_contents($file);
                if ($source === false) {
                    continue;
                }

                $namespace = '';
                if (preg_match('/^[ \t]*namespace[ \t]+([A-Za-z0-9_\\\\]+)[ \t]*;/mi', $source, $m)) {
                    $namespace = $m[1];
                }

                $pattern = '/^[ \t]*(?:final[ \t]+|abstract[ \t]+|readonly[ \t]+)*'
                    . '(?:class|interface|trait|enum)[ \t]+([A-Za-z0-9_]+)/mi';

                if (preg_match_all($pattern, $source, $matches)) {
                    foreach ($matches[1] as $name) {
                        $known[strtolower($namespace === '' ? $name : $namespace . '\\' . $name)] = true;
                    }
                }
            }

            self::$declared = $known;

            $classmap = [];
            foreach (array_keys(require base_path('vendor/composer/autoload_classmap.php')) as $name) {
                $classmap[strtolower($name)] = true;
            }
            self::$classmap = $classmap;
        }

        $lower = strtolower($fqcn);

        if (isset(self::$declared[$lower])) {
            return true;
        }

        // A name that is only an alias (class_alias, a MovedClasses map) is alive exactly as long as the class it points at is.
        if ($this->aliasIsAlive($lower, [])) {
            return true;
        }

        // For our own namespaces the tree scan above is complete and composer's
        // classmap is not - it is only as fresh as the last dump-autoload. Right
        // after this screen was deleted the classmap still listed
        // App\Admin\Controllers\PaymentMethodController, so trusting it here
        // would blind this guard to exactly the deletions it exists for.
        if (str_starts_with($fqcn, 'App\\') || str_starts_with($fqcn, 'Modules\\')) {
            return false;
        }

        if (isset(self::$classmap[$lower])) {
            return true;
        }

        // Already declared: PHP core, SPL and extension classes never autoload.
        return class_exists($fqcn, false) || interface_exists($fqcn, false)
            || trait_exists($fqcn, false) || enum_exists($fqcn, false);
    }

    /** @param array<string, true> $seen */
    private function aliasIsAlive(string $lower, array $seen): bool
    {
        $pair = $this->aliasPairs()[$lower] ?? null;
        if ($pair === null || isset($seen[$lower])) {
            return false;
        }
        $seen[$lower] = true;
        $target = strtolower($pair['new']);

        if (!str_starts_with($pair['new'], 'App\\') && !str_starts_with($pair['new'], 'Modules\\')) {
            return isset(self::$classmap[$target]) || class_exists($pair['new'], false) || interface_exists($pair['new'], false);
        }

        return isset(self::$declared[$target]) || $this->aliasIsAlive($target, $seen);
    }

    private function aliasTarget(string $name): ?string
    {
        static $aliases = null;

        if ($aliases === null) {
            $aliases = [];
            foreach (AliasLoader::getInstance()->getAliases() as $alias => $target) {
                if (is_string($target)) {
                    $aliases[strtolower($alias)] = ltrim($target, '\\');
                }
            }
        }

        return $aliases[strtolower($name)] ?? null;
    }
}
