<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * voice-room/meow-live-backend#395 (found by Mariam's review of #17): the
 * predicate #17 shipped - `period_start >= <first of this month> AND
 * period_end <= <last of this month>` - requires the WHOLE window to fit
 * inside one calendar month. A window that opens in one month and closes in
 * the next (a weekly period straddling a month boundary - the exact shape
 * 2026_09_06_210000's own docblock already called out for user_sallaries)
 * fails BOTH halves of that AND: `period_end <= <this month's end>` fails in
 * the month it opened in, and `period_start >= <this month's start>` fails
 * in the month it closes in. The row vanishes from both months' sums
 * instead of counting in either.
 *
 * FIX: attribute the row to the month its `period_start` falls in,
 * regardless of where `period_end` lands - drop the `period_end` bound
 * entirely. Under monthly (period_start always equals the 1st of the month)
 * this selects the EXACT SAME single row #17's predicate did, so the result
 * is byte-identical today - still no client runs a sub-monthly period. Under
 * weekly/15-day/daily it now attributes every window to exactly one month
 * (the one it opened in) instead of to zero.
 *
 * NOT touching 2026_10_01_030000 (the #17 migration) - it already merged,
 * and this stage's own convention is DROP+CREATE DOES NOT ROLL BACK
 * ATOMICALLY, so a migration already live on client installs is a fact to
 * build on top of, not a file to edit after the fact (same reasoning
 * 2026_09_06_210000 itself gave for not editing 2023_05_18's migration).
 *
 * NO DATA IS TOUCHED. Only the three trigger bodies change; user_target and
 * agencies rows are read, never written, by this migration.
 */
return new class extends Migration
{
    /** The exact bodies #17 shipped (2026_10_01_030000) - restored verbatim by down(). */
    private const PREVIOUS_PREDICATE_NEW = "agency_id = NEW.agency_id AND period_start >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND period_end <= LAST_DAY(CURDATE())";
    private const PREVIOUS_PREDICATE_OLD = "agency_id = OLD.agency_id AND period_start >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND period_end <= LAST_DAY(CURDATE())";

    private const NEW_PREDICATE_NEW = "agency_id = NEW.agency_id AND period_start >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND period_start <= LAST_DAY(CURDATE())";
    private const NEW_PREDICATE_OLD = "agency_id = OLD.agency_id AND period_start >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND period_start <= LAST_DAY(CURDATE())";

    public function up(): void
    {
        $this->rebuildTriggers(self::NEW_PREDICATE_NEW, self::NEW_PREDICATE_OLD, 'period_start <= ');
    }

    public function down(): void
    {
        $this->rebuildTriggers(self::PREVIOUS_PREDICATE_NEW, self::PREVIOUS_PREDICATE_OLD, 'period_end <= ');
    }

    private function rebuildTriggers(string $newAgencyPredicate, string $oldAgencyPredicate, string $marker): void
    {
        if (!Schema::hasTable('user_target') || !Schema::hasTable('agencies')) {
            return;
        }

        $body = fn (string $predicate, string $idSource) => 'UPDATE agencies SET target_usd = ('
            . " SELECT SUM(agency_obtain) FROM user_target WHERE {$predicate} )"
            . " WHERE id = {$idSource};";

        $triggers = [
            'update_agrncy_target' => ['AFTER UPDATE', $body($newAgencyPredicate, 'NEW.agency_id')],
            'update_agrncy_target1' => ['AFTER INSERT', $body($newAgencyPredicate, 'NEW.agency_id')],
            'update_agrncy_target_after_change_agency' => ['AFTER UPDATE', $body($oldAgencyPredicate, 'OLD.agency_id')],
        ];

        foreach ($triggers as $name => [$timing, $statement]) {
            DB::unprepared("DROP TRIGGER IF EXISTS `{$name}`");
            DB::unprepared("CREATE TRIGGER `{$name}` {$timing} ON `user_target` FOR EACH ROW {$statement}");
        }

        $this->assertTriggersInstalled(array_keys($triggers), $marker);
    }

    /**
     * Read the three triggers back out of the server. Anything missing, or
     * carrying a body that does not contain the expected marker, throws - so
     * a deploy interrupted between a DROP and its CREATE stops here instead
     * of leaving agencies.target_usd quietly frozen (same contract as
     * 2026_09_06_210000's and 2026_10_01_030000's own assertTriggersInstalled()).
     *
     * @param array<int, string> $names
     */
    private function assertTriggersInstalled(array $names, string $marker): void
    {
        // Aliased on purpose - information_schema hands these back as
        // TRIGGER_NAME/ACTION_STATEMENT on MySQL 8 and lowercase on 5.7 and
        // MariaDB; pluck() reads the property exactly as the driver named it.
        $installed = DB::table('information_schema.triggers')
            ->selectRaw('TRIGGER_NAME AS trigger_name, ACTION_STATEMENT AS action_statement')
            ->where('trigger_schema', DB::getDatabaseName())
            ->where('event_object_table', 'user_target')
            ->whereIn('trigger_name', $names)
            ->pluck('action_statement', 'trigger_name');

        foreach ($names as $name) {
            $body = $installed[$name] ?? null;

            if ($body === null) {
                throw new \RuntimeException(
                    "user_target trigger `{$name}` is missing after rebuild - agencies.target_usd would stop updating. Re-run this migration."
                );
            }

            if (!str_contains($body, $marker)) {
                throw new \RuntimeException(
                    "user_target trigger `{$name}` was not replaced with the expected body. Re-run this migration."
                );
            }
        }
    }
};
