<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use App\Domain\Services\HomeService;
use App\Helpers\UserCommon;
use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Modules\Vip\Support\Privileges\NullPrivilegeSwitches;
use Modules\Vip\Support\Privileges\PrivilegeSwitches;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;
use Modules\Vip\Services\EloquentPrivilegeSwitches;
use Tests\TestCase;

/**
 * #1309 phase 1: the user's own ON/OFF choice of a switchable privilege is recorded per user and type (user_privilege_switches), next to
 * the packs' is_used, which stays authoritative: nothing reads the table yet, so no answer changes. Only the user's own button writes it;
 * the VIP main button flipping its items with the VIP does not.
 */
final class PrivilegeSwitchesTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use \Modules\Vip\Tests\Support\RequiresTheStore;

    /** the store's tests: skipped by name where the store is not installed; the rest run on the VIP alone */
    protected array $storeTests = [
        'test_the_choice_is_what_the_gate_answers_from_phase_2_the_owners_reversal_of_phase_1',
        'test_the_hide_buttons_record_the_users_choice_next_to_the_pack',
        'test_the_pack_service_path_records_it_too',
    ];

    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /** a user with a started VIP whose level carries a ware and a privilege of $type; the pack of that type is written by the activation */
    private function holder(int $type = 13): User
    {
        $taken = array_merge(DB::table('wares')->pluck('level')->all(), DB::table('o_vips')->pluck('level')->all());
        $level = array_values(array_diff(range(40, 120), array_map('intval', $taken)))[0];
        $vipId = DB::table('o_vips')->insertGetId(['level' => $level, 'name' => 'ps-vip', 'price' => 1, 'expire' => 30, 'img' => 'x.png', 'created_at' => now(), 'updated_at' => now()]);
        $pid = DB::table('vip_privileges')->insertGetId(['name' => "ps-{$type}", 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('vip_prev')->insert(['o_vip_id' => $vipId, 'o_vip_privilege_id' => $pid]);
        Ware::create(['type' => $type, 'get_type' => 1, 'level' => $level, 'name' => "ps-ware-{$type}", 'price' => 1, 'expire' => 5, 'enable' => 1, 'show_img' => 'x.png', 'is_active_for_vip' => 1]);
        $user = User::factory()->create();
        $this->assertTrue(app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, OVip::findOrFail($vipId), 7, null, 'ps-test', 1));
        $userVip = UserVip::where('user_id', $user->id)->firstOrFail();
        VipCommon::handleVipActivation($userVip);
        DB::table('users_vips')->where('id', $userVip->id)->update(['expire' => now()->addDays(7)->timestamp]);
        Cache::flush();

        return $user->fresh();
    }

    private function row(User $user, int $type): ?object
    {
        return DB::table('user_privilege_switches')->where('user_id', $user->id)->where('type', $type)->first();
    }

    public function test_the_null_port_records_nothing_and_everything_is_on(): void
    {
        $null = new NullPrivilegeSwitches();
        $null->set(5, 13, false);

        $this->assertTrue($null->isOn(5, 13));
    }

    public function test_the_vip_feature_binds_the_real_port(): void
    {
        $this->assertInstanceOf(EloquentPrivilegeSwitches::class, app(PrivilegeSwitches::class));
    }

    public function test_absent_means_on_and_a_choice_is_one_row_per_user_and_type(): void
    {
        $port = new EloquentPrivilegeSwitches();
        $a = User::factory()->create();
        $b = User::factory()->create();

        $this->assertTrue($port->isOn($a->id, 13), 'never chose: ON');

        $port->set($a->id, 13, false);
        $port->set($a->id, 13, false);
        $this->assertFalse($port->isOn($a->id, 13));
        $this->assertSame(1, DB::table('user_privilege_switches')->where('user_id', $a->id)->where('type', 13)->count(), 'the same answer twice is one row');
        $this->assertTrue($port->isOn($a->id, 19), 'another type is untouched');
        $this->assertTrue($port->isOn($b->id, 13), 'another user is untouched');

        $port->set($a->id, 13, true);
        $this->assertTrue($port->isOn($a->id, 13), 'back ON');
        $this->assertSame(1, DB::table('user_privilege_switches')->where('user_id', $a->id)->where('type', 13)->count());
    }


    public function test_a_missing_table_never_fails_the_users_tap_in_phase_1(): void
    {
        $logged = null;
        \Illuminate\Support\Facades\Log::shouldReceive('error')->once()->andReturnUsing(function ($m) use (&$logged) { $logged = $m; });
        // DDL commits the open test transaction: nothing is written before it, and the table is put back in finally
        DB::statement('RENAME TABLE user_privilege_switches TO user_privilege_switches_gone');
        try {
            app(EloquentPrivilegeSwitches::class)->set(999999991, 17, false);
        } finally {
            DB::statement('RENAME TABLE user_privilege_switches_gone TO user_privilege_switches');
        }

        $this->assertNotNull($logged, 'logged, not thrown');
    }

    public function test_the_choice_is_what_the_gate_answers_from_phase_2_the_owners_reversal_of_phase_1(): void
    {
        $user = $this->holder(13);
        $gate = \Modules\Vip\Services\PrivilegeGate::make();
        $before = $gate->has($user, 13);

        app(PrivilegeSwitches::class)->set((int) $user->id, 13, false);
        $gate->forget();

        $this->assertTrue($before);
        $this->assertFalse($gate->has($user, 13), 'phase 2 (#1309): the owner decided the button must really work, so the hide button turns the answer off');
    }
}
