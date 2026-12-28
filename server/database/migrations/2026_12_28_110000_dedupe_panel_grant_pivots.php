<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The panel grant pivots had no unique index, so every insertOrIgnore grant
 * (feature install, appgo sync, agency bridge) inserted a fresh duplicate
 * row on every boot. admin_role_permissions reached 54k rows for 480
 * permissions, and the login request that lazy-loaded a role's permissions
 * died on it (panel 502 right after login_session_regenerated). Delete the
 * duplicates (keeping the oldest row of each pair) and add the unique index
 * insertOrIgnore always assumed, so grants stay one row per pair.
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

            if (DB::connection()->getDriverName() === 'mysql' && Schema::hasColumn($table, 'id')) {
                DB::statement(
                    "DELETE p1 FROM `{$table}` p1 JOIN `{$table}` p2 "
                    . "ON p1.`{$a}` = p2.`{$a}` AND p1.`{$b}` = p2.`{$b}` AND p1.id > p2.id"
                );
            }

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
