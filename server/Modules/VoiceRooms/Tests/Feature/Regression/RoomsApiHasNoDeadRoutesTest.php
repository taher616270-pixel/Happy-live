<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Routes the app never asks for and nothing else on the server uses were removed (11-10). They must not come back by a merge, and the routes
 * the app does ask for next to them must stay.
 */
class RoomsApiHasNoDeadRoutesTest extends TestCase
{
    private function uris(): array
    {
        return collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->all();
    }

    public function test_the_dead_routes_are_gone(): void
    {
        $uris = $this->uris();

        foreach ([
            'api/backgrounds/setting', 'api/room_category/classes', 'api/room_category/types_by_class/{id}', 'api/rooms/room_background_list',
            'api/search/owner-rooms', 'api/user-room', 'api/users/rooms/{id?}',
            'api/emojis', 'api/emojis/categories', 'api/emojis/v2', 'api/emojis/{id}',
        ] as $dead) {
            $this->assertNotContains($dead, $uris, "{$dead} is back");
        }
    }

    public function test_the_routes_the_app_asks_for_next_to_them_stay(): void
    {
        $uris = $this->uris();

        foreach (['api/room_category/types', 'api/room_settings', 'api/backgrounds/me', 'api/v2/emojis', 'api/v2/emojis/categories', 'api/search/users7'] as $live) {
            $this->assertContains($live, $uris, "{$live} was removed but the app asks for it");
        }
    }
}
