<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature;

use App\Models\AppFeature;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Entities\AllGame;
use Tests\TestCase;

/**
 * One real request per API of the games that the app calls (API-INVENTORY.md): the path, the parameters the app sends
 * and the keys it reads from the answer.
 */
final class GamesAppApiTest extends TestCase
{
    use DatabaseTransactions;

    private function open(bool $on = true): void
    {
        AppFeature::query()->updateOrCreate(['slug' => 'games'], ['status' => $on ? 1 : 0, 'name' => 'games']);
        Cache::forget('app_feature_status_games');
    }

    private function me(): User
    {
        $user = User::factory()->create();
        $this->withHeader('Authorization', 'Bearer ' . $user->createToken('games-api-test')->plainTextToken);

        return $user;
    }

    private function game(array $with = []): AllGame
    {
        return AllGame::create($with + ['name' => 'ludo-api', 'name_en' => 'ludo-api', 'is_enable' => 1, 'screen_mode' => 0, 'type' => 0, 'url' => 'https://games.invalid/ludo']);
    }

    public function test_the_catalogue_lists_the_games_that_have_a_full_screen_link_the_way_the_app_asks_it(): void
    {
        $this->open();
        $this->me();
        $outside = $this->game(['name' => 'outside-api', 'screen_mode' => 0, 'mini_url' => null]);
        $inside = $this->game(['name' => 'inside-api', 'screen_mode' => 1, 'url' => null, 'mini_url' => 'https://games.invalid/mini', 'height' => 400]);

        $out = $this->getJson('/api/all-games1/v2/catalogue')->assertOk()->assertJsonStructure(['data' => ['full']]);
        $this->assertSame(['full'], array_keys($out->json('data')), 'getConfig answers the full games only: no provider slot');
        $ids = collect($out->json('data.full'))->pluck('id')->all();
        $this->assertContains($outside->id, $ids);
        $this->assertNotContains($inside->id, $ids);

        $row = collect($out->json('data.full'))->firstWhere('id', $outside->id);
        $this->assertSame(0, $row['screen_mode']);
        $this->assertArrayNotHasKey('webView_config', $row);
        $this->assertArrayNotHasKey('mini', $out->json('data'));
    }

    public function test_the_catalogue_sends_the_mini_link_the_screen_mode_picks(): void
    {
        $this->open();
        $this->me();
        $links = ['url' => 'https://games.invalid/full', 'mini_url' => 'https://games.invalid/half', 'hd_url' => 'https://games.invalid/hd'];
        $half = $this->game(['name' => 'half-api', 'screen_mode' => 0] + $links);
        $hd = $this->game(['name' => 'hd-api', 'screen_mode' => 2] + $links);
        $full = $this->game(['name' => 'full-api', 'screen_mode' => 1] + $links);
        $halfOnlyHd = $this->game(['name' => 'half-only-hd', 'screen_mode' => 0, 'mini_url' => null, 'hd_url' => 'https://games.invalid/hd2']);
        $hdOnlyHalf = $this->game(['name' => 'hd-only-half', 'screen_mode' => 2, 'mini_url' => 'https://games.invalid/half2', 'hd_url' => '']);
        $none = $this->game(['name' => 'no-mini', 'screen_mode' => 0, 'mini_url' => null, 'hd_url' => null]);

        $rows = collect($this->getJson('/api/all-games1/v2/catalogue')->assertOk()->json('data.full'))->keyBy('id');
        $this->assertSame('https://games.invalid/half', $rows[$half->id]['mini_url']);
        $this->assertSame('https://games.invalid/hd', $rows[$hd->id]['mini_url']);
        $this->assertSame('', $rows[$full->id]['mini_url'], 'a full screen game has no mini link: the app opens it on a page');
        $this->assertSame('https://games.invalid/hd2', $rows[$halfOnlyHd->id]['mini_url']);
        $this->assertSame('https://games.invalid/half2', $rows[$hdOnlyHalf->id]['mini_url']);
        $this->assertSame('', $rows[$none->id]['mini_url']);
        foreach ([$half, $hd, $full] as $game) {
            $this->assertSame('https://games.invalid/full', $rows[$game->id]['url'], 'url stays the full screen link (the games page and older apps)');
        }

        // A request that still sends the retired `type=1` gets the same answer.
        $typed = collect($this->getJson('/api/all-games1/v2/catalogue?type=1')->assertOk()->json('data.full'))->keyBy('id');
        foreach ([$half, $hd, $full] as $game) {
            $this->assertSame('https://games.invalid/full', $typed[$game->id]['url'], 'type=1 does not swap url for the half link');
            $this->assertSame($rows[$game->id], $typed[$game->id]);
        }
    }

