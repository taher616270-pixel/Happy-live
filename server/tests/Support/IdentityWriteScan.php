<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Reads PHP code and finds the statements that write one column of one table AROUND its model (so around the model's events). The identity push
 * hangs on the events of User (`name`) and Profile (`avatar`); a write that skips them changes what is shown in a room without telling it.
 *
 * Found (each one is a statement):
 *   1. a query builder write (update / upsert / insert*) on the table, started from the model, the table() or an alias of the table
 *      (`DB::table('users as u')`), whose arguments name the column ('name', 'u.name');
 *   2. the same through a variable that holds a builder (`$q = DB::table('users')->where(..); $q->update([..])`);
 *   3. a builder write whose arguments are not a literal array (`->update($data)`): the scan cannot read the keys, so it is an offender unless the
 *      file is named in the allowlist with a reason;
 *   4. raw SQL (`DB::update`, `DB::statement`, `DB::unprepared`, `DB::insert`, `DB::affectingStatement`) that updates / inserts the table with the column;
 *   5. a write that raises no event on the model (`forceFill([..])->saveQuietly()`, `updateQuietly`, `withoutEvents`) with the column in a file that uses the model.
 * Comments are removed first (a comment with an example is not a writer).
 */
final class IdentityWriteScan
{
    private const WRITE = 'update|upsert|insert|insertOrIgnore|insertGetId|updateOrInsert|insertUsing|updateFrom';
    private const RETRIEVAL = '/(?:->|::)(?:first|get|find|findOrFail|firstOrFail|firstWhere|value|pluck|count|exists|doesntExist|sole|firstOrCreate|firstOrNew|cursor|chunk\w*|each|sum|max|min|avg)\(/';

    /**
     * @param string $table the table ('users', 'profiles')
     * @param string $column the column ('name', 'avatar')
     * @param list<string> $modelStarts regex fragments that start a builder from the model (without delimiters)
     * @param string $modelWord the class a file must mention for the quiet-write rule ('User', 'Profile')
     * @return list<string> the offending statements, whitespace folded
     */
    public static function offenders(string $code, string $table, string $column, array $modelStarts, string $modelWord): array
    {
        $code = self::withoutComments($code);
        $t = preg_quote($table, '/');
        $c = preg_quote($column, '/');
        $tableStart = '(?:DB::|->)table\(\s*[\'"]' . $t . '(?:\s+(?:as\s+)?\w+)?[\'"]\s*\)';
        $fromStart = '::from\(\s*[\'"]' . $t . '(?:\s+(?:as\s+)?\w+)?[\'"]';
        $starts = array_merge($modelStarts, [$tableStart, $fromStart]);
        $startRe = '/' . implode('|', array_map(static fn (string $s) => '(?:' . $s . ')', $starts)) . '/';
        $keyRe = '/[\'"](?:\w+\.)?' . $c . '[\'"]/';
        $usesModel = preg_match('/\b' . preg_quote($modelWord, '/') . '\b/', $code) === 1;

        $found = [];
        $builders = [];
        foreach (explode(';', $code) as $raw) {
            $s = trim((string) preg_replace('/\s+/', ' ', $raw));
            if ($s === '') {
                continue;
            }

            // 4. raw sql
            if (preg_match_all('/\bDB::(?:update|statement|unprepared|insert|affectingStatement)\(\s*([\'"])(.*?)(?<!\\\\)\1/s', $s, $raws)) {
                foreach ($raws[2] as $sql) {
                    $writes = '/\b(?:update\s+[`"]?' . $t . '[`"]?|(?:insert|replace)\s+(?:ignore\s+)?into\s+[`"]?' . $t . '[`"]?)\b.*?\b' . $c . '\b/is';
                    if (preg_match($writes, $sql) === 1) {
                        $found[] = $s;
                    }
                }
            }

            // a variable that holds a builder of the table
            if (preg_match('/^(?:\w+\s*)?\$(\w+)\s*=\s*(.+)$/', $s, $a)) {
                $rhs = $a[2];
                $fromVar = preg_match('/^\$(\w+)->/', $rhs, $v) === 1 && isset($builders[$v[1]]);
                if (($fromVar || preg_match($startRe, $rhs) === 1) && preg_match(self::RETRIEVAL, $rhs) !== 1 && preg_match('/->(?:' . self::WRITE . ')\(/', $rhs) !== 1) {
                    $builders[$a[1]] = true;
                } else {
                    unset($builders[$a[1]]);
                }
            }

            // 1-3. a builder write
            $viaVar = preg_match('/(?:^|[^\w$])\$(\w+)->/', $s, $v) === 1 && isset($builders[$v[1]]) && preg_match('/^(?:return\s+)?\$' . $v[1] . '->/', $s) === 1;
            if (preg_match('/->(?:' . self::WRITE . ')\(/', $s, $w, PREG_OFFSET_CAPTURE) === 1 && ($viaVar || preg_match($startRe, substr($s, 0, $w[0][1])) === 1)) {
                // `User::find($id)->update([..])` / `->first()->update(..)` write through a model that was read: its events are raised
                $afterModel = preg_match(self::RETRIEVAL, substr($s, 0, $w[0][1])) === 1;
                $args = self::arguments($s, $w[0][1] + strlen($w[0][0]));
                $literal = preg_match('/^\s*(?:\[|array\()/', $args) === 1;
                if (! $afterModel && (preg_match($keyRe, $args) === 1 || ! $literal)) {
                    $found[] = $s;
                }
            }

            // 5. no event raised
            if ($usesModel && preg_match('/\b(?:saveQuietly|updateQuietly|withoutEvents|quietly)\(/', $s) === 1 && preg_match($keyRe, $s) === 1) {
                $found[] = $s;
            }
        }

        return array_values(array_unique($found));
    }

    /** the text between the parenthesis that opens at $from - 1 and its closing one */
    private static function arguments(string $s, int $from): string
    {
        $depth = 1;
        $n = strlen($s);
        for ($i = $from; $i < $n; $i++) {
            $ch = $s[$i];
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')' && --$depth === 0) {
                return substr($s, $from, $i - $from);
            }
        }

        return substr($s, $from);
    }

    private static function withoutComments(string $code): string
    {
        // a snippet with no opening tag is read as code too
        $tag = str_starts_with(ltrim($code), '<?') ? '' : '<?php ';
        $out = '';
        foreach (token_get_all($tag . $code) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    continue;
                }
                $out .= $token[1];
            } else {
                $out .= $token;
            }
        }

        return $tag === '' ? $out : substr($out, strlen($tag));
    }

    /**
     * Every file of $dirs under $root (tests, migrations, seeders, factories and the one-off deploy scripts are history, not writers).
     *
     * @param list<string> $dirs
     * @param array<string,string> $allowlist path (from the root) => why this write is allowed
     * @return list<string>
     */
    public static function scanTree(string $root, array $dirs, string $table, string $column, array $modelStarts, string $modelWord, array $allowlist = []): array
    {
        $bad = [];
        foreach ($dirs as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if ($file->getExtension() !== 'php' || preg_match('#/(Tests|deploy/oneoff|Database/(Migrations|Seeders|Factories|Replays))/#', $path) === 1) {
                    continue;
                }
                $rel = substr($path, strlen($root) + 1);
                if (isset($allowlist[$rel])) {
                    continue;
                }
                foreach (self::offenders((string) file_get_contents($path), $table, $column, $modelStarts, $modelWord) as $statement) {
                    $bad[] = $rel . ': ' . substr($statement, 0, 200);
                }
            }
        }

        return $bad;
    }
}
