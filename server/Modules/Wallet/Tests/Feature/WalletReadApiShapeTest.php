<?php

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Modules\Wallet\Tests\Support\NeedsOtherFeatures;
use Tests\TestCase;

/**
 * Every read the app makes of the coin wallet, asked the way the app asks it (lib/src/features/wallet and the bill history screens):
 * `coins-log?page=1`, `coin-reports` with the empty `class=` it always sends, `event-coin-reports` with a window, and no token = 401.
 */
class WalletReadApiShapeTest extends TestCase
{
    use DatabaseTransactions;
    use NeedsOtherFeatures;

    private array $tokens = [];

    private function user(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'shape-' . uniqid(), 'uid' => 'SH' . random_int(1000000, 9999999), 'coin_balance' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function asUser(User $user): self
    {
        $this->tokens[$user->id] ??= $user->createToken('shape')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);

        return $this->withHeader('Authorization', 'Bearer ' . $this->tokens[$user->id]);
    }

    public function test_the_coins_log_page_the_app_asks_for_answers_the_paginated_lines(): void
    {
        $me = $this->user();
        CoinCredit::credit($me, 40, UserCoinLogType::ADMIN_REWARD, 'welcome', 'shape:1');

        $json = $this->asUser($me)->getJson('/api/coins-log?page=1')->assertOk()->json();

        $this->assertSame(40, $json['data'][0]['amount']);
        $this->assertTrue($json['data'][0]['is_credit']);
        $this->assertNotEmpty($json['data'][0]['type'] ?? $json['data'][0]['title'] ?? null);
    }

    public function test_a_page_past_the_end_is_an_empty_list_not_an_error(): void
    {
        $this->asUser($this->user())->getJson('/api/coins-log?page=9')->assertOk()->assertJsonPath('data', []);
    }

    public function test_every_coin_report_type_answers_with_the_empty_class_the_app_always_sends(): void
    {
        $me = $this->user();
        foreach (['givin', 'receving', 'recharge'] as $type) {
            $this->asUser($me)->getJson("/api/coin-reports?type={$type}&class=&page=1")->assertOk();
        }
        $this->asUser($me)->getJson('/api/coin-reports?type=recharge&class=shipping&page=1')->assertOk()->assertJsonPath('data', []);
        $this->asUser($me)->getJson('/api/coin-reports?type=unknown&class=&page=1')->assertOk()->assertJsonPath('data', []);
    }

    public function test_the_recharge_report_lists_what_the_payment_gateways_say_sells_coins(): void
    {
        $this->needs(['coin_logs.method']);
        $prop = new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls');
        $saved = $prop->getValue();
        $this->beforeApplicationDestroyed(fn () => $prop->setValue(null, $saved));
        $calls = $saved;
        unset($calls['payments.coin_package_types']);
        $prop->setValue(null, $calls);
        \App\Support\FeatureCalls::register('payments.coin_package_types', 'qa', fn () => ['types' => ['stripe'], 'titles' => ['stripe' => 'Stripe card']]);
        $me = $this->user();
        foreach (['stripe', 'not_a_coin_gateway'] as $method) {
            DB::table('coin_logs')->insert(['user_id' => $me->id, 'status' => 1, 'user_type' => User::class, 'method' => $method, 'obtained_coins' => 100, 'trx' => 't-' . $method, 'created_at' => now(), 'updated_at' => now()]);
        }

        $rows = $this->asUser($me)->getJson('/api/coin-reports?type=recharge&class=&page=1')->assertOk()->json('data');

        $this->assertCount(1, $rows);
        $this->assertSame('Stripe card', $rows[0]['type']);
    }

    public function test_the_recharge_report_with_no_coin_gateway_answers_empty_without_touching_the_coin_logs_table(): void
    {
        $prop = new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls');
        $saved = $prop->getValue();
        $this->beforeApplicationDestroyed(fn () => $prop->setValue(null, $saved));
        $calls = $saved;
        unset($calls['payments.coin_package_types']);
        $prop->setValue(null, $calls);
        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = $q->sql;
        });

        $this->asUser($this->user())->getJson('/api/coin-reports?type=recharge&class=&page=1')->assertOk()->assertJsonPath('data', []);

        $this->assertSame([], array_values(array_filter($queries, fn ($sql) => str_contains($sql, 'coin_logs'))), 'no gateway sells coins: the table is not asked');
    }

    public function test_the_event_coin_report_takes_a_window_and_ignores_an_array_window(): void
    {
        $me = $this->user();
        $this->asUser($me)->getJson('/api/event-coin-reports?start_date=2026-01-01&end_date=2026-12-31')->assertOk();
        $this->asUser($me)->getJson('/api/event-coin-reports?start_date[]=x&end_date[]=y')->assertOk();
    }

    public function test_none_of_the_wallet_reads_answers_without_a_token(): void
    {
        foreach (['coins-log', 'coin-reports', 'event-coin-reports'] as $uri) {
            $this->getJson("/api/{$uri}")->assertUnauthorized();
        }
    }
}
