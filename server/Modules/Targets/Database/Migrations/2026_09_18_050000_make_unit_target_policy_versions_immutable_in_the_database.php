<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A unit target policy version cannot be changed or removed, and the DATABASE
 * is what says so.
 *
 * The model's updating/deleting hooks are real enforcement for a saved model
 * and no enforcement at all for the query builder: measured on the probe,
 * UnitTargetPolicy::query()->update([...]) and ->delete() both succeeded and
 * restated history, because a builder write fires no model event. So does a
 * `DELETE FROM` typed into a console.
 *
 * TRIGGERS, not CHECK. The earlier migration skipped CHECK constraints because
 * MySQL 5.7 parses and silently ignores them, so the guard would exist on some
 * clients and not on others. That reason does not apply here: BEFORE UPDATE /
 * BEFORE DELETE triggers with SIGNAL SQLSTATE '45000' are enforced by MySQL
 * 5.7, MySQL 8 and MariaDB alike.
 *
 * The rows are still readable, still insertable, and the table is still
 * DROP-able, so migrate:fresh and a client rebuild are unaffected - a DROP is
 * not a DELETE.
 *
 * WHAT A TRIGGER DOES NOT COVER: TRUNCATE TABLE. It is a DDL drop-and-recreate,
 * so no row-level trigger fires - measured, it wiped the history silently and
 * left a live empty table, with inForceAt() answering null afterwards. The
 * trigger is therefore only half the guard: the other half is the foreign key
 * added in 2026_09_18_060000, which MySQL, MariaDB and MySQL 8 all refuse to
 * truncate a parent of. Both are needed; neither replaces the other.
 *
 * MESSAGE_TEXT is capped at 128 characters by the server; the texts below are
 * inside it. Idempotent: each trigger is dropped if present and recreated.
 */
return new class extends Migration
{
    private const TABLE = 'unit_target_policies';

    private const TRIGGERS = [
        'unit_target_policies_are_never_updated' => [
            'BEFORE UPDATE',
            'A unit target policy version is history: it priced the units completed under it. Insert a new version.',
        ],
        'unit_target_policies_are_never_deleted' => [
            'BEFORE DELETE',
            'A unit target policy version is history: it is the only record of what units completed under it paid.',
        ],
    ];

    public function up(): void
    {
        // Loudly, not silently. A missing table here means 2026_09_18_040000
        // has not run, and returning quietly would record THIS migration as
        // applied - leaving an install whose policy history is editable by any
        // query builder, with the migrations table saying it is not.
        if (! Schema::hasTable(self::TABLE)) {
            throw new RuntimeException(
                self::TABLE . ' is missing: 2026_09_18_040000 has not run, and an unguarded policy table '
                . 'must not be recorded as guarded.'
            );
        }

        foreach (self::TRIGGERS as $name => [$timing, $message]) {
            DB::unprepared('DROP TRIGGER IF EXISTS `' . $name . '`');
            DB::unprepared(
                'CREATE TRIGGER `' . $name . '` ' . $timing . ' ON `' . self::TABLE . '` FOR EACH ROW '
                . "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = " . DB::getPdo()->quote($message)
            );
        }

        // Verify what was asked for actually exists. A CREATE TRIGGER that a
        // server accepted and did not keep (a replication filter, a restore
        // from a dump taken with --skip-triggers, a user without the TRIGGER
        // privilege on some clients) would otherwise leave the table open with
        // the migration recorded as done.
        // SHOW TRIGGERS, not information_schema.triggers: the view opens every
        // schema on the server, so one unrelated broken database makes the
        // check die with a 1102 about a name this migration never mentioned.
        $present = array_map(
            fn ($row) => strtolower((string) ((array) $row)['Trigger']),
            DB::select('SHOW TRIGGERS LIKE ' . DB::getPdo()->quote(self::TABLE))
        );

        $created = count(array_intersect($present, array_map('strtolower', array_keys(self::TRIGGERS))));

        if ($created !== count(self::TRIGGERS)) {
            throw new RuntimeException(
                'Only ' . $created . ' of ' . count(self::TRIGGERS) . ' immutability triggers exist on '
                . self::TABLE . '; policy versions would still be editable by a query-builder write.'
            );
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TRIGGERS) as $name) {
            DB::unprepared('DROP TRIGGER IF EXISTS `' . $name . '`');
        }
    }
};
