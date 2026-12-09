<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Clean separation 2026-10-21 (owner: "any dead column is dropped"): three columns of the agencies feature that no code reads or writes.
 *
 *  - user_target_earnings.owner_paid_usd: what the owner was paid, from the 2023 salary table (`owner_pide`, renamed in phase 4); the
 *    earnings engine has not written it since the agency earnings moved to their own rows.
 *  - form_fields.validation_rules and form_fields.default_value: placeholders of the first form builder; the builder keeps its rules in
 *    `is_required` and `field_options`, and the render service reads neither.
 *
 * A test pins that the code names none of them (DeadAgencyColumnsAreDroppedTest). A column that exists is dropped; one that does not is
 * skipped (idempotent, the same on every client). Before a column that holds a value is dropped, its (id, value) pairs are copied to
 * `<table>_<column>_backup_20261021` (made only then); if that copy fails the column stays. down() adds the column back (nullable, the
 * type it had) and puts the values back from the backup.
 */
return new class extends Migration
{
    /** @var array<string, array<string, string>> table => column => the type it had, as a Blueprint call */
    public array $columns = [
        'user_target_earnings' => ['owner_paid_usd' => 'decimal:8,2'],
        'form_fields' => ['validation_rules' => 'longText', 'default_value' => 'string:255'],
    ];

    public function up(): void
    {
        foreach ($this->columns as $table => $columns) {
            foreach (array_keys($columns) as $column) {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                    continue;
                }

                if ($this->holdsValues($table, $column) && ! $this->backUp($table, $column)) {
                    Log::warning("drop_the_dead_agency_columns: could not back up {$table}.{$column}, left in place");
                    continue;
                }

                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }

    public function down(): void
    {
        foreach ($this->columns as $table => $columns) {
            foreach ($columns as $column => $type) {
                if (! Schema::hasTable($table) || Schema::hasColumn($table, $column)) {
                    continue;
                }

                Schema::table($table, function (Blueprint $t) use ($column, $type) {
                    [$method, $args] = array_pad(explode(':', $type, 2), 2, null);
                    $t->{$method}($column, ...($args === null ? [] : array_map('intval', explode(',', $args))))->nullable();
                });

                $backup = $this->backupName($table, $column);
                if (Schema::hasTable($backup)) {
                    DB::statement("UPDATE `{$table}` t JOIN `{$backup}` b ON b.id = t.id SET t.`{$column}` = b.`{$column}`");
                }
            }
        }
    }

    private function holdsValues(string $table, string $column): bool
    {
        return DB::table($table)->whereNotNull($column)->exists();
    }

    private function backUp(string $table, string $column): bool
    {
        $backup = $this->backupName($table, $column);
        if (! Schema::hasTable($backup)) {
            DB::statement("CREATE TABLE `{$backup}` AS SELECT `id`, `{$column}` FROM `{$table}` WHERE `{$column}` IS NOT NULL");
        }

        return DB::table($backup)->count() === DB::table($table)->whereNotNull($column)->count();
    }

    private function backupName(string $table, string $column): string
    {
        return "{$table}_{$column}_backup_20261021";
    }
};
