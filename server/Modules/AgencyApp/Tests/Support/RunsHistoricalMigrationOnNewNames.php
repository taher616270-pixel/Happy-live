<?php

namespace Modules\AgencyApp\Tests\Support;

/**
 * Phase 4. A few tests run a HISTORICAL migration's up() in the middle of a scenario that otherwise uses the engine (models with the
 * new names) - e.g. "the deploy that shipped X restated the zero row's window". The migration is written with the old money table
 * names, so on the renamed schema it silently returns at its own `Schema::hasTable('user_sallaries')` guard, and the assertion after it // legacy-alias
 * reads a row the migration never touched.
 *
 * Putting the tables back to their old names for a whole test does not fit here: RENAME TABLE
 * is DDL (an implicit COMMIT, so DatabaseTransactions could no longer roll the test back) and the engine in the same test needs the
 * new names. So the migration is run on the schema that exists: its SOURCE is read, every old table/column name of the phase-4 map is
 * replaced by the new one, and that copy's up() runs. The logic under test is the migration's own, untouched on disk.
 *
 * It refuses to run vacuously: a migration whose source names no old money table fails the call instead of doing nothing.
 * Note: the migration file is loaded with `require` from a temp copy, so an anonymous-class migration is created once per call.
 */
trait RunsHistoricalMigrationOnNewNames
{
    /** The migration object, patched to the new names: call ->up() / ->down() on it. */
    protected function historicalMigrationOnNewNames(string $migrationName): object
    {
        $map = require base_path('Modules/AgencyApp/Tests/Support/phase4-name-map.php');
        $path = (glob(base_path('Modules/*/Database/Migrations/' . $migrationName . '.php')) ?: [''])[0];
        $source = (string) file_get_contents($path);

        $named = false;
        foreach ($map['tables'] as $old => $new) {
            $count = 0;
            $source = preg_replace('/(?<![A-Za-z0-9_])' . preg_quote($old, '/') . '(?![A-Za-z0-9_])/', $new, $source, -1, $count);
            $named = $named || $count > 0;

            foreach ($map['columns'][$new] ?? [] as $oldColumn => $newColumn) {
                $source = preg_replace('/(?<![A-Za-z0-9_])' . preg_quote($oldColumn, '/') . '(?![A-Za-z0-9_])/', $newColumn, $source);
            }
        }

        $this->assertTrue($named, "{$migrationName} names no old money table: running it through this adapter would prove nothing.");

        $copy = tempnam(sys_get_temp_dir(), 'p4mig') . '.php';
        file_put_contents($copy, $source);

        try {
            return require $copy;
        } finally {
            @unlink($copy);
        }
    }
}
