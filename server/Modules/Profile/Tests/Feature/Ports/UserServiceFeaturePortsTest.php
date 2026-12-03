<?php

namespace Modules\Profile\Tests\Feature\Ports;

use App\Models\User;
use App\Observers\UserObserver;
use Modules\Levels\Services\ListLevelBadges;
use App\Services\UserService;
use App\Support\FeatureCalls;
use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Modules\Levels\Contracts\LevelTierCatalog;
use Modules\Levels\Contracts\LevelTierData;
use Modules\Levels\Services\NullLevelTierCatalog;
use Modules\Vip\Support\Privileges\PreloadsPrivileges;
use Modules\Vip\Support\Privileges\PrivilegeReader;
use App\Support\UserInfoSections;
use App\Support\UserPayload;
use App\Events\Users\UserDeleting;
use Modules\Gifts\Providers\GiftsServiceProvider;
use Modules\Gifts\Services\LevelImageByAmount;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Achievement\Providers\AchievementServiceProvider;
use Modules\AgencyApp\Providers\AgencyAppServiceProvider;
use Modules\Family\Providers\FamilyServiceProvider;
use Modules\Mall\Providers\MallServiceProvider;
use Modules\Milestones\Providers\MilestonesServiceProvider;
use Modules\Vip\Providers\VipServiceProvider;
use Tests\TestCase;

/**
 * W6 U1: the user core (UserService, UserObserver, MiscHelperService, ProfileService, ProfileRelationsService) no longer names
 * the features it used to read (agencies, family, gifts, store, vip, events). Each question goes to a port that already
 * existed (LevelTierCatalog, PrivilegeReader, GiftLedger, UserPayload, UserInfoSections, the UserDeleting event) or to FeatureCalls.
 *
 * The tests register FAKE answers and prove the base uses them (so they fail on the code that read the tables itself), and
 * flush the registry to prove the base answers its own default when the feature is not installed.
 */
