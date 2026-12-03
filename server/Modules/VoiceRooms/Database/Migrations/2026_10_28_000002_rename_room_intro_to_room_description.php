<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The room's text is called room_description (it was room_intro): a rename that keeps every value.
 * Raw ALTER ... RENAME COLUMN (MySQL 8, MariaDB 10.5.2+), the same shape as the chat's client_key rename.
 * Older MariaDB (10.4 test machines) has no RENAME COLUMN, so the same column is re-declared with CHANGE, from its own definition.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rename('room_intro', 'room_description');
    }

    public function down(): void
    {
        $this->rename('room_description', 'room_intro');
    }

    private function rename(string $from, string $to): void
    {
        if (! Schema::hasTable('rooms') || ! Schema::hasColumn('rooms', $from) || Schema::hasColumn('rooms', $to)) {
            return;
        }
        try {
            DB::statement("ALTER TABLE `rooms` RENAME COLUMN `{$from}` TO `{$to}`");

            return;
        } catch (\Throwable $e) {
            // no RENAME COLUMN on this server: CHANGE with the column's own definition
        }
        $c = DB::selectOne('SELECT /*+ MAX_EXECUTION_TIME(10000) */ COLUMN_TYPE t, IS_NULLABLE n, COLUMN_DEFAULT d, EXTRA e, COLUMN_COMMENT c, CHARACTER_SET_NAME cs, COLLATION_NAME co FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', ['rooms', $from]);
        $def = $c->t . ($c->cs ? " CHARACTER SET {$c->cs} COLLATE {$c->co}" : '') . ($c->n === 'YES' ? ' NULL' : ' NOT NULL')
            . self::defaultClause($c) . ($c->e ? ' ' . $c->e : '')
            . ($c->c !== '' ? ' COMMENT ' . DB::getPdo()->quote($c->c) : '');
        DB::statement("ALTER TABLE `rooms` CHANGE `{$from}` `{$to}` {$def}");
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
