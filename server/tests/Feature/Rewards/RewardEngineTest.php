<?php

namespace Tests\Feature\Rewards;

use App\Models\User;
use App\Rewards\Concerns\HoldsRewardTarget;
use App\Rewards\Contracts\RevocableKind;
use App\Rewards\KeyedOrigin;
use App\Rewards\NullRewardKind;
use App\Rewards\RewardContext;
use App\Rewards\RewardItem;
use App\Rewards\RewardKinds;
use App\Rewards\RewardNotGiven;
use App\Rewards\Rewards;
use App\Rewards\RewardSurfaces;
use App\Services\Rewards\RewardGrant;
use App\Services\Rewards\RewardSource;
use App\Services\Rewards\SkipReason;
use App\Support\Rewards\RewardPickers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use ReflectionMethod;
use Tests\Feature\Rewards\Support\CostedProbeKind;
use Tests\Feature\Rewards\Support\NonRevocableProbeKind;
use Tests\Feature\Rewards\Support\ProbeKind;
use Tests\TestCase;

/**
 * The engine's order of operations, on the real database: the ledger row first (by the payment's name), the kind second, a skip gives the row
 * back, a failure takes the whole call back. Every kind here writes to the database (the user counter column), so "nothing stayed" is measured,
 * not assumed.
 */
class RewardEngineTest extends TestCase
{
    use DatabaseTransactions;

