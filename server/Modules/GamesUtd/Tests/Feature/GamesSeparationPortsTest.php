<?php

namespace Modules\GamesUtd\Tests\Feature;

use App\Models\AppFeature;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\GamesUtd\Entities\AllGame;
use Modules\GamesUtd\Http\Resources\AllGameResource;
use Modules\GamesUtd\Services\EloquentUserGameStats;
use Tests\TestCase;

/**
 * The base does not name the games: a user's coin-game numbers come from a class the games provider binds, with a
 * Null in the base, and the two small user routes are PlayController's.
 */
final class GamesSeparationPortsTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        \App\Services\AppFeatureService::forgetStatus('games_utd');
        parent::tearDown();
    }

    /** The feature switched off, as if it were not there. */
    private function games(bool $open): void
    {
        AppFeature::query()->updateOrCreate(['slug' => 'games_utd'], ['status' => $open ? 1 : 0, 'name' => 'games_utd']);
        \App\Services\AppFeatureService::forgetStatus('games_utd');
    }

    private function game(): AllGame
    {
        return AllGame::create(['name' => 'g-' . uniqid(), 'name_en' => 'g', 'custom_id' => 'c' . uniqid(), 'type' => AllGame::TYPE_UTD_GAMES, 'is_enable' => 1]);
    }

    public function test_the_top_gamers_port_is_bound(): void
    {
        $this->assertInstanceOf(\Modules\GamesUtd\Support\TopGamers::class, app(\Modules\GamesUtd\Ports\GameTopGamers::class));

    }

    public function test_a_users_coin_game_numbers_come_from_the_port(): void
    {
        $user = User::factory()->create();
        $game = $this->game();
        foreach ([[1, 300], [1, 200], [0, 120]] as [$type, $coins]) {
            DB::table('coin_game_users')->insert(['user_id' => $user->id, 'game_id' => $game->id, 'type' => $type, 'coins' => $coins, 'created_at' => now(), 'updated_at' => now()]);
        }

        $stats = app(EloquentUserGameStats::class);
        $this->assertEquals(500, $stats->coinsWon($user));
        $this->assertEquals(120, $stats->coinsLost($user));
        $this->assertSame(3, $stats->rounds($user));
    }

    public function test_the_base_models_no_longer_declare_the_game_relations_but_the_provider_registers_them(): void
    {
        $user = (string) file_get_contents(app_path('Models/User.php'));
        foreach (['coinGameUser', 'nowGame', 'gamePercentage', 'CoinGameUser', 'AllGame', 'PercentageGameUsers'] as $name) {
            $this->assertStringNotContainsString($name, $user, $name);
        }

        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Relations\HasMany::class, (new User())->coinGameUser());
        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Relations\BelongsTo::class, (new User())->nowGame());
    }

    public function test_stop_play_is_not_there_while_games_is_closed_and_clears_the_game_when_open(): void
    {
        $this->games(false);
        $game = $this->game();
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['game_id' => $game->id]);

        Sanctum::actingAs($user);
        $this->getJson('/api/users/stop-play')->assertStatus(404);
        $this->assertSame($game->id, (int) DB::table('users')->where('id', $user->id)->value('game_id'), 'a closed feature touches nothing');

        $this->games(true);
        $this->getJson('/api/users/stop-play')->assertOk();
        $this->assertNull(DB::table('users')->where('id', $user->id)->value('game_id'));
    }

    public function test_the_players_list_is_closed_with_games_and_answer_when_open(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->games(false);
        $this->getJson('/api/users/play')->assertStatus(404);

        $this->games(true);
        $game = $this->game();
        $player = User::factory()->create();
        DB::table('users')->where('id', $player->id)->update(['game_id' => $game->id, 'online' => 1]);

        $ids = collect($this->getJson('/api/users/play')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($player->id, $ids, 'an online user with a game is in the players list');
        $this->assertNotContains($user->id, $ids);
    }
}
