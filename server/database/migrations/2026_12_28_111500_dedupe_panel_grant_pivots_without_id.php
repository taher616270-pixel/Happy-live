<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Second half of 2026_12_28_110000: the grant pivots have no `id` column
 * (role_id, permission_id, timestamps only), so its self-join dedupe was
 * skipped and the unique index could not be created over 55k duplicate
 * grant rows. Dedupe through a temporary table (one row per pair, oldest
 * timestamps kept), then add the pair unique index insertOrIgnore assumed.
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string}> */
    private array $pivots = [
        'admin_role_permissions' => ['role_id', 'permission_id'],
        'admin_user_permissions' => ['user_id', 'permission_id'],
        'admin_role_users' => ['user_id', 'role_id'],
        'admin_role_menu' => ['role_id', 'menu_id'],
    ];

    public function up(): void
    {
        foreach ($this->pivots as $table => [$a, $b]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $a) || ! Schema::hasColumn($table, $b)) {
                continue;
            }
            if (DB::connection()->getDriverName() !== 'mysql') {
                continue;
            }

            $columns = Schema::getColumnListing($table);
            $select = [];
            foreach ($columns as $column) {
                $select[] = in_array($column, [$a, $b], true)
                    ? "`{$column}`"
                    : "MIN(`{$column}`) AS `{$column}`";
            }
            $tmp = $table . '_dedup_tmp';
            $columnList = implode(', ', array_map(fn ($c) => "`{$c}`", $columns));

            DB::statement("DROP TEMPORARY TABLE IF EXISTS `{$tmp}`");
            DB::statement(
                "CREATE TEMPORARY TABLE `{$tmp}` AS SELECT " . implode(', ', $select)
                . " FROM `{$table}` GROUP BY `{$a}`, `{$b}`"
            );
            DB::statement("DELETE FROM `{$table}`");
            DB::statement("INSERT INTO `{$table}` ({$columnList}) SELECT {$columnList} FROM `{$tmp}`");
            DB::statement("DROP TEMPORARY TABLE IF EXISTS `{$tmp}`");

            try {
                Schema::table($table, function (Blueprint $blueprint) use ($a, $b, $table) {
                    $blueprint->unique([$a, $b], $table . '_pair_unique');
                });
            } catch (\Throwable) {
                // The unique index already exists on a healthy database.
            }
        }
    }

    public function down(): void
    {
        // nothing: duplicates are not restored
    }
};
