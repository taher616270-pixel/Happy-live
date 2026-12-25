<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftLog;
use Modules\LuckyGifts\Entities\LuckySetting;
use Modules\VoiceRooms\Entities\Room;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The lucky send ROUTE (`api/gifts/v2/send-lucky-gift-combo`) end to end, on the one lucky engine: the request, the validation, the sender's debit and the round it
 * writes. No test here skips because a server is missing: the engine is the database (one transaction per send), so there is nothing to be unreachable. The races
 * of the engine itself (twenty senders on one pool, five processes on one nonce) are LuckyRoundConcurrencyTest in the lucky gifts feature.
 */
#[Group('needs:LuckyGifts')]
class SendLuckyGiftRaceConditionTest extends TestCase
{
    use DatabaseTransactions;

    protected User $sender;
    protected User $receiver;
    protected Gift $gift;
    protected Room $room;
    protected string $endpoint = 'api/gifts/v2/send-lucky-gift-combo';

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\AppFeature::query()->get()->each->update(['status' => 1]);
        foreach (['f_lucky__rounds', 'f_lucky__pools', 'f_lucky__odds_versions', 'f_lucky__receiver_carry', 'f_lucky__round_tiers'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} is missing: the lucky engine's tables are part of the feature");
        }

        $this->withoutMiddleware([
            \App\Http\Middleware\AppFeatureEnable::class,
            \App\Http\Middleware\CheckLatestToken::class,
        ]);

        settings()->set('stop_luckyGift', 0);
        \App\Helpers\Common::withGuardedKeyWrite(fn () => settings()->set('close_open_gifts', 0));
        settings()->set('lucky_gift_coins', 2000);
        foreach (['lucky_app_share' => 100, 'lucky_host_share' => 500, 'lucky_pool_margin' => 500] as $key => $value) {
            LuckySetting::updateOrCreate(['key' => $key], ['value' => (string) $value]);
        }
        DB::table('f_lucky__pools')->updateOrInsert(['pool_key' => 'main'], ['balance' => 5_000_000, 'app_carry_bps' => 0, 'turnover' => 0, 'payout' => 0,
            'app_profit_total' => 0, 'shortfall_total' => 0, 'swept_total' => 0, 'created_at' => now(), 'updated_at' => now()]);

        // the abuse guard in front of the route (token bucket, Lua) is Redis-backed and is not under test here
        Redis::shouldReceive('ttl')->andReturn(0);
        Redis::shouldReceive('eval')->andReturn(1);
        Event::fake();

        $this->sender = User::factory()->create(['coin_balance' => 1_000_000]);
        $this->receiver = User::factory()->create(['coin_balance' => 0]);
        $this->gift = Gift::factory()->create(['type' => 6, 'price' => 1000, 'enable' => 1, 'vip_level' => 0, 'name' => 'Test Lucky Gift ' . uniqid()]);
        $this->room = Room::query()->create(['uid' => $this->sender->id, 'numid' => random_int(1000000, 9999999), 'room_name' => 'room-' . uniqid(), 'type' => 'audio']);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge(['id' => $this->gift->id, 'owner_id' => $this->room->uid, 'toUid' => $this->receiver->id, 'num' => 1, 'count' => 1, 'nonce' => (string) \Illuminate\Support\Str::uuid()], $overrides);
    }

    private function send(array $payload)
    {
        return $this->actingAs($this->sender, 'sanctum')->postJson($this->endpoint, $payload);
    }

    private function rounds()
    {
        return DB::table('f_lucky__rounds')->where('user_id', $this->sender->id);
    }

    public function test_a_single_send_pays_the_bet_and_writes_one_round_the_balance_agrees_with(): void
    {
        $before = (int) $this->sender->coin_balance;

        $response = $this->send($this->payload());

        $this->assertSame(200, $response->status(), (string) $response->getContent());
        $response->assertJsonStructure(['data' => ['combo', 'session', 'total_user_win']]);
        $round = $this->rounds()->first();
        $this->assertNotNull($round, 'the send is one row of f_lucky__rounds');
        $this->assertSame($this->gift->price, (int) $round->bet_total, 'the bet is the price of the gift');
        $this->assertSame(
            $before - (int) $round->bet_total + (int) $round->win_total,
            (int) DB::table('users')->where('id', $this->sender->id)->value('coin_balance'),
            'the sender paid the bet and got what the round won, nothing else moved'
        );
    }

    public function test_a_sender_who_cannot_pay_is_refused_and_nothing_moves(): void
    {
        $this->sender->update(['coin_balance' => 500]);   // the gift costs 1000

        $response = $this->send($this->payload());

        $response->assertStatus(422);
        $this->assertFalse($response->json('success'));
        $this->assertSame(500, (int) DB::table('users')->where('id', $this->sender->id)->value('coin_balance'), 'a refused send takes no coins');
        $this->assertSame(0, $this->rounds()->count(), 'a refused send leaves no round');
        $this->assertSame(0, GiftLog::where('sender_id', $this->sender->id)->count(), 'and no gift log');
    }

    public function test_a_send_to_three_receivers_is_one_bet_per_receiver_in_one_round(): void
    {
        $receivers = User::factory()->count(3)->create(['coin_balance' => 0]);
        $before = (int) $this->sender->coin_balance;

        $response = $this->send($this->payload(['toUid' => $receivers->pluck('id')->implode(',')]));

        $this->assertSame(200, $response->status(), (string) $response->getContent());
        $round = $this->rounds()->first();
        $this->assertNotNull($round);
        $this->assertSame($this->gift->price * 3, (int) $round->bet_total, 'one bet for each of the three receivers');
        $this->assertSame($before - (int) $round->bet_total + (int) $round->win_total, (int) DB::table('users')->where('id', $this->sender->id)->value('coin_balance'));
    }

    public function test_a_payload_the_validator_refuses_is_named_and_leaves_nothing(): void
    {
        $broken = [
            'id' => ['owner_id' => $this->room->uid, 'toUid' => $this->receiver->id, 'num' => 1],
            'num' => ['id' => $this->gift->id, 'owner_id' => $this->room->uid, 'toUid' => $this->receiver->id, 'num' => -5],
            'toUid' => ['id' => $this->gift->id, 'owner_id' => $this->room->uid, 'num' => 1],
        ];

        foreach ($broken as $field => $payload) {
            // the nonce every send must carry is there: only the named field is wrong
            $response = $this->send($payload + ['nonce' => (string) \Illuminate\Support\Str::uuid()]);

            $response->assertStatus(422);
            $this->assertFalse($response->json('success'), "a payload without a valid `{$field}` is refused");
            $this->assertArrayHasKey($field, (array) $response->json('data'), "the error names `{$field}`: " . $response->getContent());
            $this->assertSame(0, $this->rounds()->count(), 'a refused payload plays no round');
            $this->assertSame(0, GiftLog::where('sender_id', $this->sender->id)->count());
        }
    }
}
