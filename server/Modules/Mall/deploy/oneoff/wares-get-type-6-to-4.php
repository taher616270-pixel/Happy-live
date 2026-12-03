<?php

/*
 * backend#715 - one-off: the store's "limited-time purchase" (wares.get_type 6) is a dead distinction since #420 (every product has a
 * duration, and WareRepository reads 4 and 6 alike), and the panel forms no longer offer it. This moves the wares that still carry it
 * to 4 ("purchase"). Run by Salim, once per database, after the code that no longer offers 6 is deployed. NOT a migration (a client's
 * data is changed by a script someone runs on purpose).
 *
 *   php Modules/Mall/deploy/oneoff/wares-get-type-6-to-4.php                dry run: prints the counts and the ids, writes nothing
 *   php Modules/Mall/deploy/oneoff/wares-get-type-6-to-4.php --apply        sets get_type = 4 on every ware with get_type = 6
 *   php Modules/Mall/deploy/oneoff/wares-get-type-6-to-4.php --undo=FILE    sets get_type = 6 back on the ids listed in FILE (one id per line)
 *
 * Only wares.get_type changes: no price, duration, enable flag or pack is touched (packs keep their own get_type, a record of how
 * the user got the item). get_type 1 (VIP-exclusive) is never selected. Idempotent: after --apply nothing has 6, a re-run selects nobody.
 *
 * Every read has a statement timeout (MAX_STATEMENT_SECONDS). With --apply the ids are written FIRST to OUT_FILE (default
 * <tmp>/wares-get-type-6.<ts>.ids) and --undo=OUT_FILE restores the state.
 */

use Illuminate\Support\Facades\DB;

require __DIR__ . '/../../../../vendor/autoload.php';
$app = require __DIR__ . '/../../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

const MAX_STATEMENT_SECONDS = 15;

$apply = in_array('--apply', $argv, true);
$undoFile = null;
foreach ($argv as $a) {
    if (str_starts_with($a, '--undo=')) {
        $undoFile = substr($a, 7);
    }
}
$outFile = getenv('OUT_FILE') ?: sys_get_temp_dir() . '/wares-get-type-6.' . date('YmdHis') . '.ids';

$isMaria = str_contains(strtolower((string) DB::selectOne('SELECT VERSION() AS v')->v), 'mariadb');
DB::statement($isMaria
    ? 'SET SESSION max_statement_time = ' . MAX_STATEMENT_SECONDS
    : 'SET SESSION max_execution_time = ' . (MAX_STATEMENT_SECONDS * 1000));

echo 'database ' . DB::getDatabaseName() . ($undoFile ? " (UNDO)\n" : ($apply ? " (APPLY)\n" : " (dry run)\n"));

if ($undoFile !== null) {
    $ids = is_readable($undoFile) ? array_values(array_filter(array_map('intval', file($undoFile, FILE_IGNORE_NEW_LINES)))) : null;
    if ($ids === null) {
        fwrite(STDERR, "cannot read $undoFile\n");
        exit(1);
    }
    $restored = 0;
    foreach (array_chunk($ids, 500) as $chunk) {
        $restored += DB::table('wares')->whereIn('id', $chunk)->where('get_type', 4)->update(['get_type' => 6]);
    }
    echo "set get_type back to 6 on $restored wares\n";
    exit(0);
}

$ids = DB::table('wares')->where('get_type', 6)->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();

echo 'wares with get_type 6: ' . count($ids) . "\n";
foreach (DB::table('wares')->where('get_type', 6)->selectRaw('type, count(*) as n')->groupBy('type')->orderBy('type')->get() as $row) {
    echo "  type {$row->type}: {$row->n}\n";
}

if (! $apply) {
    echo "dry run: nothing written (add --apply)\n";
    exit(0);
}

if ($ids === []) {
    echo "nothing to do\n";
    exit(0);
}

file_put_contents($outFile, implode("\n", $ids) . "\n");
echo "ids written to $outFile (undo with --undo=$outFile)\n";

$moved = 0;
foreach (array_chunk($ids, 500) as $chunk) {
    $moved += DB::table('wares')->whereIn('id', $chunk)->where('get_type', 6)->update(['get_type' => 4]);
}
echo "set get_type = 4 on $moved wares\n";
