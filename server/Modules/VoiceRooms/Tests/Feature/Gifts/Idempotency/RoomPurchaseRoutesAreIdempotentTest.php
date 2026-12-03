<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Idempotency;

use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Modules\CP\Entities\CpRelation;
use Modules\LuckyBox\Entities\Box;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * #209 — every coin-charging route runs the idempotency guard: the two routes that need a voice room (the room's gift and the lucky box sent in
 * it). The other routes are asked in the gifts' PurchaseRoutesAreIdempotentTest, with the same engine.
 *
 * THE BROKEN SHAPE, measured on production: the same purchase arriving twice
 * (four times, smallest gap 3s; elsewhere a VIP, 300,000 coins, twice in 4 seconds,
 * the second charge landing on the balance the first had already reduced).
 * Each test below sends that shape through the REAL route — full middleware
 * stack, real controller, real wallet — and measures the buyer's balance and
 * the delivered rows, not a flag.
 *
 * With the header: a retry with the same key is replayed (one charge, one
 * delivery, byte-identical body); the same key with a different body is 409;
 * a duplicate arriving while the first still holds the key is 409.
 * Without the header: one request behaves exactly as before; repeats are only
 * refused on the routes that opted into the header-less window (VIP, mall buy,
 * special id) and still charge twice on gifts / boxes / sends, which are
 * repeated on purpose.
 *
 * Concurrency note: DatabaseTransactions wraps each test in one connection, so
 * two truly simultaneous requests are not reproduced here. The in-flight case
 * is reproduced by putting the first request's own claim row back into
 * 'processing' (the exact state a concurrent duplicate observes); that the
 * claim INSERT serializes two simultaneous requests is the UNIQUE index's job.
 */
class RoomPurchaseRoutesAreIdempotentTest extends RegressionTestCase
{
    private const START_BALANCE = 1000000;

    private User $buyer;

    // o_vips.level is UNIQUE (uq_o_vips_level)
    private int $nextVipLevel = 3;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::fake();
        CustomNotification::spy();

        \App\Facades\RedisService::swap(new class {
            public function __call($method, $arguments)
            {
                return null;
            }
        });

        foreach ([
            'room_boom' => '0',
            'close_open_gifts' => '0',
            'timezone' => 'UTC',
            'total_gift_price' => '1000000',
            'moment_status' => '1',
        ] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        }

