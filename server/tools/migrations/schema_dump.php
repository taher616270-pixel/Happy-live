<?php

/*
 * Schema parity guard - the proof that moving migrations between folders changed no schema.
 *
 * The dump is read from information_schema on a database that `php artisan migrate` has just filled: tables (engine,
 * collation), columns in position order (type, nullability, default, extra, charset, collation, generation expression),
 * indexes (unique, type, parts in order, prefix lengths, direction), foreign keys (columns, target, rules), check
 * constraints, views, triggers, routines and events (definitions with the schema name removed and whitespace collapsed), and the order the migrations actually ran (the `migrations` table by id). Everything is sorted, so two
 * dumps of the same schema are byte-identical.
 *
 * MySQL 8 functional indexes (an expression in STATISTICS.EXPRESSION) are listed explicitly under
 * `functional_indexes`. MariaDB cannot create them (the migrations that add them skip there), so a comparison that
 * involves a MariaDB dump is reported PARTIAL; the full comparison belongs on MySQL 8.
 *
 * Full comparison, before and after a move (run on a MySQL 8 server, two NEW empty databases, all modules enabled in
 * both trees; one tree is main before the move, the other the tree after it):
 *
 *   export DB_HOST=127.0.0.1 DB_PORT=3306 DB_USERNAME=... DB_PASSWORD=...
 *   (cd <tree-before> && DB_DATABASE=parity_before APP_ENV=testing php artisan migrate --force \
 *        && php tools/migrations/schema_dump.php --database=parity_before --out=before.json)
 *   (cd <tree-after>  && DB_DATABASE=parity_after  APP_ENV=testing php artisan migrate --force \
 *        && php tools/migrations/schema_dump.php --database=parity_after  --out=after.json)
 *   php tools/migrations/schema_dump.php --compare before.json after.json --require-full
 *
 * Exit codes: 0 identical (and, with --require-full, comparable in full); 1 differences; 2 identical but PARTIAL with
 * --require-full (a MariaDB dump was involved).
 */

