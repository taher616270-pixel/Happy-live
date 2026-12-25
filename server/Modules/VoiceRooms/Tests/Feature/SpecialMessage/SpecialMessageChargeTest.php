<?php

namespace Modules\VoiceRooms\Tests\Feature\SpecialMessage;

use App\Models\Config;
use App\Models\User;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Jobs\AllOpeningRoomsZegoRequest;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The paid special message: the price comes from the config and not from the body, a refused spend broadcasts nothing, a free message is a
 * configuration, the boundary prices behave, the switch row closes the route, the broadcast is queued only after the charge commits, and one
 * Idempotency-Key is one charge and one broadcast. Real commits (no DatabaseTransactions): the send owns its transaction.
 */
class SpecialMessageChargeTest extends TestCase
{
    use AppliesPanelBans;
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;

    /** @var list<int> */
    private array $users = [];
    /** @var list<int> */
    private array $rooms = [];

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_features')->where('slug', 'special_message')->delete();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        DB::table('app_features')->where('slug', 'special_message')->delete();
        DB::table('user_coin_logs')->whereIn('user_id', $this->users)->delete();
        DB::table('rooms')->whereIn('id', $this->rooms)->delete();
        DB::table('users')->whereIn('id', $this->users)->delete();
        Config::whereIn('name', ['special_message_coin', 'special_bar_coin'])->delete();
        Cache::flush();
        parent::tearDown();
    }

    private function user(array $a = []): User
    {
        $u = $this->appUser($a + ['notification_id' => null]);
        $this->users[] = $u->id;

        return $u;
    }

    private function room(): int
    {
        return $this->rooms[] = $this->roomOwnedBy($this->user());
    }

    private function price($v): void
    {
        if ($v === null) {
            Config::where('name', 'special_message_coin')->delete();
        } else {
            Config::updateOrCreate(['name' => 'special_message_coin'], ['value' => (string) $v]);
        }
        Cache::flush();
    }

    private function send(User $sender, $room, array $extra = [], array $headers = [])
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        Sanctum::actingAs($sender);

        // $extra overrides the defaults (another text, another room); a `+` would keep the default and drop it
        return $this->postJson('/api/special-message', array_merge(['room_id' => $room, 'message' => 'ysf-msg'], $extra), $headers);
    }

    private function coinBalance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    public function test_the_price_is_the_configs_never_the_bodys_and_each_message_is_one_charge_and_one_broadcast(): void
    {
        Queue::fake();
        $room = $this->room();
        $this->price(50);
        $s = $this->user(['coin_balance' => 500]);

        $this->send($s, $room, ['price' => 0, 'special_message_coin' => 0, 'special_bar_coin' => 0, 'coins' => 0, 'amount' => 0])->assertOk();

        $this->assertSame(450, $this->coinBalance($s), 'a price named in the body is ignored');
        $lines = DB::table('user_coin_logs')->where('user_id', $s->id)->get();
        $this->assertCount(1, $lines);
        $this->assertSame(-50, (int) $lines[0]->amount);
        Queue::assertPushed(AllOpeningRoomsZegoRequest::class, 1);

        $this->send($s, $room)->assertOk();
        $this->assertSame(400, $this->coinBalance($s), 'a second message is a second charge');
        Queue::assertPushed(AllOpeningRoomsZegoRequest::class, 2);
    }

    public function test_a_refused_spend_broadcasts_nothing_and_takes_nothing(): void
    {
        Queue::fake();
        $room = $this->room();
        $this->price(50);
        $poor = $this->user(['coin_balance' => 10]);

        $this->send($poor, $room)->assertStatus(407);

        $this->assertSame(10, $this->coinBalance($poor));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $poor->id)->count());
        Queue::assertNotPushed(AllOpeningRoomsZegoRequest::class);
    }

    public function test_the_boundary_prices_one_coin_and_the_exact_balance(): void
    {
        Queue::fake();
        $room = $this->room();

        $this->price(1);
        $s = $this->user(['coin_balance' => 1]);
        $this->send($s, $room)->assertOk();
        $this->assertSame(0, $this->coinBalance($s), 'a one-coin message is charged');
        $this->send($s, $room)->assertStatus(407);
        $this->assertSame(0, $this->coinBalance($s));

        $this->price(50);
        $e = $this->user(['coin_balance' => 50]);
        $this->send($e, $room)->assertOk();
        $this->assertSame(0, $this->coinBalance($e), 'the exact balance is enough');
    }

    public function test_a_free_message_and_a_missing_price_row(): void
    {
        Queue::fake();
        $room = $this->room();

        $this->price(0);
        $f = $this->user(['coin_balance' => 3]);
        $this->send($f, $room)->assertOk();
        $this->assertSame(3, $this->coinBalance($f), 'special_message_coin = 0 is free');
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $f->id)->count());
        Queue::assertPushed(AllOpeningRoomsZegoRequest::class, 1);

        $this->price(null);
        $d = $this->user(['coin_balance' => 60]);
        $this->send($d, $room)->assertOk();
        $this->assertSame(10, $this->coinBalance($d), 'no row: the default of 50 applies');
    }

    public function test_a_room_that_does_not_exist_is_refused_before_any_charge(): void
    {
        Queue::fake();
        $this->price(50);
        $s = $this->user(['coin_balance' => 100]);

        foreach ([999999999, 'abc', [1], null, '0'] as $bad) {
            $this->send($s, $bad)->assertStatus(400);
        }

        $this->assertSame(100, $this->coinBalance($s));
        Queue::assertNotPushed(AllOpeningRoomsZegoRequest::class);
    }

    public function test_the_switch_row_closes_the_route_and_nothing_is_charged(): void
    {
        Queue::fake();
        $room = $this->room();
        $this->price(50);
        DB::table('app_features')->insert(['name' => 'sm', 'name_ar' => 'sm', 'slug' => 'special_message', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
        $s = $this->user(['coin_balance' => 500]);

        // the base's appFeatureEnable:special_message answers a switched-off row with 403 and its own message
        $this->send($s, $room)
            ->assertStatus(403)
            ->assertJsonPath('message', __('This feature has not been activated for you'));

        $this->assertSame(500, $this->coinBalance($s));
        Queue::assertNotPushed(AllOpeningRoomsZegoRequest::class);
    }

    public function test_the_broadcast_leaves_only_after_the_charge_commits(): void
    {
        $room = $this->room();
        $this->price(50);
        $s = $this->user(['coin_balance' => 500]);
        $ran = 0;
        Event::listen(JobProcessing::class, function ($e) use (&$ran) {
            if (str_contains($e->job->resolveName(), 'AllOpeningRoomsZegoRequest')) {
                $ran++;
            }
        });

        // the send inside a transaction that is then rolled back: the charge never commits
        DB::beginTransaction();
        try {
            app(\Modules\VoiceRooms\SpecialMessage\SpecialMessageService::class)->send($s->fresh(), ['room_id' => $room, 'message' => 'ysf-msg']);
            $this->assertSame(0, $ran, 'nothing is broadcast while the charge is not committed');
        } finally {
            DB::rollBack();
        }

        $this->assertSame(0, $ran, 'a charge that never committed flies no message');
        $this->assertSame(500, $this->coinBalance($s));
    }

    public function test_one_idempotency_key_is_one_charge_and_one_broadcast(): void
    {
        Queue::fake();
        $room = $this->room();
        $this->price(50);
        $s = $this->user(['coin_balance' => 500]);
        $key = ['Idempotency-Key' => 'sm-retry-1'];

        $this->send($s, $room, [], $key)->assertOk();
        $this->send($s, $room, [], $key)->assertOk();

        $this->assertSame(450, $this->coinBalance($s), 'the repeat of the same request is not charged again');
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $s->id)->count());
        Queue::assertPushed(AllOpeningRoomsZegoRequest::class, 1);
    }

    public function test_the_same_text_under_a_new_key_is_a_second_charge_and_a_second_broadcast(): void
    {
        Queue::fake();
        $room = $this->room();
        $this->price(50);
        $s = $this->user(['coin_balance' => 500]);

        $this->send($s, $room, [], ['Idempotency-Key' => 'sm-first'])->assertOk();
        $this->send($s, $room, [], ['Idempotency-Key' => 'sm-second'])->assertOk();

        $this->assertSame(400, $this->coinBalance($s));
        Queue::assertPushed(AllOpeningRoomsZegoRequest::class, 2);
    }

    public function test_the_same_text_under_the_same_key_flies_after_a_refusal_once_the_balance_covers_it(): void
    {
        Queue::fake();
        $room = $this->room();
        $this->price(50);
        $s = $this->user(['coin_balance' => 10]);
        $key = ['Idempotency-Key' => 'sm-topup'];

        $this->send($s, $room, [], $key)->assertStatus(407);
        DB::table('users')->where('id', $s->id)->update(['coin_balance' => 60]);
        $this->send($s->fresh(), $room, [], $key)->assertOk();

        $this->assertSame(10, $this->coinBalance($s), 'a refusal does not use the key up: the app keeps it until the server takes the message');
        Queue::assertPushed(AllOpeningRoomsZegoRequest::class, 1);
    }

    public function test_the_same_key_with_another_text_or_room_is_another_message(): void
    {
        Queue::fake();
        $room = $this->room();
        $other = $this->room();
        $this->price(50);
        $s = $this->user(['coin_balance' => 500]);
        $key = ['Idempotency-Key' => 'sm-reused'];

        $this->send($s, $room, [], $key)->assertOk();
        $this->send($s, $room, ['message' => 'another text'], $key)->assertOk();
        $this->send($s, $other, [], $key)->assertOk();

        $this->assertSame(350, $this->coinBalance($s));
        Queue::assertPushed(AllOpeningRoomsZegoRequest::class, 3);
    }

    public function test_without_the_header_each_request_is_its_own_message(): void
    {
        Queue::fake();
        $room = $this->room();
        $this->price(50);
        $s = $this->user(['coin_balance' => 500]);

        $this->send($s, $room)->assertOk();
        $this->send($s, $room)->assertOk();

        $this->assertSame(400, $this->coinBalance($s), 'an older app sends no key: two requests are two messages, as before');
        Queue::assertPushed(AllOpeningRoomsZegoRequest::class, 2);
    }

    public function test_a_malformed_key_is_refused_before_any_charge(): void
    {
        Queue::fake();
        $room = $this->room();
        $this->price(50);
        $s = $this->user(['coin_balance' => 500]);

        foreach ([str_repeat('k', 129), 'has space', 'quote"', 'semi;colon'] as $bad) {
            $this->send($s, $room, [], ['Idempotency-Key' => $bad])->assertStatus(400);
        }

        $this->assertSame(500, $this->coinBalance($s));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $s->id)->count());
        Queue::assertNotPushed(AllOpeningRoomsZegoRequest::class);
    }

    public function test_the_same_key_after_the_price_changed_is_a_conflict_and_charges_nothing(): void
    {
        Queue::fake();
        $room = $this->room();
        $this->price(50);
        $s = $this->user(['coin_balance' => 500]);
        $key = ['Idempotency-Key' => 'sm-price-moved'];

        $this->send($s, $room, [], $key)->assertOk();
        $this->price(70);
        $this->send($s, $room, [], $key)->assertStatus(409);

        $this->assertSame(450, $this->coinBalance($s));
        Queue::assertPushed(AllOpeningRoomsZegoRequest::class, 1);
    }

    public function test_the_price_rename_keeps_the_value_and_never_overwrites_a_new_row(): void
    {
        Config::where('name', 'special_message_coin')->delete();
        Config::updateOrCreate(['name' => 'special_bar_coin'], ['value' => '200']);
        $migration = require module_path('VoiceRooms', 'Database/Migrations/2026_10_21_100000_rename_special_bar_coin_to_special_message_coin.php');

        $migration->up();
        $this->assertSame('200', (string) Config::where('name', 'special_message_coin')->value('value'));
        $this->assertSame(0, Config::where('name', 'special_bar_coin')->count());

        $migration->up();
        Config::updateOrCreate(['name' => 'special_bar_coin'], ['value' => '999']);
        $migration->up();
        $this->assertSame('200', (string) Config::where('name', 'special_message_coin')->value('value'), 'an existing new row is never overwritten');
    }
}
