<?php

declare(strict_types=1);

namespace App\Features;

/**
 * A text scan of a feature migration's up(). It is an EARLY WARNING for our own reviewed catalogue, never a
 * guarantee (a built method name or a built SQL word gets past it); the real net is the before/after table
 * snapshot in FeatureInstaller::apply().
 *
 * PHP tokens are used, not raw text: comments are dropped, and a brace inside a string cannot end up() early.
 */
final class MigrationScanner
{
    /** @var array<string, string>|null */
    private static ?array $retiredCache = null;

    /**
     * Tables whose LAST operation, in migration order (the file name, then the place in the file), is a drop: a table a later migration creates again is
     * alive. Read from the migration files of every feature and of the base, never from a feature.json.
     *
     * @return list<string>
     */
    public static function retiredTables(?string $root = null): array
    {
        return array_keys(self::retiredSince($root));
    }

    /**
     * The same tables, each with the file name of the migration that dropped it last.
     *
     * @return array<string, string>
     */
    public static function retiredSince(?string $root = null): array
    {
        if ($root === null && self::$retiredCache !== null) {
            return self::$retiredCache;
        }
        $cache = $root === null;
        $root ??= dirname(__DIR__, 2);
        $files = array_merge(glob($root . '/Modules/*/Database/Migrations/*.php') ?: [], glob($root . '/database/migrations/*.php') ?: []);
        usort($files, fn ($a, $b) => [basename($a), $a] <=> [basename($b), $b]);
        $q = '[`\'"]?';
        $last = [];
        foreach ($files as $f) {
            $up = self::upSource((string) file_get_contents($f));
            $ops = [];
            $starts = array_flip(self::topLevelStatementStarts($up));
            $add = function (string $re, array $kinds, bool $topLevelOnly = false) use ($up, $starts, &$ops): void {
                if (preg_match_all($re, $up, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                    foreach ($mm as $m) {
                        if ($topLevelOnly && ! isset($starts[$m[0][1]])) {
                            continue;
                        }
                        foreach ($kinds as $group => $kind) {
                            $ops[] = [$m[0][1], strtolower($m[$group][0]), $kind];
                        }
                    }
                }
            };
            $add('/Schema::create\(\s*[\'"](\w+)[\'"]/', [1 => 'create']);
            // a drop counts only as a statement of its own at the top level of up(): not inside an if, a closure or a string (it may never run)
            $add('/Schema::(?:drop|dropIfExists)\(\s*[\'"](\w+)[\'"]\s*\)\s*;/', [1 => 'drop'], true);
            $add('/Schema::rename\(\s*[\'"](\w+)[\'"]\s*,\s*[\'"](\w+)[\'"]\s*\)\s*;/', [1 => 'drop'], true);
            $add('/Schema::rename\(\s*[\'"](\w+)[\'"]\s*,\s*[\'"](\w+)[\'"]/', [2 => 'create']);
            $add('/\bCREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?' . $q . '(\w+)/i', [1 => 'create']);
            $add('/\bDB::statement\(\s*([\'"])\s*DROP\s+TABLE\s+(?:IF\s+EXISTS\s+)?`?(\w+)`?\s*;?\s*\1\s*\)\s*;/i', [2 => 'drop'], true);
            usort($ops, fn ($a, $b) => $a[0] <=> $b[0]);
            foreach ($ops as [, $table, $kind]) {
                $last[$table] = [$kind, basename($f)];
            }
        }

        $found = array_map(fn ($o) => $o[1], array_filter($last, fn ($o) => $o[0] === 'drop'));

        return $cache ? (self::$retiredCache = $found) : $found;
    }

    /**
     * A create in a migration OLDER (by file name) than the last drop of a table that stays dropped is part of the history of a retired table: it needs no
     * slots.data.tables entry. A create after the drop makes the table alive, so it is not retired and never gets here.
     */
    public static function createsRetiredTableBeforeItsDrop(string $table, string $migrationFile, ?string $root = null): bool
    {
        $drop = self::retiredSince($root)[strtolower($table)] ?? null;

        return $drop !== null && strcmp(basename($migrationFile), $drop) < 0;
    }

    /**
     * The offsets (in $up) where a statement of the top level of up() starts: outside every bracket, and right after a `;`, a `}` or nothing. A statement
     * that follows `)` (an if/foreach without braces) or `else` is conditional and is not one of them.
     *
     * @return list<int>
     */
    private static function topLevelStatementStarts(string $up): array
    {
        $tk = token_get_all('<?php ' . $up);
        $pos = 0;
        $depth = 0;
        $prev = ';';
        $out = [];
        foreach ($tk as $i => $t) {
            $text = is_array($t) ? $t[1] : $t;
            $len = strlen($text);
            $trivia = is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG], true);
            if (! $trivia) {
                if ($depth === 0 && in_array($prev, [';', '}'], true)) {
                    $out[] = $pos - 6;
                }
                if (in_array($text, ['(', '{', '[', '{$', '${'], true)) {
                    $depth++;
                } elseif (in_array($text, [')', '}', ']'], true)) {
                    $depth--;
                }
                $prev = $text;
            }
            $pos += $len;
        }

