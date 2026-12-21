<?php

declare(strict_types=1);

/**
 * Laravel's committed baseline schema contains DROP TABLE statements and is
 * safe only for a truly empty database. Existing installations use an empty
 * schema input so pending, idempotent migrations can repair them without
 * destroying rows if migration history is absent or incomplete.
 */

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$tables = \Illuminate\Support\Facades\DB::select(
    'SELECT TABLE_NAME AS table_name FROM information_schema.tables WHERE table_schema = DATABASE()'
);
$names = array_map(static fn ($row): string => strtolower((string) $row->table_name), $tables);

$hasApplicationTables = count(array_diff($names, ['migrations'])) > 0;
$hasMigrationHistory = false;

if (in_array('migrations', $names, true)) {
    $hasMigrationHistory = \Illuminate\Support\Facades\DB::table('migrations')->exists();
}

$hasExistingDataOrHistory = $hasApplicationTables || $hasMigrationHistory;
$schema = $hasExistingDataOrHistory ? 'empty.sql' : 'mysql-schema.sql';
$mode = $hasApplicationTables && ! $hasMigrationHistory ? 'adopt' : 'normal';

// The baseline dump contains DROP TABLE statements. It is used only when no
// application tables or migration history exist; existing data is never
// passed through that dump.
echo base_path('database/schema/' . $schema) . ' ' . $mode;
