<?php

namespace Modules\GamesUtd\Tests\Feature\Games;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\GamesUtd\Entities\GameProviderSetting;
use Modules\GamesUtd\Http\Middleware\VerifyLeaderCCMiddleWare;
use Modules\GamesUtd\Support\ProviderFields;
use Tests\TestCase;

/**
 * Each bet and win leaves exactly one line in the coin ledger (f_wallet__coin_ledger), in the same transaction as the
 * balance and the order claim: a replay writes none, and a failure takes everything back. Not DatabaseTransactions,
 * because the failure tests need a real rollback.
 */
class LeaderCcLedgerTest extends TestCase
{
    private const KEY = 'qa-provider-key';

    /** @var int[] */
    private array $userIds = [];

    /** @var string[] */
    private array $orderIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forever('game_provider_utd', new GameProviderSetting([
            'provider_code' => 'utd', 'provider_name' => 'UTD Game', 'app_key' => self::KEY, 'is_active' => true,
        ]));
    }

    protected function tearDown(): void
    {
        if (! Schema::hasTable('coin_game_users') && Schema::hasTable('coin_game_users_ledger_away')) {
            Schema::rename('coin_game_users_ledger_away', 'coin_game_users');
        }
        if ($this->userIds) {
            DB::table('user_coin_logs')->whereIn('user_id', $this->userIds)->delete();
            DB::table('coin_game_users')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        foreach ($this->orderIds as $order) {
            DB::table('game_processed_orders')->where('order_id', hash('sha256', $order))->delete();
        }
        parent::tearDown();
    }

    private function player(int $coins = 1000): User
    {
        $u = User::factory()->create();
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => $coins]);
        $this->userIds[] = $u->id;

        return $u;
    }

    private function bet(User $u, string $order, int $type, int $coin)
    {
        $this->orderIds[] = $order;
        $token = 'qa-token-' . $u->id;
        Cache::forever(VerifyLeaderCCMiddleWare::tokenCacheKey($token), $u->id);
        $p = [
            'orderId' => $order, 'gameId' => '101', 'roundId' => 'r-' . $order, 'uid' => $u->id,
            'coin' => $coin, 'type' => $type, 'rewardType' => 1, 'token' => $token, 'winId' => '', ProviderFields::SESSION_REF => '9',
        ];
        $p['sign'] = md5($p['orderId'] . $p['gameId'] . $p['roundId'] . $p['uid'] . $p['coin'] . $p['type']
            . $p['rewardType'] . $p['token'] . $p['winId'] . $p[ProviderFields::SESSION_REF] . self::KEY);

        return $this->postJson('/api/leader-cc-game/change-balance', $p);
    }

    private function makeUp(User $u, string $order, int $coin)
    {
        $this->orderIds[] = $order;
        $p = ['orderId' => $order, 'gameId' => '101', 'roundId' => 'r-' . $order, 'uid' => $u->id, 'coin' => $coin, 'rewardType' => 1, 'winId' => '', ProviderFields::SESSION_REF => ''];
        $p['sign'] = md5($p['orderId'] . $p['gameId'] . $p['roundId'] . $p['uid'] . $p['coin'] . $p['rewardType'] . $p['winId'] . $p[ProviderFields::SESSION_REF] . self::KEY);

        return $this->postJson('/api/leader-cc-game/make-up-orders', $p);
    }

    /** @return list<object> the ledger lines of the user, oldest first */
    private function ledger(User $u): array
    {
        return DB::table('f_wallet__coin_ledger')->where('user_id', $u->id)->where('legacy_type', 'coin_game')->orderBy('id')->get(['amount', 'balance_after'])->all();
    }

    private function logLines(User $u): int
    {
        return DB::table('user_coin_logs')->where('user_id', $u->id)->where('type', 'coin_game')->count();
    }

    /** The history line of coin_game: the amount and the balance it started from. */
    private function logRow(User $u): object
    {
        return DB::table('user_coin_logs')->where('user_id', $u->id)->where('type', 'coin_game')->first(['amount', 'amount_before']);
    }

    private function balance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    public function test_a_bet_writes_one_ledger_line_and_one_history_line(): void
    {
        $u = $this->player(1000);

        $this->bet($u, 'led-bet', 1, 300)->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 700);

        $lines = $this->ledger($u);
        $this->assertCount(1, $lines, 'a bet must leave exactly one coin ledger line');
        $this->assertSame(-300, (int) $lines[0]->amount);
        $this->assertSame(700, (int) $lines[0]->balance_after);
        $this->assertSame(1, $this->logLines($u));
        $log = $this->logRow($u);
        $this->assertSame(-300, (int) $log->amount);
        $this->assertSame(1000, (int) $log->amount_before, 'the history line starts from the balance before the bet');
    }

    public function test_a_win_writes_one_ledger_line_and_one_history_line(): void
    {
        $u = $this->player(1000);

        $this->bet($u, 'led-win', 2, 400)->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 1400);

        $lines = $this->ledger($u);
        $this->assertCount(1, $lines);
        $this->assertSame(400, (int) $lines[0]->amount);
        $this->assertSame(1400, (int) $lines[0]->balance_after);
        $this->assertSame(1, $this->logLines($u));
        $log = $this->logRow($u);
        $this->assertSame(400, (int) $log->amount);
        $this->assertSame(1000, (int) $log->amount_before, 'the history line starts from the balance before the win');
    }

    public function test_a_make_up_order_writes_one_ledger_line(): void
    {
        $u = $this->player(1000);

        $this->makeUp($u, 'led-makeup', 250)->assertJsonPath('errorCode', 0)->assertJsonPath('data.coin', 1250);

        $lines = $this->ledger($u);
        $this->assertCount(1, $lines);
        $this->assertSame(250, (int) $lines[0]->amount);
        $this->assertSame(1250, (int) $lines[0]->balance_after);
        $this->assertSame(1, $this->logLines($u));
    }

    public function test_a_replayed_bet_and_win_write_no_second_line(): void
    {
        $u = $this->player(1000);

        $this->bet($u, 'led-replay-bet', 1, 100);
        $this->bet($u, 'led-replay-bet', 1, 100)->assertJsonPath('errorCode', 0);
        $this->bet($u, 'led-replay-win', 2, 100);
        $this->bet($u, 'led-replay-win', 2, 100)->assertJsonPath('errorCode', 0);

        $this->assertCount(2, $this->ledger($u), 'a replay wrote a second ledger line');
        $this->assertSame(1000, $this->balance($u));
    }

    public function test_an_insufficient_bet_leaves_no_line(): void
    {
        $u = $this->player(10);

        $this->bet($u, 'led-poor', 1, 100)->assertJsonPath('errorCode', 4004);

        $this->assertSame([], $this->ledger($u));
        $this->assertSame(0, $this->logLines($u));
        $this->assertSame(10, $this->balance($u));
    }

    public function test_a_failure_after_the_debit_takes_the_coins_the_lines_and_the_claim_back(): void
    {
        $u = $this->player(1000);

        Schema::rename('coin_game_users', 'coin_game_users_ledger_away');
        try {
            $response = $this->bet($u, 'led-boom', 1, 300);
        } finally {
            Schema::rename('coin_game_users_ledger_away', 'coin_game_users');
        }

        $this->assertSame(500, $response->json('errorCode'));
        $this->assertSame(1000, $this->balance($u), 'the coins were not given back');
        $this->assertSame([], $this->ledger($u), 'a ledger line outlived the rolled back bet');
        $this->assertSame(0, $this->logLines($u), 'a history line outlived the rolled back bet');
        $this->assertSame(0, DB::table('game_processed_orders')->where('order_id', hash('sha256', 'led-boom'))->count());
    }

    public function test_a_failure_after_the_win_credit_takes_everything_back(): void
    {
        $u = $this->player(1000);

        Schema::rename('coin_game_users', 'coin_game_users_ledger_away');
        try {
            $this->makeUp($u, 'led-boom-win', 300);
        } finally {
            Schema::rename('coin_game_users_ledger_away', 'coin_game_users');
        }

        $this->assertSame(1000, $this->balance($u), 'the credit was not taken back');
        $this->assertSame([], $this->ledger($u));
        $this->assertSame(0, $this->logLines($u));
        $this->assertSame(0, DB::table('game_processed_orders')->where('order_id', hash('sha256', 'led-boom-win'))->count());
    }

    private function softDelete(User $u): void
    {
        DB::table('users')->where('id', $u->id)->update(['deleted_at' => now()]);
    }

    private function claimed(string $order): int
    {
        return DB::table('game_processed_orders')->where('order_id', hash('sha256', $order))->count();
    }

    public function test_a_soft_deleted_player_gets_10003_on_a_win_with_no_claim_and_no_line(): void
    {
        $u = $this->player(1000);
        $this->softDelete($u);

        $this->bet($u, 'led-gone-win', 2, 100)->assertJsonPath('errorCode', 10003);

        $this->assertSame(1000, $this->balance($u));
        $this->assertSame([], $this->ledger($u));
        $this->assertSame(0, $this->claimed('led-gone-win'));
        $this->assertSame(0, DB::table('coin_game_users')->where('order_id', 'led-gone-win')->count());
    }

    public function test_a_soft_deleted_player_gets_10003_on_make_up_with_no_claim_and_no_line(): void
    {
        $u = $this->player(1000);
        $this->softDelete($u);

        $this->makeUp($u, 'led-gone-makeup', 100)->assertJsonPath('errorCode', 10003);

        $this->assertSame(1000, $this->balance($u));
        $this->assertSame([], $this->ledger($u));
        $this->assertSame(0, $this->claimed('led-gone-makeup'));
        $this->assertSame(0, DB::table('coin_game_users')->where('order_id', 'led-gone-makeup')->count());
    }

    public function test_a_soft_deleted_player_is_refused_a_bet_with_4004(): void
    {
        $u = $this->player(1000);
        $this->softDelete($u);

        $this->bet($u, 'led-gone-bet', 1, 100)->assertJsonPath('errorCode', 4004);

        $this->assertSame(1000, $this->balance($u));
        $this->assertSame([], $this->ledger($u));
        $this->assertSame(0, $this->claimed('led-gone-bet'));
    }

    public function test_a_bet_above_the_wallet_cap_is_refused_with_4004_not_a_server_error(): void
    {
        $u = $this->player(1000);

        $this->bet($u, 'led-huge', 1, 9_000_000_000_000_001)->assertJsonPath('errorCode', 4004);

        $this->assertSame(1000, $this->balance($u));
        $this->assertSame([], $this->ledger($u));
        $this->assertSame(0, $this->claimed('led-huge'));
    }
}
