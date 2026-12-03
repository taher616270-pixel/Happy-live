<?php

namespace Modules\Wallet\Tests\Feature\Api;

use Modules\Wallet\Http\Resources\RechargeCoinsReportResource;
use Modules\Wallet\Http\Resources\WithdrawTypeResource;
use Modules\PaymentGateways\Entities\PaymentWithdrawType;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * U3 (wave 6), hind's surviving mutants: the privilege numbers the resources now ask the PrivilegeReader for (15 anti-ban, 13 hidden
 * country, 22 VIP upload), the two payment resources, the supporters slice and the data card cache, the host time card,
 * the affordable gifts and the intro counts. Every case drives real rows through the real providers and states the number it expects.
 */
class U3PrivilegeNumbersAndMovedEndpointsTest extends AgencyRegressionTestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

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

    // ---------------------------------------------------------------- privileges by number

    private function privilegeId(int $type): int
    {
        $existing = DB::table('vip_privileges')->where('type', $type)->value('id');
        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('vip_privileges')->insertGetId([
            'name' => 'P' . $type, 'title' => 't', 'img1' => 'a.png', 'img2' => 'b.png',
            'type' => $type, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** a user who holds exactly these behaviour types through a VIP level */
    private function holder(array $types, array $attrs = []): User
    {
        $level = random_int(100, 900);
        $vipId = (int) DB::table('o_vips')->insertGetId([
            'level' => $level, 'name' => 'L' . $level, 'img' => 'q.png', 'price' => 1, 'expire' => 30, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($types as $type) {
            DB::table('vip_prev')->insert(['o_vip_id' => $vipId, 'o_vip_privilege_id' => $this->privilegeId($type)]);
        }
        $user = $this->makeUser($attrs);
        DB::table('users_vips')->insert([
            'user_id' => $user->id, 'vip_id' => $vipId, 'level' => $level, 'is_used' => 1, 'expire' => time() + 86400 * 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Cache::flush();

        return $user->fresh();
    }

    private function myData(User $user): array
    {
        Sanctum::actingAs($user);

        return $this->getJson('api/my-data')->assertOk()->json('data');
    }

    /** the rooms feature registers privilege 15 (ban protection) in the VIP slot `vip.privileges` since 2026-11-16, so the flag exists only where it is installed */
    private function roomsRegisterPrivilege15(): bool
    {
        return \Nwidart\Modules\Facades\Module::has('VoiceRooms') && \Nwidart\Modules\Facades\Module::isEnabled('VoiceRooms');
    }

    /**
     * The anti-ban privilege (15) belongs to the rooms, not to the VIP or the wallet: with the rooms installed `has_anti_ban` is true for the holder of 15 and false for everybody else; without
     * them nothing registers the privilege, nothing answers `has_anti_ban`, and the flag is gone whoever holds the number.
     */
    public function test_my_data_reports_anti_ban_only_through_the_rooms_and_only_for_privilege_15(): void
    {
        $holder = $this->holder([15]);
        $others = [$this->holder([13, 22]), $this->makeUser()];
        if ($this->roomsRegisterPrivilege15()) {
            $this->assertTrue((bool) ($this->myData($holder)['has_anti_ban'] ?? false));
            foreach ($others as $user) {
                $this->assertFalse((bool) ($this->myData($user)['has_anti_ban'] ?? false));
            }

            return;
        }
        foreach ([$holder, ...$others] as $user) {
            $this->assertArrayNotHasKey('has_anti_ban', $this->myData($user));
        }
    }

    public function test_my_data_reports_a_hidden_country_for_privilege_13_only(): void
    {
        $this->needsFeatures('Vip');
        $this->assertTrue($this->myData($this->holder([13]))['country_hidden']);
        $this->assertFalse($this->myData($this->holder([15, 22]))['country_hidden']);
        $this->assertFalse($this->myData($this->makeUser())['country_hidden']);
    }

    public function test_my_data_reports_the_vip_upload_for_privilege_22_only(): void
    {
        $this->needsFeatures('Vip');
        $this->assertTrue($this->myData($this->holder([22]))['vip']['vip_upload_gif']);
        $this->assertFalse($this->myData($this->holder([13, 15]))['vip']['vip_upload_gif']);
    }

    public function test_the_user_resource_hides_the_country_by_privilege_13_only(): void
    {
        $this->needsFeatures('Vip');
        $countryId = $this->sharedCountryId();
        $viewer = $this->makeUser();
        $hiding = $this->holder([13], ['country_id' => $countryId]);
        $showing = $this->holder([15], ['country_id' => $countryId]);
        Sanctum::actingAs($viewer);

        $hidden = $this->getJson("api/users/{$hiding->id}")->assertOk()->json('data');
        $shown = $this->getJson("api/users/{$showing->id}")->assertOk()->json('data');

        $this->assertSame([], (array) $hidden['country'], 'privilege 13 hides the country object');
        $this->assertNotEmpty($shown['country'], 'a user without privilege 13 shows it');
        $this->assertTrue($shown['have_country']);
        if ($this->roomsRegisterPrivilege15()) {
            $this->assertTrue((bool) ($shown['has_anti_ban'] ?? false), 'privilege 15 is reported by the rooms that register it');
            $this->assertFalse((bool) ($hidden['has_anti_ban'] ?? false));
        } else {
            $this->assertArrayNotHasKey('has_anti_ban', $shown, 'privilege 15 is not reported without the rooms (no feature registers it)');
            $this->assertArrayNotHasKey('has_anti_ban', $hidden);
        }
    }

    // ---------------------------------------------------------------- the payment resources

    public function test_a_recharge_row_is_named_by_its_payment_method_and_by_the_raw_method_when_unknown(): void
    {
        $this->needsFeatures('PaymentGateways');
        DB::table('payment_coins')->insert(['title' => 'U3 Stripe Title', 'type' => 'u3stripe', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $user = $this->makeUser();
        Sanctum::actingAs($user);
        $row = fn (string $method) => (object) ['user_id' => $user->id, 'method' => $method, 'obtained_coins' => 1500, 'trx' => 'T-1', 'created_at' => now()];

        $known = (new RechargeCoinsReportResource($row('u3stripe')))->toArray(request());
        $unknown = (new RechargeCoinsReportResource($row('u3-no-such-method')))->toArray(request());

        $this->assertSame('U3 Stripe Title', $known['type']);
        $this->assertSame('u3-no-such-method', $unknown['type'], 'the raw method is more honest than an invented gateway name');
        $this->assertSame('T-1', $known['operation_no']);
    }

    public function test_a_withdraw_method_is_connected_for_the_user_who_connected_it_only(): void
    {
        $this->needsFeatures('PaymentGateways');
        $mine = $this->makeUser();
        $other = $this->makeUser();
        $type = PaymentWithdrawType::create(['name' => 'U3 bank', 'name_en' => 'U3 bank', 'min_value' => 5, 'exchange_rate' => 1]);
        $notConnected = PaymentWithdrawType::create(['name' => 'U3 wallet', 'name_en' => 'U3 wallet', 'min_value' => 5, 'exchange_rate' => 1]);
        DB::table('user_payment_withdraws')->insert(['user_id' => $mine->id, 'payment_withdraw_type_id' => $type->id, 'created_at' => now(), 'updated_at' => now()]);

        Sanctum::actingAs($mine);
        $this->assertTrue((new WithdrawTypeResource($type))->toArray(request())['is_conected']);
        $this->assertFalse((new WithdrawTypeResource($notConnected))->toArray(request())['is_conected']);

        Sanctum::actingAs($other);
        $this->assertFalse((new WithdrawTypeResource($type))->toArray(request())['is_conected'], 'connected for one user is not connected for another');
    }

    // ---------------------------------------------------------------- supporters and the data card

    public function test_the_supporters_card_splits_three_on_top_and_the_rest_below(): void
    {
        $receiver = $this->makeUser();
        $senders = [];
        foreach ([500, 400, 300, 200, 100] as $price) {
            $sender = $this->makeUser();
            $senders[$price] = $sender->id;
            DB::table('gift_logs')->insert([
                'giftId' => 1, 'roomowner_id' => $receiver->id, 'giftName' => 'g', 'giftNum' => 1, 'giftPrice' => $price,
                'sender_id' => $sender->id, 'receiver_id' => $receiver->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Sanctum::actingAs($this->makeUser());

        $data = $this->getJson('api/get-users-support?user_id=' . $receiver->id)->assertOk()->json('data');

        $this->assertSame(5, $data['count']);
        $this->assertSame([$senders[500], $senders[400], $senders[300]], array_column($data['top'], 'id'), 'three on top, biggest first');
        $this->assertSame([$senders[200], $senders[100]], array_column($data['other'], 'id'));
        $this->assertSame(0, $data['top'][0]['total_diff']);
        $this->assertSame(100, $data['top'][1]['total_diff'], 'the gap to the supporter above');
    }

    public function test_three_supporters_all_sit_on_top_and_a_fourth_goes_below(): void
    {
        foreach ([3 => [0, 3], 4 => [1, 3]] as $supporters => [$otherCount, $topCount]) {
            $receiver = $this->makeUser();
            foreach (range(1, $supporters) as $n) {
                DB::table('gift_logs')->insert([
                    'giftId' => 1, 'roomowner_id' => $receiver->id, 'giftName' => 'g', 'giftNum' => 1, 'giftPrice' => $n * 10,
                    'sender_id' => $this->makeUser()->id, 'receiver_id' => $receiver->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            Sanctum::actingAs($this->makeUser());

            $data = $this->getJson('api/get-users-support?user_id=' . $receiver->id)->assertOk()->json('data');

            $this->assertCount($topCount, $data['top'], "{$supporters} supporters");
            $this->assertCount($otherCount, $data['other'], "{$supporters} supporters");
        }
    }

    public function test_the_data_card_cache_is_per_user(): void
    {
        $this->needsFeatures('Achievement');
        $withGifts = $this->makeUser();
        $bare = $this->makeUser();
        $giftId = (int) DB::table('gifts')->insertGetId(['name' => 'U3 gift', 'e_name' => 'U3 gift', 'price' => 10, 'enable' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('gift_logs')->insert([
            'giftId' => $giftId, 'roomowner_id' => $withGifts->id, 'giftName' => 'g', 'giftNum' => 1, 'giftPrice' => 10,
            'sender_id' => $bare->id, 'receiver_id' => $withGifts->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs($this->makeUser());

        $first = $this->getJson("api/users/data?id={$withGifts->id}")->assertOk()->json('data');
        $second = $this->getJson("api/users/data?id={$bare->id}")->assertOk()->json('data');

        $this->assertNotEmpty($first['gifts'], 'the receiver of a gift shows it');
        $this->assertSame([], $second['gifts'], 'the second user must not be served the first user\'s cached card');
    }

    // ---------------------------------------------------------------- the host time card

    public function test_the_time_card_days_add_today_to_the_period(): void
    {
        $this->needsFeatures('AgencyApp');
        $user = $this->makeUser();
        DB::table('users')->where('id', $user->id)->update(['monthly_days' => 5, 'today_days' => 2, 'total_days' => 40, 'total_diamond_received' => 900]);
        Sanctum::actingAs($user);

        $month = $this->postJson('api/user_info/getTimes', ['time' => 'month'])->assertOk()->json('data');
        $total = $this->postJson('api/user_info/getTimes', ['time' => 'total'])->assertOk()->json('data');
        $today = $this->postJson('api/user_info/getTimes', ['time' => 'today'])->assertOk()->json('data');

        $this->assertSame(7, $month['days'], 'monthly_days + today_days');
        $this->assertSame(42, $total['days'], 'total_days + today_days');
        $this->assertSame(900, $total['diamonds']);
        $this->assertSame(2, $today['days'], 'today_days');
        $this->assertTrue($today['today'], 'a host with a day today');
    }

    // ---------------------------------------------------------------- the intro list

    public function test_the_intro_list_carries_a_deprecated_count_that_is_always_zero(): void
    {
        $this->needsFeatures('Mall');
        $user = $this->makeUser();
        $wareId = (int) DB::table('wares')->insertGetId(['name' => 'U3 intro', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 6, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => 6, 'target_id' => $wareId, 'is_used' => 0, 'using' => 0, 'get_type' => 4,
            'num' => 1, 'expire' => time() + 86400, 'days' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $data = $this->getJson("api/image-intro/{$user->id}")->assertOk()->json('data');

        $this->assertCount(1, $data);
        $this->assertSame($wareId, $data[0]['id']);
        $this->assertSame(0, $data[0]['count'], 'the field stays for the app, fixed at 0');
    }
}
