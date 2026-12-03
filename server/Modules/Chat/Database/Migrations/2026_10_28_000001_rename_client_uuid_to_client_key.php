<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->rename('client_uuid', 'client_key');
    }

    public function down(): void
    {
        $this->rename('client_key', 'client_uuid');
    }

    private function rename(string $from, string $to): void
    {
        if (! Schema::hasTable('chat_messages') || ! Schema::hasColumn('chat_messages', $from) || Schema::hasColumn('chat_messages', $to)) {
            return;
        }
        try {
            DB::statement("ALTER TABLE `chat_messages` RENAME COLUMN `{$from}` TO `{$to}`");

            return;
        } catch (\Throwable $e) {
        }
        $c = DB::selectOne('SELECT /*+ MAX_EXECUTION_TIME(10000) */ COLUMN_TYPE t, IS_NULLABLE n, COLUMN_DEFAULT d, EXTRA e, COLUMN_COMMENT c, CHARACTER_SET_NAME cs, COLLATION_NAME co FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', ['chat_messages', $from]);
        $def = $c->t . ($c->cs ? " CHARACTER SET {$c->cs} COLLATE {$c->co}" : '') . ($c->n === 'YES' ? ' NULL' : ' NOT NULL')
            . self::defaultClause($c) . ($c->e ? ' ' . $c->e : '')
            . ($c->c !== '' ? ' COMMENT ' . DB::getPdo()->quote($c->c) : '');
        DB::statement("ALTER TABLE `chat_messages` CHANGE `{$from}` `{$to}` {$def}");
    }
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