        DB::table('app_features')->update(['status' => 1]);

        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);

        $this->buyer = $this->makeUser(['coin_balance' => self::START_BALANCE, 'type_user' => 0, 'agency_id' => 0, 'is_host' => 0]);
        Sanctum::actingAs($this->buyer);
    }

    // ------------------------------------------------------------ routes

    /**
     * endpoint key => [uri shape, header-less repeat behaviour]
     *   'guarded'    identical repeat inside the window is refused (409)
     *   'repeatable' identical repeat is a second purchase, charged again
     *   'business'   the controller itself refuses the repeat (pending CP request)
     */
    public static function routes(): array
    {
        return [
            'public (room) gift' => ['gift.send', 'repeatable'],
            'lucky box' => ['lucky_box.send', 'repeatable'],
        ];
    }

    /**
     * @return array{uri: string, body: array, price: int, state: \Closure}
     *         state() reads what the purchase delivered, so a replay can be
     *         shown to deliver nothing a second time.
     */
    private function scenario(string $endpoint): array
    {
        switch ($endpoint) {
            case 'vip.buy':
                $vipId = (int) DB::table('o_vips')->insertGetId([
                    'name' => 'QA-209-VIP', 'level' => $this->nextVipLevel++, 'price' => 5000, 'expire' => 30,
                    'img' => 'qa/vip.png', 'created_at' => now(), 'updated_at' => now(),
                ]);

                return [
                    'uri' => '/api/vips/buyVip',
                    'body' => ['vip_id' => $vipId, 'type' => '0'],
                    'price' => 5000,
                    'state' => fn () => DB::table('users_vips')->where('user_id', $this->buyer->id)->count(),
                ];

            case 'reel.gift':
                $author = $this->makeUser();
                $reelId = (int) DB::table('reals')->insertGetId([
                    'user_id' => $author->id, 'url' => 'qa/reel.mp4', 'status' => 'ready',
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                return [
                    'uri' => "/api/reals/{$reelId}/gift",
                    'body' => ['gift_id' => $this->gift(100, 2)->id, 'num' => 5],
                    'price' => 500,
                    'state' => fn () => DB::table('real_user_gifts')->where('real_id', $reelId)->count(),
                ];

            case 'moment.gift':
                $author = $this->makeUser();
                $momentId = (int) DB::table('moment')->insertGetId([
                    'user_id' => $author->id, 'description' => 'QA-209',
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                return [
                    'uri' => "/api/moment/{$momentId}/gift",
                    'body' => ['gift_id' => $this->gift(100, 2)->id, 'num' => 5],
                    'price' => 500,
                    'state' => fn () => DB::table('moment_user_gifts')->where('moment_id', $momentId)->count(),
                ];

            case 'gift.send':
                $owner = $this->makeUser();
                $receiver = $this->makeUser();
                $roomId = $this->room($owner);

                return [
                    'uri' => '/api/gifts/send',
                    'body' => ['place_id' => $roomId, 'id' => $this->gift(500, 1)->id, 'num' => 1, 'toUid' => (string) $receiver->id],
                    'price' => 500,
                    'state' => fn () => DB::table('gift_logs')->where('sender_id', $this->buyer->id)->count(),
                ];

            case 'mall.buy_ware':
                $wareId = $this->ware(['type' => 1, 'get_type' => 4, 'price' => 300, 'expire' => 7, 'num' => 1]);

                return [
                    'uri' => '/api/mall/buy',
                    'body' => ['ware_id' => $wareId],
                    'price' => 300,
                    'state' => fn () => (int) DB::table('packs')->where('user_id', $this->buyer->id)
                        ->where('target_id', $wareId)->sum(DB::raw('COALESCE(days, 0) + num')),
                ];

            case 'mall.send_ware':
                $wareId = $this->ware(['type' => 1, 'get_type' => 4, 'price' => 300, 'expire' => 7, 'num' => 1]);
                $receiver = $this->makeUser();

                return [
                    'uri' => '/api/mall/send',
                    'body' => ['to_id' => $receiver->id, 'ware_id' => $wareId],
                    'price' => 300,
                    'state' => fn () => (int) DB::table('packs')->where('user_id', $receiver->id)
                        ->where('target_id', $wareId)->sum(DB::raw('COALESCE(days, 0) + num')),
                ];

            case 'special_id.buy':
                $wareId = $this->ware(['type' => 25, 'get_type' => 1, 'price' => 700, 'expire' => 30, 'num' => 1, 'value' => '8' . random_int(10000, 99999)]);

                return [
                    'uri' => '/api/buy-special-id',
                    'body' => ['special_id' => $wareId],
                    'price' => 700,
                    'state' => fn () => DB::table('packs')->where('user_id', $this->buyer->id)->where('target_id', $wareId)->count(),
                ];

            case 'cp.relation_request':
                $target = $this->makeUser(['type_user' => 0, 'agency_id' => 0, 'is_host' => 0]);
                $relation = CpRelation::create([
                    'title' => 'QA-209', 'price' => 100, 'cp_one' => 0, 'type' => 'friend',
                    'relations_number' => 5, 'description' => 'QA-209',
                ]);

                return [
                    'uri' => '/api/make-cp-request',
                    'body' => ['cp_relation_id' => $relation->id, 'user_id' => $target->id],
                    'price' => 100,
                    'state' => fn () => DB::table('cps')->where('user_one_id', $this->buyer->id)->count(),
                ];

            case 'cp.buy_seats':
                $wareId = $this->ware(['type' => 100, 'get_type' => 1, 'price' => 200, 'expire' => 30, 'num' => 3]);

                return [
                    'uri' => '/api/buy-sets',
                    'body' => ['ware_id' => $wareId],
                    'price' => 200,
                    'state' => fn () => (int) DB::table('packs')->where('user_id', $this->buyer->id)
                        ->where('target_id', $wareId)->sum('use_num'),
                ];

            case 'lucky_box.send':
                $roomId = $this->room($this->buyer);
                $box = Box::create([
                    'type' => 0, 'coins' => 600, 'users' => 5, 'image' => 'box.png', 'has_label' => 0, 'duration' => 1,
                ]);

                return [
                    'uri' => '/api/box/send',
                    'body' => ['box_id' => $box->id, 'room_id' => $roomId, 'users_num' => 5],
                    'price' => 600,
                    'state' => fn () => DB::table('box_uses')->where('user_id', $this->buyer->id)->count(),
                ];
        }

        $this->fail("no scenario for {$endpoint}");
    }

    // ------------------------------------------------------------ fixtures

    private function gift(int $price, int $type): Gift
    {
        return Gift::factory()->create(['name' => 'QA-209-GIFT', 'price' => $price, 'type' => $type, 'vip_level' => 0]);
    }

    private function room(User $owner): int
    {
        return (int) DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999), 'uid' => $owner->id, 'room_name' => 'QA-209',
            'type' => 'audio', 'room_status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ware(array $attrs): int
    {
        return (int) DB::table('wares')->insertGetId(array_merge([
            'name' => 'QA-209-WARE', 'enable' => 1, 'level' => 0, 'exp' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
    }

    private function balance(): int
    {
        return (int) DB::table('users')->where('id', $this->buyer->id)->value('coin_balance');
    }

    private function send(array $scenario, ?string $key, array $extra = []): TestResponse
    {
        $headers = $key === null ? [] : ['Idempotency-Key' => $key];

        return $this->withHeaders($headers)->postJson($scenario['uri'], array_merge($scenario['body'], $extra));
    }

    private function assertCharged(array $scenario, TestResponse $first): void
    {
        $this->assertLessThan(
            500,
            $first->getStatusCode(),
            'the first purchase itself failed, so nothing below would mean anything: ' . substr((string) $first->getContent(), 0, 300)
        );
        $this->assertSame(
            self::START_BALANCE - $scenario['price'],
            $this->balance(),
            'the first purchase must charge exactly its price: ' . substr((string) $first->getContent(), 0, 300)
        );
    }

    // ------------------------------------------------------------ tests

    /** @dataProvider routes */
    public function test_a_retry_with_the_same_key_charges_once_and_is_replayed(string $endpoint): void
    {
        $scenario = $this->scenario($endpoint);

        $first = $this->send($scenario, 'tap-1');
        $this->assertCharged($scenario, $first);
        $delivered = ($scenario['state'])();
        $this->assertGreaterThan(0, $delivered, 'the first purchase must deliver something');

        $second = $this->send($scenario, 'tap-1');

        $this->assertSame(
            self::START_BALANCE - $scenario['price'],
            $this->balance(),
            "{$endpoint}: the retry with the same key charged AGAIN — the measured production double charge"
        );
        $this->assertSame($delivered, ($scenario['state'])(), "{$endpoint}: the retry delivered a second time");
        $this->assertSame('true', $second->headers->get('Idempotent-Replayed'), "{$endpoint}: the retry was not replayed");
        $this->assertSame($first->getStatusCode(), $second->getStatusCode());
        $this->assertSame($first->getContent(), $second->getContent(), 'the replay is the first response, byte for byte');
    }

    /** @dataProvider routes */
    public function test_the_same_key_with_a_different_body_is_409_and_charges_nothing_more(string $endpoint): void
    {
        $scenario = $this->scenario($endpoint);

        $this->assertCharged($scenario, $this->send($scenario, 'tap-1'));
        $delivered = ($scenario['state'])();

        $second = $this->send($scenario, 'tap-1', ['qa_variant' => 'different']);

        $second->assertStatus(409);
        $this->assertStringContainsString('different request', (string) $second->getContent());
        $this->assertSame(self::START_BALANCE - $scenario['price'], $this->balance());
        $this->assertSame($delivered, ($scenario['state'])());
    }

    /** @dataProvider routes */
    public function test_a_duplicate_arriving_while_the_first_is_in_flight_is_409_and_charges_nothing(string $endpoint): void
    {
        $scenario = $this->scenario($endpoint);

        $this->assertCharged($scenario, $this->send($scenario, 'tap-1'));
        $delivered = ($scenario['state'])();

        // The state a concurrent duplicate observes: the first request's own
        // claim row, not yet completed.
        $this->assertSame(1, DB::table('idempotency_keys')->where('user_id', $this->buyer->id)
            ->where('idempotency_key', 'tap-1')->update(['status' => 'processing']));

        $second = $this->send($scenario, 'tap-1');

        $second->assertStatus(409);
        $this->assertStringContainsString('in progress', (string) $second->getContent());
        $this->assertSame(self::START_BALANCE - $scenario['price'], $this->balance());
        $this->assertSame($delivered, ($scenario['state'])());
    }

    /** A new tap is a new key, and a new purchase. */
    public function test_a_new_key_is_a_new_purchase(): void
    {
        $scenario = $this->scenario('gift.send');

        $this->send($scenario, 'tap-1');
        $this->send($scenario, 'tap-2');

        $this->assertSame(self::START_BALANCE - 2 * $scenario['price'], $this->balance());
    }

    /** @dataProvider routes */
    public function test_without_the_header_one_request_behaves_exactly_as_before(string $endpoint): void
    {
        $scenario = $this->scenario($endpoint);

        $response = $this->send($scenario, null);

        $this->assertCharged($scenario, $response);
        $this->assertNull($response->headers->get('Idempotent-Replayed'));
    }

    /** @dataProvider routes */
    public function test_without_the_header_an_identical_repeat_follows_the_route_policy(string $endpoint, string $policy): void
    {
        $scenario = $this->scenario($endpoint);

        $this->assertCharged($scenario, $this->send($scenario, null));
        $second = $this->send($scenario, null);

        switch ($policy) {
            case 'guarded':
                $second->assertStatus(409);
                $this->assertSame(
                    self::START_BALANCE - $scenario['price'],
                    $this->balance(),
                    "{$endpoint}: header-less identical repeat inside the window must not charge again"
                );

                return;

            case 'repeatable':
                $this->assertSame(
                    self::START_BALANCE - 2 * $scenario['price'],
                    $this->balance(),
                    "{$endpoint}: a repeated send is intended and must still be charged: " . substr((string) $second->getContent(), 0, 300)
                );
                $this->assertSame(0, DB::table('idempotency_keys')->where('user_id', $this->buyer->id)->count());

                return;

            case 'business':
                $this->assertSame(self::START_BALANCE - $scenario['price'], $this->balance());
                $this->assertSame(0, DB::table('idempotency_keys')->where('user_id', $this->buyer->id)->count());

                return;
        }
    }

    public function test_without_the_header_a_different_vip_inside_the_window_is_still_sold(): void
    {
        $first = $this->scenario('vip.buy');
        $second = $this->scenario('vip.buy');

        $this->send($first, null);
        $response = $this->send($second, null);

        $this->assertNotSame(409, $response->getStatusCode());
        $this->assertSame(self::START_BALANCE - 10000, $this->balance());
    }

    /** @dataProvider routes */
    public function test_the_guard_is_the_last_middleware_on_the_route(string $endpoint, string $policy): void
    {
        $scenario = $this->scenario($endpoint);
        $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create($scenario['uri'], 'POST'));
        $middleware = app('router')->gatherRouteMiddleware($route);

        // the room gift takes its key inside its own transaction (InlineIdempotencyIsOneCommitTest)
        $mode = $policy === 'guarded' ? ',headerless' : ($endpoint === 'gift.send' ? ',inline' : '');
        $expected = 'App\Http\Middleware\EnsureIdempotentRequest:' . $endpoint . $mode;

        $this->assertSame($expected, end($middleware), "{$scenario['uri']} must run the guard last, after auth and every refusal");
    }
}
