<?php

namespace Modules\PaymentGateways\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateways\Database\UpgradeTasks\CloseTheOpenGatewaysThatCannotSell;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Tests\TestCase;

/**
 * Owner 2026-11-08: a gateway that is open but cannot sell is closed when the server is upgraded (it does not stay open with "missing"
 * written beside it): no open coin package, or keys not saved. Every row's (id, status) is copied first and the copy is counted; the rows
 * closed are marked, down() gives them back and touches no other. A gateway that can sell stays open; so do the charging agents' gateways.
 *
 * The backup table is made by the real migrate of the test database (a table made inside a test would commit its transaction).
 */
class CloseTheOpenGatewaysThatCannotSellTest extends TestCase
{
    use DatabaseTransactions;

    private function migration(): object
    {
        return require base_path('Modules/PaymentGateways/Database/Migrations/2026_11_09_100000_payment_gateways_close_the_open_gateways_that_cannot_sell.php');
    }

    /** What an upgrade does: the migration (the copy), then the upgrade task (the closing). */
    private function upgrade(): void
    {
        $this->migration()->up();
        (new CloseTheOpenGatewaysThatCannotSell())->run();
    }

    private function gateway(string $type, int $status, string $package = 'user'): PaymentCoin
    {
        return PaymentCoin::create(['type' => $type, 'package_type' => $package, 'title' => $type . '-' . uniqid(), 'status' => $status]);
    }

    private function pack(PaymentCoin $gateway, int $status = 1): void
    {
        Coin::withoutEvents(fn () => Coin::create(['usd' => 1, 'coin' => 1000, 'status' => $status, 'payment_gateway_id' => $gateway->id]));
    }

