<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner's rule (11-16): a diamond figure holds 9e15, and a dollar figure is a decimal to the cent (Salim 11-17). user_target (the host's target row of a
 * window, written on every pass of the earnings engine) kept all six as DOUBLE:
 *   target_diamonds, user_diamonds, next_diamond  -> BIGINT        (a DOUBLE stops being exact above 2^53 and was never meant to hold a fraction)
 *   target_usd, user_obtain, agency_obtain        -> DECIMAL(15,2) (dollars; an old fraction is rounded to the nearest cent)
 * target_agency_share is a percent and stays as it is.
 *
 * Every row that holds any of the six is copied first, as it was (DOUBLE), into f_agencies__big_numbers_backup_20261117, so an upgrade loses nothing
 * the rounding changed (no backup is made twice, or for nothing to save). Each column keeps its own NULL / DEFAULT: the new definition is built from
 * the column as it is on the server, not from a migration of years ago.
 *
 * down() puts the six back to DOUBLE (a DOUBLE holds every BIGINT and DECIMAL(15,2) value it is given back, to its precision) and gives the rows their
 * original values from the backup.
 */
return new class extends Migration
{
    public const TABLE = 'user_target';

    public const BACKUP = 'f_agencies__big_numbers_backup_20261117';

    /** column => the type it takes */
    public const WIDEN = [
        'target_diamonds' => 'BIGINT',
        'user_diamonds' => 'BIGINT',
        'next_diamond' => 'BIGINT',
        'target_usd' => 'DECIMAL(15,2)',
        'user_obtain' => 'DECIMAL(15,2)',
        'agency_obtain' => 'DECIMAL(15,2)',
    ];

    public function up(): void
    {
        $this->widen(self::TABLE, self::BACKUP);
    }

    public function down(): void
    {
        $this->narrow(self::TABLE, self::BACKUP);
    }

    /** @param  string  $table  the table to widen (a test passes a copy of the old shape) */
    public function widen(string $table, string $backup): void
    {
        $columns = $this->columns($table);
        $todo = array_filter($columns, fn (array $c, string $name) => strtolower($c['DATA_TYPE']) === 'double', ARRAY_FILTER_USE_BOTH);
        if ($todo === []) {
            return;
        }

        $this->backup($table, $backup, array_keys($todo));

        $parts = [];
        foreach ($todo as $name => $c) {
            $parts[] = 'MODIFY `' . $name . '` ' . self::WIDEN[$name] . $this->nullAndDefault($c, self::WIDEN[$name]);
        }
        DB::statement('ALTER TABLE `' . $table . '` ' . implode(', ', $parts));
    }

    public function narrow(string $table, string $backup): void
    {
        $columns = $this->columns($table);
        $todo = array_filter($columns, fn (array $c) => strtolower($c['DATA_TYPE']) !== 'double');
        if ($todo === []) {
            return;
        }
        $parts = [];
        foreach ($todo as $name => $c) {
            $parts[] = 'MODIFY `' . $name . '` DOUBLE' . $this->nullAndDefault($c, 'DOUBLE');
        }
        DB::statement('ALTER TABLE `' . $table . '` ' . implode(', ', $parts));

        if (! Schema::hasTable($backup)) {
            return;
        }
        $names = array_keys($todo);
        $set = implode(', ', array_map(fn (string $n) => 't.`' . $n . '` = b.`' . $n . '`', $names));
        DB::statement('UPDATE `' . $table . '` t JOIN `' . $backup . '` b ON b.`row_id` = t.`id` AND b.`source` = ? SET ' . $set, [$table]);
    }

    /** @return array<string, array<string, mixed>> the columns of WIDEN that the table has, as information_schema describes them */
    private function columns(string $table): array
    {
        if (! Schema::hasTable($table)) {
            return [];
        }
        $rows = DB::select(
            'SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        );
        $out = [];
        foreach ($rows as $r) {
            $r = (array) $r;
            if (isset(self::WIDEN[$r['COLUMN_NAME']])) {
                $out[$r['COLUMN_NAME']] = $r;
            }
        }

        return $out;
    }

    /** the column's own NULL / NOT NULL and DEFAULT, written for the new type (a numeric default is rounded the way its values are) */
    private function nullAndDefault(array $c, string $type): string
    {
        $sql = $c['IS_NULLABLE'] === 'YES' ? ' NULL' : ' NOT NULL';
        $default = $c['COLUMN_DEFAULT'];
        if ($default === null || strtoupper((string) $default) === 'NULL') {
            return $sql . ($c['IS_NULLABLE'] === 'YES' ? ' DEFAULT NULL' : '');
        }
        $default = trim((string) $default, "'");
        if (! is_numeric($default)) {
            return $sql;
        }
        $value = match (true) {
            $type === 'BIGINT' => (string) (int) round((float) $default),
            str_starts_with($type, 'DECIMAL') => number_format(round((float) $default, 2), 2, '.', ''),
            default => $default,
        };

        return $sql . ' DEFAULT ' . $value;
    }

    /** @param  list<string>  $names */
    private function backup(string $table, string $backup, array $names): void
    {
        if (Schema::hasTable($backup)) {
            return;
        }
        $holds = DB::table($table)->where(function ($q) use ($names) {
            foreach ($names as $n) {
                $q->orWhereNotNull($n);
            }
        });
        if (! $holds->exists()) {
            return;
        }

        $cols = implode(', ', array_map(fn (string $n) => '`' . $n . '` DOUBLE NULL', array_keys(self::WIDEN)));
        DB::statement('CREATE TABLE `' . $backup . '` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `source` VARCHAR(64) NOT NULL, `row_id` BIGINT UNSIGNED NOT NULL, '
            . $cols . ', `created_at` TIMESTAMP NULL, KEY `agencies_bignum_backup_source_row_idx` (`source`, `row_id`))');

        $select = implode(', ', array_map(fn (string $n) => in_array($n, $names, true) ? '`' . $n . '`' : 'NULL', array_keys(self::WIDEN)));
        DB::statement('INSERT INTO `' . $backup . '` (`source`, `row_id`, ' . implode(', ', array_map(fn (string $n) => '`' . $n . '`', array_keys(self::WIDEN))) . ', `created_at`) '
            . 'SELECT ?, `id`, ' . $select . ', NOW() FROM `' . $table . '` WHERE ' . implode(' OR ', array_map(fn (string $n) => '`' . $n . '` IS NOT NULL', $names)), [$table]);
    }
};
