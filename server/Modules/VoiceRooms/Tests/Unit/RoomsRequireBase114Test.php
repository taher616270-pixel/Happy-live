<?php

namespace Modules\VoiceRooms\Tests\Unit;

use App\Features\BaseCapabilities;
use PHPUnit\Framework\TestCase;

/**
 * The rooms need base 1.1.4 or newer. On an older base `feature:remove charizma` / `special_message`
 * closes the switch rows and deletes the menu rows the rooms now carry, so the rooms must not install there at all. The base says so
 * through `base:stream_engine@1`, the one capability that starts exactly at 1.1.4: an older base has no such component, and its own
 * feature:install / feature:upgrade refuse before planting anything.
 */
class RoomsRequireBase114Test extends TestCase
{
    private function manifest(string $file): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/' . $file), true);
    }

    public function test_the_rooms_require_the_stream_engine_level_of_base_1_1_4(): void
    {
        $this->assertContains('base:stream_engine@1', $this->manifest('feature.json')['requires']);
        $this->assertNull(BaseCapabilities::formProblem($this->manifest('feature.json')));
    }

    public function test_a_base_without_the_stream_engine_refuses_the_rooms_and_this_base_takes_them(): void
    {
        $manifest = $this->manifest('feature.json');
        $old = BaseCapabilities::LEVELS;
        unset($old['stream_engine']);

        $unmet = (new BaseCapabilities($old))->unmet($manifest);
        $this->assertSame(['base:stream_engine@1'], array_column($unmet, 'requirement'), 'a base older than 1.1.4 refuses the rooms');
        $this->assertNull($unmet[0]['have']);

        $this->assertSame([], (new BaseCapabilities())->unmet($manifest), 'base 1.1.4 or newer takes them');
    }
}
