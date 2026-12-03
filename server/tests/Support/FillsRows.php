<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * Inserts one row into any table, filling every NOT NULL column that has no default
 * with a harmless value, so a test can state only the columns it is about. The shape
 * of a table is read from the database itself, which keeps the helper honest when a
 * migration adds a required column.
 */
trait FillsRows
{
    /** @var array<string, array<int, object>> */
    private array $columnCache = [];

    private int $fillSeq = 0;

    protected function fillRow(string $table, array $overrides = []): int
    {
        $row = [];

        foreach ($this->columnsOf($table) as $column) {
            $field = $column->Field;
            $type = strtolower($column->Type);

            if (str_contains((string) $column->Extra, 'auto_increment') || str_contains((string) $column->Extra, 'GENERATED')) {
                continue;
            }

            if (array_key_exists($field, $overrides)) {
                $row[$field] = $overrides[$field];
                continue;
            }

            if ($field === 'created_at' || $field === 'updated_at') {
                $row[$field] = now();
                continue;
            }

            if ($column->Default !== null || $column->Null === 'YES') {
                continue;
            }

            if (preg_match('/int|decimal|float|double|bit/', $type)) {
                $row[$field] = 0;
            } elseif (preg_match('/datetime|timestamp/', $type)) {
                $row[$field] = now();
            } elseif (str_starts_with($type, 'date')) {
                $row[$field] = now()->toDateString();
            } elseif (preg_match("/^enum\\('([^']*)'/", $type, $m)) {
                $row[$field] = $m[1];
            } elseif (str_starts_with($type, 'json')) {
                $row[$field] = '{}';
            } else {
                // unique per row (a NOT NULL string column is often also UNIQUE), cut to the column's length
                $value = $field . '_' . uniqid() . ++$this->fillSeq;
                $row[$field] = preg_match('/\((\d+)\)/', $type, $length) ? substr($value, -1 * (int) $length[1]) : $value;
            }
        }

        // columns named by the test that are not in the table's required set
        foreach ($overrides as $field => $value) {
            $row[$field] = $value;
        }

        return (int) DB::table($table)->insertGetId($row);
    }

    private function columnsOf(string $table): array
    {
        return $this->columnCache[$table] ??= DB::select("SHOW COLUMNS FROM `{$table}`");
    }
}
