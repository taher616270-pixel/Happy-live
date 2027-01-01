<?php

/*
 * #1309 - one-off: record the choices users made with a privilege button (hide country, anonymous entry, coloured name, hide visits,
 * hide last seen) in user_privilege_switches, from the packs' is_used. Run by Salim, once per database, AFTER the owner approved the
 * plan. NOT a migration: a client's data is changed by a script someone runs on purpose.
 *
 *   php Modules/Vip/deploy/oneoff/backfill-privilege-switches.php                     dry run: prints the plan (the before / after table), writes nothing
 *   php Modules/Vip/deploy/oneoff/backfill-privilege-switches.php --apply             writes it in ONE transaction, idempotent
 *   ... --users=1,2,3                                                     (any mode) limits the run to these user ids
 *   php Modules/Vip/deploy/oneoff/backfill-privilege-switches.php --undo=FILE --db=<database name>
 *                                                                          removes exactly the rows the --apply run wrote; refuses (exit 4)
 *                                                                          unless --db AND the database recorded in FILE equal the database it runs on.
 *
 * What counts as the USER's choice: a pack of a switchable type (13, 17, 18, 19, 20) that is OFF (is_used = 0) while the VIP subscription
 * it belongs to is ON and started (users_vips: not deleted, is_used = 1, expire = 0 or in the future). A pack that is off because the VIP's
 * MAIN button is off, or because the subscription is over / not started, follows the VIP, not the user, and is NOT recorded. A user who
 * has packs of the same type both on and off under live subscriptions is MIXED: listed, never written (a person decides), unless
 * --mixed=off. A choice of "on" is the default (absent = ON) and is never written.
 *
 * answers_unchanged guard: nothing reads the table yet (phase 1), so no answer of PrivilegeGate changes; the dry run still prints, per
 * row, has() today so the table of before / after is on the record. Every read has a statement timeout (MAX_STATEMENT_SECONDS); exit 3
 * (nothing written) when the table is missing. Idempotent: a second run plans zero rows. --apply writes the undo record to OUT_FILE
 * (default <tmp>/privilege-switches.<ts>.json).
 */

use Illuminate\Support\Facades\DB;

require __DIR__ . '/../../../../vendor/autoload.php';
$app = require __DIR__ . '/../../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

const MAX_STATEMENT_SECONDS = 15;
const SWITCHABLE = [13, 17, 18, 19, 20];

// a statement timeout on every read: MariaDB max_statement_time (seconds) / MySQL max_execution_time (milliseconds)
if (stripos((string) DB::selectOne('SELECT VERSION() AS v')->v, 'mariadb') !== false) {
    DB::statement('SET SESSION max_statement_time=' . MAX_STATEMENT_SECONDS);
} else {
    DB::statement('SET SESSION max_execution_time=' . (MAX_STATEMENT_SECONDS * 1000));
}

$apply = in_array('--apply', $argv, true);
$mixedOff = in_array('--mixed=off', $argv, true);
$undo = null;
$db = null;
$onlyUsers = null;
foreach ($argv as $a) {
    if (str_starts_with($a, '--users=')) {
        $onlyUsers = array_values(array_filter(array_map('intval', explode(',', substr($a, 8)))));
    }
    if (str_starts_with($a, '--undo=')) {
        $undo = substr($a, 7);
    }
    if (str_starts_with($a, '--db=')) {
        $db = substr($a, 5);
    }
}
$database = DB::connection()->getDatabaseName();
$outFile = getenv('OUT_FILE') ?: sys_get_temp_dir() . '/privilege-switches.' . date('Ymd-His') . '.json';

if ($undo !== null) {
    $rec = json_decode((string) @file_get_contents($undo), true);
    if (! is_array($rec) || $db === null || $db !== $database || ($rec['database'] ?? null) !== $database) {
        fwrite(STDERR, "refused: --undo needs --db=<this database> and a record written for this database ({$database})\n");
        exit(4);
    }
    $gone = 0;
    DB::transaction(function () use ($rec, &$gone) {
        foreach ($rec['written'] as $w) {
            $gone += DB::table('user_privilege_switches')->where('user_id', $w['user_id'])->where('type', $w['type'])->where('is_on', 0)->delete();
        }
    });
    echo "undone: {$gone} rows removed\n";
    exit(0);
}

if (! Illuminate\Support\Facades\Schema::hasTable('user_privilege_switches')) {
    fwrite(STDERR, "the table user_privilege_switches does not exist: run the migration first. Nothing written.\n");
    exit(3);
}