        return $out;
    }

    /**
     * The part of an up() body that still counts as a write on `$table`, when the migration guards it with Schema::hasTable of that same table; null when
     * it has no guard of the two accepted forms (nothing else is accepted: no `&&`, no closure, no inverted test):
     *   1. the FIRST statement is `if (! Schema::hasTable('t') [|| <condition>]) { return; }` (the return happens whenever the table is missing): the
     *      guard statement itself is all that is left to look at, the rest of the migration runs only when the table is there;
     *   2. a top-level `if (Schema::hasTable('t')) { ... }` (that condition alone): its inside is the guarded part, the rest stays to look at.
     */
    private static function unguardedPart(string $up, string $table): ?string
    {
        $tk = token_get_all('<?php ' . $up);
        $sig = [];
        foreach ($tk as $i => $t) {
            if ($i > 0 && ! (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true))) {
                $sig[] = $i;
            }
        }
        $tx = fn (int $i): string => is_array($tk[$i]) ? $tk[$i][1] : $tk[$i];
        $isStr = fn (int $i): bool => is_array($tk[$i]) && $tk[$i][0] === T_CONSTANT_ENCAPSED_STRING && strtolower(substr($tk[$i][1], 1, -1)) === strtolower($table);
        // Schema :: hasTable ( 'table' ) starting at significant position $p; returns the position after it, or null
        $hasTableAt = function (int $p) use ($sig, $tk, $tx, $isStr): ?int {
            $w = [$sig[$p] ?? null, $sig[$p + 1] ?? null, $sig[$p + 2] ?? null, $sig[$p + 3] ?? null, $sig[$p + 4] ?? null, $sig[$p + 5] ?? null];
            if (in_array(null, $w, true)) {
                return null;
            }

            return $tx($w[0]) === 'Schema' && $tx($w[1]) === '::' && strtolower($tx($w[2])) === 'hastable' && $tx($w[3]) === '(' && $isStr($w[4]) && $tx($w[5]) === ')' ? $p + 6 : null;
        };
        $join = function (int $from, int $to) use ($tk, $tx): string { // token indexes, inclusive
            $s = '';
            for ($i = $from; $i <= $to; $i++) {
                $s .= $tx($i);
            }

            return $s;
        };
        // the matching close of the bracket at significant position $p
        $close = function (int $p) use ($sig, $tx): ?int {
            $d = 0;
            for ($k = $p; $k < count($sig); $k++) {
                $c = $tx($sig[$k]);
                if (in_array($c, ['(', '{', '[', '{$', '${'], true)) {
                    $d++;
                } elseif (in_array($c, [')', '}', ']'], true)) {
                    if (--$d === 0) {
                        return $k;
                    }
                }
            }

            return null;
        };

        // form 1: the first statement
        if (isset($sig[0]) && strtolower($tx($sig[0])) === 'if' && ($tx($sig[1] ?? 0) === '(') && ($tx($sig[2] ?? 0) === '!')) {
            $after = $hasTableAt(3);
            $end = $close(1);
            if ($after !== null && $end !== null && $after <= $end) {
                $okCond = $after === $end || ($tx($sig[$after]) === '||');
                $b = $end + 1;
                $retBlock = isset($sig[$b + 3]) && $tx($sig[$b]) === '{' && strtolower($tx($sig[$b + 1])) === 'return' && $tx($sig[$b + 2]) === ';' && $tx($sig[$b + 3]) === '}';
                $retBare = isset($sig[$b + 1]) && strtolower($tx($sig[$b])) === 'return' && $tx($sig[$b + 1]) === ';';
                if ($okCond && ($retBlock || $retBare)) {
                    return $join($sig[0], $sig[$retBlock ? $b + 3 : $b + 1]);
                }
            }
        }

        // form 2: top-level `if (Schema::hasTable('t')) { ... }` blocks; their inside is guarded
        $cut = [];
        $depth = 0;
        for ($p = 0; $p < count($sig); $p++) {
            $c = $tx($sig[$p]);
            if ($depth === 0 && strtolower($c) === 'if' && ($tx($sig[$p + 1] ?? 0) === '(')) {
                $after = $hasTableAt($p + 2);
                if ($after !== null && ($tx($sig[$after] ?? 0) === ')') && ($tx($sig[$after + 1] ?? 0) === '{')) {
                    $e = $close($after + 1);
                    if ($e !== null) {
                        $cut[] = [$sig[$after + 1] + 1, $sig[$e] - 1];
                        $p = $e;
                        continue;
                    }
                }
            }
            if (in_array($c, ['(', '{', '[', '{$', '${'], true)) {
                $depth++;
            } elseif (in_array($c, [')', '}', ']'], true)) {
                $depth--;
            }
        }
        if ($cut === []) {
            return null;
        }
        $out = '';
        $i = 1;
        foreach ($cut as [$from, $to]) {
            $out .= $join($i, $from - 1);
            $i = $to + 1;
        }

        return $out . $join($i, count($tk) - 1);
    }

    /** the code of up() with comments removed (the whole file when there is no up()) */
    public static function upSource(string $src): string
    {
        $tokens = token_get_all($src);
        $n = count($tokens);
        $start = null;
        for ($i = 0; $i < $n; $i++) {
            if (is_array($tokens[$i]) && $tokens[$i][0] === T_FUNCTION) {
                $j = $i + 1;
                while ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                    $j++;
                }
                if ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] === T_STRING && strtolower($tokens[$j][1]) === 'up') {
                    for ($k = $j; $k < $n; $k++) {
                        if ($tokens[$k] === '{') {
                            $start = $k + 1;
                            break;
                        }
                    }
                    break;
                }
            }
        }
        if ($start === null) {
            return self::code($tokens, 0, $n);
        }
        $depth = 1;
        for ($i = $start; $i < $n; $i++) {
            $t = $tokens[$i];
            if ($t === '{' || (is_array($t) && in_array($t[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
            } elseif ($t === '}' && --$depth === 0) {
                return self::code($tokens, $start, $i);
            }
        }

        return self::code($tokens, $start, $n);
    }

    private static function code(array $tokens, int $from, int $to): string
    {
        $out = '';
        for ($i = $from; $i < $to; $i++) {
            $t = $tokens[$i];
            if (is_array($t)) {
                if (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $out .= $t[1];
            } else {
                $out .= $t;
            }
        }

        return $out;
    }

    /**
     * the usual ways a migration hurts existing structure; null when nothing was found.
     *
     * Two texts are read, each for what it can mean. The CODE (a schema builder call: `dropColumn`, `->change()`, `Schema::rename`) is read as code. SQL words
     * (ALTER TABLE ... MODIFY, DROP TABLE, TRUNCATE, DELETE FROM) are read only inside the string literals of the migration, joined, so a variable that happens
     * to be called `$change`, a method named `truncateText` or a word of an ordinary text is not a structural change (it stopped an install on «change =»).
     * A statement built from several literals still reads as one text; one built at run time cannot be read at all (the table snapshot of the installer is the net).
     */
    public static function destructive(string $up): ?string
    {
        $code = '/drop(?:Column|Columns|SoftDeletes|SoftDeletesTz|Timestamps|TimestampsTz|RememberToken|Morphs|NullableMorphs|Index|Unique|Primary|Foreign|ForeignIdFor|Constrained|IfExists|AllTables|AllViews)\b|\bdrop\s*\(|Schema::(?:drop|rename)|->\s*change\s*\(|rename(?:Column|Index)?\s*\(|->truncate\s*\(/i';
        if (preg_match($code, $up, $mm)) {
            return trim($mm[0]);
        }

        $sql = '/\bALTER\s+TABLE\b[^;]*?\b(?:DROP|MODIFY|CHANGE|RENAME)\b\s*\S+'
            . '|\bDROP\s+(?:TABLE|COLUMN|INDEX|KEY|DATABASE|SCHEMA|VIEW|FOREIGN|PRIMARY|CONSTRAINT|TRIGGER|PROCEDURE|FUNCTION|EVENT)\b'
            . '|\bRENAME\s+(?:TABLE|COLUMN|INDEX|KEY|TO)\b'
            . '|\bTRUNCATE\b(?:\s+TABLE)?\s+\S|\bDELETE\s+FROM\b/i';

        return preg_match($sql, self::stringLiterals($up), $mm) ? trim((string) preg_replace('/\s+/', ' ', $mm[0])) : null;
    }

    /** `self::X` / `static::X` of a string constant the migration class declares (`private const TABLE = 'x'`), written as that literal: the scans read names, not constants */
    public static function resolveConstants(string $src, string $code): string
    {
        if (preg_match_all('/\bconst\s+([A-Z_][A-Z0-9_]*)\s*=\s*([\'"])([^\'"\\$]*)\2\s*;/', $src, $m, PREG_SET_ORDER)) {
            foreach ($m as [, $name, , $value]) {
                $code = (string) preg_replace('/\b(?:self|static)::' . $name . '\b/', "'" . $value . "'", $code);
            }
        }

        return self::unrollConstantLoops($src, $code);
    }

    /**
     * `foreach (self::LIST as $t) { Schema::dropIfExists($t); }` over a constant list of plain names: the drop of `$t` INSIDE that loop body is written once
     * per name, as the literal drops the scans read. Anything else stays unreadable and is refused as before: a list that is not a constant of plain names,
     * a body that gives `$t` a value (`$t = ..`, `$t .= ..`, `&$t`), a variable used by more than one foreach of the file (a second or nested loop), a
     * loop without braces.
     */
    private static function unrollConstantLoops(string $src, string $code): string
    {
        $head = '/\bforeach\s*\(\s*(?:self|static)::([A-Z_][A-Z0-9_]*)\s+as\s+(?:\$[A-Za-z_][A-Za-z0-9_]*\s*=>\s*)?\$([A-Za-z_][A-Za-z0-9_]*)\s*\)\s*\{/';
        if (! preg_match_all($head, $code, $loops, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return $code;
        }
        foreach (array_reverse($loops) as $loop) {
            $const = $loop[1][0];
            $var = $loop[2][0];
            $q = preg_quote($var, '/');
            // the variable belongs to exactly one foreach of the file, as its value or as its key
            if (preg_match_all('/\bforeach\s*\([^)]*\bas\s+(?:&?\$[A-Za-z_][A-Za-z0-9_]*\s*=>\s*)?&?\$' . $q . '\b|\bforeach\s*\([^)]*\bas\s+&?\$' . $q . '\s*=>/', $code) !== 1) {
                continue;
            }
            $open = $loop[0][1] + strlen($loop[0][0]) - 1;
            $depth = 0;
            $close = null;
            for ($i = $open, $n = strlen($code); $i < $n; $i++) {
                if ($code[$i] === '{') {
                    $depth++;
                } elseif ($code[$i] === '}' && --$depth === 0) {
                    $close = $i;
                    break;
                }
            }
            if ($close === null) {
                continue;
            }
            $body = substr($code, $open + 1, $close - $open - 1);
            if (preg_match('/\$' . $q . '\s*(?:[.+\-*\/%?|&^]|<<|>>|\?\?)?=(?!=)|&\s*\$' . $q . '\b|\b(?:list|unset)\s*\([^)]*\$' . $q . '\b|\[[^\]]*\$' . $q . '[^\]]*\]\s*=(?!=)/', $body)) {
                continue;
            }
            if (! preg_match('/\bconst\s+' . $const . '\s*=\s*\[([^\]\$]*)\]\s*;/', $src, $list)
                || ! preg_match('/^\s*(?:([\'"])[A-Za-z0-9_]+\1\s*,\s*)*$/', trim($list[1]) . ',')
                || ! preg_match_all('/\G\s*([\'"])([A-Za-z0-9_]+)\1\s*(?:,|$)/', trim($list[1]) . ',', $names, PREG_SET_ORDER)
                || $names === []) {
                continue;
            }
            $body = (string) preg_replace_callback(
                '/Schema::(drop|dropIfExists)\(\s*\$' . $q . '\s*\)/',
                fn (array $m) => implode('; ', array_map(fn ($n) => "Schema::{$m[1]}('{$n[2]}')", $names)),
                $body,
            );
            $code = substr($code, 0, $open + 1) . $body . substr($code, $close);
        }

        return $code;
    }

    /**
     * true when the only structural changes up() makes are dropping columns and renaming columns (`renameColumn`: the values stay, under the new name;
     * a table or index rename, a `change()` and the rest still count). A rename loses nothing, so on a clean install it needs no data check.
     */
    public static function onlyDropsOrRenamesColumns(string $up): bool
    {
        return self::destructive($up) !== null
            && self::destructive((string) preg_replace('/\b(?:drop(?:Columns?)|renameColumn)\b/i', '', self::withoutTableDrops($up))) === null;
    }

    /** `Schema::drop('x')` / `Schema::dropIfExists('x')` of a table written as a literal, taken out of the text (one built at run time stays: it cannot be read) */
    private static function withoutTableDrops(string $up): string
    {
        return (string) preg_replace('/Schema::drop(?:IfExists)?\(\s*([\'"])[A-Za-z0-9_]+\1\s*\)/', '', $up);
    }

    /** the tables up() drops through `Schema::drop` / `Schema::dropIfExists` with a literal name (constants resolved) */
    public static function droppedTables(string $src, string $up): array
    {
        preg_match_all('/Schema::drop(?:IfExists)?\(\s*([\'"])([A-Za-z0-9_]+)\1\s*\)/', self::resolveConstants($src, $up), $m);

        return array_values(array_unique(array_map('strtolower', $m[2])));
    }

    /** does up() drop a column through the schema builder */
    public static function dropsColumns(string $up): bool
    {
        return preg_match('/\bdrop(?:Columns?)\b/i', $up) === 1;
    }

    /** true when the only structural change up() makes is dropping columns (the same scan finds nothing once `dropColumn(s)` is not counted) */
    public static function onlyDropsColumns(string $up): bool
    {
        return self::destructive($up) !== null && self::destructive((string) preg_replace('/\bdrop(?:Columns?)\b/i', '', $up)) === null;
    }

    /**
     * The tables a migration alters through the schema builder, and the names that may be its dropped columns: every identifier written as a string in the file
     * (a column list kept in a constant or a variable is read this way), never `id` or a timestamp. null when a table is not written as a literal.
     *
     * @return array{tables:string[],names:string[]}|null
     */
    public static function dropTargets(string $src, string $up): ?array
    {
        $up = self::resolveConstants($src, $up);
        // another connection, or a drop whose argument is built at run time (a dot, an interpolation, a call): the text cannot say what goes
        if (preg_match('/\bconnection\s*\(/i', $up) || self::buildsDropName($up)) {
            return null;
        }
        if (! preg_match_all('/Schema::table\(\s*([^,)]*)/', $up, $m)) {
            return null;
        }
        $tables = [];
        foreach ($m[1] as $arg) {
            if (! preg_match('/^([\'"])([A-Za-z0-9_]+)\1$/D', trim($arg), $lit)) {
                return null;
            }
            $tables[] = $lit[2];
        }
        // Schema::dropColumns('t', [...]) is read for the tables of the plan only: a drop on any other table cannot be cleared
        if (preg_match_all('/Schema::dropColumns\(\s*([^,)]*)/', $up, $dm)) {
            foreach ($dm[1] as $arg) {
                if (! preg_match('/^([\'"])([A-Za-z0-9_]+)\1$/D', trim($arg), $lit) || ! in_array($lit[2], $tables, true)) {
                    return null;
                }
            }
        }
        $names = [];
        foreach (token_get_all($src) as $t) {
            if (is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING) {
                $v = substr($t[1], 1, -1);
                if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $v) && ! in_array($v, ['id', 'created_at', 'updated_at', 'deleted_at'], true)) {
                    $names[$v] = $v;
                }
            }
        }

        return ['tables' => array_values(array_unique($tables)), 'names' => array_values($names)];
    }

    /** a dropColumn(s) call whose argument holds a concatenation, an interpolation or a function call */
    private static function buildsDropName(string $up): bool
    {
        if (! preg_match_all('/\bdrop(?:Columns?)\s*\(/i', $up, $m, PREG_OFFSET_CAPTURE)) {
            return false;
        }
        foreach ($m[0] as [$text, $at]) {
            $depth = 1;
            $arg = '';
            for ($i = $at + strlen($text), $n = strlen($up); $i < $n && $depth > 0; $i++) {
                $depth += $up[$i] === '(' ? 1 : ($up[$i] === ')' ? -1 : 0);
                $arg .= $up[$i];
            }
            $arg = (string) preg_replace('/\'[^\']*\'/', "''", substr($arg, 0, -1));
            if (preg_match('/[.\"]|\w\s*\(/', $arg)) {
                return true;
            }
        }

        return false;
    }

    /** the text inside the string literals of $php (single, double, heredoc and nowdoc), each on its own line: what a SQL statement can be made of */
    private static function stringLiterals(string $php): string
    {
        $out = [];
        foreach (token_get_all("<?php\n" . $php) as $t) {
            if (! is_array($t)) {
                continue;
            }
            if ($t[0] === T_CONSTANT_ENCAPSED_STRING) {
                $out[] = substr($t[1], 1, -1);
            } elseif ($t[0] === T_ENCAPSED_AND_WHITESPACE) {
                $out[] = $t[1];
            }
        }

        return implode("\n", $out);
    }

    /**
     * Writes (insert/update/delete/...) on a table that is not the feature's own. A write whose table cannot be read
     * from the text (a model, a variable) is reported too: declare it as {table:"*", kind:"dml"} once reviewed.
     *
     * @param string[] $allowedTables the feature's tables and the tables declared in slots.data.alters with kind dml
     * @return string[]
     */
    public static function dml(string $up, string $slug, array $allowedTables, ?array $retired = null): array
    {
        $allowed = array_map('strtolower', $allowedTables);
        $retired = array_map('strtolower', $retired ?? self::retiredTables());
        // a write on a RETIRED table (one a migration dropped) needs no declaration when it sits behind Schema::hasTable of that same table:
        // an old migration that already ran keeps working, and does nothing once the table is gone
        $ok = fn (string $t) => in_array('*', $allowed, true) || in_array(strtolower($t), $allowed, true) || str_starts_with(strtolower($t), "f_{$slug}__")
            || (in_array(strtolower($t), $retired, true) && ($part = self::unguardedPart($up, $t)) !== null && self::dml($part, $slug, [], []) === []);
        $found = [];
        $verbs = 'insert|insertGetId|insertOrIgnore|insertUsing|update|updateOrInsert|upsert|delete|truncate|increment|decrement';

        // the chain of one DB::table() ends at the next DB::table(: a read loop (`foreach (DB::table('a')->get() as $r) { DB::table('b')->insert(`) writes b, not a
        if (preg_match_all('/DB::table\(\s*([\'"])([\w.]+)\1\s*\)((?:(?!DB::table\()[^;])*?)->(' . $verbs . ')\s*\(/s', $up, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $m) {
                if (! $ok($m[2])) {
                    $found[] = "{$m[4]}() on '{$m[2]}'";
                }
            }
        }
        // DB::table(<not a literal>) followed by a write
        if (preg_match_all('/DB::table\(\s*(?![\'"][\w.]+[\'"]\s*\))((?:(?!DB::table\()[^;])*?)->(' . $verbs . ')\s*\(/s', $up, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $m) {
                if (! in_array('*', $allowed, true)) {
                    $found[] = "{$m[2]}() on a table that is not a literal";
                }
            }
        }
        if (preg_match_all('/\b(?:UPDATE(?:\s+IGNORE)?|INSERT\s+(?:IGNORE\s+)?INTO|REPLACE\s+INTO|DELETE\s+FROM|TRUNCATE(?:\s+TABLE)?)\s+`?([A-Za-z_][\w.]*)`?/i', $up, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $m) {
                if (! $ok($m[1])) {
                    $found[] = "SQL write on '{$m[1]}'";
                }
            }
        }
        // raw SQL handed to the connection or to PDO directly (getPdo()->quote only quotes a value and is fine)
        if (! in_array('*', $allowed, true) && preg_match('/getPdo\s*\(\s*\)\s*->\s*(?:exec|query|prepare)\s*\(|->\s*exec\s*\(|\baffectingStatement\s*\(/', $up)) {
            $found[] = 'raw SQL through the connection (exec / affectingStatement / getPdo)';
        }
        // SQL built at run time ('TRUN' . 'CATE TABLE x', a variable...) cannot be read: it needs the reviewed {table:"*"} declaration
        if (! in_array('*', $allowed, true)
            && preg_match('/DB::(?:statement|unprepared|insert|update|delete)\(\s*(?!(?:\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"$\\\\]|\\\\.)*")\s*[,)])/', $up)) {
            $found[] = 'SQL built at run time (first argument is not one plain string)';
        }
        $rest = (string) preg_replace('/DB::table\([^;]*;/s', '', $up);
        if (! in_array('*', $allowed, true)
            && preg_match('/\b(?!Schema::|DB::)[A-Z]\w*::(?:create|forceCreate|insert|upsert|firstOrCreate|updateOrCreate|destroy|truncate|query\(\)->(?:update|delete))\s*\(|->(?:update|delete|forceDelete|save)\s*\(/', $rest, $mm)) {
            $found[] = "model/builder write '" . trim($mm[0]) . "' (table unknown)";
        }

        return array_values(array_unique($found));
    }
}
