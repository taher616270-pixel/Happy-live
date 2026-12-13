<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The first build of the uid / client_key rename re-declared the renamed columns with CHANGE on a MariaDB older than 10.5.2 and wrote the DEFAULT as the
 * four-letter STRING 'NULL' (information_schema answers 'NULL' for a NULL default there). Two users saved after that share the value 'NULL' and the unique
 * index refuses the second one. A server whose columns are right is untouched; a server that got the string default gets a real NULL default, and the
 * rows that took the string get NULL back. MySQL 8 and MariaDB 10.5.2+ rename natively and never had the problem.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'users' => ['uid', 'firebase_uid'],
        'chat_messages' => ['client_key'],
        'wallet_logs' => ['operation_key'],
        'agency_wallet_logs' => ['operation_key'],
        'shipping_admin_transactions' => ['operation_key'],
        'gift_logs' => ['room_boom_key'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }
                $row = DB::selectOne('SELECT /*+ MAX_EXECUTION_TIME(10000) */ COLUMN_DEFAULT d, IS_NULLABLE n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
                if ($row === null || $row->n !== 'YES') {
                    continue;
                }
                $d = (string) $row->d;
                // a real NULL default reads as NULL / the bare word NULL; the string default reads quoted, or as the same four letters on the MySQL family
                if ($d === "'NULL'" || ($d === 'NULL' && DB::table($table)->where($column, 'NULL')->exists())) {
                    DB::statement("ALTER TABLE `{$table}` ALTER COLUMN `{$column}` SET DEFAULT NULL");
                }
                DB::table($table)->where($column, 'NULL')->update([$column => null]);
            }
        }
    }

    public function down(): void
    {
        // a repair is not undone
    }
};
