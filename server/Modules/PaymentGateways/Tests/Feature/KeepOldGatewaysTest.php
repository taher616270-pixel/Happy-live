<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateways\Database\Seeders\PaymentGatewaysSeeder;
use Modules\PaymentGateways\Repositories\CoinRepository;
use Modules\PaymentGateways\Repositories\PaymentCoinRepository;
use Tests\TestCase;

/**
 * Owner decision 2026-11-13: a gateway row on a running server is never deleted. On Meow the seeder deleted fawry (id 1, status 1) while two packs and
 * 38 coin_logs rows pointed at it; the migration that retired skyPay / applePay / paytabs deleted rows too (with a JSON backup). The seeder now closes; the
 * follow-up migration gives back what was lost, closed.
 */
final class KeepOldGatewaysTest extends TestCase
{
    use DatabaseTransactions;

    private string $backup;

    private ?string $savedBackup = null;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['payment_coins', 'coins', 'coin_logs', 'settings'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("{$t} is the payment gateways' table: install it first.");
            }
        }
        File::ensureDirectoryExists(storage_path('app/backups'));
        $this->backup = storage_path('app/backups/retired_payment_gateways.json');
        $this->savedBackup = is_file($this->backup) ? (string) file_get_contents($this->backup) : null;
        @unlink($this->backup);
    }

    protected function tearDown(): void
    {
        if ($this->savedBackup !== null) {
            file_put_contents($this->backup, $this->savedBackup);
        } else {
            @unlink($this->backup);
        }
        parent::tearDown();
    }

    private function migration(): object
    {
        return require base_path('Modules/PaymentGateways/Database/Migrations/2026_11_13_150000_keep_the_retired_payment_gateways_closed.php');
    }

    private function gateway(string $type, int $status = 1, ?int $id = null): int
    {
        // the test database may already hold the seeded row of this type: take it over (inside the test's transaction)
        $existing = DB::table('payment_coins')->where('type', $type)->where('package_type', 'user')->value('id');
        if ($existing !== null) {
            DB::table('payment_coins')->where('id', $existing)->update(['status' => $status]);

            return (int) $existing;
        }
        $row = ['title' => $type, 'photo' => null, 'type' => $type, 'package_type' => 'user', 'status' => $status, 'description' => 'qa', 'created_at' => now(), 'updated_at' => now()];
        if ($id !== null) {
            $row['id'] = $id;
        }

        return (int) DB::table('payment_coins')->insertGetId($row);
    }

    private function pack(int $gatewayId, int $coins = 100): int
    {
        return (int) DB::table('coins')->insertGetId(['usd' => 1, 'coin' => $coins, 'status' => 1, 'payment_gateway_id' => $gatewayId, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function log(int $pack, string $method): int
    {
        return (int) DB::table('coin_logs')->insertGetId(['method' => $method, 'coin_id' => $pack, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function freeId(): int
    {
        return (int) DB::table('payment_coins')->max('id') + 1000 + random_int(1, 500);
    }

    public function test_the_seeder_closes_a_gateway_outside_the_add_ons_and_keeps_its_row_and_packs_run_twice(): void
    {
        $id = $this->gateway('fawry', 1);
        $pack = $this->pack($id);
        $log = $this->log($pack, 'fawry');
        $untouched = $this->gateway('strip', 1);

        (new PaymentGatewaysSeeder())->run();
        (new PaymentGatewaysSeeder())->run();

        $this->assertSame(0, (int) DB::table('payment_coins')->where('id', $id)->value('status'), 'fawry stays, closed');
        $this->assertSame('fawry', DB::table('payment_coins')->where('id', $id)->value('type'));
        $this->assertSame($id, (int) DB::table('coins')->where('id', $pack)->value('payment_gateway_id'));
        $this->assertTrue(DB::table('coin_logs')->where('id', $log)->exists());
        $this->assertSame(1, (int) DB::table('payment_coins')->where('id', $untouched)->value('status'), 'a gateway of an add-on is not closed by the seeder');
    }

    public function test_a_gateway_that_the_admin_already_closed_is_not_changed(): void
    {
        $id = $this->gateway('paymob', 0);
        $before = DB::table('payment_coins')->where('id', $id)->first();

        (new PaymentGatewaysSeeder())->run();

        $this->assertEquals($before, DB::table('payment_coins')->where('id', $id)->first());
    }

    public function test_the_migration_restores_the_rows_of_the_backup_closed_and_changes_nothing_the_second_time(): void
    {
        $gw = $this->freeId();
        $packId = $this->freeId();
        $settingId = $this->freeId();
        file_put_contents($this->backup, json_encode([
            'payment_coins' => [['id' => $gw, 'title' => 'paytabs', 'photo' => null, 'type' => 'paytabs', 'package_type' => 'user', 'status' => 1, 'description' => 'qa', 'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString()]],
            'coins' => [['id' => $packId, 'usd' => 5, 'coin' => 500, 'status' => 1, 'payment_gateway_id' => $gw, 'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString()]],
            'settings' => [['id' => $settingId, 'key' => 'qa_paytabs_server_key', 'value' => 'x', 'item_id' => $gw, 'type' => 'payment', 'input_type' => 'input']],
        ]));

        $this->migration()->up();

        $this->assertSame(0, (int) DB::table('payment_coins')->where('id', $gw)->value('status'), 'restored closed even though it was open when it was backed up');
        $this->assertSame('paytabs', DB::table('payment_coins')->where('id', $gw)->value('type'));
        $this->assertSame($gw, (int) DB::table('coins')->where('id', $packId)->value('payment_gateway_id'));
        $this->assertTrue(DB::table('settings')->where('id', $settingId)->exists());

        $counts = [DB::table('payment_coins')->count(), DB::table('coins')->count(), DB::table('settings')->count()];
        DB::table('payment_coins')->where('id', $gw)->update(['title' => 'changed by the admin']);
        $this->migration()->up();
        $this->assertSame($counts, [DB::table('payment_coins')->count(), DB::table('coins')->count(), DB::table('settings')->count()]);
        $this->assertSame('changed by the admin', DB::table('payment_coins')->where('id', $gw)->value('title'), 'a row that exists is never touched');
    }

    public function test_a_row_that_exists_is_not_overwritten_by_the_backup_and_an_open_one_stays_open(): void
    {
        $open = $this->gateway('strip', 1);
        file_put_contents($this->backup, json_encode(['payment_coins' => [['id' => $open, 'title' => 'old', 'type' => 'strip', 'package_type' => 'user', 'status' => 0]]]));

        $this->migration()->up();

        $this->assertSame([1, 'strip'], [(int) DB::table('payment_coins')->where('id', $open)->value('status'), DB::table('payment_coins')->where('id', $open)->value('title')]);
    }

    public function test_meow_shape_a_pack_with_no_gateway_row_gets_it_back_with_the_same_id_closed_of_the_type_its_logs_name(): void
    {
        $gone = $this->freeId();
        $pack1 = $this->pack($gone, 100);
        $pack2 = $this->pack($gone, 200);
        $this->log($pack1, 'fawry');
        $this->log($pack1, 'fawry');
        $this->log($pack2, 'fawry');
        $this->log($pack2, 'qa_rare_method');

        $this->migration()->up();

        $row = DB::table('payment_coins')->where('id', $gone)->first();
        $this->assertNotNull($row, 'the packs are not orphans any more');
        $this->assertSame(['fawry', 0], [$row->type, (int) $row->status]);
        $this->assertSame(2, DB::table('coins')->where('payment_gateway_id', $gone)->count());

        $count = DB::table('payment_coins')->count();
        $this->migration()->up();
        $this->assertSame($count, DB::table('payment_coins')->count());
    }

    public function test_an_orphan_with_no_logs_or_a_taken_type_still_gets_a_row(): void
    {
        $noLogs = $this->freeId();
        $this->pack($noLogs);
        $taken = $this->freeId() + 1;
        $this->gateway('qa_taken_type', 1);
        $pack = $this->pack($taken);
        $this->log($pack, 'qa_taken_type');

        $this->migration()->up();

        $this->assertSame("retired_{$noLogs}", DB::table('payment_coins')->where('id', $noLogs)->value('type'));
        $this->assertSame("retired_{$taken}", DB::table('payment_coins')->where('id', $taken)->value('type'));
        $this->assertSame([0, 0], [(int) DB::table('payment_coins')->where('id', $noLogs)->value('status'), (int) DB::table('payment_coins')->where('id', $taken)->value('status')]);
    }

    public function test_the_migration_deletes_nothing_even_when_down_runs(): void
    {
        $id = $this->gateway('fawry', 0);
        $this->pack($id);
        $counts = [DB::table('payment_coins')->count(), DB::table('coins')->count()];

        $this->migration()->up();
        $this->migration()->down();

        $this->assertSame($counts, [DB::table('payment_coins')->count(), DB::table('coins')->count()]);
    }

    public function test_a_server_that_has_not_run_the_utd_migration_keeps_utd_fawry_and_utd_paymob_closed(): void
    {
        $fawry = $this->gateway('utd_fawry', 1);
        $paymob = $this->gateway('utd_paymob', 1);
        $pack = $this->pack($fawry);
        DB::table('settings')->insert(['key' => 'qa_utd_fawry_secret', 'item_id' => $fawry, 'type' => 'payment', 'value' => 'x', 'input_type' => 'input']);
        $other = $this->gateway('qa_untouched', 1);

        (require base_path('Modules/PaymentGateways/Database/Migrations/2026_09_02_000000_remove_utd_proxied_payment_gateways.php'))->up();

        $this->assertSame(2, DB::table('payment_coins')->whereIn('id', [$fawry, $paymob])->count(), 'both rows are still there');
        $this->assertSame([0, 0], [(int) DB::table('payment_coins')->where('id', $fawry)->value('status'), (int) DB::table('payment_coins')->where('id', $paymob)->value('status')], 'both rows stay, closed');
        $this->assertSame($fawry, (int) DB::table('coins')->where('id', $pack)->value('payment_gateway_id'));
        $this->assertTrue(DB::table('settings')->where('key', 'qa_utd_fawry_secret')->exists(), 'their settings are not deleted');
        $this->assertSame(1, (int) DB::table('payment_coins')->where('id', $other)->value('status'));
    }

    public function test_an_orphan_whose_logs_say_card_gets_the_stripe_type_and_the_counts_of_card_and_strip_add_up(): void
    {
        // the test database may hold the seeded strip row: it steps aside inside this transaction so the type is free
        DB::table('payment_coins')->where('type', 'strip')->update(['type' => 'qa_strip_moved']);
        $gone = $this->freeId();
        $pack = $this->pack($gone);
        foreach (['card', 'card', 'strip'] as $m) {
            $this->log($pack, $m);
        }
        $this->log($pack, 'qa_other_method');
        $this->log($pack, 'qa_other_method');

        $this->migration()->up();

        $this->assertSame('strip', DB::table('payment_coins')->where('id', $gone)->value('type'), 'card (2) and strip (1) are 3 for strip, more than the other method (2)');
    }

    public function test_the_restored_packs_of_a_closed_gateway_are_not_offered_by_the_apps_lists(): void
    {
        $gone = $this->freeId();
        $pack = $this->pack($gone, 777);
        $this->log($pack, 'fawry');

        $this->migration()->up();

        $this->assertSame(1, (int) DB::table('coins')->where('id', $pack)->value('status'), 'the pack keeps its own status');
        $this->assertFalse(app(CoinRepository::class)->allCoins()->contains('id', $pack), 'a pack of a closed gateway is not in the packs list');
        $this->assertFalse(app(PaymentCoinRepository::class)->index('user')->contains('id', $gone), 'a closed gateway is not in the gateways list');
    }
}
