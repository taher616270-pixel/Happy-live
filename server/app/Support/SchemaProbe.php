<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The one place that answers "does this table/column exist yet?".
 *
 * These probes are cold-boot guards: the application boots before `migrate`
 * runs on a fresh install and on every deploy, so the table or column really is
 * absent for a moment and the guarded code has to survive it. They are not
 * cheap. On Laravel 10.50 `Schema::hasTable()` is NOT a targeted lookup —
 * Builder::hasTable() calls getTables(), which reads EVERY row of
 * information_schema.tables for the schema and computes
 * data_length + index_length for each one. That is 7.6 ms on a live
 * 403-table schema, reproduced locally against a full copy of the client schema
 * at 9.8-15.9 ms median. `Schema::hasColumn()` lists every column of the table:
 * 4.0-5.1 ms. A `select 1` on the same connection: 0.3 ms.
 *
 * Only a POSITIVE answer is memoised. A table cannot vanish inside a running
 * process, so "it exists" is true forever; but "it does not exist" is exactly
 * the pre-migration state, and it has to be allowed to become true without
 * restarting anything. Memoising `false` would freeze a booted-too-early worker
 * into believing the schema is still empty.
 *
 * The memo is per process, which is per worker under Octane and per request
 * under php-fpm/artisan — the same lifetime the answer is valid for.
 */
final class SchemaProbe
{
    /** @var array<string, true> */
    private static array $tables = [];

    /** @var array<string, true> */
    private static array $columns = [];

    /**
     * The tables the application asks about while it boots (settings, feature flags, configs). The first miss asks for all of them in
     * the one query, so a whole boot costs one catalogue lookup instead of one per caller.
     */
    private const BOOT_TABLES = ['settings', 'app_features', 'configs'];

    /** statement timeout of the catalogue lookups, milliseconds */
    private const TIMEOUT_MS = 3000;

    public static function hasTable(string $table): bool
    {
        return self::unlessDatabaseMissing(fn () => self::lookUpTable($table));
    }

    private static function lookUpTable(string $table): bool
    {
        if (isset(self::$tables[$table])) {
            return true;
        }

        if (self::targeted()) {
            $ask = array_values(array_unique([...self::BOOT_TABLES, $table]));
            $prefix = DB::connection()->getTablePrefix();
            $ask = array_map(fn ($t) => $prefix . $t, $ask);
            $found = DB::select(
                self::bounded('table_name as name from information_schema.tables'
                . ' where table_schema = database() and table_type = ? and table_name in (' . implode(',', array_fill(0, count($ask), '?')) . ')'),
                ['BASE TABLE', ...$ask]
            );
            foreach ($found as $row) {
                self::$tables[substr($row->name ?? $row->NAME, strlen($prefix))] = true;
            }

            return isset(self::$tables[$table]);
        }

        if (! Schema::hasTable($table)) {
            return false;
        }

        return self::$tables[$table] = true;
    }

    public static function hasColumn(string $table, string $column): bool
    {
        return self::unlessDatabaseMissing(fn () => self::lookUpColumn($table, $column));
    }

    private static function lookUpColumn(string $table, string $column): bool
    {
        $key = $table . '.' . $column;

        if (isset(self::$columns[$key])) {
            return true;
        }

        if (self::targeted()) {
            $found = DB::selectOne(
                self::bounded('1 as present from information_schema.columns where table_schema = database() and table_name = ? and column_name = ? limit 1'),
                [DB::connection()->getTablePrefix() . $table, $column]
            );

            return $found !== null ? (self::$columns[$key] = true) : false;
        }

        if (! Schema::hasColumn($table, $column)) {
            return false;
        }

        return self::$columns[$key] = true;
    }

    /**
     * A database that was never created holds no table and no column, so the answer is "no" (a clean checkout runs `composer install` and
     * `artisan` commands before the database exists). Only that one error is the answer: a refused or lost connection still throws.
     */
    private static function unlessDatabaseMissing(\Closure $ask): bool
    {
        try {
            return $ask();
        } catch (\PDOException | \Illuminate\Database\QueryException $e) {
            $pdo = $e instanceof \PDOException ? $e : $e->getPrevious();
            if ($pdo instanceof \PDOException && (int) ($pdo->errorInfo[1] ?? 0) === 1049) {
                return false;
            }

            throw $e;
        }
    }

    /** MySQL/MariaDB answer from information_schema with one targeted, time-limited query; any other driver keeps the schema builder */
    private static function targeted(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    /** a select with a statement time limit: the optimizer hint on MySQL, SET STATEMENT ... FOR on MariaDB (which ignores the hint) */
    private static function bounded(string $selectBody): string
    {
        // the idle-connection listener closes the connection after every Octane request, and only run() reopens it: ask for the PDO after that and it is null
        $connection = DB::connection();
        $connection->reconnectIfMissingConnection();
        $version = (string) $connection->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION);

        return stripos($version, 'mariadb') !== false
            ? 'SET STATEMENT max_statement_time=' . (self::TIMEOUT_MS / 1000) . ' FOR select ' . $selectBody
            : 'select /*+ MAX_EXECUTION_TIME(' . self::TIMEOUT_MS . ') */ ' . $selectBody;
    }
}
