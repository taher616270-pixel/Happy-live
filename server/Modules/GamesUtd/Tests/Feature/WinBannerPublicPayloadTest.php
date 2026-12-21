<?php

namespace Modules\GamesUtd\Tests\Feature;

use App\Events\Ticker;
use Illuminate\Support\Facades\Event;
use Modules\GamesUtd\Jobs\BroadcastGameWin;
use Tests\TestCase;

/** The win banner goes out on the PUBLIC ticker channel: it carries what the banner draws and nothing else. */
class WinBannerPublicPayloadTest extends TestCase
{
    public function test_the_public_payload_has_only_the_drawn_keys(): void
    {
        Event::fake([Ticker::class]);
        $banner = ['messageContent' => [
            'message' => 'SBG', 'event' => 'game.win.event', 'uName' => 'Sami', 'uImage' => 'a.png', 'coins' => '10K', 'gImage' => 'g.png',
            'uId' => 77, 'placeId' => 5, 'token' => 'secret', 'email' => 'x@y.z',
        ]];

        (new BroadcastGameWin($banner))->handle();

        Event::assertDispatched(Ticker::class, function (Ticker $e) {
            $keys = array_keys($e->broadcastWith()['messageContent']);
            sort($keys);

            return $keys === ['coins', 'event', 'gImage', 'message', 'uImage', 'uName'];
        });
    }

    public function test_the_controller_no_longer_puts_the_internal_user_id_in_the_banner(): void
    {
        $code = (string) file_get_contents(base_path('Modules/GamesUtd/Http/Controllers/LeaderCCgameController.php'));
        $this->assertStringNotContainsString("'uId'", $code);
    }
}
