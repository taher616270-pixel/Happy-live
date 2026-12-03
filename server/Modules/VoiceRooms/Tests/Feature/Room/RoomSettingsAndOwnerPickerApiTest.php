<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Entities\Room;
use Tests\TestCase;

/**
 * Two routes the app and the panel dial: GET api/room_settings (the price of creating a room, read by the create screen) and
 * GET api/search/users7 (the panel's picker of the people who may own a room: the ones who have none yet).
 */
class RoomSettingsAndOwnerPickerApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
    }

    private function config(string $name, string $value): void
    {
        DB::table('configs')->updateOrInsert(['name' => $name], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
    }

    public function test_room_settings_answer_the_price_the_create_screen_reads(): void
    {
        $this->config('paid_room', '1');
        $this->config('paid_room_amount', '3000');
        Sanctum::actingAs(User::factory()->create());

        $data = $this->getJson('/api/room_settings')->assertOk()->json('data');

        $this->assertTrue($data['paid_room']);
        $this->assertEquals(3000, $data['paid_room_amount']);
    }

    public function test_room_settings_say_free_when_the_switch_is_off(): void
    {
        $this->config('paid_room', '0');
        Sanctum::actingAs(User::factory()->create());

        $this->assertFalse($this->getJson('/api/room_settings')->assertOk()->json('data.paid_room'));
    }

    public function test_the_owner_picker_offers_the_people_who_have_no_room_and_not_the_owners(): void
    {
        $tag = 'pkr' . substr(uniqid(), -8);
        $free = User::factory()->create(['name' => "{$tag} free"]);
        $owner = User::factory()->create(['name' => "{$tag} owner"]);
        Room::query()->create(['numid' => (string) random_int(1000000, 9000000), 'uid' => $owner->id, 'room_name' => 'PKR-' . uniqid(), 'type' => 'audio']);
        Sanctum::actingAs(User::factory()->create());

        $ids = collect($this->getJson('/api/search/users7?q=' . $tag)->assertOk()->json('data'))->pluck('id')->all();

        $this->assertContains($free->id, $ids);
        $this->assertNotContains($owner->id, $ids, 'a person who already owns a room is not offered');
    }

    public function test_the_routes_need_a_login(): void
    {
        $this->getJson('/api/room_settings')->assertUnauthorized();
        $this->getJson('/api/search/users7?q=a')->assertUnauthorized();
    }
}
