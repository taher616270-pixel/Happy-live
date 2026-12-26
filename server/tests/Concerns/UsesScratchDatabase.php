<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * (second finding). Some feature
 * harnesses used to build their fixtures directly on the shared base test
 * database, under real production table names (`users`, `things`,
 * `thing_rows`, `thing_members`, ...). Their teardown then dropped
 * those same names. That is fine while the suite keeps running — the next
 * setUp() just rebuilds them — but the LAST test in the class leaves no
 * following setUp() to rebuild anything, so its tearDown()'s drop is
 * permanent: measured, a `--testsuite SomePhase` run took 11 real tables
 * (including `users` itself) out of the shared base database for the rest
 * of the test process and every suite after it.
 *
 * A harness that needs a table named `users` cannot avoid colliding with
 * the real `users` table on a shared connection, no matter how precise its
 * owned-table list is. The only fix is a different database: one created
 * fresh per test, dropped whole in tearDown, so nothing it builds or drops
 * can ever be the real table of the same name. This mirrors the existing
 * pattern in a feature's scratch-database migration test.
 *
 * The scratch database is named after the test database it replaces
 * (`<test database>_scratch_<hex>`), as BridgeTheOldInstallToTheBaselineTest
 * names its own: the CI's MySQL users may create only databases that start
 * with the name of their test database, so any other name is refused.
 */
trait UsesScratchDatabase
{
    private ?string $scratchDatabaseName = null;

    private ?string $scratchDatabaseConnection = null;

    private ?string $scratchDatabasePreviousDefault = null;

    protected function createScratchDatabase(string $prefix): void
    {
        $this->scratchDatabaseConnection = $prefix . '_scratch';
        $this->scratchDatabasePreviousDefault = config('database.default');

        $base = config('database.connections.' . $this->scratchDatabasePreviousDefault);
        $this->scratchDatabaseName = $base['database'] . '_scratch_' . bin2hex(random_bytes(4));

        DB::statement('CREATE DATABASE `' . $this->scratchDatabaseName . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        config([
            'database.connections.' . $this->scratchDatabaseConnection => array_merge($base, ['database' => $this->scratchDatabaseName]),
            'database.default' => $this->scratchDatabaseConnection,
        ]);

        DB::purge($this->scratchDatabaseConnection);
    }

    protected function dropScratchDatabase(): void
    {
        if ($this->scratchDatabaseName === null) {
            return;
        }

        config(['database.default' => $this->scratchDatabasePreviousDefault]);

        DB::purge($this->scratchDatabaseConnection);
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratchDatabaseName . '`');

        $this->scratchDatabaseName = null;
        $this->scratchDatabaseConnection = null;
        $this->scratchDatabasePreviousDefault = null;
    }
}
