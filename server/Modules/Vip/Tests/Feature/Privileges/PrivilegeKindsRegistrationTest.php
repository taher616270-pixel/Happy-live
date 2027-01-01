<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Privileges;

use App\Admin\Support\PanelSlots;
use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Vip\Support\Privileges\PrivilegeKinds;
use Modules\Vip\Support\Privileges\PrivilegeReader;
use Modules\Vip\Tests\Support\GrantsBehaviourByVip;
use Modules\Vip\Tests\Support\RegistersLegacyKinds;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The owner (11-05): VIP has no privileges but its icon; the features that are installed add theirs. Nothing registered = the list holds the icon
 * only; a feature that registers a kind makes it appear (panel, API, gate), and when its registration goes the kind disappears with it.
 */
final class PrivilegeKindsRegistrationTest extends RegressionTestCase
{
    use GrantsBehaviourByVip;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        RegistersLegacyKinds::forgetKinds();
        DB::table('vip_prev')->delete();
        DB::table('vip_privileges')->delete();
    }

    protected function tearDown(): void
    {
        // what this class registered under the owner 'test' must not stay for the next application's boot of the installed features
        RegistersLegacyKinds::forgetKinds();
        parent::tearDown();
    }

    private function register(int $kind, array $extra = []): void
    {
        PrivilegeKinds::register($kind, 'test', $extra + ['mode' => 'switch', 'name' => "k{$kind}"]);
    }

    public function test_with_nothing_registered_the_list_is_the_icon_and_no_other_reader_shows_a_privilege(): void
    {
        $this->assertSame([PrivilegeKinds::ICON], PrivilegeKinds::types());
        $this->assertSame([], PrivilegeKinds::selectable());
        $this->assertSame([PrivilegeKinds::ICON], PrivilegeKinds::query()->pluck('type')->map(fn ($t) => (int) $t)->all());

        // a privilege row left in the table by an older install (a feature that is closed) is not read: no gate answer, no level flag
        $user = $this->makeUser(['coin_balance' => 0, 'type_user' => 0]);
        $this->grantBehaviourByVip((int) $user->id, [9, 15, 16, 19]);
        $reader = app(PrivilegeReader::class);
        foreach ([9, 15, 16, 19] as $kind) {
            $this->assertFalse($reader->has($user, $kind), "kind {$kind} is read although nobody registered it");
        }
    }

    public function test_a_feature_that_registers_a_kind_makes_it_appear_and_it_goes_when_the_registration_goes(): void
    {
        $user = $this->makeUser(['coin_balance' => 0, 'type_user' => 0]);
        $this->register(19, ['payload' => 'hide_visits', 'card_flag' => 'visit_hidden', 'user_switch' => true]);
        PrivilegeKinds::bindPayloads();
        $this->grantBehaviourByVip((int) $user->id, [19]);

        $this->assertContains(19, PrivilegeKinds::types());
        $this->assertTrue(app(PrivilegeReader::class)->has($user, 19), 'a registered kind the level carries is held');
        $this->assertSame([19], PrivilegeKinds::selectable());

        PanelSlots::forget(PrivilegeKinds::PLACE, '19');
        app(\Modules\Vip\Services\PrivilegeGate::class)->forget();
        $this->assertNotContains(19, PrivilegeKinds::types());
        $this->assertFalse(app(\Modules\Vip\Services\PrivilegeGate::class)->holds($user, 19), 'its registration is gone: the level no longer carries it');
    }

    public function test_the_user_cards_carry_the_flags_the_installed_features_registered_and_no_other(): void
    {
        $user = $this->makeUser(['coin_balance' => 0, 'type_user' => 0]);
        $flags = ['anonymous', 'visit_hidden', 'has_color_name', 'country_hidden', 'last_active_hidden'];

        // nothing registered: VIP names none of them (the answers carry no key of a feature that is not there)
        // (my_data is left out here: the store adds its own `anonymous` there)
        foreach (['user_v1', 'user_v2', 'search_user', 'notification_user', 'user_search_v1'] as $payload) {
            $answer = \App\Support\UserPayload::extras(null, $payload, $user);
            foreach ($flags as $flag) {
                $this->assertArrayNotHasKey($flag, $answer, "{$payload} names {$flag} with nothing registered");
            }
        }

        // a feature registers its kind with a flag it invented: it shows (true for the holder, false for the rest), the old names still do not
        $this->register(19, ['card_flag' => 'some_feature_flag']);
        $this->register(23, ['card_flag' => 'other_flag']);
        $user = $this->makeUser(['coin_balance' => 0, 'type_user' => 0]);   // a new user: the reader remembers what it read of the first
        $this->grantBehaviourByVip((int) $user->id, [19]);
        $other = $this->makeUser(['coin_balance' => 0, 'type_user' => 0]);
        foreach (['user_v1', 'user_v2', 'my_data', 'search_user'] as $payload) {
            $mine = \App\Support\UserPayload::extras(null, $payload, $user);
            $theirs = \App\Support\UserPayload::extras(null, $payload, $other);
            $this->assertTrue($mine['some_feature_flag'], $payload);
            $this->assertFalse($mine['other_flag'], $payload);
            $this->assertFalse($theirs['some_feature_flag'], $payload);
            foreach ($payload === 'my_data' ? [] : $flags as $flag) {
                $this->assertArrayNotHasKey($flag, $mine, "{$payload} names {$flag} though nobody registered it");
            }
        }
    }

    public function test_vip_registers_the_store_buy_gate_with_its_levels(): void
    {
        $gate = PanelSlots::get('mall.buy_gate', 'vip');
        $this->assertNotNull($gate, 'VIP did not register mall.buy_gate: the store field would vanish');
        $this->assertSame('buy with vip', $gate['label']);
        $this->assertInstanceOf(\Closure::class, $gate['levels']);
        \Modules\Vip\Entities\OVip::create(['name' => 'QA-GATE', 'level' => 987, 'price' => 5, 'expire' => 30, 'img' => 'qa/v.png']);
        $this->assertContains(987, array_map('intval', ($gate['levels'])()), 'the gate offers the VIP levels');
    }
}
