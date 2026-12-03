<?php

declare(strict_types=1);

namespace App\Support\Seeding;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seeds a catalogue table from a JSON dump of its rows, idempotently (updateOrInsert), keeping only the columns the table really has
 * (so model-appended attributes in the dump never break the insert). The base's CatalogSeeder and the features' catalogue seeders
 * share it; a table that is not there is skipped.
 */
final class JsonCatalog
{
    /** Single-key rows, matched by $key. */
    public static function seedById(string $file, string $table, string $key = 'id'): void
    {
        foreach (self::rows($file, $table) as $r) {
            DB::table($table)->updateOrInsert([$key => $r[$key]], $r);
        }
    }

    /** Pivot rows, matched by the composite $keys. */
    public static function seedPivot(string $file, string $table, array $keys): void
    {
        foreach (self::rows($file, $table) as $r) {
            $match = [];
            foreach ($keys as $k) {
                $match[$k] = $r[$k] ?? null;
            }
            DB::table($table)->updateOrInsert($match, $r);
        }
    }

    /** @return list<array<string, mixed>> the JSON rows, reduced to the table's real columns */
    private static function rows(string $file, string $table): array
    {
        if (! file_exists($file) || ! Schema::hasTable($table)) {
            return [];
        }
        $rows = json_decode((string) file_get_contents($file), true) ?: [];
        $cols = array_flip(Schema::getColumnListing($table));

        return array_map(function ($r) use ($cols) {
            $r = array_intersect_key($r, $cols);
            // toJson() emits ISO-8601 timestamps (with T/Z) that MySQL rejects on raw insert: drop them and let the DB defaults apply
            unset($r['created_at'], $r['updated_at'], $r['deleted_at']);
            // JSON columns decode back to arrays via toJson(): re-encode so the raw DB insert stores them instead of throwing
            foreach ($r as $k => $v) {
                if (is_array($v)) {
                    $r[$k] = json_encode($v);
                }
            }

            return $r;
        }, $rows);
    }
}
