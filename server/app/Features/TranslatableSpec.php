<?php

declare(strict_types=1);

namespace App\Features;

/**
 * The `translatable` slot of feature.json: the text an ADMIN types into a table of the feature, which the
 * translation system then carries into every language of the app.
 *
 *   "translatable": [{"table": "f_things__rows", "column": "name", "max_length": 80, "multiline": false}]
 *
 * What is refused, and why:
 *  - a table that is not the feature's own (slots.data.tables), or one of the few BASE admin-content tables below: a feature
 *    cannot make another feature's or the base's text translatable behind its back. slots.data.alters does NOT widen this
 * ;
 *  - an item without `"written_by": "admin"`: the declaration is part of the review (who types this text?);
 *  - a column named like a language copy (`name_ar`, `title_en`...): that is the duplicated-fields pattern this system
 *    removes; the column holds the text in the DEFAULT language only;
 *  - a column that holds what a USER wrote (bio, message, comment, caption...) or a table with a user-owned row
 *    (`user_id`, `owner_id`, `author_id`, `sender_id`, `created_by`...): the text
 *    is sent to an outside model by the AI button, and users' words never leave the server that way;
 *  - a JSON column unless the item declares "json": true (otherwise the text must be one string in one column), and a missing or absurd `max_length` (the translation of
 *    a value is cut to it, and the AI is never asked for more).
 * The migration checks need the module folder; without it only the shape is validated.
 */
final class TranslatableSpec
{
    /** the language codes the system ships (resources/lang/*.json), minus `id` which is also the foreign-key suffix */
    private const LANGUAGE_SUFFIXES = ['ar', 'en', 'es', 'fa', 'he', 'hi', 'ja', 'ko', 'ms', 'nl', 'pl', 'pt', 'ru', 'tr', 'uk', 'ur', 'zh', 'cn', 'tw', 'br'];

    private const USER_TEXT_COLUMNS = ['username', 'user_name', 'display_name', 'bio', 'about', 'signature', 'status_text', 'email', 'phone', 'mobile', 'whatsapp', 'address', 'password', 'message', 'comment', 'caption', 'note', 'notes'];

    /** base tables whose rows are written by admins (the panel), so their text may be translatable */
    public const BASE_ADMIN_CONTENT_TABLES = ['ban_types', 'pages'];

    /** a title/name is short: a single-line field may not claim more */
    private const SINGLE_LINE_MAX = 500;

