<?php

namespace Modules\Rewards\Tests\Feature;

use App\Models\User;
use App\Services\Rewards\RewardGrant;
use App\Services\Rewards\RewardSource;
use App\Services\Rewards\SkipReason;
use App\Support\FeatureCalls;
use App\Support\Rewards\RewardPickers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Services\Rewards\CoinsKind;
use App\Rewards\RewardKinds;
use App\Rewards\Rewards;
use Modules\Rewards\Tests\Support\GizmoKind;
use Modules\Wallet\Services\Ledger\IdempotencyKeyConflict;
use Tests\TestCase;

/**
 * Two things the consumer says when it asks Rewards to pay, and Rewards used to be blind to: WHERE it pays (the surface: the owner decision
 * of 2026-10-08 keeps coins off the admin package, the agency positions and the country/region rewards, and that held in the form's list
 * only), and WHICH payment this is (the key: the wallet credits nothing the second time it sees one). The coins go through the real wallet.
 */
class RewardsSurfaceAndKeyTest extends TestCase
{
    use DatabaseTransactions;

    private array $before = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->before = ['pickers' => (new \ReflectionProperty(RewardPickers::class, 'pickers'))->getValue(), 'calls' => (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue()];
        $fresh = new RewardKinds();
        $this->app->instance(RewardKinds::class, $fresh);
        $this->app->instance(RewardPickers::class, new RewardPickers());
        $this->app->instance(RewardGrant::class, new RewardGrant());
        $this->app->forgetInstance(Rewards::class);
        $fresh->register(new CoinsKind());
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

    private function balance(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    public function test_coins_are_payable_and_given_with_a_record_on_the_surfaces_that_used_to_ban_them(): void
    {
        $this->needsWallet();
        $rewards = app(Rewards::class);
        $user = User::factory()->create(['coin_balance' => 10, 'notification_id' => null]);

        foreach (['admin_package', 'agency_position', 'country_region'] as $surface) {
            $this->assertTrue($rewards->payable($surface, 'coins', '50'), $surface);
            $out = $rewards->grant($surface, $user, 'coins', '50', null, RewardSource::stored('gift-ranking'));
            $this->assertTrue($out->isGranted(), $surface);
        }
        $this->assertSame(10 + 150, $this->balance($user), 'the coins were credited, each one through the wallet (a ledger line)');

        foreach (['ranking', 'events', 'host_level', 'room_target'] as $surface) {
            $this->assertTrue($rewards->payable($surface, 'coins', '50'), $surface);
        }
        $this->assertTrue($rewards->grant('ranking', $user, 'coins', '50', null, RewardSource::stored('gift-ranking'))->isGranted());
        $this->assertSame(210, $this->balance($user));
    }

    public function test_any_kind_is_paid_only_where_it_is_offered(): void
    {
        $k = new GizmoKind('gizmo', true, ['admin_package']);
        app(RewardKinds::class)->register($k);
        $rewards = app(Rewards::class);
        $user = User::factory()->create(['notification_id' => null]);

        $this->assertTrue($rewards->payable('ranking', 'gizmo', 7));
        $this->assertFalse($rewards->payable('admin_package', 'gizmo', 7));
        $this->assertFalse($rewards->grant('admin_package', $user, 'gizmo', 7, 3, RewardSource::stored('unit'))->isGranted());
        $this->assertSame([], $k->granted, 'the kind was not asked');
        $this->assertTrue($rewards->grant('ranking', $user, 'gizmo', 7, 3, RewardSource::stored('unit'))->isGranted());
        $this->assertCount(1, $k->granted);
    }

    public function test_the_key_of_a_payment_reaches_the_wallet_and_a_repeat_credits_nothing(): void
    {
        $this->needsWallet();
        $rewards = app(Rewards::class);
        $user = User::factory()->create(['coin_balance' => 0, 'notification_id' => null]);
        $origin = RewardSource::stored('gift-ranking');

        $this->assertTrue($rewards->grant('ranking', $user, 'coins', '50', null, $origin, 'unit|1')->isGranted());
        $this->assertTrue($rewards->grant('ranking', $user, 'coins', '50', null, $origin, 'unit|1')->isGranted(), 'the repeat is answered, not refused');
        $this->assertSame(50, $this->balance($user), 'the same payment twice credits once');

        $this->assertTrue($rewards->grant('ranking', $user, 'coins', '50', null, $origin, 'unit|2')->isGranted());
        $this->assertSame(100, $this->balance($user), 'another payment is another credit');

        $rewards->grant('ranking', $user, 'coins', '50', null, $origin);
        $rewards->grant('ranking', $user, 'coins', '50', null, $origin);
        $this->assertSame(200, $this->balance($user), 'with no key nothing is deduplicated: the consumer\'s own claim is the guard');

        try {
            $rewards->grant('ranking', $user, 'coins', '70', null, $origin, 'unit|1');
            $this->fail('one key for two different amounts');
        } catch (IdempotencyKeyConflict) {
            $this->assertSame(200, $this->balance($user), 'a key reused for another amount credits nothing');
        }
    }

    public function test_what_the_wallet_does_not_answer_is_not_a_payment(): void
    {
        $seen = [];
        FeatureCalls::register('wallet.credit_coins', 'wallet', function (...$args) use (&$seen) {
            $seen[] = $args;

            return $args[1] === 5 ? null : 1;
        });
        $rewards = app(Rewards::class);
        $user = User::factory()->create(['coin_balance' => 0, 'notification_id' => null]);
        $origin = RewardSource::stored('gift-ranking');

        $out = $rewards->grant('ranking', $user, 'coins', '5', null, $origin, 'k1');
        $this->assertFalse($out->isGranted(), 'the wallet gave back nothing: nothing was credited, so nothing was given');
        $this->assertSame(SkipReason::FeatureClosed, $out->reason());

        $this->assertTrue($rewards->grant('ranking', $user, 'coins', '6', null, $origin, 'k2')->isGranted());
        $this->assertTrue($rewards->grant('ranking', $user, 'coins', '7', null, $origin)->isGranted());
        $this->assertSame([[$user->id, 5, 'gift-ranking', 'k1'], [$user->id, 6, 'gift-ranking', 'k2'], [$user->id, 7, 'gift-ranking', null]], $seen, 'the amount, the reason and the key as sent');
    }
}
