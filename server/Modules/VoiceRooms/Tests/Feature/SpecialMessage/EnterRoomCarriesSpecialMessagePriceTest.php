<?php

namespace Modules\VoiceRooms\Tests\Feature\SpecialMessage;

use App\Models\Config;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The special-bar (special message) comment price ships in the
 * enter-room response, the same value SpecialMessageService::send() charges
 * off Common::getConf('special_message_coin') - so message_input.dart no longer
 * needs its own POST /config/keys-values round trip just to show it.
 */
class EnterRoomCarriesSpecialMessagePriceTest extends TestCase
{
    use AppliesPanelBans;
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->fakeStreamEngine();
        Cache::forget('all_configs');
    }

    public function test_enter_room_carries_the_configured_special_message_coin_price(): void
    {
        Config::updateOrCreate(['name' => 'special_message_coin'], ['value' => '75']);
        Cache::forget('all_configs');

        $owner = $this->appUser();
        $roomId = $this->roomOwnedBy($owner, ['type' => 'audio']);

        $response = $this->enterRoom($this->appUser(), $roomId);

        $response->assertOk();
        $this->assertSame(75, $response->json('data.special_message_coin'));
    }

    public function test_enter_room_falls_back_to_the_same_default_the_charge_uses(): void
    {
        Config::where('name', 'special_message_coin')->delete();
        Cache::forget('all_configs');

        $owner = $this->appUser();
        $roomId = $this->roomOwnedBy($owner, ['type' => 'audio']);

        $response = $this->enterRoom($this->appUser(), $roomId);

        $response->assertOk();
        $this->assertSame(50, $response->json('data.special_message_coin'));
    }
}
