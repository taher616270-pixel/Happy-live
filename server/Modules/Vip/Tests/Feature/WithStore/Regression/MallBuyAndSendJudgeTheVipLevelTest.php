<?php

namespace Modules\Vip\Tests\Feature\WithStore\Regression;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Mall\Services\MallService;
use Tests\TestCase;

/**
 * The VIP side of the store's buy / send guard (#645): a ware locked to level 3 is bought only by a user whose VIP is of that level, in use
 * and not ended; sending judges the RECEIVER, never the payer. The ids and quantities part of the guard stays with the store.
 */
class MallBuyAndSendJudgeTheVipLevelTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Mall\Tests\Support\OpensTheWallet;
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWallet();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('this guard needs MySQL; point DB_DATABASE at a migrated MySQL/MariaDB database.');
        }
        foreach (['wares', 'packs', 'users', 'users_vips'] as $t) {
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

    private function vip(int $userId, int $level, int $expire, int $used = 1): void
    {
        DB::table('users_vips')->insert([
            'user_id' => $userId, 'vip_id' => 1, 'level' => $level, 'expire' => $expire, 'is_used' => $used,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array<string, array{0: ?array{0: int, 1: int, 2: int}, 1: bool}> label => [vip row (level, expire, is_used) or null, may buy] */
    private function vipCases(): array
    {
        $future = time() + 100000;

        return [
            'no VIP' => [null, false],
            'VIP level 1' => [[1, $future, 1], false],
            'VIP level 3 expired' => [[3, time() - 100, 1], false],
            'VIP level 3 not in use' => [[3, $future, 0], false],
            'VIP level 3 active' => [[3, $future, 1], true],
            'VIP level 5 active' => [[5, $future, 1], true],
        ];
    }

    public function test_mall_buy_and_mall_send_still_enforce_it_and_send_judges_the_receiver(): void
    {
        foreach ($this->vipCases() as $label => [$vip, $may]) {
            $buyer = $this->user(1000);
            $vip && $this->vip($buyer->id, ...$vip);
            $ware = $this->ware(['level' => 3]);

            $r = $this->mall()->buyWares($buyer, $ware, 1);
            $this->assertSame($may ? 200 : 404, $r->getStatusCode(), "buy, {$label}");
            $this->assertSame($may ? 900 : 1000, $this->coinBalance($buyer), "buy, {$label}");

            // send: the PAYER has no VIP at all, the RECEIVER is the one who is judged
            $payer = $this->user(1000);
            $receiver = $this->user(0);
            $vip && $this->vip($receiver->id, ...$vip);
            $r = $this->mall()->sendWare($payer, $ware, $receiver->id, 1);
            $this->assertSame($may ? 200 : 404, $r->getStatusCode(), "send, {$label}");
            $this->assertSame($may ? 900 : 1000, $this->coinBalance($payer), "send, {$label}");
            $this->assertSame($may ? 1 : 0, $this->packs($receiver), "send, {$label}");
        }
    }
}