    /**
     * @param array<string,mixed> $manifest
     * @return list<array{code:string,path:string,message:string}>
     */
    public static function problems(mixed $translatable, array $manifest, ?string $modulePath): array
    {
        if (! is_array($translatable) || ($translatable !== [] && ! array_is_list($translatable))) {
            return [self::v('translatable_shape', 'slots.translatable', 'translatable must be a list of {table, column, max_length}')];
        }
        $own = array_map('strval', (array) ($manifest['slots']['data']['tables'] ?? []));
        $allowed = array_merge($own, self::BASE_ADMIN_CONTENT_TABLES);
        if ($translatable !== [] && $modulePath === null) {
            // the migration checks below cannot run without the folder: never skip them in silence
            $v0 = [self::v('translatable_needs_folder', 'slots.translatable', 'translatable can only be validated with the module folder (feature:validate gives it): the user-data checks read its migrations')];
        }

        $v = $v0 ?? [];
        $seen = [];
        foreach ($translatable as $i => $item) {
            $p = "slots.translatable.{$i}";
            if (! is_array($item)) {
                $v[] = self::v('translatable_item', $p, 'each item must be an object');
                continue;
            }
            foreach (array_keys($item) as $k) {
                if (! in_array($k, ['table', 'column', 'label', 'max_length', 'multiline', 'written_by', 'legacy_mirror', 'json'], true)) {
                    $v[] = self::v('translatable_unknown_key', "{$p}.{$k}", "unknown key '{$k}' (allowed: table, column, label, max_length, multiline, written_by, legacy_mirror, json)");
                }
            }
            $table = $item['table'] ?? null;
            $column = $item['column'] ?? null;
            if (! is_string($table) || ! preg_match('/^[a-z][a-z0-9_]*$/D', $table)) {
                $v[] = self::v('translatable_table', "{$p}.table", 'table must be a table name (lowercase, digits, underscore)');
                continue;
            }
            if (! is_string($column) || ! preg_match('/^[a-z][a-z0-9_]*$/D', $column)) {
                $v[] = self::v('translatable_column', "{$p}.column", 'column must be a column name (lowercase, digits, underscore)');
                continue;
            }
            if (isset($seen["{$table}.{$column}"])) {
                $v[] = self::v('translatable_duplicate', $p, "{$table}.{$column} is declared twice");
            }
            $seen["{$table}.{$column}"] = true;

            if (! in_array($table, $allowed, true)) {
                $v[] = self::v('translatable_foreign_table', "{$p}.table", "'{$table}' is not a table of this feature (slots.data.tables) or a base admin-content table (" . implode(', ', self::BASE_ADMIN_CONTENT_TABLES) . '): slots.data.alters does not make a table translatable');
            }
            if (($item['written_by'] ?? null) !== 'admin') {
                $v[] = self::v('translatable_written_by', "{$p}.written_by", 'declare "written_by": "admin": only text an admin types may be translated, and the reviewer reads this line');
            }
            $legacy = ($item['legacy_mirror'] ?? false) === true;
            if (isset($item['legacy_mirror']) && ! is_bool($item['legacy_mirror'])) {
                $v[] = self::v('translatable_legacy_mirror', "{$p}.legacy_mirror", 'legacy_mirror must be true or false');
            }
            if ($legacy && ! preg_match('/_en$/D', $column)) {
                $v[] = self::v('translatable_legacy_mirror', "{$p}.legacy_mirror", "'{$table}.{$column}' is not a default-language mirror: legacy_mirror is only for the single `*_en` text column of an old table");
            }
            if ($legacy && $modulePath !== null && in_array($table, $own, true) && self::hasLanguageSibling($modulePath, $table, $column)) {
                $v[] = self::v('translatable_legacy_mirror', "{$p}.legacy_mirror", "'{$table}' also holds the other language's copy of '{$column}': a table with both copies is not a legacy mirror (pick the mirror column first, in a request)");
            }
            if (! $legacy && (preg_match('/_(' . implode('|', self::LANGUAGE_SUFFIXES) . ')$/D', $column) || preg_match('/^(name|title|desc|description|text|body|label|content|reason)_id$/D', $column))) {
                $v[] = self::v('translatable_language_column', "{$p}.column", "'{$column}' looks like a per-language copy: keep ONE column in the default language, the other languages live in the translation system (an old table whose only text column is its mirror, e.g. items.name_en, declares \"legacy_mirror\": true)");
            }
            if (in_array($column, self::USER_TEXT_COLUMNS, true)) {
                $v[] = self::v('translatable_user_text', "{$p}.column", "'{$column}' holds text users write: only text an admin writes can be translated (and sent to the AI)");
            }
            $max = $item['max_length'] ?? null;
            if (! is_int($max) || $max < 1 || $max > 65535) {
                $v[] = self::v('translatable_max_length', "{$p}.max_length", 'max_length is required: an integer from 1 to 65535');
            } elseif ($max > self::SINGLE_LINE_MAX && ! ($item['multiline'] ?? false)) {
                $v[] = self::v('translatable_max_length', "{$p}.max_length", 'a single-line field is at most ' . self::SINGLE_LINE_MAX . ' characters; declare "multiline": true for longer text');
            }
            if (isset($item['label']) && (! is_string($item['label']) || trim($item['label']) === '' || mb_strlen($item['label']) > 80)) {
                $v[] = self::v('translatable_label', "{$p}.label", 'label is the name the admin sees for this field in the translation screen: a non-empty string of at most 80 characters');
            }
            if (isset($item['multiline']) && ! is_bool($item['multiline'])) {
                $v[] = self::v('translatable_multiline', "{$p}.multiline", 'multiline must be true or false');
            }

            if ($modulePath !== null && in_array($table, $own, true)) {
                foreach (self::migrationProblems($modulePath, $table, $column, $legacy, ($item['json'] ?? false) === true) as $x) {
                    $v[] = self::v($x[0], $p, $x[1]);
                }
            }
        }

        return $v;
    }

