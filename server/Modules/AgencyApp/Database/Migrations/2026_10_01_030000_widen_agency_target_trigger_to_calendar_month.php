<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * voice-room/meow-live-backend#17 (owner-approved): the three agencies.target_usd
 * triggers on user_target (rewritten by 2026_09_06_210000 to
 * `CURDATE() BETWEEN period_start AND period_end`) sum ONLY the window
 * containing today - exactly one row under the live monthly period, but under
 * any shorter one (daily/weekly/15-day - none live on any of the five
 * production databases as measured 2026-09-06 and re-confirmed by Sleem before
 * this shipped) every window that already closed this month drops out of the
 * SUM the instant a new one opens. Measured: 30 USD on day 1, 12 (not 42) on
 * day 2.
 *
 * FIX: widen the predicate from "the window containing today" to "every
 * window whose dates fall inside today's calendar month" -
 * `period_start >= <first of this month> AND period_end <= <last of this
 * month>`. Under monthly this selects the EXACT SAME single row the old
 * predicate did (period_start/period_end already span the whole month), so
 * the result is byte-identical today. Under a shorter period it now sums
 * every window closed so far THIS month, restoring real accumulation, and
 * still excludes every window from an earlier month (period_start before the
 * 1st) the same way the old predicate always did.
 *
 * NO DATA IS TOUCHED. Only the three trigger bodies change; user_target and
 * agencies rows are read, never written, by this migration.
 *
 * Same DROP+CREATE shape as 2026_09_06_210000, for the same reason: MySQL
 * gives no transactional DDL, so a process killed between the DROP and the
 * CREATE of one trigger would leave agencies.target_usd frozen for that
 * trigger. Bounded the same three ways: re-runnable (every statement is
 * DROP IF EXISTS + CREATE), fail-loud (assertTriggersInstalled() below throws
 * unless all three exist with the new predicate), self-healing (the body is
 * still a full `SET = SUM(...)` recompute, never `+=`, so a gap does not
 * accumulate error).
 */
return new class extends Migration
{
    /** The exact bodies live today - restored verbatim by down(). */
    private const OLD_PREDICATE_NEW = 'agency_id = NEW.agency_id AND CURDATE() BETWEEN period_start AND period_end';
    private const OLD_PREDICATE_OLD = 'agency_id = OLD.agency_id AND CURDATE() BETWEEN period_start AND period_end';

    private const NEW_PREDICATE_NEW = "agency_id = NEW.agency_id AND period_start >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND period_end <= LAST_DAY(CURDATE())";
    private const NEW_PREDICATE_OLD = "agency_id = OLD.agency_id AND period_start >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND period_end <= LAST_DAY(CURDATE())";

    public function up(): void
    {
        $this->rebuildTriggers(self::NEW_PREDICATE_NEW, self::NEW_PREDICATE_OLD, 'period_start >= ');
    }

    public function down(): void
    {
        $this->rebuildTriggers(self::OLD_PREDICATE_NEW, self::OLD_PREDICATE_OLD, 'CURDATE() BETWEEN period_start');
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
     * 2026_09_06_210000's own assertTriggersInstalled()).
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
