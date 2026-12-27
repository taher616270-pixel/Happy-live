<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Creating a target has thrown since 2026-09-07.
 *
 *   SQLSTATE[HY000]: General error: 1364 Field 'moment' doesn't have a default value
 *
 * On that day the reel/moment quota fields were taken out of the target form by
 * owner decision — reels and moments get a mechanism of their own instead of
 * being weighted into a salary tier — and the controller code that reassembled
 * `reel1..3` / `moment1..3` went with them. What did NOT go was the schema: both
 * columns were added as a plain `string()`, which is NOT NULL with no default,
 * so every INSERT since has been missing two required columns and failing before
 * it reached the table. The panel showed a bare 500 and the admin had no way to
 * tell what was wrong.
 *
 * They are not dropped here. `TargetController::downloadTargetPdf` still explodes
 * both into `reel_parts` / `moment_parts` for the PDF view, and existing rows
 * hold real values (`"0,0,0"`, `",,"`). Removing a column something still reads
 * is a separate decision with a separate blast radius; giving it a default fixes
 * the insert without touching anything that reads.
 */
return new class extends Migration
{
    /** The vestigial pair, and what an empty one looks like to the PDF. */
    private const COLUMNS = ['moment', 'reel'];

    public function up(): void
    {
        foreach (self::COLUMNS as $column) {
            // Verify before mutating: a client may already have been repaired by
            // hand, or may never have had the 2023 migration at all.
            if (!Schema::hasColumn('targets', $column)) {
                continue;
            }

            $info = collect(DB::select('SHOW COLUMNS FROM targets'))
                ->firstWhere('Field', $column);

            // Already nullable or already defaulted — nothing to do, and doing it
            // anyway would rewrite the column type from whatever a client has.
            if (!$info || $info->Null === 'YES' || $info->Default !== null) {
                continue;
            }

            DB::statement(sprintf(
                "ALTER TABLE `targets` MODIFY `%s` VARCHAR(255) NOT NULL DEFAULT ''",
                $column
            ));
        }
    }

    public function down(): void
    {
        // Deliberately not reversed. Putting the columns back to "required with
        // no default" would restore a broken create form, and nothing depends on
        // their being required — the form stopped sending them a week ago.
    }
};
