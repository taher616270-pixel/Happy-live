<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Entities\Gift;
use Tests\TestCase;

/**
 * POST gifts/v2/send: a gift at a place the gifts do not name. Where it goes is whatever an installed, open feature registered as
 * gift_place.<kind>; a place with no send_check, a place nobody owns and a place whose feature is closed are one 404 before a coin moves.
 */
class PlaceGiftSendTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<string> */
    private array $log = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '0']);
        $this->log = [];
    }

    private function place(array $extra = [], string $owner = 'gifts'): void
    {
        $declared = $extra + [
            'id_column' => null,
            'send_check' => fn (User $sender, int $placeId, int $toUid): ?User => $placeId === 77 ? User::find($toUid) : null,
        ];
        FeatureCalls::register('gift_place.qa_chat', $owner, fn () => $declared);
    }

    private function sender(): User
    {
        return User::factory()->create(['coin_balance' => 9500, 'uid' => (string) random_int(10000000, 99999999)]);
    }

    private function gift(int $type = 1): Gift
    {
        return Gift::factory()->create(['name' => 'QA-PLACE-' . uniqid(), 'price' => 500, 'type' => $type, 'vip_level' => 0, 'enable' => 1, 'img' => 'files/g.png', 'show_img' => 'files/g.svga', 'image_type' => 'svga']);
    }

    private function coins(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    private function send(User $sender, array $body, string $key = null)
    {
        // the latest-token guard and the last-seen stamp are not what is under test (a second request with a fresh token would sign the first out)
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        \Laravel\Sanctum\Sanctum::actingAs($sender);

        return $this->withHeaders(['X-localization' => 'en', 'Idempotency-Key' => $key ?? uniqid('k', true)])
            ->postJson('/api/gifts/v2/send', $body);
    }

    private function body(Gift $gift, User $to, array $over = []): array
    {
        return $over + ['place' => 'qa_chat', 'place_id' => 77, 'id' => $gift->id, 'toUid' => $to->id, 'num' => 2];
    }

    public function test_a_registered_place_takes_the_gift_pays_it_and_runs_its_own_hooks(): void
    {
        $this->place([
            'send_record' => function (User $s, User $r, int $placeId, object $gift, int $n, string $source) {
                $this->log[] = "record:{$placeId}:{$gift->id}:{$n}:{$r->id}:" . (DB::transactionLevel() > 0 ? 'in' : 'out');
            },
            'send_notify' => function (User $s, User $r, int $placeId, object $gift, int $n) {
                $this->log[] = "notify:{$placeId}";
            },
        ]);
        $sender = $this->sender();
        $to = User::factory()->create();
        $gift = $this->gift();

        $res = $this->send($sender, $this->body($gift, $to));

        $res->assertOk();
        $this->assertSame(9500 - 1000, $this->coins($sender));
        $this->assertSame(1, DB::table('gift_logs')->where('giftId', $gift->id)->where('sender_id', $sender->id)->where('receiver_id', $to->id)->count(), 'one ledger row for one receiver');
        $this->assertSame("record:77:{$gift->id}:2:{$to->id}:in", $this->log[0]);
        $this->assertContains('notify:77', $this->log);
    }

    public function test_a_place_nobody_registered_is_404_and_nothing_is_charged(): void
    {
        $sender = $this->sender();
        $to = User::factory()->create();
        $gift = $this->gift();

        $res = $this->send($sender, $this->body($gift, $to, ['place' => 'nobody_owns_this']));

        $res->assertStatus(404);
        $this->assertSame(9500, $this->coins($sender));
    }

    public function test_a_place_without_a_send_check_is_not_reachable_from_here(): void
    {
        FeatureCalls::register('gift_place.qa_chat', 'gifts', fn () => ['id_column' => 'real_id']);
        $sender = $this->sender();
        $to = User::factory()->create();
        $gift = $this->gift();

        $this->send($sender, $this->body($gift, $to))->assertStatus(404);

        $this->assertSame(9500, $this->coins($sender));
    }

    public function test_a_place_whose_feature_is_closed_is_404(): void
    {
        FeatureCalls::register('gift_place.qa_closed', 'qa_closed_feature', fn () => ['send_check' => fn (User $s, int $placeId, int $toUid): ?User => User::find($toUid)]);
        DB::table('app_features')->updateOrInsert(['slug' => 'qa_closed_feature'], ['status' => 0]);
        \App\Support\FeatureSwitch::flush();
        $sender = $this->sender();
        $to = User::factory()->create();
        $gift = $this->gift();

        $this->send($sender, $this->body($gift, $to, ['place' => 'qa_closed']))->assertStatus(404);

        $this->assertSame(9500, $this->coins($sender));
    }

    public function test_the_place_decides_who_may_send_there_and_to_whom(): void
    {
        $this->place();
        $sender = $this->sender();
        $to = User::factory()->create();
        $gift = $this->gift();

        $this->send($sender, $this->body($gift, $to, ['place_id' => 78]))->assertStatus(404);
        $this->send($sender, $this->body($gift, $sender))->assertStatus(404);

        $this->assertSame(9500, $this->coins($sender));
        $this->assertSame(0, DB::table('gift_logs')->where('giftId', $gift->id)->count());
    }

    public function test_a_check_that_answers_another_user_than_the_one_asked_for_is_refused(): void
    {
        $other = User::factory()->create();
        $this->place(['send_check' => fn (User $s, int $placeId, int $toUid): ?User => $other]);
        $sender = $this->sender();
        $to = User::factory()->create();
        $gift = $this->gift();

        $this->send($sender, $this->body($gift, $to))->assertStatus(404);

        $this->assertSame(9500, $this->coins($sender));
    }

    public function test_a_lucky_gift_never_rides_this_route(): void
    {
        $this->place();
        $sender = $this->sender();
        $to = User::factory()->create();
        $gift = $this->gift(6);

        $this->send($sender, $this->body($gift, $to))->assertStatus(404);

        $this->assertSame(9500, $this->coins($sender));
    }

    public function test_the_same_idempotency_key_charges_once(): void
    {
        $this->place();
        $sender = $this->sender();
        $to = User::factory()->create();
        $gift = $this->gift();

        $first = $this->send($sender, $this->body($gift, $to), 'same-key-1');
        $second = $this->send($sender, $this->body($gift, $to), 'same-key-1');

        $first->assertOk();
        $second->assertOk();
        $this->assertSame(9500 - 1000, $this->coins($sender), 'a replay does not charge again');
    }

    public function test_the_kill_switch_stops_the_send_before_anything_moves(): void
    {
        $this->place();
        $sender = $this->sender();
        $to = User::factory()->create();
        $gift = $this->gift();
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '1']);

        $res = $this->send($sender, $this->body($gift, $to));

        $this->assertStringContainsString('stopped', strtolower((string) $res->json('message')));
        $this->assertSame(9500, $this->coins($sender));
    }

    public function test_a_body_the_validator_refuses_is_422(): void
    {
        $this->place();
        $sender = $this->sender();
        $to = User::factory()->create();
        $gift = $this->gift();

        $this->send($sender, $this->body($gift, $to, ['num' => 0]))->assertStatus(422);
        $this->send($sender, $this->body($gift, $to, ['place' => 'Bad Kind; DROP']))->assertStatus(404);
        $this->send($sender, ['place' => 'qa_chat'])->assertStatus(422);
    }

    public function test_a_balance_that_cannot_pay_is_407_and_nothing_moves(): void
    {
        $this->place();
        $sender = User::factory()->create(['coin_balance' => 900, 'uid' => (string) random_int(10000000, 99999999)]);
        $to = User::factory()->create();
        $gift = $this->gift();

        $res = $this->send($sender, $this->body($gift, $to));

        $res->assertStatus(407);
        $res->assertJsonPath('success', false);
        $res->assertJsonPath('message', 'Insufficient balance, please go to recharge!');
        $this->assertSame(900, $this->coins($sender));
        $this->assertSame(0, DB::table('gift_logs')->where('giftId', $gift->id)->count());
    }

    public function test_a_gift_above_the_vip_level_of_the_sender_is_422_and_nothing_moves(): void
    {
        $this->place();
        $sender = $this->sender();
        $to = User::factory()->create();
        $gift = Gift::factory()->create(['name' => 'QA-PLACE-' . uniqid(), 'price' => 500, 'type' => 1, 'vip_level' => 5, 'enable' => 1, 'img' => 'files/g.png', 'show_img' => 'files/g.svga', 'image_type' => 'svga']);

        $res = $this->send($sender, $this->body($gift, $to));

        $res->assertStatus(422);
        $this->assertSame(__('gifts::api.gift_needs_vip', ['level' => 5]), (string) $res->json('message'));
        $this->assertSame(9500, $this->coins($sender));
        $this->assertSame(0, DB::table('gift_logs')->where('giftId', $gift->id)->count());
    }

    public function test_a_bag_send_without_the_units_is_422_and_nothing_moves(): void
    {
        $this->place();
        $sender = $this->sender();
        $to = User::factory()->create();
        $gift = $this->gift();

        $res = $this->send($sender, $this->body($gift, $to, ['type' => 'bag']));

        $res->assertStatus(422);
        $this->assertSame(9500, $this->coins($sender));
        $this->assertSame(0, DB::table('gift_logs')->where('giftId', $gift->id)->count());
    }

    public function test_a_receiver_under_a_ban_is_422_before_a_coin_moves(): void
    {
        $this->place();
        $sender = $this->sender();
        $to = User::factory()->create();
        $gift = $this->gift();
        $guard = \Mockery::mock(\App\Services\BanGuard::class)->makePartial();
        $guard->shouldReceive('accountBanned')->andReturn(true);
        $this->app->instance(\App\Services\BanGuard::class, $guard);

        $res = $this->send($sender, $this->body($gift, $to));

        $res->assertStatus(422);
        $this->assertSame(9500, $this->coins($sender));
        $this->assertSame(0, DB::table('gift_logs')->where('giftId', $gift->id)->count());
    }

    public function test_num_is_capped_at_100000_a_hundred_thousand_and_one_is_422_before_anything_is_priced(): void
    {
        $this->place();
        $sender = $this->sender();
        $to = User::factory()->create();
        $gift = $this->gift();

        $over = $this->send($sender, $this->body($gift, $to, ['num' => 100001]));
        $edge = $this->send($sender, $this->body($gift, $to, ['num' => 100000]));

        $over->assertStatus(422);
        $this->assertArrayHasKey('num', (array) $over->json('data'));
        // the edge passes the validator and is stopped by the balance (500 x 100000 coins), not by the cap
        $edge->assertStatus(407);
        $this->assertSame(9500, $this->coins($sender));
        $this->assertSame(0, DB::table('gift_logs')->where('giftId', $gift->id)->count());
    }

    public function test_the_route_is_rate_limited_per_user_and_not_by_the_shared_ip_limit(): void
    {
        $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === 'api/gifts/v2/send' && in_array('POST', $r->methods(), true));
        $this->assertNotNull($route);
        $middleware = array_map(fn ($m) => str_replace(\Illuminate\Routing\Middleware\ThrottleRequests::class . ':', 'throttle:', (string) $m), \Illuminate\Support\Facades\Route::gatherRouteMiddleware($route));

        $this->assertContains('throttle:120,1', $middleware);
        $this->assertNotContains('throttle:api', $middleware);
        $named = $route->gatherMiddleware();
        $this->assertContains('idempotent:gift.place_send', $named);
        $this->assertContains('banned:send_gift', $named);
    }
}
