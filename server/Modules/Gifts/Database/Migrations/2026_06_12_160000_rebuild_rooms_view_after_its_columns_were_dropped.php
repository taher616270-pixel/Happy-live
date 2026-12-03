<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A view built with SELECT * does not stay a SELECT *.
 *
 * 2023_01_17_124336_create_rooms_view created rooms_view_with_today_rank as
 * `SELECT *, (...) AS today_rank FROM rooms AS r`. MySQL expands the `*` at
 * CREATE time and stores the concrete column list, so the stored definition
 * names every column `rooms` had in January 2023 - week_star among them.
 *
 * 2026_06_12_150000 then dropped ten dead columns from `rooms`, week_star
 * included, and did not touch the view. MySQL allows that: nothing complains
 * until something reads the view, and then it is error 1356, "references
 * invalid table(s) or column(s)".
 *
 * Three consequences, all measured on a clean database (2026-09-07):
 *
 *  1. Every fresh install has carried a broken view since 2026-06-12. No
 *     application code reads it (verified: zero references outside the
 *     migrations that create it), so nobody noticed.
 *  2. mysqldump aborts on it - which is why `--force` was made mandatory in
 *     deploy/remote-apply.sh. `--force` continues past ANY error, so that
 *     workaround also hid every other dump failure behind it.
 *  3. 2026_09_07_000000_recreate_views_with_invoker_security rebuilds each
 *     view from its own stored definition, so it inherited the stale column
 *     list and died - taking a fresh install's whole migrate run with it.
 *
 * This migration rebuilds the view from source, against whatever columns
 * `rooms` has now. It runs after the drop and before the INVOKER rewrite, so
 * a fresh install produces a valid view and the rewrite has something it can
 * recreate. On an installed database it is a harmless refresh.
 */
return new class extends Migration
{
    private const VIEW = 'rooms_view_with_today_rank';

    public function up(): void
    {
        if (!Schema::hasTable('rooms')) {
            return;
        }

        // Same body as 2023_01_17_124336, re-expanded against today's columns.
        //
        // SQL SECURITY INVOKER, not the CREATE VIEW default. On a database
        // that has already run 2026_09_07_000000, that migration will not run
        // again, so a plain CREATE VIEW here would quietly hand this view back
        // to a named database account - and a view bound to an account breaks
        // the moment the schema is restored somewhere that account does not
        // exist, taking mysqldump with it. That is exactly what happened: this
        // migration was written without it and the guard caught it on the
        // shard databases, which are clones of a schema where the INVOKER
        // rewrite had already been recorded.
        DB::statement('DROP VIEW IF EXISTS `' . self::VIEW . '`');
        DB::statement('
            CREATE OR REPLACE SQL SECURITY INVOKER VIEW `' . self::VIEW . '` AS
            SELECT r.*, (
                SELECT SUM(giftPrice) FROM gift_logs
                WHERE roomowner_id = r.uid
                  AND CAST(created_at AS DATE) = CAST(NOW() AS DATE)
            ) AS today_rank
            FROM rooms AS r
        ');

        // A view that cannot be read is the whole defect, so prove it can be
        // read rather than trusting that CREATE VIEW succeeding means anything
        // - it succeeds for a broken definition too.
        try {
            DB::select('SELECT * FROM `' . self::VIEW . '` LIMIT 0');
        } catch (\Throwable $e) {
            throw new \RuntimeException(
                self::VIEW . ' was rebuilt and still cannot be read: ' . $e->getMessage()
            );
        }
    }

    public function down(): void
    {
        // Leaving it in place: the previous state was a view that errors on
        // read, and restoring that is not a rollback anyone wants.
    }
};
