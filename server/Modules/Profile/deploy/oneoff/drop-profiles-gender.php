<?php

/*
 * profile - one-off removal of the dead column profiles.gender (the gender of a person is users.gender, the base's). Run by Salim, once per
 * database, AFTER the code that no longer reads it is deployed (CP and Family stop selecting it in the same release). NOT a migration:
 * a feature migration may not drop a column.
 *
 *   php Modules/Profile/deploy/oneoff/drop-profiles-gender.php                 dry run: says if the column is there, how many rows hold a value, writes nothing
 *   php Modules/Profile/deploy/oneoff/drop-profiles-gender.php --apply         writes (user_id,gender) of every row to a CSV in OUT_DIR (default storage/app/oneoff, never inside the module) first, then drops the column
 *   php Modules/Profile/deploy/oneoff/drop-profiles-gender.php --undo=FILE     adds the column back (integer, default 2, null allowed) and puts the values of FILE back
 *
 * Idempotent: with the column already gone it only says so. Every read has MAX_STATEMENT_SECONDS as a statement timeout (MySQL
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
    echo "no profiles table: nothing to do\n";
    exit(0);
}

if ($undo !== null) {
    if (! Schema::hasColumn('profiles', 'gender')) {
        DB::statement('ALTER TABLE profiles ADD COLUMN gender INT NULL DEFAULT 2');
    }
    $n = 0;
    foreach (file($undo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        [$userId, $gender] = explode(',', $line) + [1 => ''];
        $n += DB::update('UPDATE profiles SET gender = ? WHERE user_id = ?', [$gender === '' ? null : (int) $gender, (int) $userId]);
    }
    echo "column back, restored {$n} rows from {$undo}\n";
    exit(0);
}

if (! Schema::hasColumn('profiles', 'gender')) {
    echo "profiles.gender is already gone: nothing to do\n";
    exit(0);
}

$rows = (int) DB::scalar('SELECT COUNT(*) FROM profiles');
$withValue = (int) DB::scalar('SELECT COUNT(*) FROM profiles WHERE gender IS NOT NULL');
echo "profiles: {$rows} rows, {$withValue} with a gender value\n";

if (! $apply) {
    echo "dry run: nothing written. Run again with --apply (a copy of the values is written first)\n";
    exit(0);
}

$out = $outDir . '/profiles-gender-' . date('Ymd-His') . '.csv';
$fh = fopen($out, 'wb');
foreach (DB::table('profiles')->select('user_id', 'gender')->orderBy('id')->cursor() as $row) {
    fwrite($fh, $row->user_id . ',' . ($row->gender ?? '') . "\n");
}
fclose($fh);
echo "old values written to {$out}\n";

DB::statement('ALTER TABLE profiles DROP COLUMN gender');
echo "dropped profiles.gender. To put it back: --undo={$out}\n";
