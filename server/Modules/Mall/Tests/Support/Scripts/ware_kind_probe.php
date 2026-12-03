<?php

/**
 * Run by Modules/Mall/Tests/Feature/WareKindTest inside `artisan tinker --execute`, in a child process that has a modules_statuses.json of its
 * own (so the features on are the ones the scenario names) and an array cache (a switch it opens is gone with the process). Everything it
 * writes is inside one transaction that is rolled back. It prints ONE line "RESULT:<json>" for the test to judge.
 *
 * Scenario "store": the store is on and the Rewards feature is not (the engine is the base's): the store registers its kind on the base registry
 * and pays a product through the engine and through the older reward port alike.
 * Scenario "rewards": the wallet is on and the store is not: nobody serves a product, the registry says so, coins still pay.
 */

use App\Services\Rewards\RewardDuration;
use App\Services\Rewards\RewardSource;
use App\Services\Rewards\RewardSpec;
use Illuminate\Support\Facades\DB;

$scenario = (string) getenv('WARE_KIND_SCENARIO');
$out = ['scenario' => $scenario];

DB::beginTransaction();
try {
    foreach (['mall', 'wallet', 'rewards'] as $slug) {
        DB::table('app_features')->updateOrInsert(['slug' => $slug], ['status' => 1]);
    }
    \App\Support\FeatureSwitch::flush();
    foreach (['mall', 'wallet', 'rewards'] as $slug) {
        \App\Services\AppFeatureService::forgetStatus($slug);
    }

    $userId = DB::table('users')->insertGetId(['name' => 'QA-WK-PROBE', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $wareId = DB::table('wares')->insertGetId([
        'name' => 'QA-WK-PROBE-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 5, 'get_type' => 4, 'price' => 100, 'expire' => 30, 'num' => 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $spec = new RewardSpec('ware', $wareId, RewardDuration::days(5));
    $packs = fn (): int => DB::table('packs')->where('user_id', $userId)->where('target_id', $wareId)->count();

    if ($scenario === 'store') {
        $granter = app(\App\Services\Rewards\RewardGrant::class)->for('ware');
        $outcome = $granter->grant($userId, $spec, RewardSource::stored('probe'));
        $out += [
            'registry_bound' => app()->bound(\App\Rewards\RewardKinds::class),
            'granter' => (new \ReflectionClass($granter))->getShortName(),
            'check' => $granter->check($spec)?->value,
            'granted' => $outcome->isGranted(),
            'packs' => $packs(),
            'picker_field' => app(\App\Support\Rewards\RewardPickers::class)->for('ware')['field'] ?? null,
            'kind_loaded' => class_exists(\Modules\Mall\Services\WareKind::class, false),
            'kind' => (new \ReflectionClass(app(\App\Rewards\RewardKinds::class)->for('ware')))->getShortName(),
        ];
    } else {
        $rewards = app(\App\Rewards\Rewards::class);
        $outcome = $rewards->grant('ranking', $userId, 'ware', $wareId, 5, RewardSource::stored('probe'));
        $out += [
            'options' => array_keys($rewards->options('ranking')),
            'kind' => (new \ReflectionClass(app(\App\Rewards\RewardKinds::class)->for('ware')))->getShortName(),
            'payable_ware' => $rewards->payable('ranking', 'ware', $wareId),
            'granted' => $outcome->isGranted(),
            'reason' => $outcome->reason()?->value,
            'packs' => $packs(),
            'kind_loaded' => class_exists(\Modules\Mall\Services\WareKind::class, false),
        ];
    }
} catch (\Throwable $e) {
    $out['error'] = get_class($e) . ': ' . substr($e->getMessage(), 0, 300);
} finally {
    DB::rollBack();
}

echo 'RESULT:' . json_encode($out) . PHP_EOL;
