<?php

namespace Modules\Vip\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use App\Exceptions\InvalidDurationException;
use App\Facades\CustomNotification;
use App\Helpers\UserCommon;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\Admin;
use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Modules\HostLevel\Http\Services\HostLevelService;
use Modules\SpecialId\Entities\SpecialIdNumber;
use Modules\SpecialId\Exceptions\SpecialIdHeld;
use Modules\SpecialId\Services\SpecialIdKeeper;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Helpers\VipCommon;

/**
 * voice-room/meow-live-backend#425 / #424 - the owner's decisions of 2026-10-01
 * after #420:
 *  - the special ID (type 25) has a duration, is worn when bought, and a user
 *    holds ONE at a time on every path;
 *  - a VIP always has a duration, gifts and admin grants included;
 *  - an admin types the days (1-3650) or leaves them empty for the product's;
 *  - the CP couple card (type 100) lasts as long as its product says.
 */
class SpecialIdVipAdminCpDurationsTest extends RegressionTestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use \Modules\Vip\Tests\Support\NeedsTables;

    private const START = 100000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needsTables('user_special_ids', 'f_special_id__numbers');

        Queue::fake();
        Http::fake(['*' => Http::response([], 200)]);
        CustomNotification::spy();
        Storage::fake(\App\Helpers\Common::webDisk());

        \App\Facades\RedisService::swap(new class {
            public function __call($method, $arguments)
            {
                return null;
            }
        });

        DB::table('app_features')->update(['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    private function needsFeature(string $module): void
    {
        if (! \Nwidart\Modules\Facades\Module::has($module) || ! \Nwidart\Modules\Facades\Module::isEnabled($module)) {
            $this->markTestSkipped("needs the {$module} feature installed: the screen or route this test drives is its own");
        }
    }

    // ---------------------------------------------------------------- fixtures

    private function user(array $x = []): User
    {
        return $this->makeUser($x + ['coin_balance' => self::START, 'type_user' => 0]);
    }


    private function frame(?int $days): Ware
    {
        $id = (int) DB::table('wares')->insertGetId([
            'name' => 'QA-425-W', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4,
            'price' => 100, 'expire' => $days, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Ware::findOrFail($id);
    }

    private function vip(?int $days, int $price = 1000): OVip
    {
        $id = (int) DB::table('o_vips')->insertGetId([
            'name' => 'QA-425-VIP', 'level' => ((int) DB::table('o_vips')->max('level')) + 1, 'price' => $price,
            'expire' => $days, 'img' => 'qa/vip.png', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return OVip::findOrFail($id);
    }

    private function coinBalance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    private function packs(int $userId, int $wareId)
    {
        return DB::table('packs')->where('user_id', $userId)->where('target_id', $wareId)->get();
    }

    private function panelAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa_425_' . uniqid(), 'password' => bcrypt('qa-425'), 'name' => 'QA 425',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator', 'type' => 'admin']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::find($id);
    }

    private function press(Admin $admin, string $action, array $payload): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_handle_action_', array_merge(['_action' => str_replace(chr(92), '_', $action)], $payload));
    }

    private function recipient(): User
    {
        $user = User::factory()->create(['is_logout' => 0]);
        $user->forceFill(['uid' => $user->id])->save();

        return $user->fresh();
    }

    // ------------------------------------------------ 1. special ID: duration (the SpecialId feature's own number, buy, use, send)

    private function number(?int $days, array $x = []): SpecialIdNumber
    {
        return SpecialIdNumber::create($x + ['value' => '8' . random_int(100000, 999999), 'price' => 700, 'days' => $days ?? 0, 'enable' => 1, 'for_sale' => 1]);
    }

    private function holderOf(SpecialIdNumber $number): ?int
    {
        $holder = DB::table('f_special_id__numbers')->where('id', $number->id)->value('holder_user_id');

        return $holder === null ? null : (int) $holder;
    }

    public function test_the_special_id_form_asks_for_a_duration_and_saves_the_typed_one(): void
    {
        $this->needsFeature('SpecialId');
        $admin = $this->panelAdmin();

        // the base's ceiling for a duration (DayCount::maxDays()) is the form's, not a fixed 255: one day above it is refused
        foreach (['', '0', (string) (\App\Support\DayCount::maxDays() + 1)] as $broken) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($admin, 'admin')
                ->post('/admin/special-wares', $this->formFields('QA' . random_int(100000, 999999), $broken))
                ->assertSessionHasErrors('days');
        }

        $value = 'QA425' . random_int(1000, 9999);
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')->post('/admin/special-wares', $this->formFields($value, '45'))->assertSessionHasNoErrors();

        $this->assertSame(45, (int) DB::table('f_special_id__numbers')->where('value', $value)->value('days'));
    }

    /** what the SpecialId product form posts: the number, its effect and colour, the days and the price (the switches are left at their defaults) */
    private function formFields(string $value, string $days): array
    {
        return ['value' => $value, 'id_animation' => \Modules\SpecialId\Enums\SpecialIdAnimation::Static->value, 'id_color' => '#FFFFFF', 'days' => $days, 'price' => 5, 'exp' => 0];
    }

    public function test_a_special_id_with_no_duration_is_not_sold(): void
    {
        $buyer = $this->user();
        Sanctum::actingAs($buyer);
        $legacy = $this->number(0);

        $this->postJson('/api/buy-special-id', ['special_ware_id' => $legacy->id])->assertStatus(404);

        $this->assertSame(self::START, $this->coinBalance($buyer->id));
        $this->assertNull($this->holderOf($legacy));
    }

    // ------------------------------------------------ 2. special ID: waits unopened, the clock starts at the first wear

    public function test_a_bought_special_id_waits_unopened_and_the_clock_starts_at_the_first_wear(): void
    {
        $this->needsFeature('SpecialId');
        $buyer = $this->user();
        Sanctum::actingAs($buyer);
        $number = $this->number(30);

        $this->postJson('/api/buy-special-id', ['special_ware_id' => $number->id])->assertStatus(200);

        $row = DB::table('f_special_id__numbers')->where('id', $number->id)->first();
        $this->assertSame($buyer->id, (int) $row->holder_user_id);
        $this->assertNull($row->started_at, '#722: the clock does not start at the purchase');
        $this->assertNull($row->ends_at);
        $this->assertSame(30, (int) $row->days);
        $this->assertSame(self::START - 700, $this->coinBalance($buyer->id));
        $this->assertNull(DB::table('user_special_ids')->where('user_id', $buyer->id)->value('value'));

        $this->postJson('/api/use-special-id', ['item_id' => $number->id, 'used' => 1])->assertStatus(200);

        $row = DB::table('f_special_id__numbers')->where('id', $number->id)->first();
        $this->assertEqualsWithDelta(30, ((int) $row->ends_at - time()) / 86400, 0.01);
        $this->assertSame($number->value, DB::table('user_special_ids')->where('user_id', $buyer->id)->value('value'));
        $this->assertSame(1, (int) DB::table('special_id_histories')->where('user_id', $buyer->id)->where('ware_id', $number->id)->value('status'));
    }

    public function test_a_special_id_is_sent_unopened_and_the_receiver_gets_its_own_days(): void
    {
        $this->needsFeature('SpecialId');
        $buyer = $this->user();
        $friend = $this->user(['coin_balance' => 0]);
        Sanctum::actingAs($buyer);
        $number = $this->number(14);
        $this->postJson('/api/buy-special-id', ['special_ware_id' => $number->id])->assertStatus(200);

        $this->postJson('/api/send-special-id', ['item_id' => $number->id, 'to_user_id' => $friend->id])->assertStatus(200);

        $row = DB::table('f_special_id__numbers')->where('id', $number->id)->first();
        $this->assertSame($friend->id, (int) $row->holder_user_id);
        $this->assertNull($row->started_at);
        $this->assertSame(14, (int) $row->days);
        $this->assertNull(DB::table('user_special_ids')->where('user_id', $buyer->id)->value('value'));
        $this->assertNull(DB::table('user_special_ids')->where('user_id', $friend->id)->value('value'));
    }

    // ------------------------------------------------ 3. special ID: a value has one holder, on every path

    public function test_a_value_in_somebodys_hands_is_given_to_nobody_else_by_any_path_but_its_holder_may_buy_other_values(): void
    {
        $this->needsFeature('SpecialId');
        $holder = $this->user();
        $other = $this->user();
        $admin = $this->panelAdmin();
        $first = $this->number(30);
        Sanctum::actingAs($holder);
        $this->postJson('/api/buy-special-id', ['special_ware_id' => $first->id])->assertStatus(200);

        // 1. a purchase by someone else
        Sanctum::actingAs($other);
        $this->postJson('/api/buy-special-id', ['special_ware_id' => $first->id])->assertStatus(409);

        // 2. the panel's gift
        $user = User::find($other->id);
        $user->forceFill(['uid' => $user->id])->save();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->post('/admin/uid_dedicate/gift', ['user' => (string) $user->id, 'value' => $first->value]);
        // 3. the keeper itself
        try {
            app(SpecialIdKeeper::class)->give((int) $first->id, (int) $other->id, 'admin');
            $this->fail('a held value was handed to a second user');
        } catch (SpecialIdHeld) {
            $this->assertTrue(true);
        }

        $this->assertSame($holder->id, $this->holderOf($first), 'one holder, by every path');
        $this->assertSame(self::START, $this->coinBalance($other->id));

        // ... while the holder himself is free to buy another value and keep both
        $second = $this->number(30);
        Sanctum::actingAs($holder);
        $this->postJson('/api/buy-special-id', ['special_ware_id' => $second->id])->assertStatus(200);
        $this->assertSame(2, DB::table('f_special_id__numbers')->where('holder_user_id', $holder->id)->count());
    }

    public function test_an_ended_number_lets_its_value_go_and_a_gift_wears_nothing(): void
    {
        $user = $this->user();
        $other = $this->user();
        $number = $this->number(30);
        $keeper = app(SpecialIdKeeper::class);
        $keeper->give((int) $number->id, (int) $user->id, 'buy');
        DB::table('f_special_id__numbers')->where('id', $number->id)->update(['started_at' => time() - 90000, 'ends_at' => time() - 60]);

        $keeper->give((int) $number->id, (int) $other->id, 'buy');

        $this->assertSame($other->id, $this->holderOf($number));
        $this->assertNull(DB::table('user_special_ids')->where('user_id', $other->id)->value('value'), '#722: only a wear writes user_special_ids');
    }

    public function test_buying_the_number_you_already_hold_is_refused_and_charges_nothing(): void
    {
        $this->needsFeature('SpecialId');
        $user = $this->user();
        Sanctum::actingAs($user);
        $number = $this->number(30);
        $this->postJson('/api/buy-special-id', ['special_ware_id' => $number->id])->assertStatus(200);
        $balance = $this->coinBalance($user->id);

        $this->postJson('/api/buy-special-id', ['special_ware_id' => $number->id])->assertStatus(409);

        $this->assertSame($balance, $this->coinBalance($user->id));
        $this->assertSame(30, (int) DB::table('f_special_id__numbers')->where('id', $number->id)->value('days'), 'a second purchase adds no days');
    }

    public function test_the_panels_gift_of_a_special_id_lands_unopened_with_the_numbers_own_days(): void
    {
        $this->needsFeature('SpecialId');
        $user = $this->recipient();
        $number = $this->number(30);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->panelAdmin(), 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->post('/admin/uid_dedicate/gift', ['user' => (string) $user->id, 'value' => $number->value]);

        $row = DB::table('f_special_id__numbers')->where('id', $number->id)->first();
        $this->assertSame($user->id, (int) $row->holder_user_id);
        $this->assertSame(30, (int) $row->days);
        $this->assertNull($row->started_at, 'the clock starts at the first wear');
        $this->assertNull(DB::table('user_special_ids')->where('user_id', $user->id)->value('value'));
    }

    // ------------------------------------------------ 4. admin types the days

    public function test_the_panel_takes_the_typed_days_or_the_products_and_nothing_else(): void
    {
        $this->needsFeature('Mall');
        $admin = $this->panelAdmin();
        $ware = $this->frame(30);

        foreach (['0', '-5', 'abc', '7.5'] as $broken) {
            $user = $this->recipient();
            $toast = $this->press($admin, \Modules\Mall\Admin\Actions\WareDedicateAction::class, ['id' => $ware->id, 'days' => $broken, 'user_id' => $user->id]);
            $this->assertSame('error', $toast->json('toastr.type'), "days={$broken} must be refused, not replaced");
            $this->assertCount(0, $this->packs($user->id, $ware->id));
        }

        foreach ([['', 30], ['400', 400], ['3650', 3650], ['1', 1]] as [$typed, $expected]) {
            $user = $this->recipient();
            $toast = $this->press($admin, \Modules\Mall\Admin\Actions\WareDedicateAction::class, ['id' => $ware->id, 'days' => $typed, 'user_id' => $user->id]);
            $this->assertSame('success', $toast->json('toastr.type'), "days='{$typed}'");
            $this->assertSame($expected, (int) $this->packs($user->id, $ware->id)->first()->days);
        }
    }

    public function test_the_rule_behind_the_grant_screens_judges_typed_days_by_value(): void
    {
        foreach (['0', '00', '-5', 'abc', '7.5', 0, -1, 7.5] as $broken) {
            try {
                \App\Support\DayCount::adminDays($broken, 30);
                $this->fail('typed ' . json_encode($broken) . ' was accepted');
            } catch (InvalidDurationException $e) {
                $this->assertTrue(true);
            }
        }

        $this->assertSame(30, \App\Support\DayCount::adminDays('', 30));
        $this->assertSame(30, \App\Support\DayCount::adminDays(null, 30));
        $this->assertSame(30, \App\Support\DayCount::adminDays('  ', 30));
        $this->assertSame(1, \App\Support\DayCount::adminDays('1', 30));
        $this->assertSame(3650, \App\Support\DayCount::adminDays(3650, null));

        $this->expectException(InvalidDurationException::class);
        \App\Support\DayCount::adminDays('', null); // blank, and the product has nothing to fall back on
    }

    public function test_the_panel_refuses_a_blank_days_for_a_product_with_no_duration(): void
    {
        $this->needsFeature('Mall');
        $user = $this->recipient();
        $legacy = $this->frame(0);

        $toast = $this->press($this->panelAdmin(), \Modules\Mall\Admin\Actions\WareDedicateAction::class, ['id' => $legacy->id, 'days' => '', 'user_id' => $user->id]);

        $this->assertSame('error', $toast->json('toastr.type'));
        $this->assertCount(0, $this->packs($user->id, $legacy->id));
    }

    public function test_the_vip_panel_gateway_refuses_an_array_id_and_the_action_itself_never_dies_on_one(): void
    {
        $admin = $this->panelAdmin();
        $vip = $this->vip(30);
        $user = $this->recipient();

        // 1. through the HTTP gate: id[]=1 is refused before the action runs (HandleActionPolicy::allScalar)
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_handle_action_', ['_action' => 'Modules_Vip_Admin_Actions_VipDedicateAction', 'id' => [$vip->id], 'days' => '', 'user_uid' => (string) $user->uid])
            ->assertStatus(403);

        // 2. the action on its own (a second caller, a future gate change): an array id is a clean error, never a TypeError
        $this->actingAs($admin, 'admin');
        foreach ([[$vip->id], [$vip->id, $vip->id + 1], ['x' => $vip->id]] as $shape) {
            $res = (new \Modules\Vip\Admin\Actions\VipDedicateAction())->handle(\Illuminate\Http\Request::create('/', 'POST', ['id' => $shape, 'days' => '', 'user_uid' => (string) $user->uid]));
            $toast = $res->send()->getData(true)['toastr'] ?? [];
            $this->assertSame('error', $toast['type'] ?? null);
            $this->assertSame('VIP not found', $toast['content'] ?? null, 'the id is refused as an id, not by whatever the collection happened to throw');
        }
        $this->assertSame(0, DB::table('users_vips')->where('user_id', $user->id)->count());

        $toast = $this->press($admin, \Modules\Vip\Admin\Actions\VipDedicateAction::class, ['id' => (string) $vip->id, 'days' => '', 'user_uid' => (string) $user->uid]);
        $this->assertSame('success', $toast->json('toastr.type'));
    }

    public function test_the_vip_privileges_page_takes_an_ovip_id_that_is_a_whole_number_only(): void
    {
        $admin = $this->panelAdmin();
        $vip = $this->vip(30);
        $this->app['auth']->forgetGuards();

        $this->actingAs($admin, 'admin')->get('/admin/ovip-gift/' . $vip->id . '?ovip_id[]=' . $vip->id)->assertStatus(200);
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')->get('/admin/ovip-gift/' . $vip->id . '?ovip_id=' . $vip->id)->assertStatus(200);
    }

    public function test_the_vip_panel_takes_typed_days_or_the_vips_own_and_nothing_else(): void
    {
        $admin = $this->panelAdmin();
        $vip = $this->vip(30);

        foreach (['0', '-1', 'abc'] as $broken) {
            $user = $this->recipient();
            $toast = $this->press($admin, \Modules\Vip\Admin\Actions\VipDedicateAction::class, ['id' => $vip->id, 'days' => $broken, 'user_uid' => (string) $user->uid]);
            $this->assertSame('error', $toast->json('toastr.type'), "days={$broken}");
            $this->assertSame(0, DB::table('users_vips')->where('user_id', $user->id)->count());
        }

        foreach ([['', 30], ['90', 90]] as [$typed, $expected]) {
            $user = $this->recipient();
            $toast = $this->press($admin, \Modules\Vip\Admin\Actions\VipDedicateAction::class, ['id' => $vip->id, 'days' => $typed, 'user_uid' => (string) $user->uid]);
            $this->assertSame('success', $toast->json('toastr.type'), "days='{$typed}'");
            $this->assertSame($expected, (int) DB::table('users_vips')->where('user_id', $user->id)->value('days'));
        }
    }

    public function test_a_long_special_id_duration_is_saved_as_typed(): void
    {
        $this->needsFeature('SpecialId');
        $admin = $this->panelAdmin();
        $value = 'QA732' . random_int(1000, 9999);
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')->post('/admin/special-wares', $this->formFields($value, '255'))
            ->assertSessionHasNoErrors();

        // the SpecialId form takes 1..255 days (its own rule): the longest it takes is stored as typed, not clamped
        $this->assertSame(255, (int) DB::table('f_special_id__numbers')->where('value', $value)->value('days'));
    }

    public function test_a_long_vip_level_duration_is_saved_as_typed(): void
    {
        $ok = OVip::create(['name' => 'QA-732-LONG', 'level' => 202, 'price' => 100, 'expire' => 3651, 'img' => 'x.png']);
        $this->assertSame(3651, (int) $ok->fresh()->expire);
        $this->assertSame(3651, (int) DB::table('o_vips')->where('id', $ok->id)->value('expire'));
    }

    // ------------------------------------------------ 5. VIP: always a duration

    public function test_a_vip_level_cannot_be_saved_without_a_duration(): void
    {
        foreach ([0, null, -1] as $broken) {
            try {
                OVip::create(['name' => 'QA-425-BAD', 'level' => 200, 'price' => 100, 'expire' => $broken, 'img' => 'x.png']);
                $this->fail('a VIP level with expire=' . json_encode($broken) . ' was saved');
            } catch (InvalidDurationException $e) {
                $this->assertTrue(true);
            }
        }

        $ok = OVip::create(['name' => 'QA-425-OK', 'level' => 201, 'price' => 100, 'expire' => 30, 'img' => 'x.png']);
        $this->assertSame(30, (int) $ok->fresh()->expire);
    }

    public function test_a_vip_with_no_duration_is_not_sold_and_not_gifted_and_the_balance_stays(): void
    {
        $legacy = $this->vip(0); // the shape a row written before the guard can still have

        foreach ([['/api/vips/buyVip', ['type' => 0]], ['/api/vips/buyVip', ['type' => 1]]] as [$url, $extra]) {
            $buyer = $this->user();
            $friend = $this->user(['phone' => '0100' . random_int(1000000, 9999999)]);
            Sanctum::actingAs($buyer);
            $payload = ['vip_id' => $legacy->id, 'qty' => 1] + $extra;
            if (($extra['type'] ?? 0) == 1) {
                $payload['to_user_id'] = $friend->id;
            }

            $this->postJson($url, $payload)->assertStatus(405);

            $this->assertSame(self::START, $this->coinBalance($buyer->id), "{$url}: nothing charged");
            $this->assertSame(0, DB::table('users_vips')->where('user_id', $buyer->id)->count());
        }
    }

    public function test_creating_a_vip_for_a_user_needs_a_duration_on_every_path(): void
    {
        $user = $this->user();
        $vip = $this->vip(30);

        foreach ([0, null, -4] as $broken) {
            $this->assertFalse(VipCommon::createUserVip($vip, $user, (int) $broken, null, '', 1, 0, 0, 'qa'), 'days=' . json_encode($broken));
        }
        $this->assertSame(0, DB::table('users_vips')->where('user_id', $user->id)->count());

        $this->assertTrue(VipCommon::createUserVip($vip, $user, 30, null, '', 1, 0, 0, 'qa', sendNotification: 0));
        $this->assertSame(1, DB::table('users_vips')->where('user_id', $user->id)->count());
    }

    public function test_a_vip_reward_takes_the_rewards_days_or_the_levels_and_never_forever(): void
    {
        $user = $this->user();
        $vip = $this->vip(30);

        $this->assertTrue(app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, $vip, 0, null, 'qa', null, 0));
        $this->assertTrue(app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, $vip, null, null, 'qa', null, 0));
        $this->assertTrue(app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, $vip, 7, null, 'qa', null, 0));
        $this->assertTrue(app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, $vip, 99999, null, 'qa', null, 0));

        $this->assertSame([30, 30, 7, 30], DB::table('users_vips')->where('user_id', $user->id)->orderBy('id')->pluck('days')->map(fn ($d) => (int) $d)->all());

        $bad = $this->vip(0);
        $this->assertFalse(app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, $bad, 0, null, 'qa', null, 0));
        $this->assertSame(0, DB::table('users_vips')->where('user_id', $user->id)->where('vip_id', $bad->id)->count());
    }

    public function test_host_level_does_not_announce_a_vip_it_skipped(): void
    {
        $user = $this->user(['coin_balance' => 0]);
        $good = $this->vip(30);
        $bad = $this->vip(0);
        $messages = fn () => DB::table('official_messages')->where('user_id', $user->id)->count();

        (new HostLevelService)->assignReward($user->fresh(), collect([new \Modules\HostLevel\Entities\HostLevelReward(['type' => 'vip', 'target' => $good->id, 'expire' => 0])]));
        $withGood = $messages();
        $this->assertGreaterThan(0, $withGood, 'control: a real VIP is announced');

        (new HostLevelService)->assignReward($user->fresh(), collect([new \Modules\HostLevel\Entities\HostLevelReward(['type' => 'vip', 'target' => $bad->id, 'expire' => 0])]));
        $this->assertSame($withGood, $messages());
    }

    // ------------------------------------------------ 6. CP couple card (type 100)

    private function seatsCard(?int $days): Ware
    {
        // Mall 2.1.114: the price the couples feature passes is the price of the ONE card the store offers a buyer (the first card of 6 couple slots), so the card of the test must be that one
        DB::table('wares')->where('type', 100)->where('get_type', 100)->where('num', 6)->delete();
        $id = (int) DB::table('wares')->insertGetId([
            'name' => 'QA-425-COUPLE', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 100, 'get_type' => 100,
            'price' => 50, 'expire' => $days, 'num' => 6, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Ware::findOrFail($id);
    }

    public function test_the_couple_card_lasts_as_long_as_its_product_says(): void
    {
        $this->needsFeature('CP');
        foreach ([45, 12] as $days) {
            $buyer = $this->user();
            Sanctum::actingAs($buyer);
            $card = $this->seatsCard($days);

            $this->postJson('/api/buy-sets', ['ware_id' => $card->id])->assertJson(['success' => true]);

            $pack = $this->packs($buyer->id, $card->id)->first();
            $this->assertSame($days, (int) $pack->days);
            $this->assertEqualsWithDelta($days, ((int) $pack->expire - time()) / 86400, 0.01, "{$days}-day card, not a fixed 30");
            // the couples feature's own price (its setting), not the product's: Mall 2.1.111
            $this->assertSame(self::START - \Modules\CP\Support\CpSettings::seatPrice(), $this->coinBalance($buyer->id));
        }
    }

    public function test_a_couple_card_with_no_duration_is_not_sold_and_cannot_be_saved(): void
    {
        $buyer = $this->user();
        Sanctum::actingAs($buyer);
        $legacy = $this->seatsCard(0);

        $this->postJson('/api/buy-sets', ['ware_id' => $legacy->id])->assertJson(['success' => false]);

        $this->assertCount(0, $this->packs($buyer->id, $legacy->id));
        $this->assertSame(self::START, $this->coinBalance($buyer->id));

        $this->expectException(InvalidDurationException::class);
        Ware::create(['get_type' => 100, 'type' => 100, 'name' => 'QA-425-NEWCARD', 'price' => 5, 'enable' => 1, 'expire' => 0]);
    }

    public function test_the_product_form_asks_for_a_duration_for_a_couple_card_too(): void
    {
        $this->needsFeature('Mall');
        $admin = $this->panelAdmin();

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')
            ->post('/admin/wares', ['type' => 100, 'get_type' => 4, 'name' => 'QA-425-CARD', 'price' => 10, 'expire' => '0', 'show_img' => UploadedFile::fake()->image('c.png', 10, 10)])
            ->assertSessionHasErrors('expire');

        $this->assertSame(0, DB::table('wares')->where('name', 'QA-425-CARD')->count());
    }
}
