<?php

namespace Modules\Rewards\Tests\Feature;

// The tests of this feature run against a database with the features they pay through installed AND open (a test that needs one it does not
// find skips or fails, on purpose). On a database that only ran `migrate` (APP_ENV=testing, your own appgo_test_<x>):
//   for s in rewards wallet animated_media mall gifts special_id ranking ranking_rewards daily_prize events achievement badges vip; do
//       php artisan feature:install $s --apply --force && php artisan feature:open $s; done; php artisan feature:clear
// and every Modules/Rewards file signed (`feature:catalogue rewards --sign ...`): a stale signature switches the feature off without a word.

use App\Models\User;
use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RewardGrant;
use App\Services\Rewards\RewardSource;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use App\Support\FeatureCalls;
use App\Support\Rewards\RewardPickers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Rewards\Contracts\RewardKind;
use Modules\Wallet\Services\Rewards\CoinsKind;
use App\Rewards\RewardKinds;
use App\Rewards\RewardContext;
use App\Rewards\RewardItem;
use App\Rewards\RewardSurfaces;
use App\Rewards\RewardUsage;
use App\Rewards\Rewards;
use Modules\Rewards\Support\UnservedKind;
use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/**
 * The reward kinds registry, the coins kind, the grant, and "where is it used". No feature is named: a kind exists only when its owner
 * registered it, and the one kind Rewards carries itself (coins) needs only the wallet call.
 */
class RewardsTest extends TestCase
{
    use DatabaseTransactions;

