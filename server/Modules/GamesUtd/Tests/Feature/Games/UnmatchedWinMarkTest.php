<?php

namespace Modules\GamesUtd\Tests\Feature\Games;

use App\Models\Config;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\GamesUtd\Entities\GameProviderSetting;
use Modules\GamesUtd\Http\Middleware\VerifyLeaderCCMiddleWare;
use Modules\GamesUtd\Support\ProviderFields;
use Modules\GamesUtd\Support\WinMarker;
use Tests\TestCase;

/**
 * Every win the provider pays is described in f_games_utd__game_win_marks: matched or not, its rewardType, its
 * amount, over the limit or not. The balance and the answer are the same with or without the mark, and a failure of
 * the mark never fails the win. Not DatabaseTransactions: the failure test renames a table.
 */
class UnmatchedWinMarkTest extends TestCase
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
        $this->setLimit(null);
    }

    protected function tearDown(): void
    {
        if (! Schema::hasTable('f_games_utd__game_win_marks') && Schema::hasTable('f_games_utd__game_win_marks_away')) {
            Schema::rename('f_games_utd__game_win_marks_away', 'f_games_utd__game_win_marks');
        }
        if ($this->userIds) {
            DB::table('f_games_utd__game_win_marks')->whereIn('user_id', $this->userIds)->delete();
            DB::table('user_coin_logs')->whereIn('user_id', $this->userIds)->delete();
            DB::table('coin_game_users')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        foreach ($this->orderIds as $order) {
            DB::table('game_processed_orders')->where('order_id', hash('sha256', $order))->delete();
        }
        $this->setLimit(null);
        parent::tearDown();
    }

    private function setLimit(?int $limit): void
    {
        if ($limit === null) {
            Config::where('name', WinMarker::LIMIT_CONFIG)->delete();
        } else {
            Config::updateOrCreate(['name' => WinMarker::LIMIT_CONFIG], ['value' => $limit]);
        }
        Cache::forget('all_configs');
    }

    private function player(int $coins = 1000): User
    {
        $u = User::factory()->create();
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => $coins]);
        $this->userIds[] = $u->id;

        return $u;
    }

    private function change(User $u, string $order, int $type, int $coin, string $round = 'round-1', int $rewardType = 1, string $game = '101')
    {
        $this->orderIds[] = $order;
        $token = 'qa-token-' . $u->id;
        Cache::forever(VerifyLeaderCCMiddleWare::tokenCacheKey($token), $u->id);
        $p = [
            'orderId' => $order, 'gameId' => $game, 'roundId' => $round, 'uid' => $u->id,
            'coin' => $coin, 'type' => $type, 'rewardType' => $rewardType, 'token' => $token, 'winId' => '', ProviderFields::SESSION_REF => '9',
        ];
        $p['sign'] = md5($p['orderId'] . $p['gameId'] . $p['roundId'] . $p['uid'] . $p['coin'] . $p['type']
            . $p['rewardType'] . $p['token'] . $p['winId'] . $p[ProviderFields::SESSION_REF] . self::KEY);

        return $this->postJson('/api/leader-cc-game/change-balance', $p);
    }

    private function makeUp(User $u, string $order, int $coin, string $round = 'round-m', int $rewardType = 1)
    {
        $this->orderIds[] = $order;
        $p = ['orderId' => $order, 'gameId' => '101', 'roundId' => $round, 'uid' => $u->id, 'coin' => $coin, 'rewardType' => $rewardType, 'winId' => '', ProviderFields::SESSION_REF => ''];
        $p['sign'] = md5($p['orderId'] . $p['gameId'] . $p['roundId'] . $p['uid'] . $p['coin'] . $p['rewardType'] . $p['winId'] . $p[ProviderFields::SESSION_REF] . self::KEY);

        return $this->postJson('/api/leader-cc-game/make-up-orders', $p);
    }

    private function mark(User $u, string $order): ?object
    {
        return DB::table('f_games_utd__game_win_marks')->where('user_id', $u->id)->where('order_id', $order)->first();
    }

    private function balance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    public function test_a_win_after_a_bet_of_the_same_round_is_marked_matched(): void
    {
        $u = $this->player(1000);

        $this->change($u, 'um-bet', 1, 100, 'round-A')->assertJsonPath('errorCode', 0);
        $this->change($u, 'um-win', 2, 300, 'round-A')->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 1200);

        $m = $this->mark($u, 'um-win');
        $this->assertNotNull($m, 'the win left no mark');
        $this->assertSame(1, (int) $m->matched);
        $this->assertSame(300, (int) $m->coins);
        $this->assertNull($this->mark($u, 'um-bet'), 'a bet is not a win: it gets no mark');
    }

    public function test_a_win_with_no_bet_is_marked_no_bet_and_still_paid(): void
    {
        $u = $this->player(1000);

        $this->change($u, 'um-nobet', 2, 500, 'round-lonely', 3)->assertJsonPath('errorCode', 0)->assertJsonPath('data.coins', 1500);

        $m = $this->mark($u, 'um-nobet');
        $this->assertSame(0, (int) $m->matched);
        $this->assertSame(3, (int) $m->reward_type, 'the rewardType is recorded');
        $this->assertSame(500, (int) $m->coins);
        $this->assertSame(WinMarker::SOURCE_CHANGE_BALANCE, $m->source);
        $this->assertSame(1500, $this->balance($u));
    }

    public function test_a_bet_of_another_round_or_another_game_or_another_player_does_not_match(): void
    {
        $u = $this->player(1000);
        $other = $this->player(1000);
        $this->change($u, 'um-b1', 1, 50, 'round-X');
        $this->change($other, 'um-b2', 1, 50, 'round-Y');

        $this->change($u, 'um-w-round', 2, 10, 'round-Z');
        $this->change($u, 'um-w-game', 2, 10, 'round-X', 1, '202');
        $this->change($u, 'um-w-other', 2, 10, 'round-Y');
        $this->change($u, 'um-w-ok', 2, 10, 'round-X');

        $this->assertSame(0, (int) $this->mark($u, 'um-w-round')->matched);
        $this->assertSame(0, (int) $this->mark($u, 'um-w-game')->matched, 'a bet of another game is not the bet of this round');
        $this->assertSame(0, (int) $this->mark($u, 'um-w-other')->matched, 'the bet of another player is not this player\'s');
        $this->assertSame(1, (int) $this->mark($u, 'um-w-ok')->matched);
    }

    public function test_a_make_up_order_with_no_bet_is_marked_with_its_source(): void
    {
        $u = $this->player(1000);

        $this->makeUp($u, 'um-makeup', 250, 'round-never-bet', 2)->assertJsonPath('errorCode', 0)->assertJsonPath('data.coin', 1250);

        $m = $this->mark($u, 'um-makeup');
        $this->assertSame(0, (int) $m->matched);
        $this->assertSame(WinMarker::SOURCE_MAKE_UP, $m->source);
        $this->assertSame(2, (int) $m->reward_type);
    }

    public function test_a_make_up_order_for_a_bet_this_server_has_is_matched(): void
    {
        $u = $this->player(1000);
        $this->change($u, 'um-mu-bet', 1, 100, 'round-mu');

        $this->makeUp($u, 'um-mu-win', 200, 'round-mu')->assertJsonPath('errorCode', 0);

        $this->assertSame(1, (int) $this->mark($u, 'um-mu-win')->matched);
    }

    public function test_a_bet_the_daily_archive_already_moved_still_matches(): void
    {
        if (! Schema::hasTable('coin_game_users_archive')) {
            $this->markTestSkipped('needs the games archive table');
        }
        $u = $this->player(1000);
        DB::table('coin_game_users_archive')->insert([
            'id' => 900000000 + $u->id, 'user_id' => $u->id, 'coins' => 10, 'type' => '0', 'game_id' => 101, 'round_id' => 777001, 'order_id' => 1,
            'app_profit_coins' => 10, 'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3), 'created_ym' => (int) now()->subDays(3)->format('Ymd'),
        ]);

        try {
            $this->change($u, 'um-arch-win', 2, 40, '777001')->assertJsonPath('errorCode', 0);
            $this->assertSame(1, (int) $this->mark($u, 'um-arch-win')->matched);
        } finally {
            DB::table('coin_game_users_archive')->where('user_id', $u->id)->delete();
        }
    }

    private function archivedBet(User $u, string $round): void
    {
        if (! Schema::hasTable('coin_game_users_archive')) {
            $this->markTestSkipped('needs the games archive table');
        }
        DB::table('coin_game_users_archive')->insert([
            'id' => 900000000 + $u->id, 'user_id' => $u->id, 'coins' => 10, 'type' => 0, 'game_id' => '101', 'round_id' => $round, 'order_id' => '1',
            'app_profit_coins' => 10, 'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3), 'created_ym' => (int) now()->subDays(3)->format('Ym'),
        ]);
    }

    public function test_an_archived_bet_of_round_12abc_does_not_match_a_win_of_round_12(): void
    {
        $u = $this->player(1000);
        $this->archivedBet($u, '12abc');

        try {
            $this->change($u, 'um-arch-12', 2, 40, '12')->assertJsonPath('errorCode', 0);
            $this->assertSame(0, (int) $this->mark($u, 'um-arch-12')->matched, 'a text round was cut to its number');
        } finally {
            DB::table('coin_game_users_archive')->where('user_id', $u->id)->delete();
        }
    }

    public function test_an_archived_bet_of_a_text_round_matches_the_win_of_the_same_text_round(): void
    {
        $u = $this->player(1000);
        $this->archivedBet($u, 'R-12');

        try {
            $this->change($u, 'um-arch-r12', 2, 40, 'R-12')->assertJsonPath('errorCode', 0);
            $this->assertSame(1, (int) $this->mark($u, 'um-arch-r12')->matched, 'a round that is not a number was skipped');
        } finally {
            DB::table('coin_game_users_archive')->where('user_id', $u->id)->delete();
        }
    }

    public function test_the_limit_is_empty_by_default_and_marks_nothing_over_the_limit(): void
    {
        $u = $this->player(1000);

        $this->change($u, 'um-nolimit', 2, 900000, 'round-big')->assertJsonPath('errorCode', 0);

        $this->assertSame(0, WinMarker::limit());
        $this->assertSame(0, (int) $this->mark($u, 'um-nolimit')->over_limit);
    }

    public function test_a_win_above_the_limit_is_marked_over_the_limit_and_one_at_the_limit_is_not(): void
    {
        $u = $this->player(1000);
        $this->setLimit(1000);

        $this->change($u, 'um-over', 2, 1001, 'round-o1');
        $this->change($u, 'um-at', 2, 1000, 'round-o2');
        $this->change($u, 'um-under', 2, 999, 'round-o3');

        $this->assertSame(1, (int) $this->mark($u, 'um-over')->over_limit);
        $this->assertSame(0, (int) $this->mark($u, 'um-at')->over_limit);
        $this->assertSame(0, (int) $this->mark($u, 'um-under')->over_limit);
    }

    public function test_the_balance_and_the_answer_are_the_same_with_a_mark_as_without_one(): void
    {
        $marked = $this->player(1000);
        $plain = $this->player(1000);
        $this->change($marked, 'um-same-bet-a', 1, 100, 'round-s');
        $this->change($plain, 'um-same-bet-b', 1, 100, 'round-s');

        $a = $this->change($marked, 'um-same-win-a', 2, 400, 'round-s');
        Schema::rename('f_games_utd__game_win_marks', 'f_games_utd__game_win_marks_away');
        try {
            $b = $this->change($plain, 'um-same-win-b', 2, 400, 'round-s');
        } finally {
            Schema::rename('f_games_utd__game_win_marks_away', 'f_games_utd__game_win_marks');
        }

        $this->assertSame($a->json(), $b->json(), 'the answer to the provider changed with the mark');
        $this->assertSame(1300, $this->balance($marked));
        $this->assertSame(1300, $this->balance($plain), 'a failed mark changed the balance');
        $this->assertNotNull($this->mark($marked, 'um-same-win-a'));
        $this->assertSame(1, DB::table('game_processed_orders')->where('order_id', hash('sha256', 'um-same-win-b'))->count(), 'the order claim was lost with the failed mark');
        $this->assertSame(1, DB::table('coin_game_users')->where('order_id', 'um-same-win-b')->count());
    }

    public function test_a_replayed_win_is_marked_once(): void
    {
        $u = $this->player(1000);

        $this->change($u, 'um-replay', 2, 100, 'round-r');
        $this->change($u, 'um-replay', 2, 100, 'round-r')->assertJsonPath('errorCode', 0);

        $this->assertSame(1, DB::table('f_games_utd__game_win_marks')->where('order_id', 'um-replay')->count());
        $this->assertSame(1100, $this->balance($u));
    }
}