class UserServiceFeaturePortsTest extends TestCase
{
    use \Modules\Profile\Tests\Support\RequiresFeatures;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        // the providers booted once for the process: put their registrations back for the tests that follow
        FeatureCalls::flush();
        // only the features this server has: a feature that is off must not get its calls back
        foreach ([
            'AgencyApp' => fn () => AgencyAppServiceProvider::registerFeatureCalls(),
            'Family' => fn () => FamilyServiceProvider::registerFeatureCalls(),
            'Gifts' => fn () => GiftsServiceProvider::registerFeatureCalls(),
            'Mall' => fn () => MallServiceProvider::registerFeatureCalls(),
            'Milestones' => fn () => MilestonesServiceProvider::registerFeatureCalls(),
            'Vip' => fn () => VipServiceProvider::registerFeatureCalls(),
            'Achievement' => fn () => AchievementServiceProvider::registerUserPayload(),
        ] as $module => $putBack) {
            if (\Nwidart\Modules\Facades\Module::has($module) && \Nwidart\Modules\Facades\Module::isEnabled($module)) {
                $putBack();
            }
        }
        parent::tearDown();
    }

    private function users(): UserService
    {
        return app(UserService::class);
    }

    private function catalog(array $byType): LevelTierCatalog
    {
        return new class ($byType) implements LevelTierCatalog {
            /** @param array<int,list<LevelTierData>> $byType */
            public function __construct(private array $byType) {}

            public function byType(int $type): array
            {
                return $this->byType[$type] ?? [];
            }

            public function find(int $type, int $level): ?LevelTierData
            {
                foreach ($this->byType($type) as $t) {
                    if ($t->level === $level) {
                        return $t;
                    }
                }

                return null;
            }

            public function expFor(int $type, int $level): int|float
            {
                return $this->find($type, $level)?->exp ?? 0;
            }

            public function nextAfter(int $type, int $level): ?LevelTierData
            {
                foreach ($this->byType($type) as $t) {
                    if ($t->level > $level) {
                        return $t;
                    }
                }

                return null;
            }

            public function levelForExp(int $type, int|float $exp): ?LevelTierData
            {
                return null;
            }
        };
    }

    // ---------------------------------------------------------------- FeatureCalls itself

    public function test_the_default_is_returned_only_when_nobody_registered_the_name(): void
    {
        FeatureCalls::flush();
        $this->assertSame('mine', FeatureCalls::call('x.thing', 'mine', 1));

        FeatureCalls::register('x.thing', 'feat', fn ($n) => $n * 2);
        $this->assertSame(6, FeatureCalls::call('x.thing', 'mine', 3));

        FeatureCalls::register('x.null', 'feat', fn () => null);
        $this->assertNull(FeatureCalls::call('x.null', 'mine'), 'a null answer is the answer, not a reason for the default');
    }

    public function test_a_name_has_one_owner_and_the_same_owner_replaces_quietly(): void
    {
        FeatureCalls::flush();
        FeatureCalls::register('x.thing', 'a', fn () => 1);
        FeatureCalls::register('x.thing', 'a', fn () => 2);
        $this->assertSame(2, FeatureCalls::call('x.thing', 0));
        $this->assertSame(['x.thing' => 'a'], FeatureCalls::registered());

        $this->expectException(\LogicException::class);
        FeatureCalls::register('x.thing', 'b', fn () => 3);
    }

    public function test_a_closure_failure_reaches_the_caller_and_a_bad_name_is_refused(): void
    {
        FeatureCalls::flush();
        FeatureCalls::register('x.boom', 'a', fn () => throw new \RuntimeException('feature broke'));

        try {
            FeatureCalls::call('x.boom', 'default');
            $this->fail('the failure must not turn into the default');
        } catch (\RuntimeException $e) {
            $this->assertSame('feature broke', $e->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        FeatureCalls::register('NoDot', 'a', fn () => 1);
    }

    public function test_every_feature_provider_registers_what_the_base_asks_for(): void
    {
        $this->requireFeatures('AgencyApp', 'Family', 'Gifts', 'Mall', 'Milestones', 'Vip', 'Achievement', 'Levels');
        // the WHOLE registry, not a filtered part: a registration that disappears (or a new one nobody listed) turns this red
        $this->assertSame([
            'agency.active_app_owner_ids' => 'agencies',
            'agency.filter_options' => 'agencies',
            'agency.member_name' => 'agencies',
            'couples.credit_gift' => 'cp',
            'couples.credit_sent_gift' => 'cp',
            'earnings.agency_avg_wallet' => 'payment_gateways',
            'earnings.target_totals' => 'agencies',
            'events.rule_text' => 'events',
            'family.card' => 'families',
            'family.gifts_received' => 'families',
            'family.owners' => 'families',
            'family.room_card' => 'families',
            'forms.submission_templates' => 'application_forms',
            'gifts.combo_payload' => 'gifts',
            'gifts.family_supporters' => 'gifts',
            'gifts.room_senders' => 'gifts',
            'gifts.room_totals' => 'gifts',
            'mall.delete_expired_packs' => 'mall',
            'mall.has_in_pack' => 'mall',
            'mall.user_dress' => 'mall',
            'mall.vip_icon' => 'mall',
            'levels.card' => 'levels',
            'levels.legacy_level' => 'levels',
            'levels.level_changed' => 'levels',
            'levels.list_badges' => 'levels',
            'levels.tier_image' => 'levels',
            'levels.user_badge_image' => 'levels',
            'levels_charge.relations' => 'levels_charge',
            'levels_charge.users_level' => 'levels_charge',
            'live.stream_of' => 'live',
            'live.streams' => 'live',
            'live_team_pk.leave_room' => 'live_team_pk',
            'milestones.grant' => 'agencies',
            'milestones.revoke' => 'agencies',
            'milestones.rewards_url' => 'agencies',
            'moment.owner_views' => 'moment',
            'moments.user_statistic' => 'moment',
            'prizes.delete_blocker' => 'room_boom',
            'profile.store_avatar' => 'profile',
            'reels.user_statistic' => 'reels',
            'roomboom.blocking_reward' => 'events',
            'special_message.price' => 'special_message',
            'store.background_image' => 'mall',
            'store.default_background' => 'mall',
            'store.enabled_background_image' => 'mall',
            'vip.activate_on_first_wear' => 'vip',
            'vip.announce_grant' => 'vip',
            'vip.delete_expired' => 'vip',
            'vip.holds_level' => 'vip',
            'vip.ovip_options' => 'vip',
            'vip.user_vips' => 'vip',
            'vip.valid_ids' => 'vip',
            'wallet.recent_logs' => 'wallet',
        ], collect(FeatureCalls::registered())->sortKeys()->all());

        foreach (['membership_images' => 'vip', 'ware_type_options' => 'mall', 'ware_style' => 'special_id', 'payable_balance' => 'wallet',
                'public_id_reserved' => 'special_id', 'membership_ware' => 'mall', 'top_supporters' => 'gifts', 'host_earnings' => 'agencies',
                'account_delete_blocker' => 'agencies'] as $key => $owner) {
            if ($owner !== null) {
                $this->assertSame($owner, UserPayload::registered()[$key] ?? null, $key);
            }
        }
        $this->assertSame('achievement', UserPayload::registered()['user_achievement_levels'] ?? null);
    }

    // ---------------------------------------------------------------- MiscHelperService

    public function test_vip_level_check_asks_the_vip_feature_and_is_false_without_it(): void
    {
        UserPayload::flush();
        $this->assertFalse((bool) UserPayload::value(null, 'membership_held', 5, false, ['level' => 3]), 'no vip feature: nobody holds a level');

        $asked = [];
        UserPayload::register('membership_held', 'vip', function ($userId, $resource, array $ctx) use (&$asked) {
            $asked[] = [$userId, $ctx['level']];

            return $ctx['level'] <= 3;
        });
        $this->assertTrue((bool) UserPayload::value(null, 'membership_held', 5, false, ['level' => 3]));
        $this->assertFalse((bool) UserPayload::value(null, 'membership_held', 5, false, ['level' => 4]));
        $this->assertSame([[5, 3], [5, 4]], $asked);
    }

    public function test_the_vip_ware_comes_from_the_store_and_is_null_without_it(): void
    {
        $this->requireFeatures('Mall');
        $vip = (object) ['level' => 7];
        UserPayload::flush();
        $this->assertNull(UserPayload::value(null, 'membership_ware', $vip->level, null, ['type' => 10]));

        UserPayload::register('membership_ware', 'mall', fn ($level, $resource, array $ctx) => (object) ['level' => $level, 'type' => $ctx['type']]);
        $ware = UserPayload::value(null, 'membership_ware', $vip->level, null, ['type' => 10]);
        $this->assertSame([7, 10], [$ware->level, $ware->type]);
    }

    public function test_level_images_come_from_the_level_catalogue(): void
    {
        $this->requireFeatures('Levels', 'Gifts');
        $this->app->instance(LevelTierCatalog::class, $this->catalog([
            1 => [new LevelTierData(1, 1, 3, 100, 'recv3.png')],
            2 => [new LevelTierData(2, 2, 3, 400, 'send3.png')],
            5 => [new LevelTierData(3, 5, 3, 9000, 'charge3.png')],
        ]));

        $user = new User();
        $user->forceFill(['received_level' => 2, 'sub_receiver_level' => 1, 'sender_level' => 3, 'sub_sender_level' => 0]);
        $this->assertSame(['receiver_img' => 'recv3.png', 'sender_img' => 'send3.png'], \App\Support\FeatureCalls::call('levels.card', ['receiver_img' => '', 'sender_img' => ''], 'miniV2', $user));

        $this->assertSame([[1, 'recv3.png'], [2, 'send3.png']], $rows->map(fn ($r) => [$r->type, $r->img])->values()->all(), 'sender and receiver ladders only, the charge ladder is not in it');

        $this->assertSame('charge3.png', LevelImageByAmount::find(3)->img, 'the highest start at that level on ANY ladder, as the query it replaced');
        $this->assertNull(LevelImageByAmount::find(77));

        $this->app->instance(LevelTierCatalog::class, new NullLevelTierCatalog());
        $this->assertSame(['receiver_img' => '', 'sender_img' => ''], \App\Support\FeatureCalls::call('levels.card', ['receiver_img' => '', 'sender_img' => ''], 'miniV2', $user));
    }

    // ---------------------------------------------------------------- UserObserver

    public function test_a_new_users_id_is_never_one_the_store_holds_back(): void
    {
        UserPayload::flush();
        $drawn = [];
        UserPayload::register('public_id_reserved', 'special_id', function ($userUid) use (&$drawn): bool {
            $drawn[] = $userUid;

            return count($drawn) <= 3; // the first three draws are numbers the store sold
        });

        $userUid = \Modules\Profile\Uid\Services\UidGenerator::generate();

        $this->assertCount(4, $drawn);
        $this->assertSame($drawn[3], $userUid, 'the three refused numbers are skipped, the fourth is taken');
    }

    public function test_hard_delete_removes_the_users_join_requests_through_the_agencies_listener(): void
    {
        $this->requireFeatures('AgencyApp');
        $user = User::factory()->create();
        $other = User::factory()->create();
        foreach ([$user->id, $other->id] as $uid) {
            DB::table('agency_join_requests')->insert(['user_id' => $uid, 'agency_id' => 1, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        event(new UserDeleting((int) $user->id, false));
        $this->assertSame(1, DB::table('agency_join_requests')->where('user_id', $user->id)->count(), 'a soft delete keeps them');

        event(new UserDeleting((int) $user->id, true));
        $this->assertSame(0, DB::table('agency_join_requests')->where('user_id', $user->id)->count());
        $this->assertSame(1, DB::table('agency_join_requests')->where('user_id', $other->id)->count(), 'nobody else lost theirs');
    }

    // ---------------------------------------------------------------- ListLevelBadges (levels)

    public function test_lists_of_people_preload_privileges_when_the_reader_can(): void
    {
        $this->requireFeatures('Vip');
        $reader = new class implements PrivilegeReader, PreloadsPrivileges {
            public function color(User|int|string|null $user, int $type): string
            {
                return '';
            }

            public array $preloaded = [];

            public function has(User|int|string|null $user, int $type): bool
            {
                return false;
            }

            public function preload(array $userIds): void
            {
                $this->preloaded = $userIds;
            }
        };
        $this->app->instance(PrivilegeReader::class, $reader);
        $this->app->instance(LevelTierCatalog::class, new NullLevelTierCatalog());

        $people = collect([
            (object) ['id' => 11, 'total_sender_level' => 1, 'total_received_level' => 1],
            (object) ['id' => 0, 'total_sender_level' => 1, 'total_received_level' => 1],
            (object) ['id' => 12, 'total_sender_level' => 1, 'total_received_level' => 1],
        ]);
        app(ListLevelBadges::class)->getLevelsSenderAndReceiver($people);

        $this->assertSame([11, 12], array_values($reader->preloaded), 'the ids of the list, without the empty one');
    }

    public function test_a_reader_with_nothing_to_batch_is_simply_not_preloaded(): void
    {
        $this->app->instance(PrivilegeReader::class, new \Modules\Vip\Support\Privileges\NullPrivilegeReader());
        $this->app->instance(LevelTierCatalog::class, new NullLevelTierCatalog());

        [$sender, $received] = app(ListLevelBadges::class)->getLevelsSenderAndReceiver(collect([(object) ['id' => 1, 'total_sender_level' => 1, 'total_received_level' => 1]]));

        $this->assertCount(0, $sender);
        $this->assertCount(0, $received);
    }

    // ---------------------------------------------------------------- UserService

    public function test_the_account_delete_check_goes_through_the_feature(): void
    {
        $this->requireFeatures('AgencyApp');

        $user = User::factory()->create();

        UserPayload::flush();
        UserPayload::register('account_delete_blocker', 'agencies', fn ($id) => $id === $user->id ? "This User is the host Of agency can't delete it" : null);
        $request = Request::create('/', 'POST');
        $request->setUserResolver(fn () => $user);
        $answer = app(\App\Http\Controllers\Api\V1\UserController::class)->delete($request)->getData(true);
        $this->assertFalse((bool) $answer['success']);
        $this->assertSame(__("This User is the host Of agency can't delete it"), $answer['message']);
    }

    public function test_charge_level_reads_the_ladder_from_the_catalogue(): void
    {
        $this->requireFeatures('Levels', 'LevelsCharge');
        $this->app->instance(LevelTierCatalog::class, $this->catalog([
            5 => [
                new LevelTierData(0, 5, 0, 0, 'c0.png'),
                new LevelTierData(1, 5, 1, 100, 'c1.png'),
                new LevelTierData(2, 5, 2, 300, 'c2.png'),
            ],
        ]));
        $user = User::factory()->create();
        $user->charge_level = 1;
        $user->total_charge_coins = 150;
        $user->sub_charger_coins = 0;

        $charge = app(\Modules\Levels\Services\UserLevelsAnswer::class)->userChargeLevel($user)['charge_level'];

        $this->assertSame(1, $charge['current_level']);
        $this->assertSame('c1.png', $charge['current_img']);
        $this->assertSame(2, $charge['next_level']);
        $this->assertSame(300, $charge['next_exp']);
        $this->assertSame(150, $charge['remaining']);
        $this->assertEqualsWithDelta(0.25, $charge['progress'], 0.0001);

        // level 0: the first step of the ladder is the next one
        $user->charge_level = 0;
        $user->total_charge_coins = 40;
        $charge = app(\Modules\Levels\Services\UserLevelsAnswer::class)->userChargeLevel($user)['charge_level'];
        $this->assertSame(0, $charge['current_level']);
        $this->assertSame(1, $charge['next_level']);
        $this->assertSame(60, $charge['remaining']);

        // a user with no stored level at all is not "level 0": nothing matches
        $user->charge_level = null;
        $charge = app(\Modules\Levels\Services\UserLevelsAnswer::class)->userChargeLevel($user)['charge_level'];
        $this->assertSame('', $charge['current_img'], 'null is not level 0, even when the ladder has a level 0 row');
        $this->assertSame(0, $charge['next_level'], 'the first row of the ladder, as findByType gave');
    }



    public function test_a_privileged_visitor_leaves_no_trace_on_a_profile(): void
    {
        $this->requireFeatures('Profile', 'Vip');
        $me = User::factory()->create();
        $owner = User::factory()->create();
        $asked = [];
        $hides = true;
        $this->app->instance(PrivilegeReader::class, new class ($asked, $hides) implements PrivilegeReader {
            public function color(User|int|string|null $user, int $type): string
            {
                return '';
            }

            public function __construct(private array &$asked, private bool &$hides) {}

            public function has(User|int|string|null $user, int $type): bool
            {
                $this->asked[] = [$user, $type];

                return $this->hides;
            }
        });

        app(\Modules\Profile\Social\Services\EloquentProfileVisits::class)->visit($me, $owner);
        $this->assertContains([(int) $me->id, 19], array_map(fn (array $a): array => [(int) ($a[0] instanceof User ? $a[0]->id : $a[0]), (int) $a[1]], $asked), 'the visitor is asked for the hide-my-visits privilege (19)');
        $this->assertSame(0, $owner->profileVisits()->count());

        $hides = false;
        app(\Modules\Profile\Social\Services\EloquentProfileVisits::class)->visit($me, $owner);
        $this->assertSame(1, $owner->profileVisits()->count());
    }


    public function test_deleting_a_user_works_without_the_agencies_feature_and_a_soft_delete_keeps_the_requests(): void
    {
        $this->requireFeatures('AgencyApp');
        $user = User::factory()->create();
        DB::table('agency_join_requests')->insert(['user_id' => $user->id, 'agency_id' => 1, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $user->delete();
        $this->assertSame(1, DB::table('agency_join_requests')->where('user_id', $user->id)->count(), 'a soft delete does not touch the agency requests');

        \Illuminate\Support\Facades\Event::fake([UserDeleting::class]); // no listener of the agencies feature runs: as on a server without it
        $user->forceDelete();
        $this->assertNull(DB::table('users')->where('id', $user->id)->first(), 'the user is gone');
        $this->assertSame(1, DB::table('agency_join_requests')->where('user_id', $user->id)->count(), 'the base itself no longer names the agencies table');
    }

    public function test_the_relations_list_knows_only_followed_followers_and_friends(): void
    {
        $user = User::factory()->create();
        $service = app(\Modules\Profile\Social\Services\RelationsService::class);
        foreach (['4', '5'] as $unknownType) {
            $response = $service->handleUserRelations($user, $unknownType, null);
            $this->assertSame(422, $response->getStatusCode(), "type {$unknownType} must not be a list of the profile");
        }
        foreach (['1', '2', '3'] as $type) {
            $this->assertSame(200, $service->handleUserRelations($user, $type, null, true)->getStatusCode());
        }
    }
}