    /** @return list<array{0:string,1:string}> */
    private static function migrationProblems(string $modulePath, string $table, string $column, bool $legacy = false, bool $declaredJson = false): array
    {
        $out = [];
        $files = glob(rtrim($modulePath, '/\\') . '/Database/Migrations/*.php') ?: [];
        sort($files);
        // per file: the columns a LATER migration of the module takes the foreign key off (or the column itself)
        $loosened = self::columnsLoosenedLater($files, $table);
        foreach ($files as $fileIndex => $file) {
            $src = (string) file_get_contents($file);
            if (! preg_match('/[\'"]' . preg_quote($table, '/') . '[\'"]/', $src) && self::tableDefinitions($src, $table) === []) {
                continue;
            }
            // only what the migration defines ON this table counts (its Schema::create/table closure, or its raw CREATE/ALTER TABLE): a user_id of another
            // table in the same file is not this table's. created_by / updated_by are the admin audit columns of admin content, never a user's row.
            $defs = self::tableDefinitions($src, $table);
            // a file that only mentions the table (a menu row, a permission copy) defines no column of it. A Schema call whose table is not a literal, or whose
            // definition for this table is not a closure written there (a variable, [self::class, 'build']) hides the columns: the whole file is read, as it always was
            $schema = 'Schema::(?:connection\([^)]*\)->)?(?:create|table)\(\s*';
            $dynamic = preg_match('/' . $schema . '(?![\'"])/', $src) === 1
                || preg_match('/' . $schema . '[\'"]' . preg_quote($table, '/') . '[\'"]\s*,\s*+(?!(?:static\s+)?(?:function|fn)\b)/', $src) === 1;
            $body = $dynamic ? $src : implode("\n", $defs);
            // what the file takes off the table, and what it keeps for another table of the module (a map keyed by that table's name), is no column of this one
            $body = self::withoutDroppedColumns(self::withoutOtherTablesMaps($body, $table, self::moduleTables($modulePath)));
            // a foreign key to users that a later migration removes no longer makes the row the user's (the column may stay: created_by is an admin audit column)
            foreach ($loosened[$fileIndex] ?? [] as $col) {
                $body = preg_replace('/(->(?:foreign|foreignId|unsignedBigInteger|bigInteger)\(\s*\[?\s*[\'"]' . preg_quote($col, '/') . '[\'"][^;]*?(?:constrained|->on)\()\s*[\'"]users[\'"]/', '$1null', $body) ?? $body;
            }
            // a raw CREATE/ALTER TABLE names its columns bare (user_id), not in quotes
            $owner = 'user_id|[a-z]+_user_id|owner_id|creator_id|author_id|sender_id|writer_id|host_id';
            $rawOwner = false;
            foreach ($defs as $def) {
                $def = self::withoutDroppedColumns($def);
                $rawOwner =$rawOwner || (preg_match('/^\s*(?:CREATE|ALTER)\s/i', $def) === 1 && preg_match('/(?<![A-Za-z0-9_])(?:' . $owner . ')(?![A-Za-z0-9_])/i', $def) === 1);
            }
            if ($rawOwner || preg_match('/[\'"](?:' . $owner . ')[\'"]|foreignId\(\s*[\'"](?:' . $owner . ')|constrained\(\s*[\'"]users[\'"]|->on\(\s*[\'"]users[\'"]|REFERENCES\s+`?users`?(?![A-Za-z0-9_])|`(?:' . $owner . ')`/', $body)) {
                $out[] = ['translatable_user_data', "'{$table}' has a user-owned row (user_id, owner_id, author_id, sender_id...): a table of per-user rows cannot be translatable (users' words never go to the AI)"];
            }
            if (! $declaredJson && preg_match('/->json\(\s*[\'"]' . preg_quote($column, '/') . '[\'"]/', $body)) {
                $out[] = ['translatable_json_column', "'{$column}' is a json column: the translatable text must be one string column"];
            }
        }

        return array_values(array_unique($out, SORT_REGULAR));
    }

