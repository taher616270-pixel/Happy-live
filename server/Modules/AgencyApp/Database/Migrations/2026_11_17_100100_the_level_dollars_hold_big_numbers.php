<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Salim 11-17 (the owner's 9e15 rule): targets.usd, the old dollar figure of a level, was DECIMAL(8,2) (at most $999,999.99) and becomes
 * DECIMAL(12,2), a dollar column of the big-number guard. Widening a decimal loses nothing; the rows that hold a figure are still copied first, as they
 * are, into f_agencies__level_dollars_backup_20261117 (no backup is made twice, or for nothing to save). The column keeps its own NULL / DEFAULT, read
 * from the server.
 *
 * down() narrows back only when every figure still fits DECIMAL(8,2); otherwise it leaves the wide column alone (narrowing would cut a value).
 */
return new class extends Migration
{
    public const BACKUP = 'f_agencies__level_dollars_backup_20261117';

    private const NARROW_MAX = 999999.99;

    public function up(): void
    {
        $this->widen('targets', self::BACKUP);
    }

    public function down(): void
    {
        $this->narrow('targets');
    }

    /** @param  string  $table  the table to widen (a test passes a copy of the old shape) */
    public function widen(string $table, string $backup): void
    {
        $column = $this->column($table);
        if ($column === null || strtolower($column['COLUMN_TYPE']) === 'decimal(12,2)') {
            return;
        }

        if (! Schema::hasTable($backup) && DB::table($table)->whereNotNull('usd')->exists()) {
            DB::statement('CREATE TABLE `' . $backup . '` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `row_id` BIGINT UNSIGNED NOT NULL, '
                . '`usd` VARCHAR(40) NULL, `created_at` TIMESTAMP NULL, KEY `agencies_level_dollars_backup_row_idx` (`row_id`))');
            DB::statement('INSERT INTO `' . $backup . '` (`row_id`, `usd`, `created_at`) SELECT `id`, CAST(`usd` AS CHAR), NOW() FROM `' . $table . '` WHERE `usd` IS NOT NULL');
        }

        DB::statement('ALTER TABLE `' . $table . '` MODIFY `usd` DECIMAL(12,2)' . $this->nullAndDefault($column));
    }

    public function narrow(string $table): void
    {
        $column = $this->column($table);
        if ($column === null || strtolower($column['COLUMN_TYPE']) !== 'decimal(12,2)') {
            return;
        }
        if (DB::table($table)->where(fn ($q) => $q->where('usd', '>', self::NARROW_MAX)->orWhere('usd', '<', -self::NARROW_MAX))->exists()) {
            return;
        }
        DB::statement('ALTER TABLE `' . $table . '` MODIFY `usd` DECIMAL(8,2)' . $this->nullAndDefault($column));
    }

    /** @return array<string, mixed>|null */
    private function column(string $table): ?array
    {
        if (! Schema::hasTable($table)) {
            return null;
        }
        $row = DB::selectOne(
            "SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'usd'",
            [$table]
        );

        return $row === null ? null : (array) $row;
    }

    private function nullAndDefault(array $c): string
    {
        $sql = $c['IS_NULLABLE'] === 'YES' ? ' NULL' : ' NOT NULL';
        $default = $c['COLUMN_DEFAULT'];
        if ($default === null || strtoupper((string) $default) === 'NULL') {
            return $sql . ($c['IS_NULLABLE'] === 'YES' ? ' DEFAULT NULL' : '');
        }
        $default = trim((string) $default, "'");

        return is_numeric($default) ? $sql . ' DEFAULT ' . number_format(round((float) $default, 2), 2, '.', '') : $sql;
    }
};
