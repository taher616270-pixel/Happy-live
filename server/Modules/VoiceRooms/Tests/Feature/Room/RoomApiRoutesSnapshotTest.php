<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The room API routes by uri, verb, name, middleware and action NAME, whichever controller class holds the action. The split of the room
 * controller into five (voice-rooms split card 4) must keep this list exactly: same uri, same verb, same middleware, same method.
 * Regenerate the fixture only for a deliberate route change.
 */
class RoomApiRoutesSnapshotTest extends TestCase
{
    private const CONTROLLERS = [
        'RoomController', 'RoomListController', 'RoomLifecycleController', 'RoomMembersController', 'RoomAdminsController', 'RoomModerationController',
    ];

    public static function lines(): array
    {
        $lines = [];
        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();
            if (! str_contains($action, '@')) {
                continue;
            }
            [$class, $method] = explode('@', $action, 2);
            if (! str_starts_with($class, 'Modules\\VoiceRooms\\Http\\Controllers\\Api\\V1\\')
                || ! in_array(class_basename($class), self::CONTROLLERS, true)) {
                continue;
            }
            $middleware = array_map(fn ($m) => is_string($m) ? $m : 'closure', $route->gatherMiddleware());
            sort($middleware);
            $verbs = array_values(array_diff($route->methods(), ['HEAD']));
            $lines[] = implode(',', $verbs) . ' ' . $route->uri() . ' | ' . ($route->getName() ?? '-') . ' | ' . implode(',', $middleware) . ' | ' . $method;
        }
        sort($lines);

        return $lines;
    }

    #[Group('needs:RoomPk')]
    public function test_the_room_api_routes_are_exactly_the_recorded_ones(): void
    {
        $expected = array_values(array_filter(array_map('rtrim', file(__DIR__ . '/../../Fixtures/room_api_routes.txt') ?: [])));

        $this->assertSame($expected, self::lines(), "actual:\n" . implode("\n", self::lines()));
    }
}
