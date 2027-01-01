<?php

/*
 * #700 - one-off: from now on a purchased / given VIP that is not switched on already has its wearable items in the bag, unopened
 * (VipCommon::stageItems), and wearing one starts the whole VIP. The subscriptions bought BEFORE that have no such items (they were
 * written only when the VIP was switched on). This writes them. Run by Salim, once per database, AFTER the code of #700 is deployed.
 * NOT a migration (a client's data is changed by a script someone runs on purpose).
 *
 *   php Modules/Vip/deploy/oneoff/stage-vip-items-for-unstarted-vips.php            dry run: counts, a sample, writes nothing
 *   php Modules/Vip/deploy/oneoff/stage-vip-items-for-unstarted-vips.php --apply    writes (one transaction per subscription), idempotent
 *
 * Which subscriptions: users_vips not deleted, never switched on (using 0, is_used 0, expire NULL) that own NO pack with their id yet.
 * Nothing is changed on the subscription itself; nothing is deleted. Each created pack carries vip_user_id = the subscription, so an
 * undo is: DELETE FROM packs WHERE vip_user_id IN (<ids printed with --apply>) AND expire IS NULL AND is_used = 0 AND created_at >= <run time>.
 * Every read has a statement timeout (MAX_STATEMENT_SECONDS; MariaDB max_statement_time, MySQL max_execution_time).
 */

use Illuminate\Support\Facades\DB;

require __DIR__ . '/../../../../vendor/autoload.php';
$app = require __DIR__ . '/../../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

const MAX_STATEMENT_SECONDS = 15;

$apply = in_array('--apply', $argv, true);

$isMaria = str_contains(strtolower((string) DB::selectOne('SELECT VERSION() AS v')->v), 'mariadb');
DB::statement($isMaria
    ? 'SET SESSION max_statement_time = ' . MAX_STATEMENT_SECONDS
    : 'SET SESSION max_execution_time = ' . (MAX_STATEMENT_SECONDS * 1000));

echo 'database ' . DB::getDatabaseName() . ($apply ? " (APPLY)\n" : " (dry run)\n");

$max = (int) DB::table('users_vips')->max('id');
$seen = $staged = $packsMade = $failed = 0;
$sample = [];
$ids = [];
for ($from = 1; $from <= $max; $from += 500) {
    $rows = DB::table('users_vips')
        ->whereNull('deleted_at')->where('using', 0)->where('is_used', 0)->whereNull('expire')
        ->whereBetween('id', [$from, $from + 499])
        ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('packs')->whereColumn('packs.vip_user_id', 'users_vips.id'))
        ->pluck('id');
    foreach ($rows as $id) {
        $seen++;
        $uv = \Modules\Vip\Entities\UserVip::query()->with('OVip')->find($id);
        $user = $uv ? \App\Models\User::query()->find($uv->user_id) : null;
        if (! $uv || ! $user || ! $uv->OVip || (int) $uv->days <= 0) {
            continue;
        }
        if (! $apply) {
            $staged++;
            count($sample) < 10 && $sample[] = "users_vips {$uv->id} (user {$uv->user_id}, level {$uv->level}, days {$uv->days} x {$uv->qty})";
            continue;
        }
        try {
            DB::transaction(function () use ($uv, $user, &$packsMade) {
                DB::table('users')->where('id', $user->id)->lockForUpdate()->first(['id']);
                // re-checked under the lock: a wear or the use button may have started it meanwhile
                $fresh = \Modules\Vip\Entities\UserVip::query()->lockForUpdate()->find($uv->id);
                if (! $fresh || ! \Modules\Vip\Helpers\VipCommon::isNeverActivated($fresh) || \App\Models\Pack::query()->where('vip_user_id', $fresh->id)->exists()) {
                    return;
                }
                $before = \App\Models\Pack::query()->where('vip_user_id', $fresh->id)->count();
                \Modules\Vip\Helpers\VipCommon::stageItems($fresh, $fresh->OVip, $user);
                $packsMade += \App\Models\Pack::query()->where('vip_user_id', $fresh->id)->count() - $before;
            });
            $staged++;
            $ids[] = $uv->id;
        } catch (\Throwable $e) {
            $failed++;
            fwrite(STDERR, "users_vips {$uv->id}: " . get_class($e) . "\n");
        }
    }
}

echo "unstarted subscriptions without items: $seen\n";
echo ($apply ? 'staged' : 'would stage') . ": $staged" . ($apply ? " ($packsMade packs written, $failed failed)" : '') . "\n";
foreach ($sample as $line) {
    echo "  $line\n";
}
if ($apply && $ids) {
    echo 'subscription ids: ' . implode(',', $ids) . "\n";
}
exit($failed > 0 ? 2 : 0);