    private function key(string $key): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => 'FIXTURE-CLOSE-' . $key, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(Schema::hasTable('f_payment_gateways__status_backup'), 'migrate the test database first: the migration makes the backup table');
        DB::table('payment_coins')->delete();
        DB::table('f_payment_gateways__status_backup')->delete();
        DB::table('settings')->whereIn('key', ['stripe_secret_key', 'stripe_webhook_secret', 'paypal_client_secret', 'opay_secret_key'])->delete();
        Cache::flush();
    }

    public function test_an_open_gateway_with_no_package_is_closed_and_a_copy_of_every_row_is_kept(): void
    {
        $noPack = $this->gateway('strip', 1);
        $this->key('stripe_secret_key');
        $this->key('stripe_webhook_secret');
        $sells = $this->gateway('paypal', 1);
        $this->pack($sells);
        $this->key('paypal_client_secret');
        $closed = $this->gateway('codapay', 0);

        $this->upgrade();

        $this->assertSame(0, (int) $noPack->fresh()->status, 'open with no package: closed');
        $this->assertSame(1, (int) $sells->fresh()->status, 'open with a package and its keys: untouched');
        $this->assertSame(0, (int) $closed->fresh()->status);
        $this->assertSame(3, DB::table('f_payment_gateways__status_backup')->count(), 'every row is copied');
        $this->assertSame([1], DB::table('f_payment_gateways__status_backup')->where('payment_coin_id', $noPack->id)->pluck('status')->map(fn ($s) => (int) $s)->all(), 'the copy holds the state before');
        $this->assertSame(1, (int) DB::table('f_payment_gateways__status_backup')->where('payment_coin_id', $noPack->id)->value('closed_by_migration'));
        $this->assertSame(0, (int) DB::table('f_payment_gateways__status_backup')->where('payment_coin_id', $sells->id)->value('closed_by_migration'));
    }

    public function test_an_open_gateway_whose_keys_are_not_saved_is_closed_even_with_a_package(): void
    {
        if (app(\Modules\PaymentGateways\Services\GatewayRegistry::class)->find('opay') === null) {
            $this->markTestSkipped('the OPay add-on (payment_opay) is not enabled here: without it no keys are required of an opay row');
        }
        $gateway = $this->gateway('opay', 1);
        $this->pack($gateway);

        $this->upgrade();

        $this->assertSame(0, (int) $gateway->fresh()->status, 'a gateway with no keys cannot sell');
    }

    public function test_the_charging_agents_gateways_are_not_touched(): void
    {
        $agent = $this->gateway('strip', 1, 'shipping_agency');

        $this->upgrade();

        $this->assertSame(1, (int) $agent->fresh()->status, 'they sell no package');
    }

    public function test_the_feature_upgrade_runs_the_task_once_after_the_migration_and_records_it(): void
    {
        $noPack = $this->gateway('strip', 1);
        $this->key('stripe_secret_key');
        $this->key('stripe_webhook_secret');
        $manifest = json_decode(file_get_contents(base_path('Modules/PaymentGateways/feature.json')), true);
        DB::table('feature_upgrade_tasks')->where('feature_slug', 'payment_gateways')->delete();

        $this->migration()->up();
        $this->assertSame(1, (int) DB::table('payment_coins')->where('id', $noPack->id)->value('status'), 'the migration only copies');

        $done = \App\Features\UpgradeTasks::run('payment_gateways', $manifest);
        // the feature declares more than one task (the held-order notice one of 1.10.183 counts the rows it set: 0 or 1 by the database it meets): this one ran once, in its place
        $this->assertSame([CloseTheOpenGatewaysThatCannotSell::class, \Modules\PaymentGateways\Database\UpgradeTasks\MakeTheHeldOrderNoticeMandatory::class], array_keys($done));
        $this->assertSame(1, $done[CloseTheOpenGatewaysThatCannotSell::class]);
        $this->assertSame(0, (int) $noPack->fresh()->status);
        $this->assertSame(1, (int) DB::table('f_payment_gateways__status_backup')->where('payment_coin_id', $noPack->id)->value('closed_by_migration'));
        $this->assertSame([], \App\Features\UpgradeTasks::run('payment_gateways', $manifest), 'recorded: it is not run again');
    }

    public function test_a_gateway_made_after_the_copy_and_before_the_task_gets_its_row_before_it_is_closed(): void
    {
        $this->migration()->up(); // the copy of an empty table: migrate-first, then the gateway is made
        $late = $this->gateway('strip', 1);
        $this->assertSame(0, DB::table('f_payment_gateways__status_backup')->where('payment_coin_id', $late->id)->count());

        (new CloseTheOpenGatewaysThatCannotSell())->run();

        $this->assertSame(0, (int) $late->fresh()->status);
        $row = DB::table('f_payment_gateways__status_backup')->where('payment_coin_id', $late->id)->first();
        $this->assertNotNull($row, 'closed with no row in the copy: its state before is lost');
        $this->assertSame(1, (int) $row->status, 'the copy holds the state before it was closed');
        $this->assertSame(1, (int) $row->closed_by_migration);
    }

    public function test_running_it_again_changes_nothing_and_down_leaves_the_state_in_the_copy(): void
    {
        $noPack = $this->gateway('strip', 1);
        $this->key('stripe_secret_key');
        $this->key('stripe_webhook_secret');
        $other = $this->gateway('codapay', 0);

        $this->upgrade();
        $this->upgrade();
        $this->assertSame(2, DB::table('f_payment_gateways__status_backup')->count());
        $this->assertSame(0, (int) $noPack->fresh()->status);
        $this->assertSame(0, (new CloseTheOpenGatewaysThatCannotSell())->run(), 'a second run of the task closes nothing');

        $this->migration()->down();

        $this->assertSame(0, (int) $noPack->fresh()->status, 'a rollback opens nothing: the admin opens a gateway once it can sell');
        $this->assertSame(0, (int) $other->fresh()->status);
        $this->assertSame(1, (int) DB::table('f_payment_gateways__status_backup')->where('payment_coin_id', $noPack->id)->value('status'), 'the saved state stays');
        $this->assertSame(2, DB::table('f_payment_gateways__status_backup')->count(), 'nothing is deleted');
    }
}
