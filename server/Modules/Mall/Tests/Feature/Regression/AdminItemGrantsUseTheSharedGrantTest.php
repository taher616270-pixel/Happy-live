<?php

namespace Modules\Mall\Tests\Feature\Regression;

use Modules\Mall\Admin\Actions\DedicateAction;
use Modules\Mall\Admin\Actions\WareDedicateAction;
use App\Models\Admin;
use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The admin tools that give a user an item (WareDedicateAction, DedicateAction) wrote Pack::create themselves: no lock, and
 * a NEW row for an item the user already held (the second press of the button, or a second gift). They go through the
 * one writer now (UserCommon::addWareToUser, #465): a pack the user holds is extended, under lock, and what is the tool's
 * own (who gave it, the types that open at once, the notification) is unchanged.
 */
class AdminItemGrantsUseTheSharedGrantTest extends TestCase
{
    use \Modules\Mall\Tests\Support\RequiresFeatures;

    protected array $needsFeatures = ['Profile'];

    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Queue::fake();

        $id = DB::table('admin_users')->insertGetId(['email' => 'qaadm-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QAADM', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()] + (\Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => 0] : []));
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->admin = Admin::findOrFail($id);
        $this->app['auth']->forgetGuards();
        session()->flush();
        Auth::shouldUse('admin');
        AdminFacade::guard()->login($this->admin);
    }

    private function user(): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'QAADMUSER', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    private function ware(int $type = 4, int $days = 30): Ware
    {
        $id = DB::table('wares')->insertGetId(['name' => 'QA-ADM-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 100, 'expire' => $days, 'num' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return Ware::findOrFail($id);
    }

    private function packs(User $user, Ware $ware)
    {
        return Pack::query()->where('user_id', $user->id)->where('target_id', $ware->id)->get();
    }

    /** @return array<string, array{0: string}> */
    public static function tools(): array
    {
        return ['WareDedicateAction' => ['ware'], 'DedicateAction (row action)' => ['row']];
    }

    private function give(string $tool, User $user, Ware $ware, ?int $days)
    {
        $who = $tool === 'row' ? ['user_id' => $user->id] : ['user_uid' => (string) \App\Support\Identity\UserNumber::of($user)];
        $input = ['id' => $ware->id] + $who + ($days === null ? [] : ['days' => $days]);
        $request = Request::create('/admin/_handle_action_', 'POST', $input);
        $this->app->instance('request', $request);

        $result = $tool === 'row'
            ? (new DedicateAction())->handle($ware, $request)
            : (new WareDedicateAction())->handle($request);

        return $result->send()->getData(true);
    }

    public function test_the_admin_gifts_an_item_with_no_wallet_and_it_lands_in_the_bag_with_the_admin_named(): void
    {
        \App\Support\FeatureCalls::flush();
        $user = $this->user();
        $ware = $this->ware();

        $answer = $this->give('ware', $user, $ware, 5);

        $this->assertTrue($answer['status'] ?? false, json_encode($answer));
        $pack = $this->packs($user, $ware)->sole();
        $this->assertSame($this->admin->id, (int) $pack->dash_user_id);
        $this->assertSame('wares-dash-dedicate', $pack->receive_type);
        $this->assertSame(0, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
    }

    /** @dataProvider tools */
    public function test_a_gift_on_a_running_pack_extends_it(string $tool): void
    {
        $user = $this->user();
        $ware = $this->ware();
        $end = time() + 10 * 86400;
        $packId = DB::table('packs')->insertGetId(['user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'days' => 30, 'expire' => $end, 'is_used' => 1, 'using' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $answer = $this->give($tool, $user, $ware, 7);

        $this->assertSame('success', $answer['toastr']['type'] ?? null, json_encode($answer));
        $this->assertCount(1, $this->packs($user, $ware));
        $this->assertSame($end + 7 * 86400, (int) Pack::find($packId)->expire);
        $this->assertSame(2, (int) Pack::find($packId)->num);
    }

    /** @dataProvider tools */
    public function test_pressing_dedicate_twice_is_one_pack_with_both_gifts(string $tool): void
    {
        $user = $this->user();
        $ware = $this->ware();

        $this->give($tool, $user, $ware, 5);
        $this->give($tool, $user, $ware, 5);

        $packs = $this->packs($user, $ware);
        $this->assertCount(1, $packs, 'a second press wrote a second pack row');
        $this->assertSame(2, (int) $packs->first()->num);
    }

    /** @dataProvider tools */
    public function test_a_permanent_pack_is_refused_and_untouched(string $tool): void
    {
        $user = $this->user();
        $ware = $this->ware();
        $packId = DB::table('packs')->insertGetId(['user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'days' => 0, 'expire' => 0, 'is_used' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $answer = $this->give($tool, $user, $ware, 5);

        $this->assertSame('error', $answer['toastr']['type'] ?? null, 'a permanent item was "given" again');
        $this->assertCount(1, $this->packs($user, $ware));
        $this->assertSame(0, (int) Pack::find($packId)->expire);
    }

    public function test_the_ware_tool_still_records_who_gave_it_and_starts_the_clock_at_first_use(): void
    {
        $user = $this->user();
        $plain = $this->ware(4);

        $this->give('ware', $user, $plain, 5);

        $plainPack = $this->packs($user, $plain)->first();
        $this->assertSame($this->admin->id, (int) $plainPack->dash_user_id);
        $this->assertSame('wares-dash-dedicate', $plainPack->receive_type);
        $this->assertSame(0, (int) $plainPack->is_used);
        $this->assertNull($plainPack->expire, 'an item that does not open at once starts its clock on first use');
        $this->assertSame(5, (int) $plainPack->days);
    }

    public function test_the_row_tool_still_starts_the_clock_at_once_and_says_so(): void
    {
        $user = $this->user();
        $ware = $this->ware();

        $this->give('row', $user, $ware, 5);

        $pack = $this->packs($user, $ware)->first();
        $this->assertEqualsWithDelta(time() + 5 * 86400, (int) $pack->expire, 5);
        $this->assertSame('dash-dedicate', $pack->receive_type);
        $this->assertSame(5, (int) $pack->days);
    }

    // ---- the $packAttributes whitelist (Mariam's forged-keys case) and opening an unopened pack on extension

    public function test_pack_attributes_outside_the_four_allowed_keys_never_reach_the_row(): void
    {
        $user = $this->user();
        $victim = $this->user();
        $ware = $this->ware();

        $granted = app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 30, null, 'qa', 0, [
            'user_id' => $victim->id, 'days' => 9999, 'type' => 99, 'target_id' => 1, 'num' => 500, 'price' => 1, 'price_item' => 1,
            'sender_id' => $victim->id, 'get_type' => 77, 'receive_type' => 'forged', 'use_num' => 9, 'is_read' => 0,
            'deleted_at' => now(), 'id' => 987654321, 'senderable_id' => 5, 'coins' => 5,
            'is_used' => 1, 'using' => 1, 'dash_user_id' => 42,
        ]);

        $this->assertTrue($granted);
        $rows = Pack::withTrashed()->where('target_id', $ware->id)->get();
        $this->assertCount(1, $rows);
        $p = $rows->first();
        $this->assertSame((int) $user->id, (int) $p->user_id);
        $this->assertSame(30, (int) $p->days);
        $this->assertSame(1, (int) $p->num);
        $this->assertSame(4, (int) $p->type);
        $this->assertSame(4, (int) $p->get_type);
        $this->assertSame('qa', $p->receive_type);
        $this->assertSame(1, (int) $p->use_num, 'the forged use_num 9 never lands; 1 is the first wear of the item the grant opens (WearService, #607), as the bag always set it');
        $this->assertNull($p->deleted_at);
        $this->assertNotSame(987654321, (int) $p->id);
        // the four allowed ones did land
        $this->assertSame(1, (int) $p->is_used);
        $this->assertSame(42, (int) $p->dash_user_id);
        $this->assertSame(0, Pack::where('user_id', $victim->id)->count());
    }

    public function test_attributes_never_touch_a_running_pack_the_grant_extends(): void
    {
        $user = $this->user();
        $ware = $this->ware();
        $end = time() + 10 * 86400;
        $packId = DB::table('packs')->insertGetId(['user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'days' => 30, 'expire' => $end, 'is_used' => 1, 'using' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 7, null, 'qa', 0, ['expire' => time() + 99999999, 'is_used' => 1, 'using' => 1, 'dash_user_id' => 7]));

        $p = Pack::find($packId);
        $this->assertSame($end + 7 * 86400, (int) $p->expire, 'the forged expire replaced the pack end');
        $this->assertSame(0, (int) $p->using);
        $this->assertNull($p->dash_user_id, 'a gift cannot rewrite who gave an existing pack');
    }

    public function test_an_unopened_pack_extended_without_the_open_request_stays_unopened_and_unattributed(): void
    {
        $user = $this->user();
        $ware = $this->ware();
        $packId = DB::table('packs')->insertGetId(['user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'days' => 30, 'expire' => null, 'is_used' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 7, null, 'qa', 0, ['using' => 1, 'dash_user_id' => 7]));

        $p = Pack::find($packId);
        $this->assertSame(37, (int) $p->days);
        $this->assertNull($p->expire);
        $this->assertSame(0, (int) $p->is_used);
        $this->assertNull($p->dash_user_id);
    }

    public function test_a_privilege_type_is_not_a_store_kind_so_the_tool_leaves_its_pack_alone(): void
    {
        $user = $this->user();
        $frame = $this->ware(8);
        $packId = DB::table('packs')->insertGetId(['user_id' => $user->id, 'type' => 8, 'get_type' => 4, 'target_id' => $frame->id, 'num' => 1, 'days' => 30, 'expire' => null, 'is_used' => 0, 'using' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $answer = $this->give('ware', $user, $frame, 5);

        $this->assertSame('error', $answer['toastr']['type'] ?? null, json_encode($answer));
        $p = Pack::find($packId);
        $this->assertSame(30, (int) $p->days);
        $this->assertSame(1, (int) $p->num);
        $this->assertNull($p->expire);
    }

    public function test_an_unopened_pack_of_a_type_that_does_not_open_at_once_stays_unopened(): void
    {
        $user = $this->user();
        $ware = $this->ware(4);
        $packId = DB::table('packs')->insertGetId(['user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'days' => 30, 'expire' => null, 'is_used' => 0, 'using' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->give('ware', $user, $ware, 5);

        $p = Pack::find($packId);
        $this->assertSame(35, (int) $p->days);
        $this->assertNull($p->expire);
        $this->assertSame(0, (int) $p->is_used);
    }

    /** Mariam's case: only "is_used = 1 AND an expire" asks to open; every other shape leaves a held unopened pack unopened. */
    public function test_attributes_that_do_not_ask_to_open_never_touch_a_held_unopened_pack(): void
    {
        $shapes = [
            'expire alone' => ['expire' => time() + 99999999, 'dash_user_id' => 7],
            'is_used alone, no expire' => ['is_used' => 1, 'dash_user_id' => 7],
            'is_used 0 with an expire' => ['is_used' => 0, 'expire' => time() + 86400],
            'is_used 2 with an expire' => ['is_used' => 2, 'expire' => time() + 86400],
        ];

        foreach ($shapes as $label => $attributes) {
            $user = $this->user();
            $ware = $this->ware();
            $packId = DB::table('packs')->insertGetId(['user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'days' => 30, 'expire' => null, 'is_used' => 0, 'using' => 0, 'created_at' => now(), 'updated_at' => now()]);

            $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 7, null, 'qa', 0, $attributes), $label);

            $p = Pack::find($packId);
            $this->assertSame(37, (int) $p->days, $label);
            $this->assertNull($p->expire, "{$label}: the pack was opened");
            $this->assertSame(0, (int) $p->is_used, $label);
            $this->assertNull($p->dash_user_id, $label);
            $this->assertSame(2, (int) $p->num, $label);
        }
    }

    public function test_a_plain_reward_never_opens_an_unopened_pack(): void
    {
        $user = $this->user();
        $ware = $this->ware();
        $packId = DB::table('packs')->insertGetId(['user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'days' => 30, 'expire' => null, 'is_used' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 30, null, 'reward', 0));

        $p = Pack::find($packId);
        $this->assertSame(60, (int) $p->days);
        $this->assertNull($p->expire);
        $this->assertSame(0, (int) $p->is_used);
    }

    /** @dataProvider tools */
    public function test_neither_admin_tool_gives_a_kind_the_store_does_not_offer(string $tool): void
    {
        $user = $this->user();
        $ware = $this->ware(99);

        $answer = $this->give($tool, $user, $ware, 5);

        $this->assertSame('error', $answer['toastr']['type'] ?? null, 'a kind outside the store was given');
        $this->assertCount(0, $this->packs($user, $ware));

        $own = $this->ware(4);
        $this->assertTrue($this->give($tool, $user, $own, 5)['status'] ?? false, 'a kind the store offers is still given');
    }

    /** @dataProvider tools */
    public function test_neither_admin_tool_gives_a_prize_only_or_vip_owned_product_stopped_or_not(string $tool): void
    {
        $user = $this->user();
        foreach ([['get_type' => 1], ['get_type' => 2], ['enable' => 0, 'get_type' => 1], ['enable' => 0, 'get_type' => 2]] as $changes) {
            $ware = $this->ware();
            DB::table('wares')->where('id', $ware->id)->update($changes);

            $answer = $this->give($tool, $user, $ware->fresh(), 5);

            $this->assertSame('error', $answer['toastr']['type'] ?? null, $tool . ' ' . json_encode($changes) . ' was given');
            $this->assertCount(0, $this->packs($user, $ware), $tool . ' ' . json_encode($changes) . ' reached the bag');
        }
    }

    public function test_the_ware_tool_gives_only_a_product_the_store_sells_or_a_prize_of_it(): void
    {
        $user = $this->user();
        foreach ([['get_type' => 1], ['get_type' => 2]] as $changes) {
            $ware = $this->ware();
            DB::table('wares')->where('id', $ware->id)->update($changes);

            $answer = $this->give('ware', $user, $ware->fresh(), 5);

            $this->assertSame('error', $answer['toastr']['type'] ?? null, json_encode($changes) . ' was given');
            $this->assertCount(0, $this->packs($user, $ware), json_encode($changes) . ' reached the bag');
        }
    }
}
