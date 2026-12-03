<?php

/*
 * #696 - one-off: the wabble (packs.type = 12) used to be a COUNT of uses (use_num, spent by check_wapel); the owner decided (10-07)
 * it is worn for a DURATION like the frame, and that the duration of a worn item starts at its FIRST WEAR (not at the purchase).
 * This gives the wabble packs that exist today their clock. Run by Salim, once per database, AFTER the code of #696 is deployed.
 * NOT a migration (a client's data is changed by a script someone runs on purpose).
 *
 *   php Modules/Mall/deploy/oneoff/wabble-packs-to-duration.php            dry run: prints the counts and a sample, writes nothing
 *   php Modules/Mall/deploy/oneoff/wabble-packs-to-duration.php --apply    writes, in id ranges of 500 (short locks), idempotent
 *   php Modules/Mall/deploy/oneoff/wabble-packs-to-duration.php --undo=FILE [--apply]   puts back what an --apply run saved in its OUT_FILE (dry run without --apply)
 *
 * The rule, per live (not deleted) wabble pack that is NOT a VIP's (a VIP's follows the VIP and was never a count). D = the pack's
 * own days (what was bought), else wares.expire, else 30; at most \App\Support\DayCount::maxDays():
 *   - never worn (is_used 0 and worn_at NULL)   unopened: expire = NULL (the clock starts at its first wear, from days = D).
 *                                               NULL, not 0: in this code base 0 means PERMANENT.
 *   - worn right now (is_used 1)                 owner decision 10-08: expire = the RUN TIME + D days (nobody loses time already paid for),
 *                                               clamped to \App\Support\DayCount::horizon(). Only when it has no clock yet (expire NULL): a row that
 *                                               already has one is left alone, so a second run never extends it.
 *                                               Same for one taken off after a wear (is_used 0, worn_at set).
 *   The dry run lists every pack that would change: old, new, and the reason.
 *   - permanent (expire = 0)                     untouched.
 * `days` is filled with D when it was empty. use_num is left as it is (the API shows none for a wabble). NOTHING is deleted, and the
 * packs the old code deleted when their count ran out are not brought back. Every row that changes is written FIRST to OUT_FILE
 * (default <tmp>/wabble-duration.<ts>.tsv: id, old expire, old days, old use_num), so a wrong run is undone from the file:
 *   UPDATE packs SET expire = <old|NULL>, days = <old> WHERE id = <id>;
 *
 * Every read has a statement timeout (MAX_STATEMENT_SECONDS; MariaDB max_statement_time, MySQL max_execution_time).
 */

use Illuminate\Support\Facades\DB;

require __DIR__ . '/../../../../vendor/autoload.php';
$app = require __DIR__ . '/../../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

const MAX_STATEMENT_SECONDS = 15;
const DEFAULT_DAYS = 30;

$apply = in_array('--apply', $argv, true);
$outFile = getenv('OUT_FILE') ?: sys_get_temp_dir() . '/wabble-duration.' . date('YmdHis') . '.tsv';

$isMaria = str_contains(strtolower((string) DB::selectOne('SELECT VERSION() AS v')->v), 'mariadb');
DB::statement($isMaria
    ? 'SET SESSION max_statement_time = ' . MAX_STATEMENT_SECONDS
    : 'SET SESSION max_execution_time = ' . (MAX_STATEMENT_SECONDS * 1000));

echo 'database ' . DB::getDatabaseName() . ($apply ? " (APPLY)\n" : " (dry run)\n");

// --undo=FILE: put back what a --apply run saved (id <TAB> old expire|NULL <TAB> old days <TAB> old use_num). Dry run unless --apply too.
foreach ($argv as $a) {
    if (! str_starts_with($a, '--undo=')) {
        continue;
    }
    $file = substr($a, 7);
    if (! is_file($file) || ($lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)) === false) {
        fwrite(STDERR, "cannot read $file\n");
        exit(1);
    }
    $restored = $missing = $bad = 0;
    foreach ($lines as $line) {
        $f = explode("\t", $line);
        if (count($f) < 3 || ! ctype_digit($f[0]) || ! ($f[1] === 'NULL' || ctype_digit($f[1])) || ! ctype_digit($f[2])) {
            $bad++;
            continue;
        }
        if (! DB::table('packs')->where('id', (int) $f[0])->where('type', 12)->exists()) {
            $missing++;
            continue;
        }
        if ($apply) {
            DB::table('packs')->where('id', (int) $f[0])->where('type', 12)->update(['expire' => $f[1] === 'NULL' ? null : (int) $f[1], 'days' => (int) $f[2]]);
        }
        $restored++;
    }
    echo ($apply ? 'restored' : 'would restore') . ": $restored (not found: $missing, unreadable lines: $bad)\n";
    exit($bad > 0 ? 2 : 0);
}

