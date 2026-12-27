<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The agency target grows the room target's four periods (daily / weekly /
 * 15 days / monthly), so the rows it produces have to say WHICH window they
 * belong to instead of only which calendar month.
 *
 * WHAT THIS IS NOT. It is not a behaviour change. The period setting defaults
 * to monthly (AgencyTargetPeriod::type()), and under monthly the window is
 * exactly the (month, year) every existing row already carries. The backfill
 * below is a pure restatement of that: period_start = the 1st of
 * (add_year, add_month), period_end = its last day. No row is added, removed,
 * or has any existing column touched.
 *
 * MEASURED FIRST, on all five live databases, 2026-09-06 (read-only):
 *   user_target rows        30 in total, user_sallaries rows 66 in total
 *   rows with a NULL/0 month or year ....................... 0 on all five
 *   duplicates on (user_id, add_month, add_year) ........... 0 on all five
 *   duplicates on (user_id, agency_id, add_month, add_year)  0 on all five
 * So every row backfills to a non-NULL window, and the UNIQUE index added
 * below on user_target cannot collide with anything that exists.
 *
 * WHY user_target GETS A UNIQUE INDEX AND user_sallaries DOES NOT.
 * HostEarningsService::updateSalaries() has always written user_target with
 * updateOrCreate() on (user_id, add_month, add_year) while the table carried
 * only three plain indexes - so two concurrent salary passes for one host
 * could each miss the other's row and insert twice, and the second row's
 * agency_obtain would then be double-counted by the agencies.target_usd
 * triggers below. The index closes that, and it becomes materially more
 * likely once a month can hold thirty daily windows instead of one.
 * user_sallaries genuinely holds several rows per (user, month, year, agency):
 * measured a few such groups on two clients - that is the is_finished flag
 * separating a closed payout from the open one, so a unique index there would
 * be wrong, not protective.
 *
 * THE TRIGGERS. All three agencies.target_usd triggers summed
 * `add_month = MONTH(CURDATE()) AND add_year = YEAR(CURDATE())` - "the rows of
 * the month we are in". Rewritten to `CURDATE() BETWEEN period_start AND
 * period_end` - "the rows of the window we are in". For a monthly period those
 * two predicates select the identical set, which is why this is safe to run on
 * the five live databases today; for a daily or weekly one the old predicate
 * would have added up every window in the month and inflated the agency's
 * figure by however many windows had already closed.
 *
 * DROP + CREATE IS NOT ATOMIC, and agencies.target_usd is not cosmetic - the
 * Salaries screen pays off `old_usd + target_usd - target_token_usd`
 * (Admin/Controllers/V2/SalariesController.php:67,99). A process killed
 * between the DROP and the CREATE would leave an agency's payable figure
 * frozen. MySQL gives no transactional DDL to prevent that, so it is bounded
 * three ways instead:
 *   - Re-runnable. Every statement is DROP IF EXISTS + CREATE, and Laravel
 *     does not record a migration whose up() threw, so the retry that any
 *     failed deploy performs re-creates all three from scratch.
 *   - Fail-loud. assertTriggersInstalled() below re-reads
 *     information_schema.triggers after writing and throws unless all three
 *     exist AND carry the intended predicate. A half-applied state stops the
 *     deploy; it cannot pass silently.
 *   - Self-healing. The trigger body is `SET target_usd = (SELECT SUM(...))`,
 *     a full recompute over the whole window - never `+=`. So a gap does not
 *     accumulate error: the first user_target write after the triggers are
 *     back restores the exact figure on its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->addWindow('user_target', 'add_month', 'add_year');
        $this->addWindow('user_sallaries', 'month', 'year');

        if (Schema::hasTable('user_target') && !$this->indexExists('user_target', 'user_target_period_unique')) {
            Schema::table('user_target', function (Blueprint $table) {
                $table->unique(['user_id', 'period_type', 'period_start'], 'user_target_period_unique');
            });
        }

        $this->rebuildAgencyTargetTriggers(
            'agency_id = NEW.agency_id AND CURDATE() BETWEEN period_start AND period_end',
            'agency_id = OLD.agency_id AND CURDATE() BETWEEN period_start AND period_end'
        );
    }

    public function down(): void
    {
        $this->rebuildAgencyTargetTriggers(
            'agency_id = NEW.agency_id AND add_month = MONTH(CURDATE()) AND add_year = YEAR(CURDATE())',
            'agency_id = OLD.agency_id AND add_month = MONTH(CURDATE()) AND add_year = YEAR(CURDATE())'
        );

        if (Schema::hasTable('user_target') && $this->indexExists('user_target', 'user_target_period_unique')) {
            Schema::table('user_target', function (Blueprint $table) {
                $table->dropUnique('user_target_period_unique');
            });
        }

        foreach (['user_target', 'user_sallaries'] as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            $columns = array_values(array_filter(
                ['period_type', 'period_start', 'period_end'],
                fn ($c) => Schema::hasColumn($table, $c)
            ));
            if ($columns) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($columns));
            }
        }
    }

    /** Add the window columns to one table and restate its (month, year) into them. */
    private function addWindow(string $table, string $monthColumn, string $yearColumn): void
    {
        if (!Schema::hasTable($table) || !Schema::hasColumn($table, $monthColumn)) {
            return;
        }

        Schema::table($table, function (Blueprint $t) use ($table) {
            if (!Schema::hasColumn($table, 'period_type')) {
                $t->string('period_type', 20)->default('monthly');
            }
            if (!Schema::hasColumn($table, 'period_start')) {
                $t->date('period_start')->nullable();
            }
            if (!Schema::hasColumn($table, 'period_end')) {
                $t->date('period_end')->nullable();
            }
        });

        // LAST_DAY() rather than an arithmetic +1 month -1 day: it is the
        // month-length-aware answer for February and for the 31-day months.
        $anchor = "STR_TO_DATE(CONCAT(`{$yearColumn}`, '-', LPAD(`{$monthColumn}`, 2, '0'), '-01'), '%Y-%m-%d')";

        DB::statement(
            "UPDATE `{$table}`"
            . " SET period_type = 'monthly', period_start = {$anchor}, period_end = LAST_DAY({$anchor})"
            . " WHERE period_start IS NULL"
            . " AND `{$monthColumn}` IS NOT NULL AND `{$monthColumn}` > 0"
            . " AND `{$yearColumn}` IS NOT NULL AND `{$yearColumn}` > 0"
        );
    }

    /**
     * The three AFTER INSERT/UPDATE triggers that keep agencies.target_usd in
     * step with user_target, rebuilt around one predicate. Kept as one method
     * so up() and down() cannot define them differently by accident.
     */
    private function rebuildAgencyTargetTriggers(string $newPredicate, string $oldPredicate): void
    {
        if (!Schema::hasTable('user_target') || !Schema::hasTable('agencies')) {
            return;
        }

        $body = fn (string $predicate, string $idSource) => 'UPDATE agencies SET target_usd = ('
            . " SELECT SUM(agency_obtain) FROM user_target WHERE {$predicate} )"
            . " WHERE id = {$idSource};";

        $triggers = [
            'update_agrncy_target' => ['AFTER UPDATE', $body($newPredicate, 'NEW.agency_id')],
            'update_agrncy_target1' => ['AFTER INSERT', $body($newPredicate, 'NEW.agency_id')],
            'update_agrncy_target_after_change_agency' => ['AFTER UPDATE', $body($oldPredicate, 'OLD.agency_id')],
        ];

        foreach ($triggers as $name => [$timing, $statement]) {
            DB::unprepared("DROP TRIGGER IF EXISTS `{$name}`");
            DB::unprepared("CREATE TRIGGER `{$name}` {$timing} ON `user_target` FOR EACH ROW {$statement}");
        }

        $this->assertTriggersInstalled(array_keys($triggers), $newPredicate);
    }

    /**
     * Read the three triggers back out of the server. Anything missing, or
     * carrying a body that is not the one just written, throws - so a deploy
     * interrupted between a DROP and its CREATE stops here instead of leaving
     * agencies.target_usd quietly frozen.
     *
     * @param array<int, string> $names
     */
    private function assertTriggersInstalled(array $names, string $predicate): void
    {
        // Aliased on purpose. information_schema hands these back as
        // TRIGGER_NAME / ACTION_STATEMENT on MySQL 8 and lowercase on 5.7 and
        // MariaDB, and pluck() reads the property exactly as the driver named
        // it. Without the aliases this passed on the dev box and died on the
        // demo with "Undefined property: stdClass::$trigger_name" -- after the
        // three triggers had already been rewritten.
        $installed = DB::table('information_schema.triggers')
            ->selectRaw('TRIGGER_NAME AS trigger_name, ACTION_STATEMENT AS action_statement')
            ->where('trigger_schema', DB::getDatabaseName())
            ->where('event_object_table', 'user_target')
            ->whereIn('trigger_name', $names)
            ->pluck('action_statement', 'trigger_name');

        // The predicate differs only by NEW./OLD., so the shared tail is what
        // distinguishes the new bodies from the ones being replaced.
        $marker = 'CURDATE() BETWEEN period_start AND period_end';
        $expectNewShape = str_contains($predicate, $marker);

        foreach ($names as $name) {
            $body = $installed[$name] ?? null;

            if ($body === null) {
                throw new \RuntimeException(
                    "user_target trigger `{$name}` is missing after rebuild - agencies.target_usd would stop updating. Re-run this migration."
                );
            }

            if ($expectNewShape && !str_contains($body, $marker)) {
                throw new \RuntimeException(
                    "user_target trigger `{$name}` was not replaced with the period-aware body. Re-run this migration."
                );
            }
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('index_name', $index)
            ->exists();
    }
};
