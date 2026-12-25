<?php

namespace Modules\VoiceRooms\Tests\Feature\SpecialMessage;

use App\Models\Config;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The special message is a part of the voice rooms (it was an add-on). One route:
 * POST api/special-message charges the price through the wallet's debit and refuses a balance that does not cover it.
 */
class SpecialMessageRoutesTest extends TestCase
{
    use AppliesPanelBans;
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Config::updateOrCreate(['name' => 'special_message_coin'], ['value' => '50']);
        Cache::flush();
    }

    private function sendVia(string $uri, User $sender, int $roomId): \Illuminate\Testing\TestResponse
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Sanctum::actingAs($sender);

        return $this->postJson($uri, ['room_id' => $roomId, 'message' => 'qa-special-message']);
    }

    public function test_the_route_charges_the_price_and_succeeds(): void
    {
        $owner = $this->appUser();
        $sender = $this->appUser(['coin_balance' => 500]);
        $roomId = $this->roomOwnedBy($owner);

        $response = $this->sendVia('/api/special-message', $sender, $roomId);

        $response->assertOk();
        $this->assertSame(450, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'));
    }

    public function test_an_insufficient_balance_is_refused_on_both_paths_identically(): void
    {
        $owner = $this->appUser();
        $roomId = $this->roomOwnedBy($owner);

        foreach (['/api/special-message'] as $uri) {
            $sender = $this->appUser(['coin_balance' => 10]);

            $response = $this->sendVia($uri, $sender, $roomId);

            $response->assertStatus(407);
            $this->assertSame(10, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'), "{$uri} charged coins on a refused send");
        }
    }
}
