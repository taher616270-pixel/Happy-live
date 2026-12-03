<?php

namespace Modules\Mall\Tests\Feature;

use App\Rewards\Contracts\RevocableKind;
use App\Rewards\LegacyKind;
use App\Rewards\RewardContext;
use App\Rewards\RewardItem;
use App\Rewards\RewardKinds;
use App\Rewards\Rewards;
use App\Services\AppFeatureService;
use App\Services\Rewards\RewardDuration;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use App\Support\FeatureSwitch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Services\EventWareKind;
use Modules\Mall\Services\WareKind;
use Modules\Mall\Tests\Support\RequiresFeatures;
use Tests\TestCase;

/**
 * The two product kinds of the store in the one reward engine (P2): `ware` (the shop's pack writer: a held product is stacked) and `event_ware`
 * (the event's pack writer: a new row tagged with the event). They are kept apart on purpose; the last test measures why.
 */
class WareKindsInTheEngineTest extends TestCase
{
    use DatabaseTransactions;
    use RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Mall');
        // the engine pays only on a surface somebody registered
        $surfaces = app(\App\Rewards\RewardSurfaces::class);
        $surfaces->has('unit') || $surfaces->register('unit', owner: 'qa_surface');
        $this->store(true);
    }

    protected function tearDown(): void
    {
        AppFeatureService::forgetStatus('mall');
        parent::tearDown();
    }

    private function store(bool $open): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => $open ? 1 : 0]);
        FeatureSwitch::flush();
        AppFeatureService::forgetStatus('mall');
    }

    private function user(): int
    {
        return (int) DB::table('users')->insertGetId(['name' => 'QA-WKE', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function ware(): int
    {
        return (int) DB::table('wares')->insertGetId([
            'name' => 'QA-WKE-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 5, 'get_type' => 4, 'price' => 100, 'expire' => 30, 'num' => 1,
            'img1' => 'a.png', 'img2' => 'b.png', 'show_img' => 'c.png', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function give(string $kind, int $user, int|string $ware, ?string $key, int $row = 1): \App\Rewards\RewardResult
    {
        return app(Rewards::class)->give('unit', $user, [new RewardItem($kind, $ware, 5, $row)], new RewardContext(key: $key, origin: 'unit-origin'));
    }

    private function packs(int $user, int $ware): int
    {
        return \Modules\Mall\Models\Pack::query()->where('user_id', $user)->where('target_id', $ware)->count();
    }

    public function test_both_keys_are_native_kinds_of_the_one_registry_and_event_ware_can_be_taken_back(): void
    {
        $kinds = app(RewardKinds::class);

        $this->assertInstanceOf(WareKind::class, $kinds->for('ware'));
        $this->assertInstanceOf(EventWareKind::class, $kinds->for('event_ware'));
        $this->assertNotInstanceOf(LegacyKind::class, $kinds->for('event_ware'), 'the owner registers it, the wrapper of the older port does not');
        $this->assertInstanceOf(RevocableKind::class, $kinds->for('event_ware'));
        $this->assertSame('Event prize products', $kinds->for('event_ware')->label());
        $this->assertArrayNotHasKey('event_ware', app(Rewards::class)->options('events'), 'no item screen: never a choice on a form');
    }

    public function test_the_same_payment_twice_gives_one_event_pack_and_one_ledger_row(): void
    {
        $user = $this->user();
        $ware = $this->ware();

        $this->assertTrue($this->give('event_ware', $user, $ware, 'unit:ev1')->outcomes()[0]->isGranted());
        $again = $this->give('event_ware', $user, $ware, 'unit:ev1');

        $this->assertSame(SkipReason::Duplicate, $again->outcomes()[0]->reason());
        $this->assertSame(1, $this->packs($user, $ware));
        $this->assertSame(1, DB::table('reward_grants')->where('user_id', $user)->where('kind', 'event_ware')->count());
        $this->assertSame('unit-origin', DB::table('packs')->where('user_id', $user)->value('receive_type'));
    }

    public function test_a_missing_product_is_a_skip_without_a_pack_or_a_ledger_row_and_a_closed_store_pays_nothing(): void
    {
        $user = $this->user();
        $ware = $this->ware();

        foreach (['ware', 'event_ware'] as $kind) {
            $out = $this->give($kind, $user, 999999999, "unit:miss-{$kind}");
            $this->assertSame(SkipReason::TargetMissing, $out->outcomes()[0]->reason(), $kind);
        }
        $this->assertSame(SkipReason::TargetMissing, app(RewardKinds::class)->for('event_ware')->check(new RewardSpec('event_ware', 999999999, RewardDuration::productDefault())), 'payable() asks check(), not grant()');
        $this->assertNull(app(RewardKinds::class)->for('event_ware')->check(new RewardSpec('event_ware', $ware, RewardDuration::productDefault())));
        $this->assertSame(0, DB::table('packs')->where('user_id', $user)->count());
        $this->assertSame(0, DB::table('reward_grants')->where('user_id', $user)->count(), 'a skip gives the ledger row back');

        $this->store(false);
        foreach (['ware', 'event_ware'] as $kind) {
            $out = $this->give($kind, $user, $ware, "unit:closed-{$kind}");
            $this->assertFalse($out->outcomes()[0]->isGranted(), $kind);
        }
        $this->assertSame(0, $this->packs($user, $ware));
        $this->assertSame(SkipReason::FeatureClosed, app(RewardKinds::class)->for('event_ware')->check(new RewardSpec('event_ware', $ware, RewardDuration::productDefault())));
    }

    public function test_revoking_takes_back_only_the_rows_of_that_origin_and_not_a_purchased_copy(): void
    {
        $user = $this->user();
        $ware = $this->ware();
        DB::table('packs')->insert([
            ['user_id' => $user, 'target_id' => $ware, 'type' => 5, 'get_type' => 4, 'num' => 1, 'days' => 5, 'receive_type' => 'not-sending', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->give('event_ware', $user, $ware, 'unit:ev-rv');
        $this->assertSame(2, $this->packs($user, $ware));

        $out = app(Rewards::class)->revoke('event_ware', $user, $ware, new RewardContext(origin: 'unit-origin'));

        $this->assertTrue($out->isRevoked());
        $this->assertSame(1, $this->packs($user, $ware), 'only the event row went');
        $this->assertSame('not-sending', \Modules\Mall\Models\Pack::query()->where('user_id', $user)->value('receive_type'), 'the purchased copy stayed');
        $this->assertFalse(app(Rewards::class)->revoke('event_ware', $user, $ware, new RewardContext(origin: 'unit-origin'))->isRevoked(), 'nothing left to take back');
    }

    /** the measurement behind keeping two keys: same product, same user, two grants, two writers */
    public function test_the_two_writers_differ_in_stacking_and_that_is_why_they_stay_two_kinds(): void
    {
        $user = $this->user();
        $a = $this->ware();
        $b = $this->ware();

        $this->give('ware', $user, $a, 'unit:w1');
        $this->give('ware', $user, $a, 'unit:w2', 2);
        $this->give('event_ware', $user, $b, 'unit:e1');
        $this->give('event_ware', $user, $b, 'unit:e2', 2);

        $this->assertSame(1, $this->packs($user, $a), 'the shop writer stacks onto the held pack');
        $this->assertSame(2, (int) DB::table('packs')->where('user_id', $user)->where('target_id', $a)->value('num'));
        $this->assertSame(10, (int) DB::table('packs')->where('user_id', $user)->where('target_id', $a)->value('days'));
        $this->assertSame(2, $this->packs($user, $b), 'the event writer writes a new row each time, so the event can take back exactly its own');
    }

    public function test_a_target_that_is_no_product_number_names_no_product_for_both_kinds_and_both_ports(): void
    {
        $user = $this->user();
        $ware = $this->ware();
        foreach (['ware', 'event_ware'] as $kind) {
            $k = app(RewardKinds::class)->for($kind);
            foreach ([$ware . 'e0', ' ' . $ware, $ware . 'abc', $ware . '.5', '1e1', '0x1'] as $bad) {
                $this->assertSame(SkipReason::TargetMissing, $k->check(new RewardSpec($kind, $bad, RewardDuration::productDefault())), "{$kind} {$bad}");
            }
            $this->assertNull($k->check(new RewardSpec($kind, (string) $ware, RewardDuration::productDefault())));
            $this->assertSame([], $k->labels(['1e1', $ware . 'abc']));
        }
        // the older ports answer as the kinds do (they hold no logic of their own)
        $port = app(\App\Services\Rewards\RewardGrant::class);
        $this->assertSame(SkipReason::TargetMissing, $port->for('event_ware')->check(new RewardSpec('event_ware', $ware . 'e0', RewardDuration::productDefault())));
        $this->assertSame(SkipReason::TargetMissing, $port->for('ware')->check(new RewardSpec('ware', $ware . 'e0', RewardDuration::productDefault())));
        $this->assertFalse($port->for('event_ware')->grant($user, new RewardSpec('event_ware', '1e1', RewardDuration::productDefault()), \App\Services\Rewards\RewardSource::stored('unit-origin'))->isGranted());
        $this->assertSame(0, DB::table('packs')->where('user_id', $user)->count());
    }

    public function test_the_older_ware_port_tells_a_product_held_for_good_apart_as_the_kind_does(): void
    {
        $user = $this->user();
        $ware = $this->ware();
        DB::table('packs')->insert(['user_id' => $user, 'target_id' => $ware, 'type' => 5, 'get_type' => 4, 'num' => 1, 'expire' => 0, 'days' => 0, 'receive_type' => 'not-sending', 'created_at' => now(), 'updated_at' => now()]);
        $out = app(\App\Services\Rewards\RewardGrant::class)->for('ware')->grant($user, new RewardSpec('ware', $ware, RewardDuration::days(5)), \App\Services\Rewards\RewardSource::stored('unit-origin'));

        $this->assertSame(SkipReason::HeldForever, $out->reason());
    }
}
