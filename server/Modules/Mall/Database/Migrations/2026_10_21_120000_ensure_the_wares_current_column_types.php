<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The wares table of a server that installs the bag AFTER the base ran its later column migrations. Those migrations skip a server
 * without the table (2026_09_14_120100 turned top/left/right/bottom from DOUBLE into DECIMAL(8,2), 2026_10_09_160000 widened `expire`
 * to INT), so a table created now by the bag's own create migration would keep the old shapes. This brings it to the current ones.
 * Idempotent: a column that already has the current type is left alone, so on every server that had the bag all along it changes nothing.
 */
return new class extends Migration
{
    /** column => [default of the current live definition] (all NOT NULL) */
    private const DECIMALS = ['top' => 20, 'left' => 15, 'right' => 15, 'bottom' => 15];

    public function up(): void
    {
        if (! Schema::hasTable('wares')) {
            return;
        }

        foreach (self::DECIMALS as $column => $default) {
            $type = $this->typeOf($column);
            if ($type !== null && (str_starts_with($type, 'double') || str_starts_with($type, 'float'))) {
                DB::statement("ALTER TABLE `wares` MODIFY `{$column}` DECIMAL(8,2) NOT NULL DEFAULT {$default}");
            }
        }

        $expire = DB::selectOne('SELECT COLUMN_TYPE AS ct, IS_NULLABLE AS n, COLUMN_DEFAULT AS d, COLUMN_COMMENT AS cm FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', ['wares', 'expire']);
        if ($expire !== null && str_starts_with(strtolower((string) $expire->ct), 'tinyint')) {
            $default = $expire->d === null || strtoupper((string) $expire->d) === 'NULL' ? ($expire->n === 'YES' ? ' DEFAULT NULL' : '') : ' DEFAULT ' . (int) $expire->d;
            $comment = $expire->cm !== '' ? ' COMMENT ' . DB::getPdo()->quote((string) $expire->cm) : '';
            DB::statement('ALTER TABLE `wares` MODIFY `expire` INT UNSIGNED ' . ($expire->n === 'YES' ? 'NULL' : 'NOT NULL') . $default . $comment);
        }
    }

    /** not narrowed back: a value above the old width would be cut */
    public function down(): void
    {
    }

    private function typeOf(string $column): ?string
    {
        $row = DB::selectOne('SELECT COLUMN_TYPE AS ct FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', ['wares', $column]);

        return $row === null ? null : strtolower((string) $row->ct);
    }
};