    /**
     * @param  list<string>  $files  the module's migrations, in order
     * @return array<int,list<string>> file index => columns of $table whose users foreign key (or the column) a later file removes for good:
     *                                 a re-add of the key to users, in the same file as the drop or after it, in any form, cancels it
     */
    private static function columnsLoosenedLater(array $files, string $table): array
    {
        $q = preg_quote($table, '/');
        $strings = static fn (string $arg): array => preg_match_all('/[\'"]([A-Za-z0-9_]+)[\'"]/', $arg, $m) ? $m[1] : [];
        $named = static fn (string $name): string => preg_match('/^' . $q . '_(.+)_foreign$/D', $name, $m) ? $m[1] : $name;
        $drops = [];
        $readds = [];
        foreach ($files as $i => $file) {
            $src = self::upBody((string) file_get_contents($file));
            $cols = [];
            $again = [];
            foreach (self::tableDefinitions($src, $table) as $def) {
                if (preg_match_all('/->dropForeign\(\s*(\[[^\]]*\]|[\'"][^\'"]*[\'"])/', $def, $m)) {
                    foreach ($m[1] as $arg) {
                        array_push($cols, ...array_map($named, $strings($arg)));
                    }
                }
                if (preg_match_all('/->(?:dropColumns?|dropConstrainedForeignId)\(\s*(\[[^\]]*\]|[\'"][^\'"]*[\'"])/', $def, $m)) {
                    foreach ($m[1] as $arg) {
                        array_push($cols, ...$strings($arg));
                    }
                }
                if (preg_match_all('/DROP\s+COLUMN\s+(?:IF\s+EXISTS\s+)?`?([A-Za-z0-9_]+)`?/i', $def, $m)) {
                    array_push($cols, ...$m[1]);
                }
                // the key put back: foreign(col)...on('users'), foreignId(col)->constrained('users')
                if (preg_match_all('/->(?:foreign|foreignId|unsignedBigInteger|bigInteger)\(\s*(\[[^\]]*\]|[\'"][^\'"]*[\'"])[^;]*?(?:->on\(|constrained\()\s*[\'"]users[\'"]/', $def, $m)) {
                    foreach ($m[1] as $arg) {
                        array_push($again, ...$strings($arg));
                    }
                }
            }
            // a raw DROP FOREIGN KEY whose name the migration reads from information_schema: the column is the one it filters on
            if (preg_match('/ALTER\s+TABLE\s+`?' . $q . '`?\s+DROP\s+FOREIGN\s+KEY/i', $src)) {
                if (preg_match_all('/column_name[\'"]\s*,\s*[\'"]([A-Za-z0-9_]+)[\'"]/i', $src, $m)) {
                    array_push($cols, ...$m[1]);
                }
                if (preg_match_all('/DROP\s+FOREIGN\s+KEY\s+`?([A-Za-z0-9_]+)`?/i', $src, $m)) {
                    array_push($cols, ...array_map($named, $m[1]));
                }
            }
            // a raw ALTER TABLE .. ADD [CONSTRAINT x] FOREIGN KEY (col) REFERENCES users
            if (preg_match('/ALTER\s+TABLE\s+`?' . $q . '`?/i', $src) && preg_match_all('/FOREIGN\s+KEY\s*\(\s*`?([A-Za-z0-9_]+)`?\s*\)\s*REFERENCES\s+`?users`?(?![A-Za-z0-9_])/i', $src, $m)) {
                array_push($again, ...$m[1]);
            }
            $drops[$i] = $cols;
            $readds[$i] = $again;
        }
        $out = [];
        foreach ($files as $i => $_) {
            $later = [];
            foreach ($drops as $j => $cols) {
                if ($j <= $i) {
                    continue;
                }
                foreach ($cols as $col) {
                    $back = false;
                    foreach ($readds as $k => $again) {
                        $back = $back || ($k >= $j && in_array($col, $again, true));
                    }
                    if (! $back) {
                        $later[] = $col;
                    }
                }
            }
            $out[$i] = array_values(array_unique($later));
        }

        return $out;
    }

    /** what a migration does when it runs forward: the body of up(), not of down() (the whole file when it has no up()) */
    private static function upBody(string $src): string
    {
        if (! preg_match('/function\s+up\s*\([^)]*\)[^{]*\{/', $src, $m, PREG_OFFSET_CAPTURE)) {
            return $src;
        }
        $start = $m[0][1] + strlen($m[0][0]);
        $depth = 1;
        for ($i = $start, $n = strlen($src); $i < $n && $depth > 0; $i++) {
            $depth += $src[$i] === '{' ? 1 : ($src[$i] === '}' ? -1 : 0);
        }

        return substr($src, $start, $i - $start);
    }

