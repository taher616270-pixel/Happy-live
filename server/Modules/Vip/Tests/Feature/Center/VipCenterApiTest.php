<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Center;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Vip\Services\PrivilegeGate;
use Modules\Vip\Support\Privileges\PrivilegeKinds;
use Modules\Vip\Support\VipState;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The VIP center's server side: where a subscription stands (one word), the settings list with a button for EVERY privilege (a thing he wears
 * too, not only a behaviour), the icon every level has, the gift history and the recipient lookup.
 */
final class VipCenterApiTest extends RegressionTestCase
{
    use DatabaseTransactions;
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    private const ITEM_KIND = 77;

    private const SWITCH_KIND = 78;

    private const PLAIN_KIND = 79;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_features')->update(['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        // the kinds this test is about: a thing he wears with a button, a behaviour with a button, a behaviour without one
        PrivilegeKinds::register(self::ITEM_KIND, 'test', ['mode' => 'item', 'user_switch' => true, 'name' => 'Frame QA']);
        PrivilegeKinds::register(self::SWITCH_KIND, 'test', ['mode' => 'switch', 'user_switch' => true, 'name' => 'Hide QA']);
        PrivilegeKinds::register(self::PLAIN_KIND, 'test', ['mode' => 'switch', 'name' => 'Plain QA']);
        PrivilegeKinds::sync();
        PrivilegeGate::make()->forget();
    }

    protected function tearDown(): void
    {
        foreach ([self::ITEM_KIND, self::SWITCH_KIND, self::PLAIN_KIND] as $kind) {
            \App\Admin\Support\PanelSlots::forget(PrivilegeKinds::PLACE, (string) $kind);
        }
        parent::tearDown();
    }

    /** a level; $types = the kinds it carries */
    private function level(int $number, array $types = [], int $price = 1000): int
    {
        $id = (int) DB::table('o_vips')->insertGetId(['name' => "QA-{$number}", 'level' => $number, 'price' => $price, 'expire' => 30, 'img' => 'qa.png', 'created_at' => now(), 'updated_at' => now()]);
        foreach ($types as $type) {
            $pid = (int) DB::table('vip_privileges')->where('type', $type)->value('id');
            DB::table('vip_prev')->insert(['o_vip_id' => $id, 'o_vip_privilege_id' => $pid]);
        }

        return $id;
    }

    private function row(User $user, int $vipId, int $level, array $over = []): int
    {
        return (int) DB::table('users_vips')->insertGetId($over + [
            'user_id' => $user->id, 'vip_id' => $vipId, 'level' => $level, 'type' => 1, 'qty' => 1, 'days' => 30, 'expire' => null,
            'is_used' => 0, 'using' => 0, 'num_used' => 0, 'dash_user_id' => 0, 'receive_type' => 'qa', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function runningUser(int $level = 901, array $types = [self::ITEM_KIND, self::SWITCH_KIND]): User
    {
        $user = $this->makeUser();
        $this->row($user, $this->level($level, $types), $level, ['is_used' => 1, 'using' => 1, 'expire' => now()->addDays(10)->timestamp]);
        PrivilegeGate::make()->forget();

        return $user->fresh();
    }

    private function setting(User $user, int $kind): array
    {
        Sanctum::actingAs($user);

        return collect($this->getJson('/api/vips/settings')->assertOk()->json('data.privileges'))->firstWhere('type', $kind);
    }

    public function test_every_row_of_the_user_list_says_where_it_stands(): void
    {
        $user = $this->makeUser();
        $vip = $this->level(901);
        $now = time();
        $bag = $this->row($user, $vip, 901);
        $active = $this->row($user, $vip, 901, ['is_used' => 1, 'using' => 1, 'expire' => $now + 5 * 86400]);
        $paused = $this->row($user, $vip, 901, ['is_used' => 0, 'using' => 1, 'expire' => $now + 5 * 86400]);
        Sanctum::actingAs($user);

        $rows = collect($this->getJson('/api/vips/user/list')->assertOk()->json('data'))->keyBy('target_id');

        $this->assertSame(VipState::BAG, $rows[$bag]['state']);
        $this->assertNull($rows[$bag]['ends_at'], 'a row that never started has no end: the time starts at the first use');
        $this->assertSame(30, $rows[$bag]['total_days']);
        $this->assertSame(VipState::ACTIVE, $rows[$active]['state']);
        $this->assertSame($now + 5 * 86400, $rows[$active]['ends_at']);
        $this->assertSame(VipState::PAUSED, $rows[$paused]['state']);
    }

    public function test_an_ended_row_is_ended_not_active(): void
    {
        $row = new \Modules\Vip\Entities\UserVip(['is_used' => 1, 'using' => 1, 'expire' => time() - 10, 'days' => 30, 'qty' => 2]);

        $this->assertSame(VipState::ENDED, VipState::of($row));
        $this->assertSame(60, VipState::totalDays($row), 'the whole length is days x units');
    }

    public function test_a_privilege_of_the_level_is_unlocked_and_a_higher_one_says_where_it_opens(): void
    {
        $this->level(902, [self::PLAIN_KIND, self::SWITCH_KIND, self::ITEM_KIND]);
        $user = $this->runningUser(901, [self::ITEM_KIND]);

        $mine = $this->setting($user, self::ITEM_KIND);
        $locked = $this->setting($user, self::SWITCH_KIND);

        $this->assertTrue($mine['unlocked']);
        $this->assertTrue($mine['is_on']);
        $this->assertFalse($locked['unlocked']);
        $this->assertFalse($locked['is_on'], 'a locked privilege runs nothing');
        $this->assertSame(902, $locked['min_level']);
        $this->assertSame('QA-902', $locked['min_level_name']);
    }

    public function test_a_thing_he_wears_obeys_his_button_through_the_one_central_answer(): void
    {
        $user = $this->runningUser();
        Sanctum::actingAs($user);

        $this->postJson('/api/vips/settings/switch', ['type' => self::ITEM_KIND, 'on' => false])->assertOk()->assertJsonPath('data.is_on', false);
        PrivilegeGate::make()->forget();

        $this->assertTrue(PrivilegeGate::make()->holds($user, self::ITEM_KIND), 'he still holds it (the screen shows the button to turn it back on)');
        $this->assertFalse(PrivilegeGate::make()->has($user, self::ITEM_KIND), 'the feature that asks vip.privilege_has gets: not running');
        $this->assertFalse(\App\Support\FeatureCalls::call('vip.privilege_has', true, $user, self::ITEM_KIND));

        $this->postJson('/api/vips/settings/switch', ['type' => self::ITEM_KIND, 'on' => true])->assertOk()->assertJsonPath('data.is_on', true);
        PrivilegeGate::make()->forget();
        $this->assertTrue(PrivilegeGate::make()->has($user, self::ITEM_KIND));
    }

    public function test_a_locked_privilege_and_one_without_a_button_cannot_be_switched(): void
    {
        $user = $this->runningUser(901, [self::ITEM_KIND, self::PLAIN_KIND]);
        $this->level(902, [self::SWITCH_KIND]);
        Sanctum::actingAs($user);

        $this->postJson('/api/vips/settings/switch', ['type' => self::SWITCH_KIND, 'on' => false])->assertStatus(422);
        $this->postJson('/api/vips/settings/switch', ['type' => self::PLAIN_KIND, 'on' => false])->assertStatus(422);
        $this->postJson('/api/vips/settings/switch', ['type' => 9999, 'on' => false])->assertStatus(404);
        $this->assertSame(0, DB::table('user_privilege_switches')->where('user_id', $user->id)->count(), 'nothing was written for the three refusals');
        $this->assertFalse($this->setting($user, self::PLAIN_KIND)['switchable']);
    }

    public function test_the_vip_icon_comes_with_any_running_level_and_has_a_button(): void
    {
        $user = $this->runningUser(901, []);
        $stranger = $this->makeUser();
        $this->row($stranger, $this->level(903), 903);   // only in the bag: nothing runs

        $this->assertTrue(PrivilegeGate::make()->has($user, PrivilegeKinds::ICON), 'the level picked nothing, the icon is still his');
        $this->assertFalse(PrivilegeGate::make()->has($stranger->fresh(), PrivilegeKinds::ICON), 'a VIP in the bag holds nothing');
        $this->assertTrue($this->setting($user, PrivilegeKinds::ICON)['switchable']);

        Sanctum::actingAs($user);
        $this->postJson('/api/vips/settings/switch', ['type' => PrivilegeKinds::ICON, 'on' => false])->assertOk();
        PrivilegeGate::make()->forget();
        $this->assertFalse(PrivilegeGate::make()->has($user, PrivilegeKinds::ICON));
    }

    public function test_sending_a_vip_writes_the_history_for_both_and_a_resend_keeps_both_lines(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser();
        $c = $this->makeUser();
        $vip = $this->level(901);
        $row = $this->row($a, $vip, 901);

        Sanctum::actingAs($a);
        $this->postJson('/api/vips/send-to-user', ['vip_id' => $row, 'to_user_id' => $b->id])->assertOk();
        Sanctum::actingAs($b);
        $this->postJson('/api/vips/send-to-user', ['vip_id' => $row, 'to_user_id' => $c->id])->assertOk();

        Sanctum::actingAs($a);
        $sent = $this->getJson('/api/vips/gifts?direction=sent')->assertOk()->json('data');
        $this->assertCount(1, $sent, 'the first gift stays on his history though the row went on to somebody else');
        $this->assertSame($b->id, $sent[0]['user_id']);
        $this->assertSame(30, $sent[0]['days']);
        $this->assertSame(901, $sent[0]['level']);

        Sanctum::actingAs($b);
        $all = $this->getJson('/api/vips/gifts')->assertOk()->json('data');
        $this->assertSame(['sent', 'received'], array_column($all, 'direction'), 'newest first: what he sent on, then what he got');
        $this->assertCount(1, $this->getJson('/api/vips/gifts?direction=received')->json('data'));

        Sanctum::actingAs($c);
        $this->assertCount(0, $this->getJson('/api/vips/gifts?direction=sent')->json('data'));
    }

    public function test_a_failed_send_writes_no_history(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser();
        $row = $this->row($a, $this->level(901), 901, ['is_used' => 1, 'using' => 1, 'num_used' => 1, 'expire' => time() + 1000]);
        Sanctum::actingAs($a);

        $this->postJson('/api/vips/send-to-user', ['vip_id' => $row, 'to_user_id' => $b->id]);

        $this->assertSame(0, DB::table('vip_gift_logs')->where('sender_id', $a->id)->count(), 'a VIP that is running cannot be given, so nothing is recorded');
    }

    public function test_the_recipient_lookup_answers_the_small_id_and_refuses_oneself_and_nobody(): void
    {
        $a = $this->makeUser(['phone' => '0200000' . random_int(1000, 9999)]);
        $b = $this->makeUser(['name' => 'Sara QA', 'phone' => '0100000' . random_int(1000, 9999)]);
        Sanctum::actingAs($a);

        $found = $this->getJson('/api/vips/recipient?number=' . $b->public_id)->assertOk()->json('data');
        $this->assertSame($b->id, $found['user_id']);
        $this->assertSame('Sara QA', $found['name']);

        $this->getJson('/api/vips/recipient?number=' . $a->public_id)->assertStatus(422);
        $this->getJson('/api/vips/recipient?number=99999999999')->assertStatus(404);
    }
}
