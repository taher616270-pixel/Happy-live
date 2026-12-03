<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * level_tiers.created_by and level_tiers.updated_by (added in 2025, when the table was still called vips) are filled by nothing and read by nothing: the
 * ladder model does not list them, the panel forms have no field for them and no query orders or filters by them. They are dropped.
 *
 * The id and the values of every row that holds one are saved to a file first (storage/app/backups/level-tiers-created-by-updated-by-<date>.json): a run
 * whose file cannot be written stops before any column goes. `down` puts the two columns back, empty, and writes the saved values on the rows that are still
 * there. A column a server already lost (dropped by hand) is skipped, and a run with nothing left to drop changes nothing and writes no file.
 */
return new class extends Migration
{
    private const COLUMNS = ['created_by', 'updated_by'];

    public function up(): void
    {
        if (! Schema::hasTable('level_tiers')) {
            return;
        }

        $present = array_values(array_filter(self::COLUMNS, fn (string $column) => Schema::hasColumn('level_tiers', $column)));
        if ($present === []) {
            return;
        }

        $held = DB::table('level_tiers')
            ->select(array_merge(['id'], $present))
            ->where(function ($query) use ($present) {
                foreach ($present as $column) {
                    $query->orWhereNotNull($column);
                }
            })
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        if ($held !== []) {
            $dir = storage_path('app/backups');
            File::ensureDirectoryExists($dir);
            if (File::put($dir . '/level-tiers-created-by-updated-by-' . now()->format('Ymd-His') . '.json', json_encode($held)) === false) {
                throw new RuntimeException('could not save the created_by and updated_by of the level tiers before dropping them');
            }
        }

        Schema::table('level_tiers', fn (Blueprint $table) => $table->dropColumn($present));
    }

    public function down(): void
    {
        if (! Schema::hasTable('level_tiers')) {
            return;
        }

        Schema::table('level_tiers', function (Blueprint $table) {
            foreach (self::COLUMNS as $column) {
                if (! Schema::hasColumn('level_tiers', $column)) {
                    $table->unsignedBigInteger($column)->nullable();
                }
            }
        });

        foreach ($this->savedRows() as $row) {
            DB::table('level_tiers')->where('id', $row['id'])->update(array_intersect_key($row, array_flip(self::COLUMNS)));
        }
    }

    /** @return list<array<string,int|null>> the rows of the newest file this migration saved (none when it never saved one) */
    private function savedRows(): array
    {
        $saved = collect(File::glob(storage_path('app/backups/level-tiers-created-by-updated-by-*.json')))->sort()->last();

        return $saved ? (json_decode(File::get($saved), true) ?: []) : [];
    }
};
