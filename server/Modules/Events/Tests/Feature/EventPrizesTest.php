<?php

namespace Modules\Events\Tests\Feature;

use App\Models\User;
use App\Services\Rewards\RewardSource;
use App\Services\Rewards\SkipReason;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\EventChargeKing\Entities\RewardTarget;
use Modules\EventChargeKing\Support\TierPrizes;
use Modules\Events\Entities\Reward;
use Modules\Events\Support\EventPrizes;
use Tests\TestCase;

/**
 * The events pay, list and name their prizes only through the Rewards feature, whatever the event: a prize that cannot be paid is not paid,
 * the payment carries the event's origin and the key of this one payment, and the charge tiers' prize helper is the same code.
 */
class EventPrizesTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<array> */
    private array $credits = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->credits = [];
        FeatureCalls::register('wallet.credit_coins', 'wallet', function (...$args) {
            $this->credits[] = $args;

            return 1;
        });
    }

    private function prize(string $type, $target, ?int $expire = null): Reward
    {
        return new Reward(['type' => $type, 'target' => $target, 'expire' => $expire, 'level' => 1]);
    }

    public function test_a_coin_prize_is_paid_once_with_the_events_origin_and_the_key_of_this_payment(): void
    {
        $user = User::factory()->create(['notification_id' => null]);

        $out = EventPrizes::grant('weekly_star', $user, $this->prize('coins', '50'), RewardSource::stored('weekly-star'), 'weekly_star:9:3');

        $this->assertTrue($out->isGranted());
        $this->assertSame([[$user->id, 50, 'weekly-star', 'weekly_star:9:3']], $this->credits);
    }

    public function test_a_prize_that_is_not_payable_is_not_paid(): void
    {
        $user = User::factory()->create(['notification_id' => null]);

        foreach (['0', '-5', 'abc'] as $amount) {
            $this->assertFalse(EventPrizes::payable('weekly_star', $this->prize('coins', $amount)), "coins {$amount}");
            $this->assertNull(EventPrizes::grant('weekly_star', $user, $this->prize('coins', $amount), RewardSource::stored('weekly-star'), 'k'));
        }
        $this->assertNull(EventPrizes::grant('weekly_star', $user, $this->prize('no_such_kind', '1'), RewardSource::stored('weekly-star'), 'k'), 'a kind nobody serves');
        $this->assertSame([], $this->credits, 'nothing reached the wallet');
    }

    public function test_the_wallet_not_answering_is_not_a_payment(): void
    {
        FeatureCalls::register('wallet.credit_coins', 'wallet', fn (...$args) => null);
        $user = User::factory()->create(['notification_id' => null]);

        $out = EventPrizes::grant('weekly_cp', $user, $this->prize('coins', '10'), RewardSource::stored('weekly-cp'), 'weekly-cp:1:1:' . $user->id);

        $this->assertFalse($out->isGranted());
        $this->assertSame(SkipReason::FeatureClosed, $out->reason());
    }

    public function test_the_charge_tiers_prize_helper_is_the_events_code_on_its_own_surface(): void
    {
        $user = User::factory()->create(['notification_id' => null]);
        $tier = new RewardTarget(['type' => 'coins', 'target' => '70', 'charge_event_id' => 4]);
        $tier->id = 8;

        $this->assertTrue(TierPrizes::payable($tier));
        $this->assertTrue(TierPrizes::grant($user, $tier, '2026-11')->isGranted());
        $this->assertSame([[$user->id, 70, 'charge-event', 'charge_king:' . $user->id . ':4:2026-11:8']], $this->credits);
        $this->assertSame(array_keys(EventPrizes::offered('charge_king')), array_keys(TierPrizes::offered()));
    }

    public function test_the_forms_fields_all_read_the_one_column_and_the_picked_kinds_field_writes_it(): void
    {
        $prize = $this->prize('coins', '12');

        $this->assertSame('12', $prize->target_coins);
        $this->assertSame('12', $prize->target1);
        $this->assertSame('target_coins', EventPrizes::field('weekly_star', 'coins'));
        $this->assertSame('weekly_star', $prize->prizeSurface());
    }

    public function test_the_prize_is_named_and_pictured_by_rewards_and_a_coin_has_the_coin_picture(): void
    {
        $prize = $this->prize('coins', '1500');

        $this->assertStringContainsString('1,500', (string) EventPrizes::label($prize)['name']);
        $this->assertStringEndsWith('coin.png', EventPrizes::image($prize), 'the coin the wallet names: the admin picture, else the one it ships');
        $this->assertFalse(EventPrizes::hasDays('weekly_star', 'coins'));
    }
}
