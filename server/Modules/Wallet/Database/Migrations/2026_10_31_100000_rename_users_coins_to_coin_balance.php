<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The coin balance of a user is users.coin_balance (it was users.coins): a rename that keeps every value, for a server built before the
 * rename (2022_11_18_030160 leaves the old column alone while `coins` is still there and waits for this step). Both names present, or
 * neither, is left as it is: nothing is ever merged, copied or dropped here.
 * Raw ALTER ... RENAME COLUMN (MySQL 8, MariaDB 10.5.2+), never Schema's renameColumn (DBAL). Older MariaDB has no RENAME COLUMN, so the
 * same column is re-declared with CHANGE from its own definition.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rename('coins', 'coin_balance');
    }

    public function down(): void
    {
        // nothing: a column that holds the balances is never renamed back by a rollback
    }

    private function rename(string $from, string $to): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', $from) || Schema::hasColumn('users', $to)) {
            return;
        }
        try {
            DB::statement("ALTER TABLE `users` RENAME COLUMN `{$from}` TO `{$to}`");

            return;
        } catch (\Throwable $e) {
            // no RENAME COLUMN on this server: CHANGE with the column's own definition
        }
        $c = DB::selectOne('SELECT /*+ MAX_EXECUTION_TIME(10000) */ COLUMN_TYPE t, IS_NULLABLE n, COLUMN_DEFAULT d, EXTRA e, COLUMN_COMMENT c, CHARACTER_SET_NAME cs, COLLATION_NAME co FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', ['users', $from]);
        $def = $c->t . ($c->cs ? " CHARACTER SET {$c->cs} COLLATE {$c->co}" : '') . ($c->n === 'YES' ? ' NULL' : ' NOT NULL')
            . self::defaultClause($c) . ($c->e ? ' ' . $c->e : '')
            . ($c->c !== '' ? ' COMMENT ' . DB::getPdo()->quote($c->c) : '');
        DB::statement("ALTER TABLE `users` CHANGE `{$from}` `{$to}` {$def}");
    }
    /** the DEFAULT of a column read from information_schema: MariaDB 10.4 answers the string 'NULL' for a NULL default and quotes string defaults itself */
    private static function defaultClause(object $c): string
    {
        $d = $c->d;
        if ($d === null || strtoupper((string) $d) === 'NULL') {
            return $c->n === 'YES' ? ' DEFAULT NULL' : '';
        }
        $d = (string) $d;
        if ($d !== '' && $d[0] === "'") {
            return ' DEFAULT ' . $d;
        }

        return ' DEFAULT ' . (is_numeric($d) || str_contains(strtolower($d), 'current_timestamp') ? $d : DB::getPdo()->quote($d));
    }
};
