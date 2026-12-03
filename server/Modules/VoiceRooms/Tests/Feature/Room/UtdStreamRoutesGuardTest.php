<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use Illuminate\Support\Facades\Route;
use Modules\VoiceRooms\Http\Controllers\Api\V1\UtdStreamController;
use Tests\TestCase;

/**
 * Route guard for the voice-room split (card 2/3): the only route that may reach
 * UtdStreamController is `POST api/stream/token`. Every engine admin operation
 * (close a room, kick, mute, ban, calls, webhooks) is gone from the app-facing API
 * (voice-room/meow-live-backend#137) and must stay unreachable.
 */
class UtdStreamRoutesGuardTest extends TestCase
{
    public function test_only_stream_token_reaches_the_stream_controller(): void
    {
        $reached = [];
        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();
            if (str_starts_with($action, UtdStreamController::class . '@') || $action === UtdStreamController::class) {
                $reached[] = implode('|', $route->methods()) . ' ' . $route->uri() . ' -> ' . $action;
            }
        }

        $this->assertCount(1, $reached, 'routes reaching UtdStreamController: ' . implode("\n", $reached));
        $this->assertStringContainsString('POST', $reached[0]);
        $this->assertStringContainsString('stream/token', $reached[0]);
        $this->assertStringEndsWith('@token', $reached[0]);
    }

    public function test_no_stream_uri_other_than_token_and_the_signed_webhook_is_registered(): void
    {
        $uris = [];
        foreach (Route::getRoutes() as $route) {
            if (preg_match('#^api/stream(/|$)#', $route->uri())) {
                $uris[] = $route->uri();
            }
        }
        $uris = array_values(array_unique($uris));
        sort($uris);

        foreach ($uris as $uri) {
            $this->assertMatchesRegularExpression('#^api/stream/(token|webhooks?(/.*)?)$#', $uri, "unexpected app-facing stream route {$uri}");
        }
    }
}
