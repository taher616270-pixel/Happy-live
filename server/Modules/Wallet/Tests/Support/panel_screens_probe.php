<?php

/**
 * Run by WalletPanelScreensOpenTest inside `artisan tinker --execute` on a scratch database that was migrated and seeded with the modules of
 * one composition on. It puts a user with a wallet, ledger rows and charges in, then opens every panel screen the composition declares as the
 * platform administrator. It prints ONE line "RESULT:<json>": path => status, or the exception it drew.
 */

use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$kernel = app(\Illuminate\Contracts\Http\Kernel::class);
$paths = json_decode((string) getenv('PANEL_SCREEN_PATHS'), true, 8, JSON_THROW_ON_ERROR);
$out = ['seed' => [], 'screens' => [], 'post_only' => []];

$admin = Admin::query()->orderBy('id')->first();
$roleId = (int) DB::table('admin_roles')->where('slug', 'administrator')->value('id');
if ($roleId > 0 && ! DB::table('admin_role_users')->where('role_id', $roleId)->where('user_id', $admin->id)->exists()) {
    DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $admin->id, 'created_at' => now(), 'updated_at' => now()]);
}

try {
    $user = \App\Models\User::factory()->create(['name' => 'Probe <b>User</b>']);
    $out['seed']['user'] = $user->id;
    if (Schema::hasTable('users_wallets')) {
        $walletId = DB::table('users_wallets')->insertGetId(['user_id' => $user->id, 'balance' => 50, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('wallet_logs')->insert(['wallet_id' => $walletId, 'user_id' => $user->id, 'amount' => 50, 'operation' => 'add', 'type' => 'user', 'before_amount' => 0, 'after_amount' => 50, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('charges')->insert(['charger_type' => 'dash', 'charger_id' => $admin->id, 'user_type' => 'user', 'user_id' => $user->id, 'usd' => 5, 'amount' => 500, 'created_at' => now(), 'updated_at' => now()]);
    if (Schema::hasTable('coin_logs')) {
        DB::table('coin_logs')->insert(['method' => 'stripe', 'status' => 1, 'paid_usd' => 5, 'obtained_coins' => 500, 'user_id' => $user->id, 'trx' => 'probe-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('user_coin_logs')->insert(['user_id' => $user->id, 'type' => 'charges', 'sub_type' => 'charges', 'amount' => 500, 'amount_before' => 0, 'from_date' => now(), 'to_date' => now(), 'created_at' => now(), 'updated_at' => now()]);
} catch (\Throwable $e) {
    $out['seed']['error'] = get_class($e) . ': ' . substr($e->getMessage(), 0, 240);
}

$getUris = [];
foreach (app('router')->getRoutes() as $route) {
    if (in_array('GET', $route->methods(), true)) {
        $getUris[$route->uri()] = true;
    }
}

foreach ($paths as $path) {
    if (! isset($getUris['admin/' . $path])) {
        $out['post_only'][] = $path;
        continue;
    }
    try {
        Auth::guard('admin')->setUser($admin);
        Cache::flush();
        $res = $kernel->handle(Request::create('/admin/' . $path, 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html']));
        $html = (string) $res->getContent();
        $box = preg_match('~<div class="alert alert-warning[^"]*">(.{0,600})~s', $html, $m) ? trim(preg_replace('/\s+/', ' ', strip_tags($m[1]))) : null;
        $whoops = str_contains($html, 'Whoops') || str_contains($html, 'ErrorException') || str_contains($html, 'QueryException') ? 'exception page: ' . substr(trim(preg_replace('/\s+/', ' ', strip_tags($html))), 0, 260) : null;
        $out['screens'][$path] = $box !== null ? 'exception box: ' . substr($box, 0, 300) : ($whoops ?? $res->getStatusCode());
    } catch (\Throwable $e) {
        $out['screens'][$path] = get_class($e) . ': ' . substr($e->getMessage(), 0, 260);
    }
}

echo 'RESULT:' . json_encode($out, JSON_UNESCAPED_UNICODE) . "\n";
