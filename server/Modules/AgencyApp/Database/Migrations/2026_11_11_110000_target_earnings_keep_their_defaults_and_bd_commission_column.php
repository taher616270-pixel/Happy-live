<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two things 2025_06_11_115631_alter_agency_sallary_precision_in_user_sallaries_table's column edits
 * left behind on a schema migrated under Laravel 12 / MySQL 8 (measured on every 3307 test database,
 * 2026-11-11), put right additively:
 *
 *   1. editing a decimal column without restating its default drops the DEFAULT 0 the create migration gave
 *      earning_usd / agency_earning_usd / cut_amount / db / app_profit (user_target_earnings) and
 *      earning_usd / cut_amount (agency_target_earnings). Under STRICT_TRANS_TABLES every INSERT that
 *      leaves one of them out fails with 1364 - HostEarningsService's quiet-window row, the observer's
 *      agency aggregate row, UnitTargetLedger's unit row.
 *   2. the same edit spelled the BD column in lower case, so the column created as `dB` (2025_04_24_144821)
 *      came out of it as `db`, and the phase-4 column move (2026_10_04_000100, exact-case) found no `dB`
 *      and never produced bd_commission_usd, the column the code reads and writes.
 *
 * ADDITIVE ONLY (the feature installer refuses anything else): bd_commission_usd is ADDED when it is
 * missing, the figures of `db` / `dB` are COPIED into it where it is still 0, and the old column is left in
 * place with a DEFAULT 0 so no INSERT fails on it. Nothing is renamed, altered in type or dropped; the code
 * reads bd_commission_usd only. Idempotent: each step checks the schema before it acts.
 *
 * Driver: runs on the `mysql` driver, which is what every client (MySQL 8 and MariaDB alike) and the
 * test databases connect with; any other driver has none of this history and is skipped.
 */
return new class extends Migration
{
    private const DEFAULTS = [
        'user_target_earnings' => ['earning_usd', 'agency_earning_usd', 'cut_amount', 'app_profit', 'bd_commission_usd', 'db'],
        'agency_target_earnings' => ['earning_usd', 'cut_amount'],
    ];

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        if (Schema::hasTable('user_target_earnings') && ! $this->hasColumnAnyCase('user_target_earnings', 'bd_commission_usd')) {
            Schema::table('user_target_earnings', function (Blueprint $table) {
                $table->decimal('bd_commission_usd', 20, 4)->default(0);
            });

            if ($this->hasColumnAnyCase('user_target_earnings', 'db')) {
                // The figures the old column still holds, carried into the column the code reads.
                DB::statement('UPDATE `user_target_earnings` SET `bd_commission_usd` = `db` WHERE `bd_commission_usd` = 0 AND `db` <> 0');
            }
        } elseif (Schema::hasTable('user_target_earnings')
            && $this->hasColumnAnyCase('user_target_earnings', 'bd_commission_usd')
            && $this->hasColumnAnyCase('user_target_earnings', 'db')) {
            // Both: the old column must not keep a figure the live column lacks.
            DB::statement('UPDATE `user_target_earnings` SET `bd_commission_usd` = `db` WHERE `bd_commission_usd` = 0 AND `db` <> 0');
        }

        foreach (self::DEFAULTS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($columns as $column) {
                if ($this->needsDefault($table, $column)) {
                    DB::statement("ALTER TABLE `{$table}` ALTER `{$column}` SET DEFAULT 0");
                }
            }
        }
    }

    public function down(): void
    {
        // nothing: the defaults are what the create migrations gave, and the added column stays
    }

    private function hasColumnAnyCase(string $table, string $column): bool
    {
        return (bool) DB::selectOne(
            'SELECT 1 AS found FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND LOWER(COLUMN_NAME) = ?',
            [$table, strtolower($column)]
        );
    }

    private function needsDefault(string $table, string $column): bool
    {
        $row = DB::selectOne(
            'SELECT IS_NULLABLE, COLUMN_DEFAULT, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND LOWER(COLUMN_NAME) = ?',
            [$table, strtolower($column)]
        );

        if ($row === null) {
            return false;
        }

        $row = (array) $row;

        return ($row['IS_NULLABLE'] ?? '') === 'NO'
            && ($row['COLUMN_DEFAULT'] ?? null) === null
            && ! str_contains(strtolower((string) ($row['EXTRA'] ?? '')), 'generated');
    }
};