$now = time();
$types = implode(',', SWITCHABLE);
$userFilter = $onlyUsers === null ? '' : 'AND p.user_id IN (' . implode(',', $onlyUsers ?: [0]) . ')';
$rows = DB::select("SELECT p.user_id, p.type,
        SUM(p.is_used = 0) AS off_rows, SUM(p.is_used = 1) AS on_rows
    FROM packs p JOIN users_vips v ON v.id = p.vip_user_id
    WHERE p.type IN ({$types}) AND p.deleted_at IS NULL AND (p.expire = 0 OR p.expire >= {$now})
      AND v.deleted_at IS NULL AND v.is_used = 1 AND (v.expire = 0 OR v.expire > {$now})
      {$userFilter}
    GROUP BY p.user_id, p.type");

$plan = [];
$mixed = [];
$skipped = 0;
foreach ($rows as $r) {
    $mixedRow = (int) $r->off_rows > 0 && (int) $r->on_rows > 0;
    $off = (int) $r->off_rows > 0 && (int) $r->on_rows === 0;
    if ($mixedRow && ! $mixedOff) {
        $mixed[] = ['user_id' => (int) $r->user_id, 'type' => (int) $r->type, 'on' => (int) $r->on_rows, 'off' => (int) $r->off_rows];
        continue;
    }
    if (! $off && ! ($mixedRow && $mixedOff)) {
        continue; // all on: the default, nothing to write
    }
    $exists = DB::table('user_privilege_switches')->where('user_id', $r->user_id)->where('type', $r->type)->exists();
    if ($exists) {
        $skipped++;
        continue;
    }
    $plan[] = ['user_id' => (int) $r->user_id, 'type' => (int) $r->type];
}

// off packs of a subscription that has not started (users_vips.expire IS NULL, is_used = 1): a state the buttons cannot produce
// (HomeService needs the ACTIVE UserVip), so it is not the user's choice and is never written; listed for a person.
$notStarted = DB::select("SELECT p.user_id, p.type, p.id AS pack_id, v.id AS vip_row
    FROM packs p JOIN users_vips v ON v.id = p.vip_user_id
    WHERE p.type IN ({$types}) AND p.deleted_at IS NULL AND (p.expire = 0 OR p.expire >= {$now}) AND p.is_used = 0
      AND v.deleted_at IS NULL AND v.is_used = 1 AND v.expire IS NULL {$userFilter}
    ORDER BY p.type, p.user_id");

echo "database: {$database}\n";
echo 'would_change: ' . count($plan) . " rows to write (is_on = 0), {$skipped} already recorded, " . count($mixed) . " mixed pairs left to a person\n";
$byType = [];
foreach ($plan as $p) {
    $byType[$p['type']] = ($byType[$p['type']] ?? 0) + 1;
}
ksort($byType);
echo "before: user_privilege_switches has " . DB::table('user_privilege_switches')->count() . " rows\n";
echo 'after:  ' . (DB::table('user_privilege_switches')->count() + count($plan)) . ' rows; by type ' . json_encode($byType) . "\n";
if ($notStarted !== []) {
    echo 'not started, off, VIP button on (ignored, for a person): ' . json_encode(array_map(fn ($r) => ['user_id' => (int) $r->user_id, 'type' => (int) $r->type, 'pack_id' => (int) $r->pack_id, 'vip_row' => (int) $r->vip_row], $notStarted)) . "\n";
}
if ($mixed !== []) {
    echo 'mixed (not written): ' . json_encode(array_slice($mixed, 0, 50)) . (count($mixed) > 50 ? ' ...' : '') . "\n";
}

if (! $apply) {
    echo "dry run: nothing written. --apply writes the rows above in one transaction.\n";
    exit(0);
}

DB::transaction(function () use ($plan) {
    foreach ($plan as $p) {
        DB::statement(
            'INSERT INTO user_privilege_switches (user_id, type, is_on, created_at, updated_at) VALUES (?, ?, 0, NOW(), NOW())
             ON DUPLICATE KEY UPDATE updated_at = updated_at',
            [$p['user_id'], $p['type']]
        );
    }
});
file_put_contents($outFile, json_encode(['database' => $database, 'at' => date('c'), 'written' => $plan], JSON_PRETTY_PRINT));
echo 'applied: ' . count($plan) . " rows. Undo record: {$outFile}\n";
