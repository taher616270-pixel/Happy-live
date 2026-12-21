<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The feature's five reporting views were created by migrations of 2025 with a bare CREATE OR REPLACE VIEW, which stamps
 * DEFINER = <whoever ran the migration> SQL SECURITY DEFINER: the view is then bound to a database account, and a dump restored
 * under another account answers ERROR 1356. The base used to sweep every view of the
 * schema; a view belongs to the feature that creates it, so the feature rewrites its own, here.
 *
 * Each definition is read back from information_schema (the view as it IS on this server, never a copy of its SQL) and
 * recreated with SQL SECURITY INVOKER. A view that is not there, already INVOKER, or that reads a table this server does not
 * have is left alone. Safe to run any number of times.
 */
return new class extends Migration
{
    /** readers last: coin_game_users_aggregated reads the other two */
    private const VIEWS = [
        'coin_game_users_aggregated_current',
        'coin_game_users_aggregated_archive',
        'coin_game_users_aggregated',
        'coin_game_users_all',
        'coin_game_users_merged_monthly',
    ];

    public function up(): void
    {
        $schema = DB::getDatabaseName();

        $tables = array_flip(array_map(
            static fn ($r) => strtolower((string) $r->n),
            DB::select('SELECT TABLE_NAME AS n FROM information_schema.tables WHERE TABLE_SCHEMA = ?', [$schema])
        ));

        foreach (self::VIEWS as $name) {
            $view = DB::selectOne(
                "SELECT VIEW_DEFINITION AS sql_text FROM information_schema.views WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND SECURITY_TYPE = 'DEFINER'",
                [$schema, $name]
            );
            if ($view === null) {
                continue;
            }

            $sql = (string) $view->sql_text;
            // an empty definition means this connection lacks SHOW VIEW: rewriting from it would replace a working view with a syntax error
            if (trim($sql) === '') {
                throw new RuntimeException("Cannot read the definition of view {$name}: the migration connection needs SHOW VIEW on this schema.");
            }

            if (preg_match_all('/\b(?:from|join)\s+(?:`[^`]+`\.)?`([^`]+)`/i', $sql, $m)) {
                foreach ($m[1] as $source) {
                    if (! isset($tables[strtolower($source)])) {
                        continue 2;
                    }
                }
            }

            DB::statement(sprintf('CREATE OR REPLACE SQL SECURITY INVOKER VIEW `%s` AS %s', str_replace('`', '``', $name), $sql));
        }
    }

    /** Deliberately empty: going back binds the views to whichever account runs the rollback, the fault this removes. */
    public function down(): void
    {
    }
};