final class SchemaDump
{
    public static function connect(string $database, array $env): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $env['DB_HOST'] ?? '127.0.0.1', $env['DB_PORT'] ?? '3306', $database);

        return new PDO($dsn, (string) ($env['DB_USERNAME'] ?? 'root'), (string) ($env['DB_PASSWORD'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    public static function dump(PDO $pdo, string $schema): array
    {
        $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        $mariadb = stripos($version, 'mariadb') !== false;
        // every read below is bounded: a stuck metadata lock must not hang a deploy box
        $pdo->exec($mariadb ? 'SET SESSION max_statement_time=300' : 'SET SESSION max_execution_time=300000');

        $q = function (string $sql) use ($pdo, $schema): array {
            $st = $pdo->prepare($sql);
            $st->execute([$schema]);

            return $st->fetchAll();
        };

        $tables = [];
        foreach ($q('SELECT TABLE_NAME AS t, ENGINE AS e, TABLE_COLLATION AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = \'BASE TABLE\' ORDER BY TABLE_NAME') as $r) {
            $tables[$r['t']] = ['engine' => $r['e'], 'collation' => $r['c'], 'columns' => [], 'indexes' => [], 'foreign_keys' => [], 'checks' => []];
        }

        foreach ($q('SELECT TABLE_NAME AS t, COLUMN_NAME AS n, COLUMN_TYPE AS ty, IS_NULLABLE AS nu, COLUMN_DEFAULT AS d, EXTRA AS x, CHARACTER_SET_NAME AS cs, COLLATION_NAME AS co, GENERATION_EXPRESSION AS g FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, ORDINAL_POSITION') as $r) {
            if (isset($tables[$r['t']])) {
                $tables[$r['t']]['columns'][] = [
                    'name' => $r['n'], 'type' => $r['ty'], 'nullable' => $r['nu'] === 'YES', 'default' => $r['d'], 'extra' => $r['x'],
                    'charset' => $r['cs'], 'collation' => $r['co'], 'generated' => $r['g'] === '' ? null : $r['g'],
                ];
            }
        }

        $hasExpression = (bool) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'information_schema' AND TABLE_NAME = 'STATISTICS' AND COLUMN_NAME = 'EXPRESSION'")->fetchColumn();
        $expression = $hasExpression ? 'EXPRESSION' : 'NULL';
        $functional = [];
        $parts = [];
        foreach ($q("SELECT TABLE_NAME AS t, INDEX_NAME AS i, NON_UNIQUE AS nu, INDEX_TYPE AS ty, SEQ_IN_INDEX AS s, COLUMN_NAME AS c, SUB_PART AS sp, COLLATION AS co, {$expression} AS ex FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX") as $r) {
            if (! isset($tables[$r['t']])) {
                continue;
            }
            $part = $r['ex'] !== null ? 'expr:' . $r['ex'] : (string) $r['c'] . ($r['sp'] !== null ? '(' . $r['sp'] . ')' : '') . ($r['co'] === 'D' ? ' DESC' : '');
            $tables[$r['t']]['indexes'][$r['i']]['unique'] = (int) $r['nu'] === 0;
            $tables[$r['t']]['indexes'][$r['i']]['type'] = $r['ty'];
            $tables[$r['t']]['indexes'][$r['i']]['parts'][] = $part;
            if ($r['ex'] !== null) {
                $functional[$r['t'] . '.' . $r['i']] = true;
            }
        }

        // Three plain reads merged here, never a JOIN: on MariaDB a join over information_schema opens every table of
        // the server and takes ~10 s per query on a 400-table schema; the same reads one by one take well under a second.
        $rules = [];
        foreach ($q('SELECT TABLE_NAME AS t, CONSTRAINT_NAME AS n, UPDATE_RULE AS ur, DELETE_RULE AS dr FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ?') as $r) {
            $rules[$r['t'] . '.' . $r['n']] = [$r['ur'], $r['dr']];
        }
        foreach ($q('SELECT TABLE_NAME AS t, CONSTRAINT_NAME AS n, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS rt, REFERENCED_COLUMN_NAME AS rc FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION') as $r) {
            if (isset($tables[$r['t']])) {
                $fk = &$tables[$r['t']]['foreign_keys'][$r['n']];
                $fk['columns'][] = $r['c'];
                $fk['references'] = $r['rt'];
                $fk['referenced_columns'][] = $r['rc'];
                [$fk['on_update'], $fk['on_delete']] = $rules[$r['t'] . '.' . $r['n']] ?? [null, null];
                unset($fk);
            }
        }

        // MariaDB names the table in CHECK_CONSTRAINTS; MySQL 8 does not and needs TABLE_CONSTRAINTS (fast there)
        $checkHasTable = (bool) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'information_schema' AND TABLE_NAME = 'CHECK_CONSTRAINTS' AND COLUMN_NAME = 'TABLE_NAME'")->fetchColumn();
        $checks = $checkHasTable
            ? $q('SELECT TABLE_NAME AS t, CONSTRAINT_NAME AS n, CHECK_CLAUSE AS cl FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ? ORDER BY TABLE_NAME, CONSTRAINT_NAME')
            : $q('SELECT tc.TABLE_NAME AS t, cc.CONSTRAINT_NAME AS n, cc.CHECK_CLAUSE AS cl FROM information_schema.CHECK_CONSTRAINTS cc JOIN information_schema.TABLE_CONSTRAINTS tc ON tc.CONSTRAINT_SCHEMA = cc.CONSTRAINT_SCHEMA AND tc.CONSTRAINT_NAME = cc.CONSTRAINT_NAME WHERE cc.CONSTRAINT_SCHEMA = ? AND tc.CONSTRAINT_TYPE = \'CHECK\' ORDER BY tc.TABLE_NAME, cc.CONSTRAINT_NAME');
        foreach ($checks as $r) {
            if (isset($tables[$r['t']])) {
                $tables[$r['t']]['checks'][$r['n']] = $r['cl'];
            }
        }

        // Programmable objects. Definitions name the schema (`db`.`table`) - the two dumps are different databases - so the
        // schema qualifier is removed and whitespace collapsed before anything is compared. DEFINER is left out (a user, not schema),
        // and so are event STARTS/ENDS/EXECUTE_AT: they default to the moment of creation.
        $norm = fn (?string $sql): ?string => $sql === null ? null : trim((string) preg_replace('/\s+/', ' ', str_replace(['`' . $schema . '`.', $schema . '.'], '', $sql)));
        $views = [];
        foreach ($q('SELECT TABLE_NAME AS n, VIEW_DEFINITION AS d, CHECK_OPTION AS c, SECURITY_TYPE AS s FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME') as $r) {
            $views[$r['n']] = ['definition' => $norm($r['d']), 'check_option' => $r['c'], 'security' => $r['s']];
        }
        $triggers = [];
        foreach ($q('SELECT TRIGGER_NAME AS n, EVENT_OBJECT_TABLE AS t, ACTION_TIMING AS ti, EVENT_MANIPULATION AS e, ACTION_ORDER AS o, ACTION_STATEMENT AS st FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ? ORDER BY TRIGGER_NAME') as $r) {
            $triggers[$r['n']] = ['table' => $r['t'], 'timing' => $r['ti'], 'event' => $r['e'], 'order' => (int) $r['o'], 'statement' => $norm($r['st'])];
        }
        $params = [];
        foreach ($q('SELECT SPECIFIC_NAME AS n, ORDINAL_POSITION AS p, PARAMETER_MODE AS m, PARAMETER_NAME AS pn, DTD_IDENTIFIER AS t FROM information_schema.PARAMETERS WHERE SPECIFIC_SCHEMA = ? ORDER BY SPECIFIC_NAME, ORDINAL_POSITION') as $r) {
            $params[$r['n']][] = [(int) $r['p'], $r['m'], $r['pn'], $r['t']];
        }
        $routines = [];
        foreach ($q('SELECT ROUTINE_NAME AS n, ROUTINE_TYPE AS ty, DTD_IDENTIFIER AS rt, ROUTINE_DEFINITION AS d, IS_DETERMINISTIC AS det, SQL_DATA_ACCESS AS acc, SECURITY_TYPE AS sec FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ? ORDER BY ROUTINE_TYPE, ROUTINE_NAME') as $r) {
            $routines[$r['ty'] . ' ' . $r['n']] = [
                'returns' => $r['rt'], 'deterministic' => $r['det'], 'data_access' => $r['acc'], 'security' => $r['sec'],
                'parameters' => $params[$r['n']] ?? [], 'definition' => $norm($r['d']),
            ];
        }
        $events = [];
        foreach ($q('SELECT EVENT_NAME AS n, EVENT_DEFINITION AS d, EVENT_TYPE AS ty, INTERVAL_VALUE AS iv, INTERVAL_FIELD AS if_, STATUS AS st, ON_COMPLETION AS oc FROM information_schema.EVENTS WHERE EVENT_SCHEMA = ? ORDER BY EVENT_NAME') as $r) {
            $events[$r['n']] = ['type' => $r['ty'], 'interval' => $r['iv'] === null ? null : $r['iv'] . ' ' . $r['if_'], 'status' => $r['st'], 'on_completion' => $r['oc'], 'definition' => $norm($r['d'])];
        }
        ksort($views);
        ksort($triggers);
        ksort($routines);
        ksort($events);

        $order = [];
        if (isset($tables['migrations'])) {
            $order = array_column($pdo->query('SELECT migration FROM `' . str_replace('`', '``', $schema) . '`.`migrations` ORDER BY id')->fetchAll(), 'migration');
        }

        foreach ($tables as &$t) {
            ksort($t['indexes']);
            ksort($t['foreign_keys']);
            ksort($t['checks']);
        }
        unset($t);
        ksort($tables);
        $functionalList = array_keys($functional);
        sort($functionalList);

        return [
            'flavor' => $mariadb ? 'mariadb' : 'mysql',
            'server' => $version,
            'functional_indexes_comparable' => ! $mariadb,
            'functional_indexes' => $functionalList,
            'tables' => $tables,
            'views' => $views,
            'triggers' => $triggers,
            'routines' => $routines,
            'events' => $events,
            'migration_order' => $order,
        ];
    }

    /**
     * @return array{differences: list<string>, warnings: list<string>, partial: bool}
     */
    public static function compare(array $before, array $after): array
    {
        $d = [];
        $w = [];

        $partial = ! ($before['functional_indexes_comparable'] ?? false) || ! ($after['functional_indexes_comparable'] ?? false);
        if ($partial) {
            $w[] = 'PARTIAL: a MariaDB dump is involved - MySQL 8 functional indexes cannot exist there, so they are NOT compared. Repeat on MySQL 8 with --require-full.';
        }
        if (($before['flavor'] ?? null) !== ($after['flavor'] ?? null)) {
            $w[] = 'the dumps come from different server flavors (' . ($before['flavor'] ?? '?') . ' / ' . ($after['flavor'] ?? '?') . '): defaults, collations and index types may differ for that reason alone';
        }

        $bt = $before['tables'] ?? [];
        $at = $after['tables'] ?? [];
        foreach (array_diff_key($bt, $at) as $name => $_) {
            $d[] = "table {$name}: only in BEFORE";
        }
        foreach (array_diff_key($at, $bt) as $name => $_) {
            $d[] = "table {$name}: only in AFTER";
        }

        foreach (array_intersect_key($bt, $at) as $name => $b) {
            $a = $at[$name];
            foreach (['engine', 'collation'] as $k) {
                if ($b[$k] !== $a[$k]) {
                    $d[] = "table {$name}: {$k} " . json_encode($b[$k]) . ' -> ' . json_encode($a[$k]);
                }
            }
            array_push($d, ...self::columnDiffs($name, $b['columns'], $a['columns']));
            array_push($d, ...self::keyedDiffs("table {$name}: index", $b['indexes'], $a['indexes']));
            array_push($d, ...self::keyedDiffs("table {$name}: foreign key", $b['foreign_keys'], $a['foreign_keys']));
            array_push($d, ...self::keyedDiffs("table {$name}: check", $b['checks'], $a['checks']));
        }

        $bf = $before['functional_indexes'] ?? [];
        $af = $after['functional_indexes'] ?? [];
        foreach (array_diff($bf, $af) as $f) {
            $d[] = "functional index {$f}: only in BEFORE";
        }
        foreach (array_diff($af, $bf) as $f) {
            $d[] = "functional index {$f}: only in AFTER";
        }

        foreach (['views' => 'view', 'triggers' => 'trigger', 'routines' => 'routine', 'events' => 'event'] as $key => $label) {
            array_push($d, ...self::keyedDiffs($label, $before[$key] ?? [], $after[$key] ?? []));
        }

        array_push($d, ...self::orderDiffs($before['migration_order'] ?? [], $after['migration_order'] ?? []));

        return ['differences' => $d, 'warnings' => $w, 'partial' => $partial];
    }

    /** @return list<string> */
    public static function orderDiffs(array $before, array $after): array
    {
        $d = [];
        foreach (array_diff($before, $after) as $m) {
            $d[] = "migration {$m}: ran BEFORE, never ran AFTER";
        }
        foreach (array_diff($after, $before) as $m) {
            $d[] = "migration {$m}: ran AFTER, never ran BEFORE";
        }
        if ($d === []) {
            if (count($before) !== count($after)) {
                $d[] = 'migration run lists differ in length: ' . count($before) . ' -> ' . count($after) . ' (a name ran twice)';
            } elseif ($before !== $after) {
                foreach ($before as $i => $m) {
                    if ($m !== $after[$i]) {
                        $d[] = "migration order differs from position {$i}: BEFORE {$m}, AFTER {$after[$i]}";
                        break;
                    }
                }
            }
        }

        return $d;
    }

    /** @return list<string> */
    private static function columnDiffs(string $table, array $before, array $after): array
    {
        $d = [];
        $b = array_column($before, null, 'name');
        $a = array_column($after, null, 'name');
        foreach (array_diff_key($b, $a) as $c => $_) {
            $d[] = "table {$table}: column {$c} only in BEFORE";
        }
        foreach (array_diff_key($a, $b) as $c => $_) {
            $d[] = "table {$table}: column {$c} only in AFTER";
        }
        foreach (array_intersect_key($b, $a) as $c => $x) {
            foreach ($x as $k => $v) {
                if ($v !== $a[$c][$k]) {
                    $d[] = "table {$table}: column {$c} {$k} " . json_encode($v) . ' -> ' . json_encode($a[$c][$k]);
                }
            }
        }
        $bo = array_values(array_intersect(array_keys($b), array_keys($a)));
        $ao = array_values(array_intersect(array_keys($a), array_keys($b)));
        if ($bo !== $ao) {
            $d[] = "table {$table}: column order differs (" . implode(',', $bo) . ' -> ' . implode(',', $ao) . ')';
        }

        return $d;
    }

    /** @return list<string> */
    private static function keyedDiffs(string $what, array $before, array $after): array
    {
        $d = [];
        foreach (array_diff_key($before, $after) as $k => $_) {
            $d[] = "{$what} {$k} only in BEFORE";
        }
        foreach (array_diff_key($after, $before) as $k => $_) {
            $d[] = "{$what} {$k} only in AFTER";
        }
        foreach (array_intersect_key($before, $after) as $k => $v) {
            if ($v !== $after[$k]) {
                $d[] = "{$what} {$k} changed: " . json_encode($v) . ' -> ' . json_encode($after[$k]);
            }
        }

        return $d;
    }

    /** @return string|null why a decoded file is not a dump this version can compare, null when it is */
    public static function shapeProblem(mixed $dump): ?string
    {
        if (! is_array($dump)) {
            return 'not a JSON object';
        }
        foreach (['tables', 'views', 'triggers', 'routines', 'events', 'migration_order'] as $key) {
            if (! isset($dump[$key]) || ! is_array($dump[$key])) {
                return "key '{$key}' is missing or not a list/object (a dump made by an older schema_dump.php must be made again)";
            }
        }

        return null;
    }

    public static function encode(array $dump): string
    {
        return json_encode($dump, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $args = array_slice($argv, 1);
    $opt = function (string $name) use ($args): ?string {
        foreach ($args as $a) {
            if (str_starts_with($a, "--{$name}=")) {
                return substr($a, strlen($name) + 3);
            }
        }

        return null;
    };

    if (in_array('--compare', $args, true)) {
        $files = array_values(array_filter($args, fn ($a) => ! str_starts_with($a, '--')));
        if (count($files) !== 2) {
            fwrite(STDERR, "usage: schema_dump.php --compare before.json after.json [--require-full]\n");
            exit(64);
        }
        $loaded = [];
        foreach ($files as $file) {
            $raw = is_file($file) ? file_get_contents($file) : false;
            $problem = $raw === false ? 'cannot be read' : SchemaDump::shapeProblem(json_decode($raw, true));
            if ($problem !== null) {
                fwrite(STDERR, "{$file}: not a usable schema dump - {$problem}\n");
                exit(1);
            }
            $loaded[] = json_decode($raw, true);
        }
        $result = SchemaDump::compare($loaded[0], $loaded[1]);
        foreach ($result['warnings'] as $w) {
            fwrite(STDERR, "WARNING: {$w}\n");
        }
        foreach ($result['differences'] as $x) {
            fwrite(STDERR, $x . "\n");
        }
        if ($result['differences'] !== []) {
            fwrite(STDOUT, count($result['differences']) . " difference(s)\n");
            exit(1);
        }
        fwrite(STDOUT, $result['partial'] ? "IDENTICAL (PARTIAL: functional indexes not compared)\n" : "IDENTICAL (full)\n");
        exit($result['partial'] && in_array('--require-full', $args, true) ? 2 : 0);
    }

    $database = $opt('database') ?? getenv('DB_DATABASE');
    $out = $opt('out');
    if (! $database || ! $out) {
        fwrite(STDERR, "usage: schema_dump.php --database=NAME --out=FILE   (connection from DB_HOST DB_PORT DB_USERNAME DB_PASSWORD)\n");
        exit(64);
    }
    $env = array_filter(array_combine(['DB_HOST', 'DB_PORT', 'DB_USERNAME', 'DB_PASSWORD'], array_map('getenv', ['DB_HOST', 'DB_PORT', 'DB_USERNAME', 'DB_PASSWORD'])), fn ($v) => $v !== false);
    $dump = SchemaDump::dump(SchemaDump::connect($database, $env), $database);
    file_put_contents($out, SchemaDump::encode($dump));
    fwrite(STDOUT, sprintf("%s: %d tables, %d migrations ran, %d functional indexes (%s)\n", $database, count($dump['tables']), count($dump['migration_order']), count($dump['functional_indexes']), $dump['server']));
    exit(0);
}
