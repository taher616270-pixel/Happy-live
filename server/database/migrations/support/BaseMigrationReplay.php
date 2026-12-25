<?php

declare(strict_types=1);

namespace Database\Migrations\Support;

use Illuminate\Database\Connectors\MySqlConnector;
use Illuminate\Database\MySqlConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Lives beside the migrations (database/migrations/support/, which the migrator does not read as migrations) so that it ships with
 * them: a migration may depend on nothing the app code carries (MigrationsDoNotDependOnApplicationCodeTest; --migrate-first ships
 * database/ alone). A wrapper loads it by path: require_once base_path('database/migrations/support/BaseMigrationReplay.php').
 *
 * A base migration that touches the tables of several features (a rename of every money table, a widening of every user id
 * column, a dead-column purge) stays in database/migrations, guarded by hasTable, so a base installed alone runs it and skips the
 * tables nobody installed. A feature whose tables it touches then replays it right after its own creates, from a wrapper migration
 * in Modules/<X>/Database/Migrations:
 *
 *   return new class extends Migration { public function up(): void { BaseMigrationReplay::replay('<base migration>', '<first migration of the feature>'); } };
 *
 * The replay runs the base migration's up() again only when the base ran it BEFORE the feature's tables existed (a base installed
 * alone, the feature installed later: the base run skipped them). Where the feature's tables were there first - every server that
 * ran these migrations before the features were separated, and a build with every module on, which runs base and feature migrations
 * in one batch in name order - the base run already did the work and the replay does nothing.
 *
 * A replay changes the feature's own tables only. The base migration reads the whole schema as it would on its own run, but every
 * statement that would change another table (a base table, another feature's) is turned into a no-op: those tables got their part
 * when the base or their feature ran it, and a later migration may have changed them since (a dropped column put back, an index
 * restored), which the replay must not undo. The feature's tables are the ones its feature.json declares plus every table its own
 * migrations create (the names before a rename included).
 */
final class BaseMigrationReplay
{
    /** the one `migrations` row of the schema baseline (database/schema/mysql-schema.sql) */
    public const BASELINE = '0000_00_00_000000_schema_baseline';

    /**
     * @param  list<string>  $alsoTables  tables of a feature this one requires that the base migration changes only when this feature is
     *                                    there (it reads this feature's table to decide): the replay may change them too
     */
    public static function replay(string $baseMigration, string $featureFirstMigration, array $alsoTables = []): void
    {
        $tables = array_merge(self::featureTables(self::callingModule()), array_map('strtolower', $alsoTables));

        self::onlyAfter($baseMigration, $featureFirstMigration, fn () => self::scopedTo($tables, fn () => self::resolve($baseMigration)->up()));
    }

    /**
     * The same condition for the feature's part of a base migration that also changes base tables (the base part must not run
     * twice): $step is that part, copied from the base migration, which skips it when the feature's tables are not there.
     */
    public static function onlyAfter(string $baseMigration, string $featureFirstMigration, callable $step): void
    {
        $base = DB::table('migrations')->where('migration', $baseMigration)->value('batch');
        // a base built from the schema baseline has no row of its own for each migration the baseline stands for: they all ran before it.
        // A migration a feature carries is no part of the baseline: it has its row only once the feature ran it.
        $carriedByAFeature = (glob(base_path('Modules/*/Database/Migrations/' . $baseMigration . '.php')) ?: []) !== [];
        if ($base === null && ! $carriedByAFeature) {
            $base = DB::table('migrations')->where('migration', self::BASELINE)->value('batch');
            // Neither the base migration's row nor the baseline's: a server that ran the old history (Meow Live, Nuo: a monolith with ~1400 `migrations` rows, no baseline row)
            // and was dumped before this migration was written. The base never ran it, so it did not do the work: the feature's replay does it, once the feature ran.
            // Every replay is guarded step by step (a server that is already right changes nothing), so running it is safe; skipping it (as this did until 2026-11-19, for
            // every migration but the two uid renames; "keep everything" meant the customer's data at upgrade time, which the backups keep, not the dead schema) left the dead columns, tables and the broken view of 2026-10-21 on Nuo and the demo while the wrapper's row said "done".
            if ($base === null && DB::table('migrations')->where('migration', $featureFirstMigration)->exists()) {
                $step();

                return;
            }
        }
        $feature = DB::table('migrations')->where('migration', $featureFirstMigration)->value('batch');

        if ($base === null || $feature === null || (int) $base >= (int) $feature) {
            return;
        }

        $step();
    }

    /**
     * The table a write statement changes, or null for a statement that changes none (a select, a show, a set).
     *
     * @internal public for the tests
     */
    public static function writeTarget(string $sql): ?string
    {
        $sql = ltrim((string) preg_replace('~^\s*(?:/\*.*?\*/\s*)+~s', '', $sql));
        $name = '`?(?:\w+`?\.`?)?(\w+)`?';
        $patterns = [
            '/^alter\s+(?:online\s+|ignore\s+)*table\s+' . $name . '/i',
            '/^create\s+(?:or\s+replace\s+)?(?:unique\s+|fulltext\s+|spatial\s+)?index\s+(?:if\s+not\s+exists\s+)?`?\w+`?\s+on\s+' . $name . '/i',
            '/^drop\s+index\s+(?:if\s+exists\s+)?`?\w+`?\s+on\s+' . $name . '/i',
            '/^update\s+(?:low_priority\s+)?(?:ignore\s+)?' . $name . '/i',
            '/^(?:insert|replace)\s+(?:low_priority\s+|delayed\s+|high_priority\s+)?(?:ignore\s+)?into\s+' . $name . '/i',
            '/^delete\s+(?:low_priority\s+)?(?:quick\s+)?(?:ignore\s+)?from\s+' . $name . '/i',
            '/^drop\s+(?:temporary\s+)?table\s+(?:if\s+exists\s+)?' . $name . '/i',
            '/^rename\s+table\s+' . $name . '/i',
            '/^truncate\s+(?:table\s+)?' . $name . '/i',
            '/^create\s+(?:temporary\s+)?table\s+(?:if\s+not\s+exists\s+)?' . $name . '/i',
            '/^create\s+(?:or\s+replace\s+)?(?:algorithm\s*=\s*\w+\s+)?(?:definer\s*=\s*\S+\s+)?(?:sql\s+security\s+\w+\s+)?view\s+' . $name . '/i',
            '/^drop\s+view\s+(?:if\s+exists\s+)?' . $name . '/i',
        ];
        foreach ($patterns as $p) {
            if (preg_match($p, $sql, $m)) {
                return strtolower($m[1]);
            }
        }

        return null;
    }

    /**
     * Runs $work on a connection whose writes reach only $tables: any other write is replaced by a no-op statement. Reads are not
     * touched. The default connection is swapped for the duration and put back after, whatever happens.
     *
     * @param  list<string>  $tables
     */
    public static function scopedTo(array $tables, callable $work): void
    {
        $connection = DB::connection();
        if (! $connection instanceof MySqlConnection) {
            $work();   // only MySQL/MariaDB is filtered; another driver replays unscoped, as before

            return;
        }

        $allowed = array_flip(array_map('strtolower', $tables));
        $filter = static function (string $sql) use ($allowed): string {
            $target = self::writeTarget($sql);

            if ($target === null || self::owns($allowed, $target)) {
                return $sql;
            }
            // a no-op that takes the statement's bindings (the driver refuses a statement with fewer placeholders than bindings)
            $placeholders = self::placeholders($sql);

            return $placeholders === 0 ? 'DO 0' : 'DO ' . implode(', ', array_fill(0, $placeholders, '?'));
        };

        $connector = new class($filter) extends MySqlConnector
        {
            public function __construct(private \Closure $filter)
            {
            }

            protected function createPdoConnection($dsn, $username, $password, $options)
            {
                $filter = $this->filter;

                return new class($dsn, $username, $password, $options, $filter) extends \PDO
                {
                    public function __construct($dsn, $username, $password, $options, private \Closure $filter)
                    {
                        parent::__construct($dsn, $username, $password, $options);
                    }

                    public function prepare(string $query, array $options = []): \PDOStatement|false
                    {
                        return parent::prepare(($this->filter)($query), $options);
                    }

                    public function exec(string $statement): int|false
                    {
                        return parent::exec(($this->filter)($statement));
                    }
                };
            }
        };

        // the schema builder skips another table's blueprint before it is built: a base migration that changes a column of a table
        // that is gone by now (dropped by a later base migration) would otherwise fail while reading that table, before any SQL
        $schema = new class($connection, $allowed) extends \Illuminate\Database\Schema\MySqlBuilder
        {
            /** @param array<string,int> $allowed */
            public function __construct(\Illuminate\Database\Connection $connection, private array $allowed)
            {
                parent::__construct($connection);
            }

            private function mine(string $table): bool
            {
                return BaseMigrationReplay::owns($this->allowed, $table);
            }

            public function table($table, \Closure $callback)
            {
                if ($this->mine($table)) {
                    parent::table($table, $callback);
                }
            }

            public function create($table, \Closure $callback)
            {
                if ($this->mine($table)) {
                    parent::create($table, $callback);
                }
            }

            public function drop($table)
            {
                if ($this->mine($table)) {
                    parent::drop($table);
                }
            }

            public function dropIfExists($table)
            {
                if ($this->mine($table)) {
                    parent::dropIfExists($table);
                }
            }

            public function dropColumns($table, $columns)
            {
                if ($this->mine($table)) {
                    parent::dropColumns($table, $columns);
                }
            }

            public function rename($from, $to)
            {
                if ($this->mine($from)) {
                    parent::rename($from, $to);
                }
            }
        };

        $pdo = $connector->connect($connection->getConfig());
        $realPdo = $connection->getRawPdo();
        $realReadPdo = $connection->getRawReadPdo();
        $connection->setPdo($pdo)->setReadPdo($pdo);
        Schema::swap($schema);
        try {
            $work();
        } finally {
            Schema::clearResolvedInstance('db.schema');
            app()->forgetInstance('db.schema');
            $connection->setPdo($realPdo)->setReadPdo($realReadPdo);
        }
    }

    /**
     * A table the replay may change: one of the feature's, or the backup copy of one (<table>_backup_20261021, <table>_dropped_columns_backup_20261021,
     * <table>_<column>_backup_20261021). The replay of a drop saves the rows or the values first; with the backup turned into a no-op, the drop that
     * follows lost them (found 2026-11-19, when the replays began to run on servers that hold data).
     *
     * @param  array<string,int>  $allowed  the feature's tables, as keys
     *
     * @internal public for the tests
     */
    public static function owns(array $allowed, string $table): bool
    {
        $table = strtolower($table);
        if (isset($allowed[$table])) {
            return true;
        }
        if (! preg_match('/_backup_\d{8}$/', $table)) {
            return false;
        }
        foreach ($allowed as $name => $_) {
            if (str_starts_with($table, $name . '_')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The positional placeholders of a statement, outside its quoted strings and identifiers.
     *
     * @internal public for the tests
     */
    public static function placeholders(string $sql): int
    {
        return substr_count((string) preg_replace('/\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"|`[^`]*`/s', '', $sql), '?');
    }

    /** The module whose wrapper migration called replay(): the first frame under Modules/<X>/. */
    private static function callingModule(): ?string
    {
        $modules = str_replace('\\', '/', base_path('Modules')) . '/';
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $file = str_replace('\\', '/', (string) ($frame['file'] ?? ''));
            if (str_starts_with($file, $modules)) {
                return explode('/', substr($file, strlen($modules)))[0];
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function featureTables(?string $module): array
    {
        if ($module === null) {
            return [];
        }
        $dir = base_path("Modules/{$module}");
        $json = json_decode((string) @file_get_contents("{$dir}/feature.json"), true);
        $tables = (array) ($json['slots']['data']['tables'] ?? []);
        foreach (glob("{$dir}/Database/Migrations/*.php") ?: [] as $file) {
            $php = (string) file_get_contents($file);
            preg_match_all('/Schema::(?:connection\([^)]*\)->)?create\(\s*[\'"](\w+)[\'"]/', $php, $created);
            preg_match_all('/Schema::(?:connection\([^)]*\)->)?rename\(\s*[\'"](\w+)[\'"]\s*,\s*[\'"](\w+)[\'"]/', $php, $renamed);
            preg_match_all('/CREATE\s+(?:OR\s+REPLACE\s+)?(?:[\w=\s`@\'%.]+?\s+)?VIEW\s+`?(\w+)`?/i', $php, $views);
            $tables = array_merge($tables, $created[1], $renamed[1], $renamed[2], $views[1]);
        }

        return array_values(array_unique(array_map('strtolower', $tables)));
    }

    private static function resolve(string $name): object
    {
        $class = Str::studly(implode('_', array_slice(explode('_', $name), 4)));
        if (class_exists($class, false)) {
            return new $class();   // an old-style named migration already loaded in this process
        }

        // the baseline replaced the base's migration history; a feature keeps the copy it replays in its own Database/Replays
        $module = self::callingModule();
        $path = $module !== null ? base_path("Modules/{$module}/Database/Replays/{$name}.php") : base_path("database/migrations/{$name}.php");
        if (! is_file($path)) {
            $path = base_path("database/migrations/{$name}.php");
        }
        if (! is_file($path)) {
            // a migration the base handed to a feature keeps its name; it lives in that feature's folder now
            $moved = glob(base_path("Modules/*/Database/Migrations/{$name}.php")) ?: [];
            $path = $moved[0] ?? $path;
        }

        if (! is_file($path)) {
            // The replay copy is gone with the base history it stood for (the
            // Mall wrapper for 2026_10_09_110100: no copy in the module, no
            // file in database/migrations). Requiring a missing file failed
            // every migrate at boot and blocked every later migration behind
            // it. The columns it added are read by no code here; warn loudly
            // and let the wrapper record as done instead of wedging boot.
            \Illuminate\Support\Facades\Log::warning("BaseMigrationReplay: {$name} has no replay copy on this server; skipping its replay.");

            return new class {
                public function up(): void
                {
                }
            };
        }

        $migration = require $path;

        return is_object($migration) ? $migration : new $class();
    }
}
