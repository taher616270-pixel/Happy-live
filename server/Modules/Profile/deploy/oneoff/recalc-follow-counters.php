<?php

/*
 * social - one-off repair of users.number_of_fans / number_of_followings / number_of_friends so the numbers on the
 * profile ("Followers / Following / Friends") equal the rows behind them. Run by Salim, once per database. NOT a migration.
 *
 *   php Modules/Profile/deploy/oneoff/recalc-follow-counters.php                dry run: prints how many users drift, a sample, writes nothing
 *   php Modules/Profile/deploy/oneoff/recalc-follow-counters.php --apply        writes the old values to OUT_FILE first, then corrects the drifted users
 *   php Modules/Profile/deploy/oneoff/recalc-follow-counters.php --undo=FILE    puts back the values listed in FILE (id,fans,followings,friends per line)
 *
 * Definitions (same SQL the app uses, Modules\Profile\Social\Support\UserFollowHelper): fans / followings count only live (not soft-deleted)
 * accounts, friends = the friendships (accepted friend requests) with a live counterpart. Only users whose stored numbers differ are
 * touched. Idempotent. Every read has MAX_STATEMENT_SECONDS as a statement timeout (MySQL max_execution_time or MariaDB
 * max_statement_time). Needs the code that contains UserFollowHelper::setSql deployed first.
 */

use Modules\Profile\Social\Support\UserFollowHelper;
use Illuminate\Support\Facades\DB;

require __DIR__ . '/../../../../vendor/autoload.php';
$app = require __DIR__ . '/../../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

const MAX_STATEMENT_SECONDS = 10;
const CHUNK = 2000;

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

if ($undo !== null) {
    $n = 0;
    foreach (file($undo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        [$id, $fans, $fol, $fr] = array_map('intval', explode(',', $line));
        $n += DB::update(
            'UPDATE users SET number_of_fans = ?, number_of_followings = ?, number_of_friends = ? WHERE id = ?',
            [$fans, $fol, $fr, $id]
        );
    }
    echo "restored {$n} users from {$undo}\n";
    exit(0);
}

$bounds = DB::selectOne('SELECT MIN(id) AS lo, MAX(id) AS hi FROM users');
if (!$bounds || $bounds->lo === null) {
    echo "no users\n";
    exit(0);
}

$drift = [];
for ($from = (int) $bounds->lo; $from <= (int) $bounds->hi; $from += CHUNK) {
    $rows = DB::select('
        SELECT u.id, u.number_of_fans AS fans, u.number_of_followings AS fol, u.number_of_friends AS fr,
               ' . UserFollowHelper::fansSql('u') . ' AS r_fans,
               ' . UserFollowHelper::followingsSql('u') . ' AS r_fol,
               ' . UserFollowHelper::friendsSql('u') . ' AS r_fr
        FROM users u
        WHERE u.id BETWEEN ? AND ?
        HAVING fans <> r_fans OR fol <> r_fol OR fr <> r_fr
    ', [$from, $from + CHUNK - 1]);
    foreach ($rows as $r) {
        $drift[] = $r;
    }
}

echo 'users whose stored numbers differ from the follow rows: ' . count($drift) . "\n";
foreach (array_slice($drift, 0, 20) as $r) {
    echo "  user {$r->id}: fans {$r->fans}->{$r->r_fans}  followings {$r->fol}->{$r->r_fol}  friends {$r->fr}->{$r->r_fr}\n";
}

if (!$apply) {
    echo "dry run, nothing written (add --apply)\n";
    exit(0);
}

$out = getenv('OUT_FILE') ?: sys_get_temp_dir() . '/follow-counters.' . date('Ymd-His') . '.undo';
$fh = fopen($out, 'w');
foreach ($drift as $r) {
    fwrite($fh, "{$r->id},{$r->fans},{$r->fol},{$r->fr}\n");
}
fclose($fh);
echo "old values saved to {$out}\n";

$done = 0;
foreach (array_chunk(array_map(fn ($r) => (int) $r->id, $drift), 500) as $ids) {
    UserFollowHelper::recalcIds($ids);
    $done += count($ids);
}
echo "corrected {$done} users (undo: --undo={$out})\n";