    private array $before = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->before = ['pickers' => (new \ReflectionProperty(RewardPickers::class, 'pickers'))->getValue(), 'calls' => (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue()];
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(RewardPickers::class, 'pickers'))->setValue(null, $this->before['pickers']);
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->before['calls']);
        parent::tearDown();
    }

    private function needsWallet(): void
    {
        if (! FeatureCalls::has('wallet.credit_coins')) {
            $this->markTestSkipped('needs the wallet feature to answer wallet.credit_coins');
        }
    }

    private function user(int $coins = 0): User
    {
        return User::factory()->create(['coin_balance' => $coins, 'notification_id' => null]);
    }

    /** a server where no feature registered anything in the older base ports: only what Rewards carries itself is left */
    private function bareServer(): void
    {
        RewardPickers::flush();
        $this->app->instance(RewardPickers::class, new RewardPickers());
        $this->app->instance(RewardGrant::class, new RewardGrant());
        // a fresh list held by the container: forgetting it would build it again, and building it runs every feature's registration (the
        // store's ware kind among them), so "bare" would not be bare
        $fresh = new RewardKinds();
        $this->app->instance(RewardKinds::class, $fresh);
        $fresh->register(new CoinsKind());
        $this->app->forgetInstance(Rewards::class);
    }

    private function kind(string $key, bool $on = true, array $not = []): RewardKind
    {
        return new class($key, $on, $not) implements RewardKind {
            public array $granted = [];

            public function __construct(private string $k, private bool $on, private array $not)
            {
            }

            public function key(): string
            {
                return $this->k;
            }

            public function label(): string
            {
                return 'Label ' . $this->k;
            }

            public function available(): bool
            {
                return $this->on;
            }

            public function offeredAt(string $surface): bool
            {
                return ! in_array($surface, $this->not, true);
            }

            public function isAmount(): bool
            {
                return false;
            }

            public function selectable(): ?array
            {
                return ['selectable' => 'X\\Picker', 'field' => 'target9'];
            }

            public function check(RewardSpec $spec): ?SkipReason
            {
                return (int) $spec->target === 7 ? null : SkipReason::TargetMissing;
            }

            public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome
            {
                if (($skip = $this->check($spec)) !== null) {
                    return GrantOutcome::skipped($skip);
                }
                $this->granted[] = [$userId, $spec->target, $spec->duration->inDays(), $origin->value()];

                return GrantOutcome::granted();
            }

            public function labels(array $targets): array
            {
                return [7 => ['name' => 'Seven', 'image' => null]];
            }
        };
    }

    public function test_without_any_other_feature_the_kinds_vanish_and_coins_stay(): void
    {
        $this->needsWallet();
        $this->bareServer();
        $rewards = app(Rewards::class);

        $this->assertSame(['coins'], array_keys($rewards->options('ranking')));
        $this->assertSame([], $rewards->pickers('ranking'), 'coins are typed, not picked');
        $this->assertFalse($rewards->payable('ranking', 'ware', 1));
        $this->assertFalse($rewards->payable('ranking', 'vip', 1));
        $this->assertInstanceOf(UnservedKind::class, app(RewardKinds::class)->for('ware'));
        $this->assertTrue($rewards->payable('ranking', 'coins', '50'));
    }

    public function test_a_registered_kind_is_offered_picked_and_paid_without_rewards_knowing_its_owner(): void
    {
        $this->bareServer();
        $k = $this->kind('gizmo');
        app(RewardKinds::class)->register($k);
        $rewards = app(Rewards::class);
        $user = $this->user();

        $this->assertSame('Label gizmo', $rewards->options('ranking')['gizmo']);
        $this->assertSame('target9', $rewards->pickers('ranking')['gizmo']['field']);
        $this->assertTrue($rewards->payable('ranking', 'gizmo', 7));
        $this->assertFalse($rewards->payable('ranking', 'gizmo', 8), 'a missing item is not payable');

        $out = $rewards->grant('ranking', $user, 'gizmo', 7, 3, RewardSource::stored('unit'));
        $this->assertTrue($out->isGranted());
        $this->assertSame([[$user->id, 7, 3, 'unit']], $k->granted);

        $this->assertFalse($rewards->grant('ranking', $user, 'gizmo', 8, 3, RewardSource::stored('unit'))->isGranted());
        $this->assertCount(1, $k->granted, 'a refused grant gives nothing');
    }

    public function test_a_kind_that_is_closed_is_not_offered_and_not_paid_but_old_rows_do_not_break(): void
    {
        $this->bareServer();
        app(RewardKinds::class)->register($this->kind('gone', on: false));
        $rewards = app(Rewards::class);

        $this->assertArrayNotHasKey('gone', $rewards->options('ranking'));
        $this->assertFalse($rewards->payable('ranking', 'gone', 7));
        $this->assertSame('Seven', $rewards->label('gone', 7)['name'], 'the history still names the item');
        // a row of a kind nobody serves any more: not given, nothing thrown
        $this->assertFalse($rewards->grant('ranking', $this->user(), 'never_existed', 1, 1, RewardSource::stored('unit'))->isGranted());
        $this->assertNull($rewards->label('never_existed', 1));
    }

    public function test_a_kind_that_is_only_paid_and_never_picked_is_not_a_choice_on_a_form_but_is_still_payable(): void
    {
        $this->bareServer();
        // an owner that registered a granter and no picker (the store's event ware is one)
        $this->app->make(RewardGrant::class)->register(new class implements \App\Services\Rewards\RewardGranter {
            public function type(): string { return 'paid_only'; }
            public function check(RewardSpec $spec): ?SkipReason { return null; }
            public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome { return GrantOutcome::granted(); }
            public function revoke(int $userId, int|string|null $target, GrantOrigin $origin): \App\Services\Rewards\RevokeOutcome { return \App\Services\Rewards\RevokeOutcome::nothingToRevoke(); }
            public function labels(array $targets): array { return []; }
        });
        $rewards = app(Rewards::class);

        $this->assertArrayNotHasKey('paid_only', $rewards->options('ranking'));
        $this->assertTrue($rewards->payable('ranking', 'paid_only', 1));
        $this->assertTrue($rewards->grant('ranking', $this->user(), 'paid_only', 1, null, RewardSource::stored('unit'))->isGranted());
    }

    public function test_the_surface_decides_where_a_kind_is_offered(): void
    {
        $this->bareServer();
        app(RewardKinds::class)->register($this->kind('gizmo', not: ['admin_package']));
        $rewards = app(Rewards::class);

        $this->assertArrayHasKey('gizmo', $rewards->options('ranking'));
        $this->assertArrayNotHasKey('gizmo', $rewards->options('admin_package'));
    }

    /**
     * Owner decision 2026-10-08: a package, an agency position and a country/region pool pay no coins. A surface says so with `excludes`; one nobody
     * registered says nothing, so the engine refuses to pay on it at all (it used to pay: fail-open).
     */
    public function test_give_refuses_a_surface_nobody_registered_and_a_surface_that_excludes_coins_pays_none(): void
    {
        $this->needsWallet();
        $this->bareServer();
        $this->app->instance(RewardSurfaces::class, new RewardSurfaces());
        $surfaces = app(RewardSurfaces::class);
        foreach (['admin_package', 'country_region'] as $surface) {
            $surfaces->register($surface, owner: 'qa', excludes: ['coin', 'coins']);
        }
        $surfaces->register('open_surface', owner: 'qa', coinReason: 'gift-ranking');
        $rewards = app(Rewards::class);
        $user = $this->user(10);
        $item = fn () => [new RewardItem('coins', '50', null, 1)];

        try {
            $rewards->give('agency_position', $user, $item(), new RewardContext(key: 'agency_position:t1'));
            $this->fail('a surface nobody registered was paid on');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('agency_position', $e->getMessage());
        }
        $this->assertSame(10, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'), 'nothing was paid on the surface nobody registered');

        foreach (['admin_package', 'country_region'] as $surface) {
            $this->assertArrayNotHasKey('coins', $rewards->options($surface), $surface . ' offers no coins');
            $out = $rewards->give($surface, $user, $item(), new RewardContext(key: $surface . ':t1'))->outcomes()[0];
            $this->assertFalse($out->isGranted(), $surface);
            $this->assertSame(SkipReason::FeatureClosed, $out->reason(), $surface);
        }
        $this->assertSame(10, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'), 'the surfaces that exclude coins paid none');

        $ok = $rewards->give('open_surface', $user, $item(), new RewardContext(key: 'open_surface:t1'))->outcomes()[0];
        $this->assertTrue($ok->isGranted(), 'a registered surface that excludes nothing still pays');
        $this->assertSame(60, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
    }

    public function test_coins_are_credited_once_per_grant_and_a_bad_amount_pays_nothing(): void
    {
        $this->needsWallet();
        $user = $this->user(10);
        $rewards = app(Rewards::class);

        $this->assertTrue($rewards->grant('ranking', $user, 'coins', '50', null, RewardSource::stored('gift-ranking'))->isGranted());
        $this->assertSame(60, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));

        foreach (['0', '-5', '1.5', 'abc', '', 0] as $bad) {
            $out = $rewards->grant('ranking', $user, 'coins', $bad, null, RewardSource::stored('gift-ranking'));
            $this->assertFalse($out->isGranted(), var_export($bad, true));
            $this->assertSame(SkipReason::NotPositive, $out->reason());
        }
        $this->assertSame(60, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'), 'bad amounts left the balance alone');
    }

    public function test_an_amount_beyond_the_limit_or_beyond_an_integer_is_refused_not_saturated(): void
    {
        $this->needsWallet();
        $user = $this->user(0);
        $rewards = app(Rewards::class);

        // a digit string longer than an integer would saturate at PHP_INT_MAX when cast: nothing may be credited
        foreach (['99999999999999999999', '9223372036854775808', '1000000000001', 1_000_000_000_001, '00000000000000000005'] as $big) {
            $this->assertFalse($rewards->payable('ranking', 'coins', $big), var_export($big, true));
            $this->assertFalse($rewards->grant('ranking', $user, 'coins', $big, null, RewardSource::stored('gift-ranking'))->isGranted(), var_export($big, true));
        }
        $this->assertSame(0, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
        $this->assertTrue($rewards->payable('ranking', 'coins', '1000000000000'), 'the limit itself is a prize');
        $this->assertTrue($rewards->payable('ranking', 'coins', '0000005'), 'leading zeros are the same number');
    }

    public function test_coins_without_the_wallet_are_closed(): void
    {
        $kind = new CoinsKind();
        $calls = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $before = $calls->getValue();
        try {
            $copy = $before;
            unset($copy['wallet.credit_coins']);
            $calls->setValue(null, $copy);
            $this->assertFalse($kind->available());
            $this->assertSame(SkipReason::FeatureClosed, $kind->check(new RewardSpec('coins', 5, \App\Services\Rewards\RewardDuration::productDefault())));
        } finally {
            $calls->setValue(null, $before);
        }
    }

    public function test_the_same_key_by_another_class_is_refused_and_a_native_kind_replaces_the_old_port(): void
    {
        $this->bareServer();
        $kinds = app(RewardKinds::class);
        $kinds->register($this->kind('gizmo'));
        $kinds->register($this->kind('gizmo')); // the same class again: replaced quietly

        $other = new class implements RewardKind {
            public function key(): string { return 'gizmo'; }
            public function label(): string { return 'x'; }
            public function available(): bool { return true; }
            public function offeredAt(string $surface): bool { return true; }
            public function isAmount(): bool { return false; }
            public function selectable(): ?array { return null; }
            public function check(RewardSpec $spec): ?SkipReason { return null; }
            public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome { return GrantOutcome::granted(); }
            public function labels(array $targets): array { return []; }
        };
        try {
            $kinds->register($other);
            $this->fail('a second class took the key');
        } catch (\LogicException $e) {
            $this->assertStringContainsString("'gizmo' is already served", $e->getMessage());
        }

        // an owner that still uses the base ports is listed, and its native registration of the same key wins
        app(RewardPickers::class)->register('legacy', 'Legacy', 'X\\Picker', 'target8');
        $this->assertSame('Legacy', $kinds->all()['legacy']->label());
        $kinds->register($this->kind('legacy'));
        $this->assertSame('Label legacy', $kinds->all()['legacy']->label());
    }

    public function test_where_an_item_is_used_is_asked_to_every_reporter_and_answered_through_the_feature_call(): void
    {
        $usage = app(RewardUsage::class);
        $usage->register('one', fn (string $kind, array $targets) => $kind === 'ware' ? [['target' => $targets[0], 'reward' => 'Board A', 'url' => '/a']] : []);
        $usage->register('two', fn (string $kind, array $targets) => [['target' => 99, 'reward' => 'Other', 'url' => null]]);

        $rows = FeatureCalls::call('rewards.used_by', null, 'ware', [5, 5]);
        $this->assertSame([['target' => 5, 'reward' => 'Board A', 'url' => '/a', 'feature' => 'one'], ['target' => 99, 'reward' => 'Other', 'url' => null, 'feature' => 'two']], $rows);
        $this->assertSame([], FeatureCalls::call('rewards.used_by', null, 'ware', []), 'nothing asked, nothing answered');
        $this->assertCount(1, FeatureCalls::call('rewards.used_by', null, 'badge', [5]), 'only the reporter that answers for the kind');
    }

    public function test_a_stopped_ware_is_given_through_rewards(): void
    {
        if (! (Module::has('Mall') && Module::isEnabled('Mall')) || app(RewardPickers::class)->for('ware') === null) {
            $this->markTestSkipped('needs the store feature');
        }
        $id = DB::table('wares')->insertGetId(['name' => 'Hidden', 'enable' => 0, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 7, 'price' => 500, 'expire' => 30, 'num' => 1, 'img1' => 'a.png', 'img2' => 'a.png', 'show_img' => 'a.png', 'created_at' => now(), 'updated_at' => now()]);
        $user = $this->user();
        $rewards = app(Rewards::class);

        $this->assertTrue($rewards->payable('ranking', 'ware', $id));
        $this->assertTrue($rewards->grant('ranking', $user, 'ware', $id, 4, RewardSource::stored('unit'))->isGranted());
        $this->assertSame(1, DB::table('packs')->where('user_id', $user->id)->where('target_id', $id)->count());
        DB::table('wares')->where('id', $id)->delete();
        $this->assertFalse($rewards->payable('ranking', 'ware', $id), 'a deleted ware is not payable');
    }
}
