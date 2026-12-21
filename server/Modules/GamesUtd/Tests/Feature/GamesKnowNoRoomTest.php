<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature;

use Tests\TestCase;

/**
 * The games tab, the catalogue API, the panel form and the texts never name a room, a seat or a mic.
 * GamesUtdKnowNoRoomTest scans the files; this one keeps the route and the column.
 */
final class GamesKnowNoRoomTest extends TestCase
{
    public function test_the_catalogue_route_is_named_for_what_it_lists_and_the_old_two_are_gone(): void
    {
        $uris = array_map(fn ($r) => $r->uri(), \Illuminate\Support\Facades\Route::getRoutes()->getRoutes());

        $this->assertContains('api/all-games1/v2/catalogue', $uris);
        $this->assertSame([], array_values(array_filter($uris, fn ($u) => str_starts_with($u, 'api/all-games1/') && preg_match('#room#i', $u))));
    }

    public function test_the_catalogue_column_is_screen_mode(): void
    {
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('all_games', 'screen_mode'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('all_games', 'in_room'));
    }
}
