<?php

declare(strict_types=1);

namespace Database\Migrations\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lives beside the migrations (database/migrations/support/) so it ships with them: a migration may depend on nothing the app code
 * carries. A wrapper loads it by path: require_once base_path('database/migrations/support/AddsTableColumns.php').
 *
 * The columns a feature owns on a table of the base (admin_users, user_settings; users has its own AddsUsersColumns). The feature's
 * migration adds them with the definition they end up with, so a base installed alone has none of them and the feature, installed any
 * time later, gets the table every server has today. A column that exists is never touched: a server that already has it keeps it
 * as it is, and a column that two features declare is added by whichever is installed first.
 */
final class AddsTableColumns
{
    /** @param array<string, string> $columns name => the rest of the column definition ("tinyint(1) NOT NULL DEFAULT 0") */
    public static function add(string $table, array $columns): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }
        foreach ($columns as $name => $definition) {
            if (! Schema::hasColumn($table, $name)) {
                DB::statement('ALTER TABLE `' . $table . '` ADD COLUMN `' . $name . '` ' . $definition);
            }
        }
    }
}
