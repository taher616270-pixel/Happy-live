<?php

namespace Modules\Mall\Tests\Feature\Regression;

use Modules\Mall\Services\MallService;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#645. The ids/quantities that reach mall/buy and mall/send were read loosely ('12abc',
 * ' 12', [12], '12.0' bought ware 12; '+2' and ' 2' were quantities).
 */
class MallBuyLevelAndIdGuardsTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWallet();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('this guard needs MySQL; point DB_DATABASE at a migrated MySQL/MariaDB database.');
        }
        foreach (['wares', 'packs', 'users'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->fail("table {$t} is missing in the test database: run php artisan migrate against it.");
            }
        }
    }

    private function user(int $coinBalance = 1000): User
    {
        $u = User::factory()->create(['notification_id' => null]);
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => $coinBalance]);

        return $u->fresh();
    }

    private function ware(array $o = []): int
    {
        return (int) DB::table('wares')->insertGetId(array_merge([
            'type' => 4, 'get_type' => 4, 'name' => 'probe-ware', 'price' => 100, 'expire' => 1, 'enable' => 1,
            'level' => null, 'num' => 0, 'created_at' => now(), 'updated_at' => now(),
        ], $o));
    }

    private function coinBalance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function packs(User $u): int
    {
        return DB::table('packs')->where('user_id', $u->id)->count();
    }

    private function mall(): MallService
    {
        return app(MallService::class);
    }

    public function test_ware_and_receiver_ids_must_be_whole_numbers(): void
    {
        $ware = $this->ware();
        $payer = $this->user(100000);
        $receiver = $this->user(0);

        foreach (['suffix' => $ware . 'abc', 'padded' => ' ' . $ware, 'array' => [$ware], 'decimal' => $ware . '.0', 'exponent' => $ware . 'e0', 'plus' => '+' . $ware, 'zero' => 0, 'negative' => -$ware, 'empty' => ''] as $label => $id) {
            $this->assertSame(422, $this->mall()->buyWares($payer, $id, 1)->getStatusCode(), "buy ware_id [{$label}]");
            $this->assertSame(422, $this->mall()->sendWare($payer, $id, $receiver->id, 1)->getStatusCode(), "send ware_id [{$label}]");
        }
        foreach (['suffix' => $receiver->id . 'abc', 'padded' => ' ' . $receiver->id, 'array' => [$receiver->id], 'decimal' => $receiver->id . '.0'] as $label => $id) {
            $this->assertSame(422, $this->mall()->sendWare($payer, $ware, $id, 1)->getStatusCode(), "send to_id [{$label}]");
        }

        $this->assertSame(100000, $this->coinBalance($payer), 'a refused id took coins');
        $this->assertSame(0, $this->packs($payer));
        $this->assertSame(0, $this->packs($receiver));

        $this->assertSame(200, $this->mall()->buyWares($payer, (string) $ware, 1)->getStatusCode(), 'the plain id still buys');
        $this->assertSame(200, $this->mall()->sendWare($payer, $ware, (string) $receiver->id, 1)->getStatusCode(), 'and the plain receiver id still gets it');
    }

    public function test_a_quantity_is_an_int_or_a_digit_string_and_nothing_else(): void
    {
        $ware = $this->ware();
        $payer = $this->user(100000);

        foreach (['plus' => '+2', 'padded' => ' 2', 'trailing space' => '2 ', 'decimal' => '2.0', 'exponent' => '1e1', 'leading zero' => '02', 'newline' => "2\n", 'true' => true, 'array' => [2], 'negative' => -2, 'zero' => 0] as $label => $qty) {
            $this->assertSame(422, $this->mall()->buyWares($payer, $ware, $qty)->getStatusCode(), "qty [{$label}]");
        }
        $this->assertSame(100000, $this->coinBalance($payer), 'a refused quantity took coins');

        $this->assertSame(200, $this->mall()->buyWares($payer, $ware, '2')->getStatusCode());
        $this->assertSame(99800, $this->coinBalance($payer), 'two units charged as two');
    }

    /** #652: extending a pack the holder already owns charges, so it must leave the same ledger line a first purchase does */
    public function test_extending_an_owned_pack_writes_a_ledger_line_for_the_charge(): void
    {
        foreach (['unstarted' => null, 'running' => 'running'] as $label => $state) {
            $buyer = $this->user(1000);
            $ware = $this->ware(['price' => 100, 'expire' => 1]);

            $this->assertSame(200, $this->mall()->buyWares($buyer, $ware, 1)->getStatusCode(), $label);
            if ($state === 'running') {
                DB::table('packs')->where('user_id', $buyer->id)->update(['expire' => time() + 86400, 'is_used' => 1]);
            }
            $this->assertSame(200, $this->mall()->buyWares($buyer->fresh(), $ware, 2)->getStatusCode(), $label);

            $this->assertSame(1, $this->packs($buyer), "{$label}: extended, not duplicated");
            $this->assertSame(700, $this->coinBalance($buyer), "{$label}: charged 100 + 200");

            $rows = DB::table('user_coin_logs')->where('user_id', $buyer->id)->orderBy('id')->get(['amount', 'amount_before']);
            $this->assertCount(2, $rows, "{$label}: one ledger line per charge");
            $this->assertSame([-100, -200], $rows->pluck('amount')->map(fn ($v) => (int) $v)->all(), $label);
            $this->assertSame([1000, 900], $rows->pluck('amount_before')->map(fn ($v) => (int) $v)->all(), "{$label}: 'before' is the balance the coins left");
            $this->assertSame(-300, (int) $rows->sum('amount'), "{$label}: ledger sums to what was taken");
        }
    }

    public function test_extending_a_gift_the_receiver_already_holds_logs_the_charge_on_the_payer(): void
    {
        $payer = $this->user(1000);
        $receiver = $this->user(0);
        $ware = $this->ware(['price' => 100, 'expire' => 1]);

        $this->assertSame(200, $this->mall()->sendWare($payer, $ware, $receiver->id, 1)->getStatusCode());
        $this->assertSame(200, $this->mall()->sendWare($payer->fresh(), $ware, $receiver->id, 1)->getStatusCode(), 'the second gift extends the first');

        $this->assertSame(1, $this->packs($receiver));
        $this->assertSame(800, $this->coinBalance($payer));
        $this->assertSame(2, DB::table('user_coin_logs')->where('user_id', $payer->id)->count(), 'both gifts are in the payer ledger');
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $receiver->id)->count(), 'nothing on the receiver');
    }

    /** #646: the edges of what a quantity may be, and what happens to each */
    public function test_quantity_edges_a_whole_float_is_accepted_and_the_int_range_ends_where_the_float_does(): void
    {
        $this->assertSame(3, \Modules\Mall\Support\PackDuration::wholeQuantity(3.0), 'a JSON 3.0');
        $this->assertSame(9223372036854774784, \Modules\Mall\Support\PackDuration::wholeQuantity(9223372036854774784.0), 'the largest float below 2^63');
        foreach ([9223372036854775808.0, 1.0E+19, INF, -INF, NAN, 0.0, -0.0, 2.5] as $bad) {
            $this->assertNull(\Modules\Mall\Support\PackDuration::wholeQuantity($bad), 'float ' . var_export($bad, true) . ' must not wrap to PHP_INT_MIN');
        }
        $this->assertSame(PHP_INT_MAX, \Modules\Mall\Support\PackDuration::wholeQuantity((string) PHP_INT_MAX));
        $this->assertNull(\Modules\Mall\Support\PackDuration::wholeQuantity('9223372036854775808'), 'one past PHP_INT_MAX');

        $payer = $this->user(1000);
        $ware = $this->ware();

        // an int but far too many units: refused by the ceiling (405), not by the parser (422)
        foreach (['9223372036854775807', PHP_INT_MAX, 9223372036854774784.0, 4611686018427387904] as $qty) {
            $this->assertSame(405, $this->mall()->buyWares($payer, $ware, $qty)->getStatusCode(), 'qty ' . var_export($qty, true));
        }
        foreach (['9223372036854775808', 9223372036854775808.0, 1.0E+19] as $qty) {
            $this->assertSame(422, $this->mall()->buyWares($payer, $ware, $qty)->getStatusCode(), 'qty ' . var_export($qty, true));
        }
        $this->assertSame(1000, $this->coinBalance($payer), 'a refused quantity took coins');

        $this->assertSame(200, $this->mall()->buyWares($payer, $ware, 3.0)->getStatusCode(), 'a whole float buys');
        $this->assertSame(700, $this->coinBalance($payer), 'three units charged as three');
    }

    public function test_a_disabled_or_unsellable_ware_is_not_bought_through_the_catalogue(): void
    {
        $payer = $this->user();
        $off = $this->ware(['enable' => 0]);
        $vipOnly = $this->ware(['get_type' => 1]);

        $this->assertSame(404, $this->mall()->buyWares($payer, $off, 1)->getStatusCode());
        $this->assertSame(404, $this->mall()->buyWares($payer, $vipOnly, 1)->getStatusCode());
        $this->assertSame(1000, $this->coinBalance($payer), 'nothing charged');
    }
}
