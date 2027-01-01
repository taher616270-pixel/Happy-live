<?php

namespace Modules\Vip\Tests\Feature\WithStore\Regression;

use App\Models\Admin;
use App\Models\User;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Mall\Admin\Actions\DedicateAction;
use Modules\Mall\Admin\Actions\WareDedicateAction;
use Modules\Mall\Models\Pack;
use Modules\Mall\Models\Ware;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The VIP side of the admin item gift (#465): an item the user holds as a VIP's item (packs.vip_user_id) is not "the pack the user
 * holds": the gift is its own pack, and a permanent VIP item does not make the tool refuse.
 */
class AdminItemGrantsVipPacksTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    protected array $needsFeatures = ['Profile'];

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

    #[DataProvider('tools')]
    public function test_a_gift_of_an_item_the_user_holds_as_a_vips_item_is_a_separate_pack(string $tool): void
    {
        $user = $this->user();
        $ware = $this->ware();
        $vipId = DB::table('users_vips')->insertGetId(['user_id' => $user->id, 'vip_id' => 1, 'level' => 1, 'expire' => null, 'is_used' => 0, 'using' => 0, 'num_used' => 0, 'days' => 30, 'qty' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $vipPack = DB::table('packs')->insertGetId(['user_id' => $user->id, 'type' => 4, 'get_type' => 1, 'target_id' => $ware->id, 'num' => 1, 'days' => 30, 'expire' => null, 'is_used' => 0, 'using' => 0, 'vip_user_id' => $vipId, 'created_at' => now(), 'updated_at' => now()]);

        $answer = $this->give($tool, $user, $ware, 7);

        $this->assertSame('success', $answer['toastr']['type'] ?? null, json_encode($answer));
        $vip = DB::table('packs')->where('id', $vipPack)->first();
        $this->assertSame(30, (int) $vip->days, 'the VIP item did not take the gift days');
        $this->assertSame(1, (int) $vip->num);
        $this->assertNull($vip->expire);
        $own = Pack::query()->where('user_id', $user->id)->where('target_id', $ware->id)->whereNull('vip_user_id')->get();
        $this->assertCount(1, $own, 'the gift is its own pack');
        $this->assertSame(7, (int) $own[0]->days);
    }

    #[DataProvider('tools')]
    public function test_a_permanent_vip_item_does_not_make_the_admin_gift_refuse(string $tool): void
    {
        $user = $this->user();
        $ware = $this->ware();
        $vipId = DB::table('users_vips')->insertGetId(['user_id' => $user->id, 'vip_id' => 1, 'level' => 1, 'expire' => 0, 'is_used' => 1, 'using' => 1, 'num_used' => 1, 'days' => 30, 'qty' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('packs')->insert(['user_id' => $user->id, 'type' => 4, 'get_type' => 1, 'target_id' => $ware->id, 'num' => 1, 'days' => 30, 'expire' => 0, 'is_used' => 1, 'using' => 1, 'vip_user_id' => $vipId, 'created_at' => now(), 'updated_at' => now()]);

        $answer = $this->give($tool, $user, $ware, 7);

        $this->assertSame('success', $answer['toastr']['type'] ?? null, 'the VIP row is not "the pack the user holds": ' . json_encode($answer));
        $this->assertCount(1, Pack::query()->where('user_id', $user->id)->where('target_id', $ware->id)->whereNull('vip_user_id')->get());
    }
}
