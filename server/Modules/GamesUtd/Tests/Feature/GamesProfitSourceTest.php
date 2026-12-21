<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature;

use Modules\GamesUtd\Entities\AllGame;
use App\Models\User;
use Modules\Wallet\Support\ProfitSources\ProfitSource;
use Modules\Wallet\Support\ProfitSources\ProfitSources;
use Carbon\CarbonInterface;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Support\CoinGameProfitSource;
use Tests\TestCase;

/** The games give the base's profit log their table, coin_game_users, booked against the player. */
final class GamesProfitSourceTest extends TestCase
{
    use DatabaseTransactions;

    private function play(int $userId, ?int $gameId, int $profit, string $at): void
    {
        DB::table('coin_game_users')->insert([
            'user_id' => $userId, 'coins' => 10, 'type' => 1, 'game_id' => $gameId,
            'app_profit_coins' => $profit, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    public function test_the_games_provider_registers_the_table(): void
    {
        $sources = array_values(array_filter(app(ProfitSources::class)->all(), fn ($s) => $s->table() === 'coin_game_users'));

        $this->assertCount(1, $sources);
        $this->assertInstanceOf(CoinGameProfitSource::class, $sources[0]);
        $this->assertSame(['user_id', 'game', 'coin_game_users', null], [$sources[0]->userColumn(), $sources[0]->type(), $sources[0]->subType(), $sources[0]->connection()]);
    }

    public function test_rows_are_the_profit_rows_with_the_game_name_and_no_other(): void
    {
        $user = User::factory()->create();
        $game = AllGame::create(['name' => 'ludo-gx3', 'name_en' => 'ludo-en-gx3']);
        $this->play($user->id, $game->id, 4, '2026-02-01 00:00:00');
        $this->play($user->id, $game->id, 0, '2026-02-01 00:00:00');
        $this->play($user->id, null, 6, '2026-02-02 00:00:00');

        $rows = collect((new CoinGameProfitSource())->rows(null, null))->where('user_id', $user->id)->sortBy('app_profit_coins')->values();

        $this->assertCount(2, $rows, 'a row with no app profit is not a profit row');
        $this->assertSame(['ludo-gx3', ''], [$rows[0]->itemName, $rows[1]->itemName], 'no game, no name');
        $this->assertEquals([4, 6], $rows->pluck('app_profit_coins')->map(fn ($v) => (int) $v)->all());

        $logs = (new \Modules\Wallet\Console\LogAppProfitCoinsCommand())->buildLogs(new CoinGameProfitSource(), $rows);
        $this->assertSame(['game', 'coin_game_users', 'ludo-gx3', -4], [$logs[0]['type'], $logs[0]['sub_type'], $logs[0]['item_name'], $logs[0]['amount']]);
        $this->assertSame(['game', 'coin_game_users', '', -6], [$logs[1]['type'], $logs[1]['sub_type'], $logs[1]['item_name'], $logs[1]['amount']]);
    }

    public function test_the_range_includes_both_of_its_ends(): void
    {
        $user = User::factory()->create();
        foreach (['2026-04-01 00:00:00', '2026-04-02 00:00:00', '2026-04-03 00:00:00', '2026-04-04 00:00:00'] as $i => $at) {
            $this->play($user->id, null, $i + 1, $at);
        }

        $rows = collect((new CoinGameProfitSource())->rows(Carbon::parse('2026-04-02 00:00:00'), Carbon::parse('2026-04-03 00:00:00')))
            ->where('user_id', $user->id);

        $this->assertEquals([2, 3], $rows->pluck('app_profit_coins')->map(fn ($v) => (int) $v)->sort()->values()->all());
        $open = collect((new CoinGameProfitSource())->rows(Carbon::parse('2026-04-03 00:00:00'), null))->where('user_id', $user->id);
        $this->assertCount(2, $open, 'a null end is open');
    }

    public function test_the_command_walks_the_registered_games_source(): void
    {
        $user = User::factory()->create();
        $this->play($user->id, null, 4, '2026-02-01 00:00:00');
        $spy = new class(new CoinGameProfitSource()) implements ProfitSource {
            public int $seen = 0;

            public function __construct(private readonly CoinGameProfitSource $inner)
            {
            }

            public function table(): string { return $this->inner->table(); }
            public function connection(): ?string { return $this->inner->connection(); }
            public function userColumn(): string { return $this->inner->userColumn(); }
            public function type(): string { return $this->inner->type(); }
            public function subType(): string { return $this->inner->subType(); }

            public function rows(?CarbonInterface $from, ?CarbonInterface $to): iterable
            {
                $rows = collect($this->inner->rows($from, $to));
                $this->seen = $rows->count();

                return $rows;
            }
        };
        $sources = new ProfitSources();
        $sources->register($spy);
        $this->app->instance(ProfitSources::class, $sources);

        $this->assertSame(0, Artisan::call('log:app-profit-coins'));
        $this->assertGreaterThanOrEqual(1, $spy->seen, 'the command asked the games source for its rows');
    }

    public function test_the_base_without_the_games_feature_logs_nothing_for_games(): void
    {
        $user = User::factory()->create();
        $this->play($user->id, null, 4, '2026-02-01 00:00:00');
        $this->app->instance(ProfitSources::class, new ProfitSources());

        $this->assertSame(0, Artisan::call('log:app-profit-coins'));
        $this->assertSame([], app(ProfitSources::class)->all());
    }
}