$horizon = \App\Support\DayCount::horizon();

$now = time();

/** @return array{expire:?int, days:int, why:string}|null the new values (and the reason), or null when the row stays as it is */
$plan = static function (object $p, ?int $wareDays) use ($horizon, $now): ?array {
    $d = (int) $p->days > 0 ? (int) $p->days : ($wareDays !== null && $wareDays > 0 ? $wareDays : DEFAULT_DAYS);
    $d = min($d, \App\Support\DayCount::maxDays());
    $days = (int) $p->days > 0 ? (int) $p->days : $d;

    if ($p->expire !== null && (int) $p->expire === 0) {
        return null;   // permanent
    }
    if ((int) $p->is_used === 1 || $p->worn_at !== null) {
        // worn (right now, or worn once and taken off) - owner, 10-08: the duration is counted from the DAY OF THE RUN, so nobody loses time they paid for.
        // A row that already has a clock (this script ran, or the new code started it at a wear) is left alone: a second run must not extend it.
        if ($p->expire !== null) {
            return (int) $p->days === $days ? null : ['expire' => (int) $p->expire, 'days' => $days, 'why' => 'worn, already has a clock: only days filled'];
        }
        $new = min($now + $d * 86400, $horizon);
        $why = "worn: from the run day + $d days";
    } else {
        $new = null;
        $why = 'never worn: unopened, the clock starts at its first wear';
    }

    $same = $p->expire === null ? $new === null : ($new !== null && (int) $p->expire === $new);

    return ($same && (int) $p->days === $days) ? null : ['expire' => $new, 'days' => $days, 'why' => $why];
};

$rows = static fn (int $from, int $to) => DB::table('packs')
    ->leftJoin('wares', 'wares.id', '=', 'packs.target_id')
    ->where('packs.type', 12)->whereNull('packs.deleted_at')->whereNull('packs.vip_user_id')
    ->whereBetween('packs.id', [$from, $to])
    ->get(['packs.id', 'packs.expire', 'packs.days', 'packs.use_num', 'packs.is_used', 'packs.worn_at', 'packs.updated_at', 'wares.expire as ware_days']);

$max = (int) DB::table('packs')->where('type', 12)->max('id');
$out = $apply ? fopen($outFile, 'ab') : null;
if ($apply && $out === false) {
    fwrite(STDERR, "cannot open $outFile\n");
    exit(1);
}
if ($apply) {
    echo "rows about to change are saved to $outFile\n";
}

$seen = $changes = $endsAtOnce = $reopened = 0;
$sample = [];
for ($from = 1; $from <= $max; $from += 500) {
    foreach ($rows($from, $from + 499) as $p) {
        $seen++;
        $new = $plan($p, $p->ware_days === null ? null : (int) $p->ware_days);
        if ($new === null) {
            continue;
        }
        $changes++;
        if ($new['expire'] === null && $p->expire !== null) {
            $reopened++;
        }
        if ($new['expire'] !== null && $new['expire'] <= $now) {
            $endsAtOnce++;
        }
        if (count($sample) < 10 || ! $apply) {
            $line = "pack {$p->id}: expire " . var_export($p->expire, true) . ' -> ' . var_export($new['expire'], true) . ", days {$p->days} -> {$new['days']}, use_num {$p->use_num} [{$new['why']}]";
            if (! $apply) {
                echo "  $line\n";   // the dry run lists every pack: old, new, and why
            } else {
                $sample[] = $line;
            }
        }
        if ($apply) {
            fwrite($out, implode("\t", [$p->id, $p->expire ?? 'NULL', $p->days, $p->use_num]) . "\n");   // before the write
            fflush($out);
            // the row only while it is still as it was read: a change made meanwhile (a wear, an admin edit) is left for the next run
            DB::table('packs')->where('id', $p->id)->where('expire', $p->expire)->update(['expire' => $new['expire'], 'days' => $new['days']]);
        }
    }
}
if ($out) {
    fclose($out);
}

echo "wabble packs looked at: $seen\n";
echo "packs that " . ($apply ? 'changed' : 'would change') . ": $changes\n";
echo "  of those, put back to unopened (never worn): $reopened\n";
echo "  of those, worn long enough ago to end at once: $endsAtOnce\n";
foreach ($sample as $line) {
    echo "  $line\n";
}
exit(0);
