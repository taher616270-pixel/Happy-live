<?php

/*
 * #1309 - READ-ONLY probe (SELECT only, statement timeout): the coloured name (privilege type 18) has two sources. wareUserVip(...,18,'color')
 * reads wares.color of the Ware (level, type 18, get_type 1); PrivilegeGate::color reads vip_privileges.color of the privilege the level
 * carries in vip_prev. For every VIP level that carries 18, are they the same colour?
 *
 *   php Modules/Vip/deploy/oneoff/probe-coloured-name-sources.php
 *
 * Prints one line per level and a summary: same / differ / ware missing / privilege colour empty. Anything but "same" must be decided
 * (which source is right) before the readers are moved to the Gate.
 */

use Illuminate\Support\Facades\DB;

require __DIR__ . '/../../../../vendor/autoload.php';
$app = require __DIR__ . '/../../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (stripos((string) DB::selectOne('SELECT VERSION() AS v')->v, 'mariadb') !== false) {
    DB::statement('SET SESSION max_statement_time=15');
} else {
    DB::statement('SET SESSION max_execution_time=15000');
}

$levels = DB::select('SELECT o.id, o.level, p.color AS privilege_color FROM o_vips o
    JOIN vip_prev vp ON vp.o_vip_id = o.id JOIN vip_privileges p ON p.id = vp.o_vip_privilege_id AND p.type = 18 ORDER BY o.level');
$wares = [];
foreach (DB::select('SELECT level, color FROM wares WHERE type = 18 AND get_type = 1') as $w) {
    $wares[(int) $w->level][] = (string) ($w->color ?? '');
}

$n = ['same' => 0, 'differ' => 0, 'ware missing' => 0, 'privilege colour empty' => 0, 'both empty' => 0];
echo 'database: ' . DB::connection()->getDatabaseName() . "\n";
foreach ($levels as $l) {
    $pc = strtolower((string) ($l->privilege_color ?? ''));
    $wc = isset($wares[(int) $l->level]) ? strtolower($wares[(int) $l->level][0]) : null;
    $state = $wc === null ? 'ware missing' : ($pc === '' && $wc === '' ? 'both empty' : ($pc === '' ? 'privilege colour empty' : ($pc === $wc ? 'same' : 'differ')));
    $n[$state]++;
    echo sprintf("  level %d: privilege '%s' ware '%s' -> %s\n", $l->level, $pc, $wc ?? '-', $state);
}
echo 'summary: ' . json_encode($n) . "\n";
exit(0);
