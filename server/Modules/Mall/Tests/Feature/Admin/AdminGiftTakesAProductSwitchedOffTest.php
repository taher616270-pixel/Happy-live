<?php

namespace Modules\Mall\Tests\Feature\Admin;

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
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner decision 2026-11-04: the admin's gift tools (WareDedicateAction and the row DedicateAction) take a product that is switched off the way a
 * prize does (switching off hides it from buyers, not from the admin's gift); a deleted product is refused; a prize-only or VIP-owned product and a
 * kind the store does not offer stay refused. The store alone: no other feature is needed (the user is found by the number the install uses).
 */
class AdminGiftTakesAProductSwitchedOffTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Queue::fake();

        $id = DB::table('admin_users')->insertGetId(['email' => 'qagsw-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QAGSW', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()] + (\Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => 0] : []));
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->app['auth']->forgetGuards();
        session()->flush();
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::findOrFail($id));
    }

    /** the payload parts as the boot left them */
    private ?array $payloadParts = null;

    protected function tearDown(): void
    {
        if ($this->payloadParts !== null) {
            (new \ReflectionProperty(\App\Support\UserPayload::class, 'parts'))->setValue(null, $this->payloadParts);
        }
        parent::tearDown();
    }

    /** a store with the public number on: the number shown on a name is the uid, which can differ from the id (an add-on gives the part) */
    private function showTheUid(): void
    {
        $this->payloadParts = (new \ReflectionProperty(\App\Support\UserPayload::class, 'parts'))->getValue();
        \App\Support\UserPayload::register('uid', 'profile', fn ($userId) => (string) DB::table('users')->where('id', $userId)->value('uid'));
    }

    private function user(): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'QAGSWUSER', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    private function ware(array $extra = []): Ware
    {
        return Ware::findOrFail(DB::table('wares')->insertGetId($extra + [
            'name' => 'QA-GSW-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => 100, 'expire' => 30, 'num' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]));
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

    private function give(string $tool, User $user, Ware $ware, int $days)
    {
        // the panel gives to the small id (owner 2026-11-05), whatever number the install shows on the name
        $input = ['id' => $ware->id, 'days' => $days] + ($tool === 'row' ? ['user_id' => $user->id] : ['user_uid' => (string) \App\Support\Identity\UserNumber::of($user)]);
        $request = Request::create('/admin/_handle_action_', 'POST', $input);
        $this->app->instance('request', $request);

        $result = $tool === 'row' ? (new DedicateAction())->handle($ware, $request) : (new WareDedicateAction())->handle($request);

        return $result->send()->getData(true);
    }

    /** @dataProvider tools */
    public function test_both_tools_give_a_product_that_is_switched_off_like_one_that_is_on(string $tool): void
    {
        // two people, one product each: the second item of a kind a person already wears is not put on, which is not what is compared here
        [$one, $other] = [$this->user(), $this->user()];
        $on = $this->ware();
        $off = $this->ware(['enable' => 0]);

        $answer = $this->give($tool, $one, $on, 5);
        $this->assertSame('success', $answer['toastr']['type'] ?? null, $tool . ' did not give a product that is on: ' . json_encode($answer));
        $answer = $this->give($tool, $other, $off->fresh(), 5);

        $this->assertSame('success', $answer['toastr']['type'] ?? null, $tool . ' refused a product that is switched off: ' . json_encode($answer));
        $columns = ['type', 'get_type', 'days', 'num', 'is_used', 'receive_type', 'dash_user_id'];
        $this->assertEquals($this->packs($one, $on)->sole()->only($columns), $this->packs($other, $off)->sole()->only($columns), 'the pack of a switched-off product is the pack of one that is on');
    }

    /** @dataProvider tools */
    public function test_the_panel_gives_to_the_small_id_typed_never_to_a_number_shown_on_a_name(string $tool): void
    {
        // owner 2026-11-05: A shows the number 5000 (and has the lower id); the person whose id is 5000 is B. The field is an ID, so 5000 is B.
        $this->showTheUid();
        $a = User::findOrFail(DB::table('users')->insertGetId(['id' => 4000, 'name' => 'QAGSWA', 'uid' => '5000', 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]));
        $b = User::findOrFail(DB::table('users')->insertGetId(['id' => 5000, 'name' => 'QAGSWB', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]));
        $ware = $this->ware();

        $request = Request::create('/admin/_handle_action_', 'POST', ['id' => $ware->id, 'days' => 5] + ($tool === 'row' ? ['user_id' => '5000'] : ['user_uid' => '5000']));
        $this->app->instance('request', $request);
        $answer = ($tool === 'row' ? (new DedicateAction())->handle($ware, $request) : (new WareDedicateAction())->handle($request))->send()->getData(true);

        $this->assertSame('success', $answer['toastr']['type'] ?? null, json_encode($answer));
        // the store's tool (WareDedicateAction) asks for the number people see (tracker 125): 5000 is the number A shows, B only has users.id 5000
        $owner = $tool === 'row' ? $b : $a;
        $other = $tool === 'row' ? $a : $b;
        $this->assertCount(1, $this->packs($owner, $ware), 'the gift reached the person the typed number names');
        $this->assertCount(0, $this->packs($other, $ware), 'the other person got nothing');
    }

    /** @dataProvider tools */
    public function test_the_panel_refuses_an_id_that_is_not_a_whole_id_and_the_old_field(string $tool): void
    {
        $user = $this->user();
        $ware = $this->ware();

        $refused = $tool === 'row'
            ? [['user_id' => 'abc'], ['user_id' => '12abc'], ['user_id' => '0'], ['user_id' => '-1'], ['user_id' => '1.5'], ['user_id' => ''], [], ['user_uid' => (string) $user->uid]]
            : [['user_uid' => 'ab c'], ['user_uid' => 'a-b'], ['user_uid' => str_repeat('9', 21)], ['user_uid' => ''], ['user_uid' => ['1']], [], ['user_id' => (string) $user->id], ['user_uid' => 'NOPE' . random_int(100000, 999999)]];
        foreach ($refused as $typed) {
            $request = Request::create('/admin/_handle_action_', 'POST', ['id' => $ware->id, 'days' => 5] + $typed);
            $this->app->instance('request', $request);
            $answer = ($tool === 'row' ? (new DedicateAction())->handle($ware, $request) : (new WareDedicateAction())->handle($request))->send()->getData(true);
            $this->assertSame('error', $answer['toastr']['type'] ?? null, json_encode($typed) . ' was taken for a person: ' . json_encode($answer));
        }
        $this->assertCount(0, $this->packs($user, $ware));
    }

    /** @dataProvider tools */
    public function test_neither_tool_gives_a_deleted_product(string $tool): void
    {
        $user = $this->user();
        $ware = $this->ware(['enable' => 0]);
        DB::table('wares')->where('id', $ware->id)->delete();

        // $ware is the model the grid held before the delete: the row tool must not trust it
        $answer = $this->give($tool, $user, $ware, 5);

        $this->assertSame('error', $answer['toastr']['type'] ?? null, $tool . ' gave a product that is deleted: ' . json_encode($answer));
        $this->assertSame(__('mall::dashboard.wareNotFound'), $answer['toastr']['content'] ?? null, $tool . ' refused it for another reason than "not found": ' . json_encode($answer));
        $this->assertCount(0, $this->packs($user, $ware), 'a deleted product reached a bag');
    }

    /** @dataProvider tools */
    public function test_a_prize_only_or_vip_owned_product_and_an_unoffered_kind_stay_refused_switched_off_or_not(string $tool): void
    {
        $user = $this->user();
        foreach ([['get_type' => 1], ['get_type' => 2], ['enable' => 0, 'get_type' => 1], ['enable' => 0, 'get_type' => 2], ['type' => 99], ['enable' => 0, 'type' => 99]] as $changes) {
            $ware = $this->ware($changes);

            $answer = $this->give($tool, $user, $ware, 5);

            $this->assertSame('error', $answer['toastr']['type'] ?? null, $tool . ' ' . json_encode($changes) . ' was given');
            $this->assertCount(0, $this->packs($user, $ware), $tool . ' ' . json_encode($changes) . ' reached the bag');
        }
    }
}
