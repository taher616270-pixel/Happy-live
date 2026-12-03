<?php

namespace Modules\Gifts\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\Gifts\Support\GiftDiamonds;
use Tests\TestCase;

/**
 * The receiver's DIAMONDS are the diamond owner's (the agencies): the gifts ask through the four plain-value calls of GiftDiamonds. The gift
 * keeps only the receiver's lifetime total_diamond_received (the levels read it); with no owner installed nothing else is credited and
 * the gift still goes through.
 */
class GiftDiamondsPortTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Gifts\Tests\Support\FakesLevelsAward;

    private array $calls;

    private array $kept;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kept = (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->kept);
        parent::tearDown();
    }

    /** the four diamond calls unregistered: "no diamond owner installed" */
    private function noOwner(): void
    {
        $names = [GiftDiamonds::CREDIT, GiftDiamonds::BOOK_MONTH, GiftDiamonds::BOOK_MONTH_LATER, GiftDiamonds::LOG];
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, array_diff_key($this->kept, array_flip($names)));
    }

    /** the four diamond calls recorded as [name, ...args] */
    private function spyOwner(): void
    {
        $this->calls = [];
        foreach ([GiftDiamonds::CREDIT, GiftDiamonds::BOOK_MONTH, GiftDiamonds::BOOK_MONTH_LATER, GiftDiamonds::LOG] as $name) {
            FeatureCalls::register($name, 'agencies', function (...$args) use ($name) {
                $this->calls[] = [$name, ...$args];
            });
        }
    }

    public function test_one_receiver_gift_asks_the_owner_for_credit_and_the_queued_month_with_plain_values(): void
    {
        $receiver = User::factory()->create(['agency_id' => 7]);
        $this->spyOwner();

        (new UpdateUserWhenSendGift())->update(100, $receiver, 'k-' . uniqid());

        $this->assertSame([GiftDiamonds::CREDIT, [$receiver->id], 100], $this->calls[0]);
        $this->assertSame(GiftDiamonds::BOOK_MONTH_LATER, $this->calls[1][0]);
        $this->assertSame([$receiver->id, 100], array_slice($this->calls[1], 1, 2));
        $this->assertIsInt($this->calls[1][3], 'the send time');
        $this->assertSame(7, $this->calls[1][4], 'the receiver\'s agency');
    }

    public function test_a_batch_of_gifts_books_the_month_with_the_agency_of_each_receiver(): void
    {
        [$a, $b] = [User::factory()->create(['agency_id' => 3]), User::factory()->create(['agency_id' => 0])];
        $this->spyOwner();

        (new UpdateUserWhenSendGift())->updateUsers(50, [$b->id, $a->id], 1700000000, 'k-' . uniqid());

        $this->assertSame([GiftDiamonds::CREDIT, [min($a->id, $b->id), max($a->id, $b->id)], 50], $this->calls[0]);
        $this->assertSame([GiftDiamonds::BOOK_MONTH, [$a->id => 3, $b->id => 0], 50, 1700000000], $this->calls[array_key_last($this->calls)]);
    }

    public function test_with_no_diamond_owner_the_gift_goes_through_and_only_the_lifetime_total_moves(): void
    {
        $receiver = User::factory()->create(['agency_id' => 0, 'total_diamond_received' => 5, 'exchange_diamonds' => 0]);
        $this->noOwner();

        (new UpdateUserWhenSendGift())->update(100, $receiver, 'k-' . uniqid());
        (new UpdateUserWhenSendGift())->updateUsers(10, [$receiver->id], 1700000000, 'k-' . uniqid());

        $row = DB::table('users')->where('id', $receiver->id)->first();
        $this->assertEquals(115, $row->total_diamond_received, 'the lifetime total is the gift\'s');
        $this->assertEquals(0, $row->exchange_diamonds, 'the diamonds are the owner\'s');
        $this->assertSame(0, DB::table('monthly_diamond_receives')->where('user_id', $receiver->id)->count());
    }

    public function test_with_the_agencies_installed_a_receiver_with_no_agency_gets_exchangeable_diamonds_and_a_host_gets_none(): void
    {
        $free = User::factory()->create(['agency_id' => 0, 'exchange_diamonds' => 0]);
        $host = User::factory()->create(['agency_id' => 9, 'exchange_diamonds' => 0]);

        (new UpdateUserWhenSendGift())->updateUsers(40, [$free->id, $host->id], 1700000000, 'k-' . uniqid());

        $this->assertEquals(40, DB::table('users')->where('id', $free->id)->value('exchange_diamonds'));
        $this->assertEquals(0, DB::table('users')->where('id', $host->id)->value('exchange_diamonds'));
        $this->assertEquals(40, DB::table('monthly_diamond_receives')->where('user_id', $host->id)->where('agency_id', 9)->value('monthly_diamond_received'));
    }
}
