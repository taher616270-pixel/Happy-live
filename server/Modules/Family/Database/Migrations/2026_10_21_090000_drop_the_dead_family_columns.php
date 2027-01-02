<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A column no code reads or writes is removed.
 *
 * Every column below was found with no reader and no writer in the server, the panel or the app (the app never receives them): the
 * old "family success / speak ban / close switch" flags the first version carried, the three rank counters that the daily
 * `family_ranks` rows replaced, `hot`, and the two operator columns of the join request.
 *
 *   families      is_success, speakswitch, update_user_id, suctime, start_time, hot, today_rank, week_rank, month_rank
 *   family_user   type, ope_user_id, ope_time, closeswitch
 *   family_levels type, sort
 *
 * Nothing is lost silently: each table that has rows copies its values (the id and the dropped columns) first into `<table>_dead_columns_backup_20261021`
 * (up() keeps it), and down() puts the columns back with their values from it and then removes the copy. The columns go only when every row
 * has its copy: a run that stopped half way is completed by the next one.
 */
return new class extends Migration
{
    /** table => [column => [kind, nullable, default] as down() recreates it] */
    private const DEAD = [
        'families' => [
            'is_success' => ['tinyint', true, 1],
            'speakswitch' => ['tinyint', true, null],
            'update_user_id' => ['bigint', true, null],
            'suctime' => ['int', true, null],
            'start_time' => ['int', true, null],
            'hot' => ['bigint', true, 0],
            'today_rank' => ['bigint', true, 0],
            'week_rank' => ['bigint', true, 0],
            'month_rank' => ['bigint', true, 0],
        ],
        'family_user' => [
            'type' => ['tinyint', true, null],
            'ope_user_id' => ['bigint', true, null],
            'ope_time' => ['int', true, null],
            'closeswitch' => ['tinyint', true, null],
        ],
        'family_levels' => [
            'type' => ['tinyint', true, null],
            'sort' => ['int', false, 0],
        ],
    ];

    public function up(): void
    {
        $this->dropFrom('families', 'families_dead_columns_backup_20261021');
        $this->dropFrom('family_user', 'family_user_dead_columns_backup_20261021');
        $this->dropFrom('family_levels', 'family_levels_dead_columns_backup_20261021');
    }

    public function down(): void
    {
        $this->restoreTo('families', 'families_dead_columns_backup_20261021');
        $this->restoreTo('family_user', 'family_user_dead_columns_backup_20261021');
        $this->restoreTo('family_levels', 'family_levels_dead_columns_backup_20261021');
    }

    private function dropFrom(string $table, string $backup): void
    {
        $present = $this->presentOf($table);
        if ($present === []) {
            return;
        }

        if ($this->needsBackup($table, $backup)) {
            if (! Schema::hasTable($backup)) {
                Schema::create($backup, function (Blueprint $t) use ($table, $present) {
                    $t->unsignedBigInteger('id')->primary();
                    foreach ($present as $name) {
                        $this->define($t, $name, self::DEAD[$table][$name], false);
                    }
                });
            }
            $this->copyInto($table, $present);

            if ($this->needsBackup($table, $backup)) {
                throw new \RuntimeException("{$table}: the unused columns were not dropped, because {$backup} does not hold every row yet. Run php artisan feature:upgrade families --apply again: it copies the rows that are missing.");
            }
        }

        Schema::table($table, fn (Blueprint $t) => $t->dropColumn($present));
    }

    /**
     * True while a row of the table has no copy. An empty table has no value to keep (a fresh install): no copy is made for it, so the
     * install leaves no empty backup tables behind.
     */
    public function needsBackup(string $table, string $backup): bool
    {
        $rows = DB::table($table);
        if (Schema::hasTable($backup)) {
            $rows->whereNotIn('id', DB::table($backup)->select('id'));
        }

        return $rows->exists();
    }

    private function restoreTo(string $table, string $backup): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $missing = array_values(array_filter(array_keys(self::DEAD[$table]), fn (string $c): bool => ! Schema::hasColumn($table, $c)));
        if ($missing === []) {
            return;
        }

        Schema::table($table, function (Blueprint $t) use ($table, $missing) {
            foreach ($missing as $name) {
                $this->define($t, $name, self::DEAD[$table][$name], true);
            }
        });

        if (Schema::hasTable($backup)) {
            $this->copyBack($table, $backup, $missing);
            Schema::drop($backup);
        }
    }

    /** @return list<string> the dead columns this table still has */
    private function presentOf(string $table): array
    {
        if (! Schema::hasTable($table)) {
            return [];
        }

        return array_values(array_filter(array_keys(self::DEAD[$table]), fn (string $c): bool => Schema::hasColumn($table, $c)));
    }

    /**
     * Copies the rows that have no copy yet.
     *
     * @param list<string> $columns
     */
    private function copyInto(string $table, array $columns): void
    {
        $select = array_merge(['id'], $columns);
        match ($table) {
            'families' => DB::table('families_dead_columns_backup_20261021')->insertUsing($select, DB::table('families')->select($select)->whereNotIn('id', DB::table('families_dead_columns_backup_20261021')->select('id'))),
            'family_user' => DB::table('family_user_dead_columns_backup_20261021')->insertUsing($select, DB::table('family_user')->select($select)->whereNotIn('id', DB::table('family_user_dead_columns_backup_20261021')->select('id'))),
            'family_levels' => DB::table('family_levels_dead_columns_backup_20261021')->insertUsing($select, DB::table('family_levels')->select($select)->whereNotIn('id', DB::table('family_levels_dead_columns_backup_20261021')->select('id'))),
        };
    }

    /** @param list<string> $columns */
    private function copyBack(string $table, string $backup, array $columns): void
    {
        $keep = array_flip(array_values(array_filter($columns, fn (string $c): bool => Schema::hasColumn($backup, $c))));
        if ($keep === []) {
            return;
        }

        match ($table) {
            'families' => DB::table('families_dead_columns_backup_20261021')->orderBy('id')->chunk(500, function ($rows) use ($keep) {
                foreach ($rows as $row) {
                    DB::table('families')->where('id', $row->id)->update(array_intersect_key((array) $row, $keep));
                }
            }),
            'family_user' => DB::table('family_user_dead_columns_backup_20261021')->orderBy('id')->chunk(500, function ($rows) use ($keep) {
                foreach ($rows as $row) {
                    DB::table('family_user')->where('id', $row->id)->update(array_intersect_key((array) $row, $keep));
                }
            }),
            'family_levels' => DB::table('family_levels_dead_columns_backup_20261021')->orderBy('id')->chunk(500, function ($rows) use ($keep) {
                foreach ($rows as $row) {
                    DB::table('family_levels')->where('id', $row->id)->update(array_intersect_key((array) $row, $keep));
                }
            }),
        };
    }

    /** One column as it was ($withDefault) or as a plain nullable copy of its value (the backup table). */
    private function define(Blueprint $t, string $name, array $spec, bool $withDefault): void
    {
        [$kind, $nullable, $default] = $spec;
        $col = match (true) {
            $kind === 'tinyint' => $t->unsignedTinyInteger($name),
            $kind === 'int' && $nullable => $t->unsignedInteger($name),
            $kind === 'int' => $t->integer($name),
            default => $t->unsignedBigInteger($name),
        };
        if ($nullable || ! $withDefault) {
            $col->nullable();
        }
        if ($withDefault && $default !== null) {
            $col->default($default);
        }
    }
};