    /** @return list<string> the tables the module's own migrations create */
    private static function moduleTables(string $modulePath): array
    {
        $tables = [];
        foreach (glob(rtrim($modulePath, '/\\') . '/Database/Migrations/*.php') ?: [] as $file) {
            if (preg_match_all('/Schema::(?:connection\([^)]*\)->)?create\(\s*[\'"]([A-Za-z0-9_]+)[\'"]/', (string) file_get_contents($file), $m)) {
                array_push($tables, ...$m[1]);
            }
        }

        return array_values(array_unique($tables));
    }

    /** a column a migration takes off the table (dropColumn, DROP COLUMN) is not one the table has */
    private static function withoutDroppedColumns(string $src): string
    {
        $src = preg_replace('/->dropColumns?\(\s*(?:\[[^\]]*\]|[^()]*(?:\([^()]*\)[^()]*)*)\)/', '->dropColumn()', $src) ?? $src;

        return preg_replace('/DROP\s+COLUMN\s+(?:IF\s+EXISTS\s+)?`?[A-Za-z0-9_]+`?(?:\s*,\s*DROP\s+(?:COLUMN\s+)?(?:IF\s+EXISTS\s+)?`?[A-Za-z0-9_]+`?)*/i', 'DROP COLUMN', $src) ?? $src;
    }

    /**
     * Takes out of a migration the maps keyed by the name of ANOTHER table of the module (`'family_user' => ['ope_user_id' => ...]`): a file that
     * lists the columns of several tables says nothing about the declared one in the blocks of the others. The block of the declared table stays.
     *
     * @param  list<string>  $moduleTables
     */
    private static function withoutOtherTablesMaps(string $src, string $table, array $moduleTables): string
    {
        foreach ($moduleTables as $other) {
            if ($other === $table) {
                continue;
            }
            $offset = 0;
            while (preg_match('/[\'"]' . preg_quote($other, '/') . '[\'"]\s*=>\s*\[/', $src, $m, PREG_OFFSET_CAPTURE, $offset)) {
                $start = $m[0][1];
                $i = $start + strlen($m[0][0]);
                $depth = 1;
                for ($n = strlen($src); $i < $n && $depth > 0; $i++) {
                    $depth += $src[$i] === '[' ? 1 : ($src[$i] === ']' ? -1 : 0);
                }
                $src = substr($src, 0, $start) . substr($src, $i);
                $offset = $start;
            }
        }

        return $src;
    }

    /**
     * The parts of a migration that define `$table`: the body of each Schema::create/table('<table>', function ...) { ... } and each raw
     * CREATE/ALTER TABLE statement on it. Empty when the file names the table some other way (a constant, a variable): the caller then reads the whole file.
     *
     * @return list<string>
     */
    public static function tableDefinitions(string $src, string $table): array
    {
        $q = preg_quote($table, '/');
        $out = [];
        if (preg_match_all('/Schema::(?:connection\([^)]*\)->)?(?:create|table)\(\s*[\'"]' . $q . '[\'"]\s*,\s*(?:static\s+)?(?:function|fn)\b[^{]*\{/', $src, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$text, $at]) {
                $start = $at + strlen($text);
                $depth = 1;
                for ($i = $start, $n = strlen($src); $i < $n && $depth > 0; $i++) {
                    $depth += $src[$i] === '{' ? 1 : ($src[$i] === '}' ? -1 : 0);
                }
                $out[] = substr($src, $start, $i - $start);
            }
        }
        if (preg_match_all('/(?:CREATE|ALTER)\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?' . $q . '`?\b[^;]*/i', $src, $m)) {
            array_push($out, ...$m[0]);
        }

        return $out;
    }

    /** does a migration of the module give the table the `_ar` copy of an `_en` column */
    private static function hasLanguageSibling(string $modulePath, string $table, string $column): bool
    {
        $sibling = preg_replace('/_en$/D', '_ar', $column);
        foreach (glob(rtrim($modulePath, '/\\') . '/Database/Migrations/*.php') ?: [] as $file) {
            $src = (string) file_get_contents($file);
            if (preg_match('/[\'"]' . preg_quote($table, '/') . '[\'"]/', $src) && preg_match('/[\'"]' . preg_quote($sibling, '/') . '[\'"]/', $src)) {
                return true;
            }
        }

        return false;
    }

    /** @return array{code:string,path:string,message:string} */
    private static function v(string $code, string $path, string $message): array
    {
        return ['code' => $code, 'path' => $path, 'message' => $message];
    }
}
