<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A duration has no product ceiling any more - the admin types the days he wants, and the only
 * limit left is a technical one. Three columns that hold "days per unit" were TINYINT UNSIGNED (255 days at most), which is a
 * ceiling in disguise: the product (wares.expire), the super-package item and the level-interval reward. They become
 * INT UNSIGNED, keeping each one's nullability, default and comment. Widening never changes a stored value.
 *
 * Idempotent: a column that is already wider is left alone. These are small tables (products and reward rows, not user data).
 */
return new class extends Migration
{
    private const COLUMNS = [
        ['wares', 'expire'],
        ['package_rewards', 'expire'],
        ['reward_level_intervals', 'expire'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as [$table, $column]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            $info = DB::selectOne(
                'SELECT COLUMN_TYPE AS ct, IS_NULLABLE AS n, COLUMN_DEFAULT AS d, COLUMN_COMMENT AS cm FROM information_schema.COLUMNS '
                . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $column]
            );

            if ($info === null || ! str_starts_with(strtolower((string) $info->ct), 'tinyint')) {
                continue;
            }

            $default = $info->d === null || strtoupper((string) $info->d) === 'NULL' ? ($info->n === 'YES' ? ' DEFAULT NULL' : '') : ' DEFAULT ' . (int) $info->d;
            $comment = $info->cm !== '' ? ' COMMENT ' . DB::getPdo()->quote((string) $info->cm) : '';

            DB::statement("ALTER TABLE `{$table}` MODIFY `{$column}` INT UNSIGNED " . ($info->n === 'YES' ? 'NULL' : 'NOT NULL') . $default . $comment);
        }
    }

    public function down(): void
    {
        // not narrowed back: a value above 255 would be cut
    }
};
