<?php

/*
 * #1309 phase 3 - READ-ONLY probe, run before the Gate stops falling back to old behaviour packs (and after: the same numbers say who
 * lost what). SELECT only, every statement has a timeout. It reads the packs table DIRECTLY (not the Gate): every live behaviour pack
 * (the registered switch kinds; not deleted; expire 0 or in the future; and when it belongs to a subscription, that subscription is running)
 * whose owner does NOT hold that type through the flags of a running VIP level (vip_prev). Those users lose the privilege when a privilege
 * is a flag on an active VIP and nothing else.
 *
 *   php Modules/Vip/deploy/oneoff/probe-legacy-behaviour-packs.php            summary by type + the first 50 users
 *   php Modules/Vip/deploy/oneoff/probe-legacy-behaviour-packs.php --all      every user
 *   ... --users=1,2,3                                             limits it to these users
 *
 * Expected before phase 3 on a database where everyone who has a behaviour pack has a running VIP carrying the flag: "users who would lose
 * a privilege: 0". Anything else: stop and report it (each type is printed on its own line).
 */

use Modules\Vip\Support\Privileges\PrivilegeKinds;
use Illuminate\Support\Facades\DB;

require __DIR__ . '/../../../../vendor/autoload.php';
$app = require __DIR__ . '/../../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

const MAX_STATEMENT_SECONDS = 15;
if (stripos((string) DB::selectOne('SELECT VERSION() AS v')->v, 'mariadb') !== false) {
    DB::statement('SET SESSION max_statement_time=' . MAX_STATEMENT_SECONDS);
} else {
    DB::statement('SET SESSION max_execution_time=' . (MAX_STATEMENT_SECONDS * 1000));
}

$all = in_array('--all', $argv, true);
$only = null;
foreach ($argv as $a) {
    if (str_starts_with($a, '--users=')) {
        $only = array_values(array_filter(array_map('intval', explode(',', substr($a, 8)))));
    }
}
$types = array_values(array_filter(PrivilegeKinds::types(), [PrivilegeKinds::class, 'isSwitch']));
$now = time();

$q = DB::table('packs as p')
    ->leftJoin('users_vips as sub', 'sub.id', '=', 'p.vip_user_id')
    ->whereIn('p.type', $types)->whereNull('p.deleted_at')
    ->where(fn ($w) => $w->where('p.expire', 0)->orWhere('p.expire', '>=', $now))
    ->where(fn ($w) => $w->whereNull('p.vip_user_id')->orWhere('p.vip_user_id', 0)->orWhere(fn ($s) => $s
        ->whereNull('sub.deleted_at')->where('sub.is_used', 1)->where(fn ($e) => $e->where('sub.expire', 0)->orWhere('sub.expire', '>=', $now))));
if ($only !== null) {
    $q->whereIn('p.user_id', $only ?: [0]);
}
$held = $q->distinct()->get(['p.user_id', 'p.type']);

$lose = [];
foreach ($held->groupBy('user_id')->chunk(500) as $chunk) {
    $ids = $chunk->keys()->map(fn ($i) => (int) $i)->all();
    $byLevel = [];
    foreach (DB::table('users_vips as uv')
        ->join('vip_prev as vp', 'vp.o_vip_id', '=', 'uv.vip_id')
        ->join('vip_privileges as pr', 'pr.id', '=', 'vp.o_vip_privilege_id')
        ->whereIn('uv.user_id', $ids)->where('uv.is_used', 1)->whereNull('uv.deleted_at')
        ->where(fn ($e) => $e->where('uv.expire', 0)->orWhere('uv.expire', '>=', $now))
        ->get(['uv.user_id', 'pr.type']) as $r) {
        $byLevel[(int) $r->user_id][(int) $r->type] = true;
    }
    foreach ($chunk as $uid => $rows) {
        foreach ($rows as $row) {
            if (! isset($byLevel[(int) $uid][(int) $row->type])) {
                $lose[(int) $uid][] = (int) $row->type;
            }
        }
    }
}

$perType = array_fill_keys($types, 0);
foreach ($lose as $ts) {
    foreach (array_unique($ts) as $t) {
        $perType[$t]++;
    }
}
echo 'database: ' . DB::connection()->getDatabaseName() . "\n";
echo 'users with a live behaviour pack: ' . $held->pluck('user_id')->unique()->count() . "\n";
echo 'users who would lose a privilege: ' . count($lose) . "\n";
foreach ($perType as $t => $n) {
    if ($n > 0) {
        echo "  type {$t}: {$n} users\n";
    }
}
foreach (array_slice($lose, 0, $all ? null : 50, true) as $uid => $ts) {
    echo "  user {$uid}: types " . implode(',', array_unique($ts)) . "\n";
}
exit(0);
