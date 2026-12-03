<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use App\Services\SettingsService;
use App\Support\IdentityAttributes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Services\RoomIdentitySink;
use Modules\VoiceRooms\Services\StreamSettings;
use Tests\TestCase;

/**
 * Identity in the room token (voice-rooms split S2): the rooms' engine gets a person's picture and name inside the token, when both the
 * base switch and the rooms' own send switch are open (both closed by default); a 422 on them never keeps the person out.
 */
class StreamTokenIdentityAttributesTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;

    private int $roomId;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the MySQL test database');
        }

        Cache::flush();
        Queue::fake();

        StreamSettings::set('app_id', 'qa-app');
        StreamSettings::set('server_secret', 'qa-secret');
        StreamSettings::set('base_url', 'https://engine.qa.invalid/api/v1');
        Cache::flush();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);

        $this->owner = User::factory()->create(['name' => 'Ola']);
        $this->roomId = (int) DB::table('rooms')->insertGetId([
            'uid' => $this->owner->id, 'numid' => random_int(1000000, 9000000), 'room_name' => 'qa-s2-' . uniqid(),
            'room_status' => 1, 'room_class' => 1, 'room_type' => 1, 'room_cover' => 'room/qa.png',
            'room_description' => 'QA', 'room_welcome' => 'QA', 'muted_users' => '[]', 'sort_num' => 0,
            'total_game_coins' => 0, 'is_show_pk' => 0, 'writing_disabled' => 0,
            'is_pk_custom' => 0, 'is_live' => 0, 'is_comment_closed' => 0, 'type' => 'audio',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function switches(bool $base, bool $rooms): void
    {
        $settings = new SettingsService();
        $settings->set(IdentityAttributes::SWITCH_KEY, $base ? '1' : '0');
        $settings->set(RoomIdentitySink::SWITCH_KEY, $rooms ? '1' : '0');
        Cache::flush();
    }

    /** the body of every /token call the engine was sent */
    private function tokenBodies(): array
    {
        $bodies = [];
        Http::assertSent(function ($request) use (&$bodies) {
            if (str_ends_with($request->url(), '/token')) {
                $bodies[] = $request->data();
            }

            return true;
        });

        return $bodies;
    }

    private function mint(User $user): \Illuminate\Testing\TestResponse
    {
        Sanctum::actingAs($user);

        return $this->postJson('api/stream/token', ['room_name' => (string) $this->roomId, 'service' => 'rooms']);
    }

    public function test_the_token_carries_the_picture_and_name_when_both_switches_are_open(): void
    {
        $this->switches(true, true);
        Http::fake(['*' => Http::response(['token' => 'qa-token'], 200)]);

        $this->mint($this->owner)->assertOk();

        $bodies = $this->tokenBodies();
        $this->assertCount(1, $bodies);
        $this->assertSame('Ola', $bodies[0]['attributes']['name'] ?? null);
    }

    public function test_the_token_has_no_attributes_while_either_switch_is_closed(): void
    {
        foreach ([[false, false], [true, false], [false, true]] as [$base, $rooms]) {
            $this->switches($base, $rooms);
            Http::fake(['*' => Http::response(['token' => 'qa-token'], 200)]);

            $this->mint($this->owner)->assertOk();

            $bodies = $this->tokenBodies();
            $this->assertArrayNotHasKey('attributes', $bodies[array_key_last($bodies)], "base={$base} rooms={$rooms}");
            Http::assertNotSent(fn ($r) => $r->method() === 'PUT');
        }
    }

    public function test_a_422_on_the_attributes_still_gives_the_person_a_token_without_them(): void
    {
        $this->switches(true, true);
        Http::fake(['*' => Http::sequence()
            ->push(['code' => 'attributes_invalid_key', 'param' => 'attributes'], 422)
            ->push(['token' => 'qa-token'], 200)]);

        $response = $this->mint($this->owner);

        $response->assertOk();
        $bodies = $this->tokenBodies();
        $this->assertCount(2, $bodies);
        $this->assertArrayHasKey('attributes', $bodies[0]);
        $this->assertArrayNotHasKey('attributes', $bodies[1]);
        $this->assertSame('qa-token', $response->json('data.token'));
    }

    public function test_a_422_about_something_else_is_not_retried(): void
    {
        $this->switches(true, true);
        Http::fake(['*' => Http::response(['code' => 'room_type_disabled', 'param' => 'type'], 422)]);

        $this->mint($this->owner)->assertStatus(500);

        $this->assertCount(1, $this->tokenBodies());
    }

    public function test_the_rooms_receiver_is_registered_and_puts_to_the_user_attributes_of_the_engine(): void
    {
        $this->assertInstanceOf(RoomIdentitySink::class, IdentityAttributes::sinks()['voice_rooms'] ?? null);

        Http::fake(['*' => Http::response(['user_id' => '7', 'updated' => 2, 'rooms' => 1], 200)]);
        $outcome = null;
        $answer = app(RoomIdentitySink::class)->putUserAttributes('7', ['name' => 'Ola', 'vip' => ''], $outcome);

        $this->assertSame(1, $answer['rooms']);
        $this->assertTrue($outcome['delivered']);
        Http::assertSent(fn ($r) => $r->method() === 'PUT'
            && str_ends_with($r->url(), '/users/7/attributes')
            && $r->data() === ['attributes' => ['name' => 'Ola', 'vip' => '']]
            && $r->hasHeader('X-App-Secret', 'qa-secret'));
    }

    public function test_the_rooms_send_switch_is_closed_by_default(): void
    {
        $this->assertFalse(app(RoomIdentitySink::class)->isEnabled());
    }

    public function test_a_live_stream_mint_through_this_controller_gets_no_attributes(): void
    {
        $this->switches(true, true);
        Http::fake(['*' => Http::response(['token' => 'qa-token'], 200)]);

        Sanctum::actingAs($this->owner);
        $this->postJson('api/stream/token', ['room_name' => (string) $this->roomId, 'service' => 'streaming'])->assertOk();

        $bodies = $this->tokenBodies();
        $this->assertArrayNotHasKey('attributes', $bodies[0]);
    }
}
