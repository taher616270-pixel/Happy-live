<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-11-16 (big numbers): every number the wallet keeps holds up to 9e15. Two of its columns were 32-bit:
 * `users.points` (int unsigned) and `usd_transfers.value` (int). Both become bigint with the attributes they had (the
 * default, the nullability, the unsigned flag). Widening loses nothing, so no copy is taken: every value that was in the column is in
 * it afterwards. A column that is bigint already is left alone (a second run does nothing). down() narrows back only when no stored
 * value would overflow the old column. `wallet_templates.transfer_fee` stays decimal(8,2): it is a fee in dollars, and dollars are
 * real money (decimal), not a counted unit.
 */
return new class extends Migration
{
    private const LOCK_WAIT_SECONDS = 10;

    /** table => [column, widened definition, narrow definition, narrow max] */
    private function columns(): array
    {
        return [
            ['users', 'points', "BIGINT UNSIGNED NULL DEFAULT 0 COMMENT 'غرفتي المفضلة'", "INT(10) UNSIGNED NULL DEFAULT 0 COMMENT 'غرفتي المفضلة'", 4294967295],
            ['usd_transfers', 'value', 'BIGINT NOT NULL DEFAULT 0', 'INT NOT NULL DEFAULT 0', 2147483647],
        ];
    }

    public function up(): void
    {
        foreach ($this->columns() as [$table, $column, $wide]) {
            if ($this->typeOf($table, $column) !== null && $this->typeOf($table, $column) !== 'bigint') {
                $this->modify($table, $column, $wide);
            }
        }
    }

    public function down(): void
    {
        foreach ($this->columns() as [$table, $column, , $narrow, $max]) {
            if ($this->typeOf($table, $column) !== 'bigint') {
                continue;
            }
            $biggest = DB::table($table)->max($column);
            if ($biggest !== null && $biggest > $max) {
                continue;
            }
            $this->modify($table, $column, $narrow);
        }
    }

    private function typeOf(string $table, string $column): ?string
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return null;
        }
        $row = DB::selectOne('SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);

        return $row ? strtolower($row->DATA_TYPE) : null;
    }

    private function modify(string $table, string $column, string $definition): void
    {
        $previous = (int) DB::selectOne('SELECT @@session.lock_wait_timeout AS t')->t;
        DB::statement('SET SESSION lock_wait_timeout = ' . self::LOCK_WAIT_SECONDS);

        try {
            DB::statement("ALTER TABLE `{$table}` MODIFY COLUMN `{$column}` {$definition}");
        } finally {
            DB::statement('SET SESSION lock_wait_timeout = ' . $previous);
        }
    }
};