    public function test_update_game_sets_the_game_the_user_is_in_and_stop_play_clears_it(): void
    {
        $this->open();
        $me = $this->me();
        $game = $this->game();

        $this->postJson('/api/all-games1/update-game', ['game_id' => $game->id])->assertOk()->assertJsonPath('success', true);
        $this->assertSame($game->id, (int) DB::table('users')->where('id', $me->id)->value('game_id'));

        $this->getJson('/api/users/stop-play')->assertOk()->assertJsonPath('success', true)->assertJsonStructure(['message']);
        $this->assertNull(DB::table('users')->where('id', $me->id)->value('game_id'));
    }

    public function test_update_game_refuses_a_missing_or_unknown_game_and_leaves_the_user_alone(): void
    {
        $this->open();
        $me = $this->me();

        $this->postJson('/api/all-games1/update-game', [])->assertJsonPath('success', false);
        $this->postJson('/api/all-games1/update-game', ['game_id' => 987654321])->assertJsonPath('success', false);
        $this->assertNull(DB::table('users')->where('id', $me->id)->value('game_id'));
    }

    public function test_users_play_lists_the_online_players_with_the_two_fields_the_app_reads_and_pages_by_ten(): void
    {
        $this->open();
        $this->me();
        $game = $this->game();
        $players = User::factory()->count(12)->create();
        DB::table('users')->whereIn('id', $players->pluck('id'))->update(['game_id' => $game->id, 'online' => 1]);
        $offline = User::factory()->create();
        DB::table('users')->where('id', $offline->id)->update(['game_id' => $game->id, 'online' => 0]);

        $page1 = $this->getJson('/api/users/play?page=1')->assertOk()->assertJsonPath('success', true);
        $rows = $page1->json('data');
        $this->assertTrue(array_is_list($rows), 'the app reads data as a list of users (fromJsonT: json as List)');
        $this->assertSame(2, (int) $page1->json('paginates.meta.last_page'), 'the app pages by paginates.meta.current_page / last_page (PaginatesModel)');
        $this->assertSame(1, (int) $page1->json('paginates.meta.current_page'));
        $this->assertCount(10, $rows);
        $this->assertArrayHasKey('id', $rows[0]);
        $this->assertArrayHasKey('image', $rows[0]['profile']);
        $this->assertNotContains($offline->id, collect($rows)->pluck('id')->all());

        $page2 = $this->getJson('/api/users/play?page=2')->assertOk();
        $this->assertCount(2, $page2->json('data'));
    }

    public function test_every_app_api_refuses_a_visitor_with_no_token(): void
    {
        $this->open();
        $this->flushHeaders();

        foreach (['get' => ['/api/all-games1/v2/catalogue', '/api/users/play', '/api/users/stop-play'],
            'post' => ['/api/all-games1/update-game']] as $verb => $uris) {
            foreach ($uris as $uri) {
                $this->{$verb . 'Json'}($uri)->assertUnauthorized();
            }
        }
    }

    public function test_the_closed_switch_stops_the_catalogue_and_the_play_list(): void
    {
        $this->open(false);
        $this->me();

        foreach (['/api/all-games1/v2/catalogue', '/api/users/play'] as $uri) {
            $this->assertNotSame(200, $this->getJson($uri)->status(), $uri);
        }
        $this->assertNotSame(200, $this->postJson('/api/all-games1/update-game', ['game_id' => 1])->status());
    }
}