    private ProbeKind $probe;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(RewardKinds::class, $kinds = new RewardKinds());
        $this->app->instance(RewardSurfaces::class, new RewardSurfaces());
        $this->app->instance(RewardPickers::class, new RewardPickers());
        $this->app->instance(RewardGrant::class, new RewardGrant());
        $this->app->forgetInstance(Rewards::class);
        // the engine pays only on a surface somebody registered
        $surfaces = app(\App\Rewards\RewardSurfaces::class);
        $surfaces->has('unit') || $surfaces->register('unit', owner: 'qa_surface');
        $kinds->register($this->probe = new ProbeKind('probe'));
        $this->user = User::factory()->create(['android_version' => 0, 'notification_id' => null]);
    }

    private function balance(): int
    {
        return (int) DB::table('users')->where('id', $this->user->id)->value('android_version');
    }

    private function rows(?string $key = null): int
    {
        $q = DB::table('reward_grants')->where('user_id', $this->user->id);

        return $key === null ? $q->count() : $q->where('ledger_key', $key)->count();
    }

    private function engine(): Rewards
    {
        return app(Rewards::class);
    }

    private function register(ProbeKind $kind): ProbeKind
    {
        app(RewardKinds::class)->register($kind);

        return $kind;
    }

    public function test_an_item_is_given_and_written_to_the_ledger_with_what_the_caller_said(): void
    {
        $result = $this->engine()->give('unit', $this->user, [new RewardItem('probe', 7, 3, 55)], new RewardContext(key: 'unit:win', origin: 'unit-origin'));

        $this->assertTrue($result->outcomes()[0]->isGranted());
        $this->assertCount(1, $result->granted());
        $this->assertSame(1, $this->balance());
        $row = DB::table('reward_grants')->where('user_id', $this->user->id)->first();
        $this->assertSame(['unit', 'probe', '7', 3, 'unit:win|55', 'unit-origin'], [$row->surface, $row->kind, $row->target, (int) $row->duration_days, $row->ledger_key, $row->origin]);
        $this->assertNotNull($row->granted_at);
        $this->assertNull($row->revoked_at);
    }

    public function test_the_same_payment_twice_is_given_once_and_the_second_call_has_no_side_effect(): void
    {
        $ctx = new RewardContext(key: 'unit:win');
        $this->engine()->give('unit', $this->user, [new RewardItem('probe', 7, null, 1)], $ctx);
        $again = $this->engine()->give('unit', $this->user, [new RewardItem('probe', 7, null, 1)], $ctx);

        $this->assertSame(SkipReason::Duplicate, $again->outcomes()[0]->reason());
        $this->assertSame([], $again->granted());
        $this->assertFalse($again->anySkipped(), 'a repeat is not a failure');
        $this->assertSame(1, $this->balance(), 'the kind was not asked the second time');
        $this->assertCount(1, $this->probe->granted);
        $this->assertSame(1, $this->rows());
    }

    public function test_the_items_of_one_call_are_named_by_their_row_or_by_their_place(): void
    {
        $this->engine()->give('unit', $this->user, [new RewardItem('probe', 7, null, 5), new RewardItem('probe', 7), new RewardItem('probe', 7)], new RewardContext(key: 'unit:k'));

        $this->assertEqualsCanonicalizing(['unit:k|5', 'unit:k:1', 'unit:k:2'], DB::table('reward_grants')->where('user_id', $this->user->id)->pluck('ledger_key')->all());
        $this->assertSame(3, $this->balance());
    }

    public function test_an_item_with_no_key_is_always_given_and_always_written(): void
    {
        $this->engine()->give('unit', $this->user, [new RewardItem('probe', 7)], new RewardContext());
        $this->engine()->give('unit', $this->user, [new RewardItem('probe', 7)], new RewardContext());

        $this->assertSame(2, $this->balance());
        $this->assertSame(2, $this->rows());
    }

    public function test_a_skip_gives_the_row_back_and_does_not_burn_the_name(): void
    {
        $fixed = false;
        $kind = $this->register(new ProbeKind('late', skipWhen: function () use (&$fixed) {
            return $fixed ? null : SkipReason::TargetMissing;
        }));
        $ctx = new RewardContext(key: 'unit:late');
        Log::spy();

        $first = $this->engine()->give('unit', $this->user, [new RewardItem('late', 7, null, 1)], $ctx);
        $this->assertSame(SkipReason::TargetMissing, $first->outcomes()[0]->reason());
        $this->assertSame(0, $this->rows(), 'the row went back with the skip');
        $this->assertTrue($first->anySkipped());
        Log::shouldHaveReceived('error')->once();

        $fixed = true;
        $second = $this->engine()->give('unit', $this->user, [new RewardItem('late', 7, null, 1)], $ctx);
        $this->assertTrue($second->outcomes()[0]->isGranted(), 'the same name is given once the item is mended');
        $this->assertSame(1, $this->rows('unit:late|1'));
        $this->assertCount(1, $kind->granted);
    }

    public function test_a_kind_that_throws_takes_the_whole_call_back_with_its_rows_and_its_writes(): void
    {
        $this->register(new ProbeKind('bad', throwWhen: fn () => true));

        try {
            $this->engine()->give('unit', $this->user, [new RewardItem('probe', 7, null, 1), new RewardItem('bad', 7, null, 2)], new RewardContext(key: 'unit:t'));
            $this->fail('the failure was swallowed');
        } catch (\RuntimeException $e) {
            $this->assertSame('the kind failed after it wrote', $e->getMessage());
        }

        $this->assertSame(0, $this->rows(), 'no row of the call stayed');
        $this->assertSame(0, $this->balance(), 'the first item was taken back with the failing one');
    }

    public function test_an_atomic_call_with_one_refused_item_leaves_nothing_of_the_others(): void
    {
        $this->register(new ProbeKind('refuses', skipWhen: fn () => SkipReason::TargetMissing));

        try {
            $this->engine()->give(
                'unit',
                $this->user,
                [new RewardItem('probe', 7, null, 1), new RewardItem('probe', 7, null, 2), new RewardItem('refuses', 7, null, 3)],
                new RewardContext(key: 'unit:a', atomic: true)
            );
            $this->fail('an atomic call must refuse');
        } catch (RewardNotGiven $e) {
            $this->assertSame('refuses', $e->item->kind);
            $this->assertSame(SkipReason::TargetMissing, $e->reason);
        }

        $this->assertSame(0, $this->rows());
        $this->assertSame(0, $this->balance(), 'the two items before the refusal were taken back');
    }

    public function test_an_atomic_call_is_not_undone_by_a_repeat(): void
    {
        $ctx = new RewardContext(key: 'unit:a', atomic: true);
        $this->engine()->give('unit', $this->user, [new RewardItem('probe', 7, null, 1)], $ctx);
        $result = $this->engine()->give('unit', $this->user, [new RewardItem('probe', 7, null, 1)], $ctx);

        $this->assertSame(SkipReason::Duplicate, $result->outcomes()[0]->reason());
        $this->assertSame(1, $this->balance());
    }

    public function test_a_call_that_is_not_atomic_pays_the_others_when_one_is_refused(): void
    {
        $this->register(new ProbeKind('refuses', skipWhen: fn () => SkipReason::TargetMissing));

        $result = $this->engine()->give('unit', $this->user, [new RewardItem('refuses', 7, null, 1), new RewardItem('probe', 7, null, 2)], new RewardContext(key: 'unit:n'));

        $this->assertSame([false, true], array_map(fn ($o) => $o->isGranted(), $result->outcomes()));
        $this->assertEquals([new RewardItem('probe', 7, null, 2)], $result->granted());
        $this->assertSame(1, $this->balance());
        $this->assertSame(1, $this->rows());
    }

    public function test_a_failure_inside_the_callers_own_transaction_takes_back_only_the_engines_part(): void
    {
        $this->register(new ProbeKind('bad', throwWhen: fn () => true));

        DB::transaction(function () {
            DB::table('users')->where('id', $this->user->id)->increment('android_version', 100);
            try {
                $this->engine()->give('unit', $this->user, [new RewardItem('probe', 7, null, 1), new RewardItem('bad', 7, null, 2)], new RewardContext(key: 'unit:s'));
            } catch (\RuntimeException) {
            }
        });

        $this->assertSame(100, $this->balance(), 'the caller keeps its own write, the engine left nothing');
        $this->assertSame(0, $this->rows());
    }

    public function test_a_key_must_begin_with_its_surface_and_fit_the_column(): void
    {
        foreach (['other:k', 'unit', 'unit:' . str_repeat('x', 130), 'unit:a#1', 'unit:a b'] as $key) {
            try {
                $this->engine()->give('unit', $this->user, [new RewardItem('probe', 7, null, 1)], new RewardContext(key: $key));
                $this->fail('accepted the key ' . $key);
            } catch (\InvalidArgumentException) {
                $this->assertSame(0, $this->balance());
                $this->assertSame(0, $this->rows());
            }
        }
    }

    public function test_a_kind_nobody_serves_is_refused_at_error_level_and_writes_nothing(): void
    {
        Log::spy();
        $result = $this->engine()->give('unit', $this->user, [new RewardItem('ghost', 7, null, 1)], new RewardContext(key: 'unit:g'));

        $this->assertSame(SkipReason::FeatureClosed, $result->outcomes()[0]->reason());
        $this->assertInstanceOf(NullRewardKind::class, app(RewardKinds::class)->for('ghost'));
        $this->assertSame(0, $this->rows());
        Log::shouldHaveReceived('error')->atLeast()->once();
    }

    public function test_a_closed_kind_is_not_given_and_does_not_hold_the_name(): void
    {
        $closed = $this->register(new ProbeKind('closed', on: false));
        Log::spy();

        $out = $this->engine()->give('unit', $this->user, [new RewardItem('closed', 7, null, 1)], new RewardContext(key: 'unit:c'))->outcomes()[0];

        $this->assertSame(SkipReason::FeatureClosed, $out->reason());
        $this->assertSame([], $closed->granted);
        $this->assertSame(0, $this->rows());
        Log::shouldHaveReceived('error')->once();
    }

    public function test_a_surface_can_exclude_a_kind_and_so_can_a_kind_exclude_a_surface(): void
    {
        app(RewardSurfaces::class)->register('banned', 'unit_owner', excludes: ['probe']);
        $picky = $this->register(new ProbeKind('picky', notAt: ['unit']));

        foreach ([['banned', 'probe'], ['unit', 'picky']] as [$surface, $kind]) {
            $this->assertFalse($this->engine()->payable($surface, $kind, 7), "$surface/$kind payable");
            $this->assertArrayNotHasKey($kind, $this->engine()->options($surface));
            $out = $this->engine()->give($surface, $this->user, [new RewardItem($kind, 7, null, 1)], new RewardContext(key: "$surface:x"))->outcomes()[0];
            $this->assertSame(SkipReason::FeatureClosed, $out->reason(), "$surface/$kind");
        }
        $this->assertSame([], $picky->granted);
        $this->assertSame(0, $this->balance());
        $this->assertTrue($this->engine()->payable('unit', 'probe', 7));
    }

    public function test_the_row_records_what_the_prize_cost_in_coins_and_the_rate_of_that_moment(): void
    {
        $this->register(new CostedProbeKind('costed', 250));
        $this->register(new CostedProbeKind('negative', -40));
        DB::table('configs')->where('name', 'one_usd_value_in_coins')->delete();
        DB::table('configs')->insert(['name' => 'one_usd_value_in_coins', 'value' => '7000', 'created_at' => now(), 'updated_at' => now()]);

        $this->engine()->give('unit', $this->user, [new RewardItem('costed', 7, null, 1), new RewardItem('probe', 7, null, 2), new RewardItem('negative', 7, null, 3)], new RewardContext(key: 'unit:cost'));

        $rows = DB::table('reward_grants')->where('user_id', $this->user->id)->orderBy('id')->get();
        $this->assertSame([250, 0, 0], $rows->map(fn ($r) => (int) $r->cost_coins)->all(), 'a kind that says its cost is recorded; one that does not, or says less than nothing, is 0');
        $this->assertSame(['7000.000000', '7000.000000', '7000.000000'], $rows->pluck('rate_n')->all());

        DB::table('configs')->where('name', 'one_usd_value_in_coins')->update(['value' => '7500.5']);
        $this->engine()->give('unit', $this->user, [new RewardItem('costed', 7, null, 9)], new RewardContext(key: 'unit:cost2'));
        $this->assertSame('7500.500000', DB::table('reward_grants')->where('ledger_key', 'unit:cost2|9')->value('rate_n'), 'the rate of THAT moment, not the first one');
        $this->assertSame('7000.000000', DB::table('reward_grants')->where('ledger_key', 'unit:cost|1')->value('rate_n'), 'the old row keeps the rate it was given at');
    }

    public function test_a_platform_with_no_rate_writes_null_and_a_bad_one_too(): void
    {
        foreach ([null, '0', '-3', 'abc'] as $value) {
            DB::table('configs')->where('name', 'one_usd_value_in_coins')->delete();
            if ($value !== null) {
                DB::table('configs')->insert(['name' => 'one_usd_value_in_coins', 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->engine()->give('unit', $this->user, [new RewardItem('probe', 7)], new RewardContext());
        }

        $this->assertSame([null, null, null, null], DB::table('reward_grants')->where('user_id', $this->user->id)->orderBy('id')->pluck('rate_n')->all());
        $this->assertSame(4, $this->rows());
    }

    public function test_one_surface_has_one_owner(): void
    {
        $surfaces = new RewardSurfaces();
        $surfaces->register('s', 'a');
        $surfaces->register('s', 'a', coinReason: 'x');
        $this->expectException(\LogicException::class);
        $surfaces->register('s', 'b');
    }

    public function test_a_kind_that_carries_its_own_duration_is_handed_no_days(): void
    {
        $own = $this->register(new ProbeKind('own', days: false));

        $this->engine()->give('unit', $this->user, [new RewardItem('own', 7, 30, 1), new RewardItem('probe', 7, 30, 2)], new RewardContext(key: 'unit:d'));

        $this->assertNull($own->granted[0][2]);
        $this->assertSame(30, $this->probe->granted[0][2]);
        $this->assertNull(DB::table('reward_grants')->where('ledger_key', 'unit:d|1')->value('duration_days'));
    }

    public function test_a_kind_reads_the_message_and_the_key_from_the_origin_it_is_handed(): void
    {
        $this->engine()->give('unit', $this->user, [new RewardItem('probe', 7, null, 9)], new RewardContext(key: 'unit:m', origin: 'Milestone:12', sender: 5, message: 'well done', image: 'x.png', pack: 'event'));

        $origin = $this->probe->granted[0][3];
        $this->assertSame('Milestone:12', $origin->value());
        $this->assertInstanceOf(KeyedOrigin::class, $origin);
        $this->assertSame('unit:m|9', $origin->key(), 'the older contract still sees the key (the coins kind reads it so)');
        $ctx = RewardContext::of($origin);
        $this->assertSame(['well done', 'x.png', 5, 'event', 'unit'], [$ctx->message, $ctx->image, $ctx->sender, $ctx->pack, $ctx->surface]);
    }

    public function test_the_origin_defaults_to_the_surface_and_the_surface_may_name_it(): void
    {
        app(RewardSurfaces::class)->register('named', 'o', coinReason: 'host-level', origin: 'host-level-origin');
        $this->engine()->give('named', $this->user, [new RewardItem('probe', 7)], new RewardContext());
        $this->engine()->give('unit', $this->user, [new RewardItem('probe', 7)], new RewardContext());

        $this->assertSame('host-level-origin', $this->probe->granted[0][3]->value());
        $this->assertSame('unit', $this->probe->granted[1][3]->value());
        $this->assertSame('host-level', RewardContext::of($this->probe->granted[0][3])->coinReason());
    }

    public function test_revoke_asks_a_kind_that_can_and_stamps_the_ledger_and_refuses_one_that_cannot(): void
    {
        $this->engine()->give('unit', $this->user, [new RewardItem('probe', 7, null, 1)], new RewardContext(key: 'unit:r', origin: 'Role:3'));
        $this->engine()->give('unit', $this->user, [new RewardItem('probe', 7, null, 2)], new RewardContext(key: 'unit:r2', origin: 'Role:4'));

        $out = $this->engine()->revoke('probe', $this->user, 7, RewardSource::stored('Role:3'));

        $this->assertTrue($out->isRevoked());
        $this->assertSame([[$this->user->id, 7, 'Role:3']], $this->probe->revoked);
        $this->assertNotNull(DB::table('reward_grants')->where('ledger_key', 'unit:r|1')->value('revoked_at'));
        $this->assertNull(DB::table('reward_grants')->where('ledger_key', 'unit:r2|2')->value('revoked_at'), 'only the rows of that origin');
        $this->assertNull(DB::table('reward_grants')->where('origin', 'Role:4')->value('revoked_at'));

        app(RewardKinds::class)->register(new NonRevocableProbeKind('coins'));
        $this->assertNotInstanceOf(RevocableKind::class, app(RewardKinds::class)->for('coins'));
        $this->assertFalse($this->engine()->revoke('coins', $this->user, 5, RewardSource::stored('Role:3'))->isRevoked());
        $this->assertFalse($this->engine()->revoke('ghost', $this->user, 5, RewardSource::stored('Role:3'))->isRevoked());
    }

    public function test_the_old_single_item_grant_is_unchanged_and_writes_no_ledger_row(): void
    {
        $out = $this->engine()->grant('unit', $this->user, 'probe', 7, null, RewardSource::stored('old'), 'unit|1');

        $this->assertTrue($out->isGranted());
        $this->assertSame(0, $this->rows());
        $this->assertInstanceOf(KeyedOrigin::class, $this->probe->granted[0][3]);
        $this->assertSame('unit|1', $this->probe->granted[0][3]->key());
    }

    #[\PHPUnit\Framework\Attributes\Group('needs-features')]
    public function test_the_old_names_are_the_same_classes(): void
    {
        $this->assertSame(Rewards::class, (new \ReflectionClass(\Modules\Rewards\Support\Rewards::class))->getName());
        $this->assertSame(RewardKinds::class, (new \ReflectionClass(\Modules\Rewards\Support\RewardKinds::class))->getName());
        $this->assertSame(KeyedOrigin::class, (new \ReflectionClass(\Modules\Rewards\Support\KeyedOrigin::class))->getName());
        $this->assertSame(\App\Rewards\Contracts\RewardKind::class, (new \ReflectionClass(\Modules\Rewards\Contracts\RewardKind::class))->getName());
        $this->assertTrue((new \ReflectionClass(\Modules\Rewards\Contracts\RewardKind::class))->isInterface());
        $this->assertInstanceOf(\App\Rewards\Contracts\RewardKind::class, new \Modules\Wallet\Services\Rewards\CoinsKind());
    }

    public function test_the_model_trait_reads_the_one_column_for_every_field_a_form_posts(): void
    {
        $row = new class extends \Illuminate\Database\Eloquent\Model {
            use HoldsRewardTarget;

            protected $guarded = [];

            public function rewardSurface(): string
            {
                return 'unit';
            }
        };
        $row->setRawAttributes(['type' => 'probe', 'target' => '7', 'expire' => 3]);

        foreach (['target9', 'target_coins', 'target3'] as $field) {
            $this->assertSame('7', $row->getAttribute($field), "$field reads the one column");
        }
        $this->assertSame('probe', $row->getAttribute('type'));
        $this->assertSame(3, $row->getAttribute('expire'));
    }

    public function test_the_trait_writes_the_column_from_the_picked_kinds_field_and_drops_the_rest(): void
    {
        $row = new class extends \Illuminate\Database\Eloquent\Model {
            use HoldsRewardTarget;

            protected $guarded = [];

            protected $table = 'reward_grants';

            public function rewardSurface(): string
            {
                return 'unit';
            }

            public function rewardColumns(): array
            {
                return ['type' => 'kind', 'target' => 'target', 'days' => 'days'];
            }
        };
        $row->kind = 'probe';
        $row->target = '1';
        request()->merge(['target9' => '7', 'target_coins' => '']);
        $row->setRawAttributes(['kind' => 'probe', 'target' => '1', 'target9' => '', 'target_coins' => '']);
        (new ReflectionMethod($row, 'fireModelEvent'))->invoke($row, 'creating', false);

        $this->assertSame('7', $row->getAttributes()['target']);
        $this->assertArrayNotHasKey('target9', $row->getAttributes());
        $this->assertArrayNotHasKey('target_coins', $row->getAttributes());
    }
}
