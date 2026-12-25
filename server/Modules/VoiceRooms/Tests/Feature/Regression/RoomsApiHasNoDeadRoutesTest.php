<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Routes the app never asks for and nothing else on the server uses were removed. They must not come back by a merge, and the routes
 * the app does ask for next to them must stay.
 */
class RoomsApiHasNoDeadRoutesTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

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

    #[Group('needs:RoomBackgrounds')]

    public function test_the_routes_the_app_asks_for_next_to_them_stay(): void
    {
        $uris = $this->uris();

        foreach (['api/room_category/types', 'api/room_settings', 'api/backgrounds/me', 'api/search/users7'] as $live) {
            $this->assertContains($live, $uris, "{$live} was removed but the app asks for it");
        }
    }

    /** the emojis are the emoji add-on's (Modules/Emoji): its routes and the app's room_emoji that asks for them come and go together */
    #[Group('needs:Emoji')]
    public function test_the_emoji_routes_the_app_asks_for_stay_with_the_emoji_add_on(): void
    {
        $this->requireFeatures('Emoji');
        $uris = $this->uris();

        foreach (['api/v2/emojis', 'api/v2/emojis/categories'] as $live) {
            $this->assertContains($live, $uris, "{$live} was removed but the app asks for it");
        }
    }
}
