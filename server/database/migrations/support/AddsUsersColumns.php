<?php

declare(strict_types=1);

namespace Database\Migrations\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lives beside the migrations (database/migrations/support/) so it ships with them: a migration may depend on nothing the app code
 * carries. A wrapper loads it by path: require_once base_path('database/migrations/support/AddsUsersColumns.php').
 *
 * The columns of `users` that a feature owns (database/schema/users-columns.json + Modules/<X>/Database/users-columns.json). The
 * feature's migration adds them with the definition they end up with after the whole migration history, so a base installed alone
 * has none of them and the feature, installed any time later, gets exactly the table every server has today. Nothing that exists
 * is touched: a server that already has the column (every one that ran the old migrations) keeps it as it is, and a column that
 * another feature of the same table also declares is added by whichever is installed first.
 *
 * A column that an older migration will rename is left to that rename while the old name is still there.
 */
final class AddsUsersColumns
{
    /**
     * @param  array<string, string>  $columns  name => the rest of the column definition ("bigint(20) DEFAULT 0 COMMENT '...'")
     * @param  array<string, string>  $indexes  name => "UNIQUE (`phone`)" | "(`lat`, `long`)" (the part after the index name)
     * @param  array<string, string>  $renamedFrom  column name => the name an older migration still renames it from
     */
    public static function add(array $columns, array $indexes = [], array $renamedFrom = []): void
    {
        foreach ($columns as $name => $definition) {
            if (Schema::hasColumn('users', $name) || (isset($renamedFrom[$name]) && Schema::hasColumn('users', $renamedFrom[$name]))) {
                continue;
            }
            DB::statement('ALTER TABLE `users` ADD COLUMN `' . $name . '` ' . $definition);
        }

        foreach ($indexes as $name => $definition) {
            if (self::hasIndex($name) || ! self::columnsExist($definition)) {
                continue;
            }
            $unique = str_starts_with($definition, 'UNIQUE');
            DB::statement('ALTER TABLE `users` ADD ' . ($unique ? 'UNIQUE ' : '') . 'INDEX `' . $name . '` ' . ltrim(substr($definition, $unique ? 6 : 0)));
        }
    }

    private static function hasIndex(string $name): bool
    {
        return DB::selectOne('SELECT 1 AS x FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1', ['users', $name]) !== null;
    }

    /** every column the index lists exists (an index of a column still waiting for its rename is left to the rename's own steps) */
    private static function columnsExist(string $definition): bool
    {
        preg_match_all('/`(\w+)`/', $definition, $m);
        foreach ($m[1] as $column) {
            if (! Schema::hasColumn('users', $column)) {
                return false;
            }
        }

        return true;
    }
}
