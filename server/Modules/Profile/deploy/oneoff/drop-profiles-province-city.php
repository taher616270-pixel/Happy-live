<?php

/*
 * profile (its country part) - one-off removal of the dead columns profiles.province and profiles.city (the personal data no longer keeps a province or a
 * city; new installs never create them). Run by Salim, once per database, AFTER the code that no longer reads them is deployed. NOT a
 * migration: a feature migration may not drop a column.
 *
 *   php Modules/Profile/deploy/oneoff/drop-profiles-province-city.php                 dry run: says which columns are there and how many rows hold a value, writes nothing
 *   php Modules/Profile/deploy/oneoff/drop-profiles-province-city.php --apply         writes (user_id,province,city) of every row to a CSV in OUT_DIR (default storage/app/oneoff, never inside the module) first, then drops the columns
 *   php Modules/Profile/deploy/oneoff/drop-profiles-province-city.php --undo=FILE     adds the columns back (nullable strings) and puts the values of FILE back
 *
 * Idempotent: with the columns already gone it only says so. Every read has MAX_STATEMENT_SECONDS as a statement timeout (MySQL
 * max_execution_time or MariaDB max_statement_time).
 */

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require __DIR__ . '/../../../../vendor/autoload.php';
$app = require __DIR__ . '/../../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

const MAX_STATEMENT_SECONDS = 10;

// where the copy of what is removed goes: OUT_DIR, else storage/app/oneoff of the application. NEVER a folder inside the module: that folder is hashed and signed, and a file
// written there turns the module into one that no longer verifies.
$outDir = rtrim((string) (getenv('OUT_DIR') ?: storage_path('app/oneoff')), '/\\');
if (! is_dir($outDir) && ! mkdir($outDir, 0775, true) && ! is_dir($outDir)) {
    echo "cannot create the output folder {$outDir}\n";
    exit(1);
}
const COLUMNS = ['province', 'city'];

$apply = in_array('--apply', $argv, true);
$undo = null;
foreach ($argv as $a) {
    if (str_starts_with($a, '--undo=')) {
        $undo = substr($a, 7);
    }
}

try {
    DB::statement('SET SESSION max_execution_time=' . (MAX_STATEMENT_SECONDS * 1000));
} catch (Throwable $e) {
    DB::statement('SET SESSION max_statement_time=' . MAX_STATEMENT_SECONDS);
}

if (! Schema::hasTable('profiles')) {
    echo "no profiles table: nothing to do
";
    exit(0);
}

if ($undo !== null) {
    foreach (COLUMNS as $column) {
        if (! Schema::hasColumn('profiles', $column)) {
            DB::statement("ALTER TABLE profiles ADD COLUMN {$column} VARCHAR(255) NULL");
        }
    }
    $n = 0;
    foreach (file($undo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        [$userId, $province, $city] = str_getcsv($line, ',', '"', '') + [1 => '', 2 => ''];
        $n += DB::update('UPDATE profiles SET province = ?, city = ? WHERE user_id = ?', [$province === '' ? null : $province, $city === '' ? null : $city, (int) $userId]);
    }
    echo "columns back, restored {$n} rows from {$undo}
";
    exit(0);
}

$there = array_values(array_filter(COLUMNS, fn (string $c) => Schema::hasColumn('profiles', $c)));
if ($there === []) {
    echo "profiles.province and profiles.city are already gone: nothing to do
";
    exit(0);
}

$rows = (int) DB::scalar('SELECT COUNT(*) FROM profiles');
foreach ($there as $column) {
    $with = (int) DB::scalar("SELECT COUNT(*) FROM profiles WHERE {$column} IS NOT NULL AND {$column} <> ''");
    echo "profiles.{$column}: {$with} of {$rows} rows hold a value
";
}

if (! $apply) {
    echo "dry run: nothing written. Run again with --apply (a copy of the values is written first)
";
    exit(0);
}

$out = $outDir . '/profiles-province-city-' . date('Ymd-His') . '.csv';
$fh = fopen($out, 'wb');
$select = array_merge(['user_id'], $there);
foreach (DB::table('profiles')->select($select)->orderBy('id')->cursor() as $row) {
    fputcsv($fh, [$row->user_id, $row->province ?? '', $row->city ?? ''], ',', '"', '');
}
fclose($fh);
echo "old values written to {$out}
";

foreach ($there as $column) {
    DB::statement("ALTER TABLE profiles DROP COLUMN {$column}");
}
echo 'dropped profiles.' . implode(' and profiles.', $there) . ". To put them back: --undo={$out}
";
