<?php

namespace Modules\AgencyApp\Tests\Feature\Ports;

use App\Helpers\UserCommon;
use App\Models\User;
use Modules\AgencyApp\Support\Agencies\AgencyMembership;
use Modules\AgencyApp\Support\Agencies\NullAgencyMembership;
use App\Support\FeatureCalls;
use Modules\Levels\Contracts\LevelTierCatalog;
use Modules\Levels\Contracts\LevelTierData;
use Modules\Mall\Support\Packs\NullPackGrant;
use Modules\Mall\Support\Packs\PackGrant;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Providers\AgencyAppServiceProvider;
use Modules\Family\Providers\FamilyServiceProvider;
use Modules\Mall\Providers\MallServiceProvider;
use Modules\Vip\Providers\VipServiceProvider;
use Modules\Gifts\Providers\GiftsServiceProvider;
use Modules\VoiceRooms\Providers\VoiceRoomsServiceProvider;
use Tests\TestCase;

/**
 * W6 U2: UserHandling, UserCommon, Common and the helper traits no longer name the agencies, store, VIP, gifts or games
 * features. The ports (AgencyMembership, PackGrant) and FeatureCalls answer, and every public signature the
 * ~200 callers use is unchanged.
 *
 * Fakes prove the base asks the port (they fail on the code that read the tables itself); the Null runs prove what a base
 * without the feature does. The real implementations are covered by the owners' real-rows tests and the existing suites.
 */
class UserCommonPortsTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        FeatureCalls::flush();
        AgencyAppServiceProvider::registerFeatureCalls();
        FamilyServiceProvider::registerFeatureCalls();
        GiftsServiceProvider::registerFeatureCalls();
        MallServiceProvider::registerFeatureCalls();
        \Modules\Mall\Providers\MallServiceProvider::registerFeatureCalls();
        VipServiceProvider::registerFeatureCalls();
        VoiceRoomsServiceProvider::registerFeatureCalls();
        parent::tearDown();
    }

    private function catalog(array $byType): LevelTierCatalog
    {
        return new class ($byType) implements LevelTierCatalog {
            public function __construct(private array $byType) {}

            public function byType(int $type): array { return $this->byType[$type] ?? []; }

            public function find(int $type, int $level): ?LevelTierData { return null; }

            public function expFor(int $type, int $level): int|float { return 0; }

            public function nextAfter(int $type, int $level): ?LevelTierData { return null; }

            public function levelForExp(int $type, int|float $exp): ?LevelTierData
            {
                $best = null;
                foreach ($this->byType($type) as $t) {
                    if ($t->exp <= $exp && ($best === null || $t->exp >= $best->exp)) {
                        $best = $t;
                    }
                }

                return $best;
            }
        };
    }

    // ---------------------------------------------------------------- UserHandling

    public function test_without_the_agencies_feature_only_the_users_own_columns_move(): void
    {
        $this->app->bind(AgencyMembership::class, NullAgencyMembership::class);
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['agency_id' => 4, 'is_host' => 1, 'type_user' => 1, 'monthly_days' => 9]);
        $user = User::find($user->id);

        app(AgencyMembership::class)->changeUserAgency($user, 8, 2);
        $this->assertSame([8, 2], [(int) $user->fresh()->agency_id, (int) $user->fresh()->type_user]);

        app(AgencyMembership::class)->kickUserFromAgency($user);
        $fresh = User::find($user->id);
        $this->assertSame([0, 0, 0], [(int) $fresh->agency_id, (int) $fresh->type_user, (int) $fresh->monthly_days]);
        $this->assertFalse(app(AgencyMembership::class)->isOwnerOfAgency($fresh));
    }

    // ---------------------------------------------------------------- UserCommon

    public function test_grants_go_to_the_pack_grant_port_with_the_same_arguments_and_skip_without_the_store(): void
    {
        $user = User::factory()->create();
        $ware = new \stdClass();
        $ware->id = 3;
        $calls = [];
        $this->app->instance(PackGrant::class, new class ($calls) implements PackGrant {
            public function __construct(private array &$calls) {}

            public function removeEventsWareFromUser(User $user, $id, $receiveType, $type) { $this->calls[] = ['rmWare', $id, $receiveType, $type]; }

            public function addWareToUser(User $user, object $ware, $expire, $sender = null, $receiveType = null, $sendNotification = 1, array $packAttributes = []) { $this->calls[] = ['ware', $ware->id, $expire, $receiveType, $sendNotification, $packAttributes]; return 'pack'; }

            public function addEvintsWareToUser(User $user, object $ware, $expir, $sender = null, $receiveType = null, $isUsed = null, $feature = null, $message = null) { $this->calls[] = ['event', $ware->id, $expir, $feature, $message]; return 'epack'; }
        });

        $this->app->instance(\Modules\Vip\Support\VipGrant::class, new class ($calls) implements \Modules\Vip\Support\VipGrant {
            public function __construct(private array &$calls) {}

            public function addVipToUser(User $user, object $vip, $expire, $sender = null, $receiveType = '', $isUsed = null, $sendNotification = 1, $vip_gift_message = null, $vip_img = null): bool { $this->calls[] = ['vip', $vip->id, $expire, $receiveType, $isUsed]; return true; }

            public function removeVipFromUser(User $user, $id, $receiveType) { $this->calls[] = ['rmVip', $id, $receiveType]; }
        });

        $vip = new \stdClass();
        $vip->id = 11;
        $this->assertTrue(app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, $vip, 30, null, 'gift', 1));
        app(\Modules\Vip\Support\VipGrant::class)->removeVipFromUser($user, 11, 'gift');
        app(\Modules\Mall\Support\Packs\PackGrant::class)->removeEventsWareFromUser($user, 3, 'evt', 4);
        $this->assertSame('pack', app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 7, null, 'shop', 0, ['is_used' => 1]));
        $this->assertSame('epack', app(\Modules\Mall\Support\Packs\PackGrant::class)->addEvintsWareToUser($user, $ware, 5, null, 'evt', 1, 'f', 'm'));

        $this->assertSame([
            ['vip', 11, 30, 'gift', 1],
            ['rmVip', 11, 'gift'],
            ['rmWare', 3, 'evt', 4],
            ['ware', 3, 7, 'shop', 0, ['is_used' => 1]],
            ['event', 3, 5, 'f', 'm'],
        ], $calls);

        $this->app->bind(PackGrant::class, NullPackGrant::class);
        $this->app->bind(\Modules\Vip\Support\VipGrant::class, \Modules\Vip\Support\NullVipGrant::class);
        $this->assertFalse(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 7));
        $this->assertFalse(app(\Modules\Mall\Support\Packs\PackGrant::class)->addEvintsWareToUser($user, $ware, 7));
        $this->assertFalse(app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, $vip, 7));
        $this->assertSame(0, DB::table('packs')->where('user_id', $user->id)->count(), 'nothing is ever written without the store');
    }

    public function test_the_charge_level_is_the_catalogues_highest_step_the_exp_reaches(): void
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['total_charge_coins' => 350, 'sub_charger_coins' => 0, 'charge_level' => 0]);
        $this->app->instance(LevelTierCatalog::class, $this->catalog([5 => [new LevelTierData(1, 5, 1, 100, 'c1'), new LevelTierData(2, 5, 2, 300, 'c2'), new LevelTierData(3, 5, 3, 900, 'c3')]]));

        event('user.charge_added', [(int) $user->id]);

        $this->assertSame(2, (int) DB::table('users')->where('id', $user->id)->value('charge_level'));
    }

    public function test_every_provider_registers_what_the_base_asks_for(): void
    {
        $owners = FeatureCalls::registered();
        foreach ([
            'agency.filter_options' => 'agencies', 'agency.active_app_owner_ids' => 'agencies',
            'vip.ovip_options' => 'vip',
        ] as $name => $owner) {
            $this->assertSame($owner, $owners[$name] ?? null, $name);
        }

        $this->assertInstanceOf(\Modules\AgencyApp\Services\EloquentAgencyMembership::class, app(AgencyMembership::class));
        $this->assertInstanceOf(\Modules\Mall\Services\EloquentPackGrant::class, app(PackGrant::class));
    }
}
