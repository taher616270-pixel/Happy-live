<?php

declare(strict_types=1);

namespace App\Features;

/**
 * A feature's creation migration can meet a table that already exists
 * (a base that kept the table after an earlier removal, or a server that has it from the old code). Every
 * table created in up() must therefore be guarded, BEFORE the create, by `! Schema::hasTable('x')`,
 * `Schema::hasTable('x') === false`, or `if (Schema::hasTable('x')) { return; }`.
 *
 * Like MigrationScanner this is a text scan: an EARLY WARNING for our own reviewed catalogue, not a proof. It
 * refuses what it cannot read (a table name that is not a literal, CREATE TABLE in raw SQL without IF NOT EXISTS,
 * a create through a connection), so the unusual shapes are rejected instead of waved through. The real net is
 * the install itself: apply() snapshots the base tables before and after.
 */
final class CreateGuard
{
    /** @return string[] one line per table (or construct) created without a guard in front of it */
    public static function unguarded(string $migrationSource): array
    {
        $up = MigrationScanner::resolveConstants($migrationSource, MigrationScanner::upSource($migrationSource));
        $out = [];

        // Schema::create / Schema::connection(..)->create / ..->getSchemaBuilder()->create : literal name or not
        preg_match_all('/(?:Schema::(?:connection\([^)]*\)->)?|getSchemaBuilder\(\)->)create\(\s*([^,)]*)/', $up, $m, PREG_OFFSET_CAPTURE);
        foreach ($m[1] as $i => [$arg, $at]) {
            $arg = trim($arg);
            if (! preg_match('/^([\'"])([A-Za-z0-9_]+)\1$/D', $arg, $lit)) {
                $out[] = "creates a table whose name is not a string literal ($arg)";
                continue;
            }
            if (! self::guardedBefore($up, $lit[2], $m[0][$i][1])) {
                $out[] = $lit[2];
            }
        }

        // raw SQL
        if (preg_match_all('/CREATE\s+(?:TEMPORARY\s+)?TABLE\s+(?!IF\s+NOT\s+EXISTS)`?([A-Za-z0-9_]+)/i', $up, $raw)) {
            foreach ($raw[1] as $t) {
                $out[] = "{$t} (raw CREATE TABLE without IF NOT EXISTS)";
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * The create must be INSIDE the block that only runs when the table is missing (`if (! hasTable) { ... create }`,
     * `if (hasTable === false) { ... }`, or the one-statement form), or come after an early `if (hasTable) { return; }`.
     * A guard whose block does something else and closes before the create guards nothing.
     */
    private static function guardedBefore(string $up, string $table, int $createAt): bool
    {
        $t = preg_quote($table, '/');
        $has = 'Schema::hasTable\(\s*[\'"]' . $t . '[\'"]\s*\)';

        // early return: the whole rest of up() only runs when the table is missing
        if (preg_match('/if\s*\(\s*' . $has . '\s*\)\s*(?:\{\s*return\b[^;]*;\s*\}|return\b[^;]*;)/', substr($up, 0, $createAt))) {
            return true;
        }
        // one-statement form: if (! hasTable) Schema::create(...)
        if (preg_match('/if\s*\(\s*(?:!\s*' . $has . '|' . $has . '\s*===?\s*false)\s*\)\s*$/', substr($up, 0, $createAt))) {
            return true;
        }
        // block form: the create sits between the braces of the guard
        $re = '/if\s*\(\s*(?:!\s*' . $has . '|' . $has . '\s*===?\s*false)\s*\)\s*\{/';
        if (preg_match_all($re, $up, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$text, $at]) {
                $open = $at + strlen($text) - 1;
                $depth = 0;
                for ($i = $open, $n = strlen($up); $i < $n; $i++) {
                    if ($up[$i] === '{') {
                        $depth++;
                    } elseif ($up[$i] === '}' && --$depth === 0) {
                        if ($createAt > $open && $createAt < $i) {
                            return true;
                        }
                        break;
                    }
                }
            }
        }

        return false;
    }
}
