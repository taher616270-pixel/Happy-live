<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature;

use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Entities\AllGame;
use Modules\GamesUtd\Support\EnabledIcons;
use Tests\TestCase;

/**
 * games.enabled_icons: the enabled games with a link and a picture, by catalogue order, at most $limit (8 by
 * default), each with its name, the full url of its picture and its place. Cached until a game is saved or deleted.
 */
final class GamesEnabledIconsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        AllGame::query()->delete();
        EnabledIcons::forget();
    }

    private function game(string $name, array $with = []): AllGame
    {
        return AllGame::create($with + ['name' => $name, 'name_en' => $name, 'is_enable' => 1, 'type' => AllGame::TYPE_UTD_GAMES,
            'url' => 'https://games.invalid/' . $name, 'image' => 'games/' . $name . '.png']);
    }

    /** @return list<array{id: int, name: string, icon: string, order: int}> */
    private function icons(mixed ...$args): array
    {
        return FeatureCalls::call('games.enabled_icons', ['not answered'], ...$args);
    }

    public function test_the_switched_on_games_with_a_link_and_a_picture_come_by_catalogue_order_with_their_place(): void
    {
        $ludo = $this->game('ludo');
        $this->game('off', ['is_enable' => 0]);
        $this->game('nolink', ['url' => '']);
        $this->game('nopicture', ['image' => null]);
        $domino = $this->game('domino');

        $this->assertSame([
            ['id' => $ludo->id, 'name' => 'ludo', 'icon' => getImagePath('games/ludo.png'), 'order' => 1],
            ['id' => $domino->id, 'name' => 'domino', 'icon' => getImagePath('games/domino.png'), 'order' => 2],
        ], $this->icons());
    }

    public function test_eight_by_default_the_limit_when_asked_and_never_over_fifty(): void
    {
        $ids = [];
        for ($i = 1; $i <= 10; $i++) {
            $ids[] = $this->game('g' . $i)->id;
        }

        $this->assertSame(array_slice($ids, 0, 8), array_column($this->icons(), 'id'));
        $this->assertSame(array_slice($ids, 0, 3), array_column($this->icons(3), 'id'));
        $this->assertSame([1, 2, 3], array_column($this->icons(3), 'order'));
        $this->assertCount(1, $this->icons(0), 'at least one');
        $this->assertCount(10, $this->icons(500), 'all ten: the cap is fifty');
    }

    public function test_the_list_is_read_once_then_cached_and_a_saved_game_drops_it(): void
    {
        $ludo = $this->game('ludo');
        $this->game('domino');
        $this->icons();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->assertCount(2, $this->icons());
        $this->assertSame([], array_values(array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'all_games'))), 'the second ask reads no game');
        DB::disableQueryLog();

        $ludo->update(['is_enable' => 0]);
        $this->assertSame(['domino'], array_column($this->icons(), 'name'), 'a game switched off leaves the list at once');

        AllGame::query()->whereKey($this->game('chess')->id)->first()?->delete();
        $this->assertSame(['domino'], array_column($this->icons(), 'name'), 'a new game then deleted: the list follows both');
    }

    public function test_the_first_ask_reads_the_games_once(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $this->game('g' . $i);
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->icons();
        $reads = array_values(array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'all_games')));
        DB::disableQueryLog();

        $this->assertCount(1, $reads, 'one read of the games for six of them, not one per game');
    }
}
