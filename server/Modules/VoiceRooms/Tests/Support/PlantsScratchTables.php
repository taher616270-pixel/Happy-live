<?php

namespace Modules\VoiceRooms\Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * A migration run on tables of its own, inside the job's own database: the test's user may not create a database, so the scratch schema is a
 * set of tables whose names carry SCRATCH_PREFIX. The default connection is switched to one with that table prefix, so a migration run through
 * Schema / DB writes the prefixed tables; ScratchTablesConnection points the bare names of its raw SQL at them too. DDL commits on its own in
 * MySQL, so a transaction could not take the tables back: they are dropped in setUp (a run that died before its tearDown) and in tearDown.
 */
trait PlantsScratchTables
{
    /**
     * Two characters: a MySQL name is at most 64 long, Laravel puts the prefix in front of the index and foreign-key names it builds, and the
     * longest one here (user_payment_withdraw_fields_payment_withdraw_field_id_foreign) is 62. No table of the product starts with it.
     */
    protected const SCRATCH_PREFIX = 'q9';

    private string $jobConnection;

    /**
     * @param  list<string>  $parents  tables the scratch ones point at: cloned structure-only (CREATE TABLE ... LIKE copies no foreign key)
     * @param  list<string>  $bareNames  the tables the migrations' raw SQL may name
     */
    protected function plantScratchTables(string $connection, array $parents, array $bareNames): void
    {
        $this->jobConnection = config('database.default');
        $this->dropScratchTables();

        foreach ($parents as $parent) {
            DB::connection($this->jobConnection)->statement('CREATE TABLE `' . self::SCRATCH_PREFIX . $parent . '` LIKE `' . $parent . '`');
        }

        config([
            'database.connections.' . $connection => array_merge(config('database.connections.' . $this->jobConnection), ['prefix' => self::SCRATCH_PREFIX, 'prefix_indexes' => true]),
            'database.default' => $connection,
        ]);

        DB::extend($connection, function (array $config, string $name) use ($bareNames, $parents) {
            $made = app('db.factory')->make($config, $name);

            return (new ScratchTablesConnection($made->getRawPdo(), $made->getDatabaseName(), $made->getTablePrefix(), $config))
                ->pointingBareNamesAtTheScratch(array_merge($bareNames, $parents))
                ->setReadPdo($made->getRawReadPdo());
        });
    }

    protected function removeScratchTables(string $connection): void
    {
        config(['database.default' => $this->jobConnection]);
        DB::purge($connection);
        $this->dropScratchTables();
    }

    /** the job's own connection: the reference tables, and the scratch ones by their full names */
    protected function job(): \Illuminate\Database\Connection
    {
        return DB::connection($this->jobConnection);
    }

    protected function scratchTableExists(string $table): bool
    {
        return $this->job()->select('SHOW TABLES LIKE ' . $this->job()->getPdo()->quote(self::SCRATCH_PREFIX . $table)) !== [];
    }

    private function dropScratchTables(): void
    {
        $job = $this->job();
        $tables = array_map(fn ($row) => (string) array_values((array) $row)[0], $job->select("SHOW TABLES LIKE '" . self::SCRATCH_PREFIX . "%'"));
        if ($tables === []) {
            return;
        }

        $job->statement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($tables as $table) {
                $job->statement('DROP TABLE IF EXISTS `' . $table . '`');
            }
        } finally {
            $job->statement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }
}
