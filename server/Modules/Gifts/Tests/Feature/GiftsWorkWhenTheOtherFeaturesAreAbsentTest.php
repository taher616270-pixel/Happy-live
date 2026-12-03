<?php

namespace Modules\Gifts\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use App\Support\UserPayload;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Tests\TestCase;

/**
 * For every other feature the gifts used to name, one proof that the gifts keep working with it ABSENT and leave no trace of it:
 * the unit targets, the levels' exp, the delete guard of whoever holds a prize and the agencies' member lookup each
 * answer through a port / payload / feature call, and the answer without the feature is the empty one.
 */
class GiftsWorkWhenTheOtherFeaturesAreAbsentTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $payloads = [];

    /** @var array<string, mixed> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->payloads = (new \ReflectionProperty(UserPayload::class, 'parts'))->getValue();
        $this->calls = (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(UserPayload::class, 'parts'))->setValue(null, $this->payloads);
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->calls);
        parent::tearDown();
    }

    private function without(string $class, string $property, string $key): void
    {
        $all = (new \ReflectionProperty($class, $property))->getValue();
        unset($all[$key]);
        (new \ReflectionProperty($class, $property))->setValue(null, $all);
    }


    public function test_the_exp_of_a_gift_is_asked_of_the_levels_and_is_nothing_without_them(): void
    {
        $this->without(FeatureCalls::class, 'calls', 'levels.award_exp');
        $sender = User::factory()->create(['total_diamond_send' => 0, 'total_diamond_received' => 0]);
        $receiver = User::factory()->create(['agency_id' => 0, 'total_diamond_send' => 0, 'total_diamond_received' => 0]);
        $this->assertFalse(FeatureCalls::has('levels.award_exp'), 'nobody answers the exp call');

        $updater = new UpdateUserWhenSendGift();
        $updater->awardSent($sender, 500, 'batch-1');
        $updater->update(500, $receiver, 'batch-1');
        $updater->updateUsers(500, [$receiver->id], null, 'batch-1');

        $this->assertSame(0, (int) DB::table('users')->where('id', $sender->id)->value('total_diamond_send'), 'no levels, no wealth exp');
        $this->assertSame(0, (int) DB::table('users')->where('id', $receiver->id)->value('total_diamond_received'), 'no levels, no charm exp');
    }

    public function test_a_gift_is_deleted_freely_without_a_prize_holder_and_refused_while_a_prize_holds_it(): void
    {
        $this->without(FeatureCalls::class, 'calls', 'prizes.delete_blocker');
        $gift = Gift::factory()->create(['name' => 'QA-ABSENT-' . uniqid(), 'price' => 1, 'type' => 1, 'enable' => 1]);
        $gift->delete();
        $this->assertSame(0, DB::table('gifts')->where('id', $gift->id)->count(), 'nobody holds prizes: the delete goes through');

        $held = Gift::factory()->create(['name' => 'QA-HELD-' . uniqid(), 'price' => 1, 'type' => 1, 'enable' => 1]);
        FeatureCalls::register('prizes.delete_blocker', 'qa_prize_holder', fn (string $type, array $ids) => $type === 'gift' && in_array($held->id, $ids) ? 'held as a prize' : null);
        try {
            $held->delete();
            $this->fail('a gift a prize holds must not be deleted');
        } catch (\Exception $e) {
            $this->assertSame('held as a prize', $e->getMessage());
        } finally {
            DB::table('gifts')->where('id', $held->id)->delete();
        }
    }

    public function test_the_agency_filter_of_a_users_gifts_tab_names_nobody_without_the_agencies(): void
    {
        $this->without(FeatureCalls::class, 'calls', 'agency.member_name');

        $this->assertNull(FeatureCalls::call('agency.member_name', null, 1, 2, 3));
    }

    public function test_the_unit_target_accrual_is_a_no_op_without_the_targets_add_on(): void
    {
        $this->without(FeatureCalls::class, 'calls', 'unit_targets.accrue_gift');
        $this->assertFalse(FeatureCalls::has('unit_targets.accrue_gift'), 'nobody answers the targets call');
        \Illuminate\Support\Facades\Queue::fake();
        $receiver = User::factory()->create(['notification_id' => null, 'agency_id' => 0]);

        (new \Modules\Gifts\Services\UpdateUserWhenSendGift())->updateUsers(100, [$receiver->id], null, 'k-' . uniqid());

        \Illuminate\Support\Facades\Queue::assertNotPushed(\Modules\Targets\Jobs\AccrueUnitTargetDiamonds::class);
        DB::table('users')->where('id', $receiver->id)->delete();
    }
}
