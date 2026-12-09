<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `targets` and `target_generations` cannot be changed or removed, and the
 * DATABASE is what says so - the same argument
 * 2026_09_18_050000_make_unit_target_policy_versions_immutable_in_the_database
 * already made for unit_target_policies, applied to the ladder's two tables
 * instead of one. See that migration for why this is TRIGGERS (not CHECK,
 * which MySQL 5.7 silently ignores) and why TRUNCATE needs its own guard
 * (a DDL drop-and-recreate that fires no row trigger).
 *
 * REFUSES TO ARM ITSELF WHILE ANY targets ROW HAS generation_id IS NULL.
 * CORRECTED, adversarial review 2026-09-23: this check used to be load-
 * bearing - 2026_09_23_020000 shipped the column nullable and left every
 * pre-existing row NULL, relying on a separate command
 * (`meow:backfill-target-generation`) to fill it in before this migration
 * could run, and no deploy tool could actually sequence that (--migrate-first
 * never ships the command's code; `migrate --force` has no --path to stop
 * between the two). 2026_09_23_020000 now backfills every pre-existing row to
 * one generation itself, in the same migration that adds the column - the
 * check here is a GUARD confirming that worked, not a step this migration
 * depends on a different one to have prepared. A guard that is expected to
 * always pass is still worth keeping: it is what catches any other future
 * code path that manages to insert a `targets` row before this trigger is
 * armed, not just the one this file used to worry about.
 *
 * A ROW WITH NO GENERATION MUST NEVER BE INSERTABLE, not just discouraged.
 * Measured against the first version of this migration (adversarial review,
 * 2026-09-23): generation_id being merely nullable meant TargetController::
 * store() - the "add a brand new tier" panel action, never converted to
 * TargetGeneration::startNew() in that version - inserted a real row with
 * generation_id NULL, no error, no warning. currentLadder() correctly never
 * shows it (it belongs to no generation), so the row is invisible to every
 * reader once they are converted to it (#154 step 4+) while still being
 * visible in an admin grid that reads `targets` unfiltered - an admin adds a
 * tier, sees it in the list, and it prices nobody, forever, silently. That is
 * worse than the raw SQLSTATE 45000 this migration already refuses to let
 * happen elsewhere: an error is loud. A BEFORE INSERT trigger closes this
 * structurally - not by trusting every future writer to remember to set the
 * column, which is exactly the assumption this migration exists to remove.
 *
 * TRUNCATE, both directions, STATED NOT SOLVED (same honesty
 * unit_target_system_changes' migration used for its own asymmetry). This
 * migration adds targets.generation_id as a real FOREIGN KEY to
 * target_generations(id) once every row has passed the NULL check above -
 * which stops `TRUNCATE TABLE target_generations` (MySQL refuses to truncate
 * a table a foreign key names, per 2026_09_18_060000's reasoning). It does
 * NOT stop `TRUNCATE TABLE targets`: that would need something to reference
 * targets(id) with a real FK, and nothing does - user_sallaries.target_id is
 * an Eloquent relation only, no database constraint. Adding one is a bigger
 * change (a heavily-written, five-client table, with historical target_id
 * values `resequenceLevels()` may already have orphaned) than this migration
 * scopes to, and TRUNCATE TABLE is raw DDL access no application code path
 * reaches - the BEFORE UPDATE/DELETE triggers are what stop every write this
 * insert-only rule is actually meant to close off. Left as an explicit,
 * flagged gap rather than a silently-wrong comment.
 */
return new class extends Migration
{
    private const TABLES = ['targets', 'target_generations'];

    private const FOREIGN_KEY = 'fk_targets_generation_id';

    private const TRIGGERS = [
        'targets_are_never_updated' => [
            'targets', 'BEFORE UPDATE',
            'A target tier is history: editing the ladder inserts a new generation instead.',
        ],
        'targets_are_never_deleted' => [
            'targets', 'BEFORE DELETE',
            'A target tier is history: it priced the hosts who were paid under its generation.',
        ],
        'target_generations_are_never_updated' => [
            'target_generations', 'BEFORE UPDATE',
            'A target generation is history: it is when a ladder version started pricing tiers.',
        ],
        'target_generations_are_never_deleted' => [
            'target_generations', 'BEFORE DELETE',
            'A target generation is history: tier rows still point at it by generation_id.',
        ],
    ];

    /** Conditional (IF NEW... SIGNAL), so it lives outside the flat TRIGGERS loop above. */
    private const INSERT_GUARD_TRIGGER = 'targets_require_a_generation';

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException(
                    $table . ' is missing: an earlier migration in this series has not run.'
                );
            }
        }

        $unassigned = DB::table('targets')->whereNull('generation_id')->count();

        if ($unassigned > 0) {
            throw new RuntimeException(
                $unassigned . ' row(s) in targets have no generation_id. Run '
                . '`php artisan appgo:backfill-target-generation --apply` on this install first - '
                . 'arming the insert-only guard now would trap those rows unassigned forever.'
            );
        }

        foreach (self::TRIGGERS as $name => [$table, $timing, $message]) {
            DB::unprepared('DROP TRIGGER IF EXISTS `' . $name . '`');
            DB::unprepared(
                'CREATE TRIGGER `' . $name . '` ' . $timing . ' ON `' . $table . '` FOR EACH ROW '
                . "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = " . DB::getPdo()->quote($message)
            );
        }

        DB::unprepared('DROP TRIGGER IF EXISTS `' . self::INSERT_GUARD_TRIGGER . '`');
        DB::unprepared(
            'CREATE TRIGGER `' . self::INSERT_GUARD_TRIGGER . '` BEFORE INSERT ON `targets` FOR EACH ROW '
            . 'BEGIN IF NEW.generation_id IS NULL THEN '
            . "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "
            . DB::getPdo()->quote('A target tier must belong to a generation - insert it through TargetGeneration::startNew().')
            . '; END IF; END'
        );

        // Verify what was asked for actually exists - same reasoning as
        // 2026_09_18_050000: a CREATE TRIGGER a server accepted and did not
        // keep must not be recorded as a done migration.
        foreach (self::TABLES as $table) {
            $present = array_map(
                fn ($row) => strtolower((string) ((array) $row)['Trigger']),
                DB::select('SHOW TRIGGERS LIKE ' . DB::getPdo()->quote($table))
            );

            $expected = array_keys(array_filter(self::TRIGGERS, fn ($def) => $def[0] === $table));
            if ($table === 'targets') {
                $expected[] = self::INSERT_GUARD_TRIGGER;
            }
            $created = count(array_intersect($present, array_map('strtolower', $expected)));

            if ($created !== count($expected)) {
                throw new RuntimeException(
                    'Only ' . $created . ' of ' . count($expected) . ' immutability triggers exist on '
                    . $table . '; it would still be editable by a query-builder write.'
                );
            }
        }

        // Every row already passed the NULL check above, so this constraint
        // is satisfiable by existing data on all five installs. It protects
        // target_generations from TRUNCATE (see the class docblock) - it does
        // not protect targets, which stays a documented gap.
        if (! $this->foreignKeyExists()) {
            DB::statement(
                'ALTER TABLE `targets` ADD CONSTRAINT `' . self::FOREIGN_KEY . '` '
                . 'FOREIGN KEY (`generation_id`) REFERENCES `target_generations` (`id`)'
            );
        }

        if (! $this->foreignKeyExists()) {
            throw new RuntimeException(
                'The ' . self::FOREIGN_KEY . ' constraint was not created; target_generations is still truncatable.'
            );
        }
    }

    public function down(): void
    {
        if ($this->foreignKeyExists()) {
            DB::statement('ALTER TABLE `targets` DROP FOREIGN KEY `' . self::FOREIGN_KEY . '`');
        }

        foreach (array_keys(self::TRIGGERS) as $name) {
            DB::unprepared('DROP TRIGGER IF EXISTS `' . $name . '`');
        }

        DB::unprepared('DROP TRIGGER IF EXISTS `' . self::INSERT_GUARD_TRIGGER . '`');
    }

    /**
     * SHOW CREATE TABLE, not information_schema.table_constraints - that view
     * opens every schema on the server (2026_09_18_060000's same reasoning).
     */
    private function foreignKeyExists(): bool
    {
        $ddl = (array) DB::selectOne('SHOW CREATE TABLE `targets`');

        return str_contains(implode("\n", array_map('strval', $ddl)), self::FOREIGN_KEY);
    }
};
