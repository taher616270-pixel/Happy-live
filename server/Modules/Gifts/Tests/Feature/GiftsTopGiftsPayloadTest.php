<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftLog;
use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Modules\Gifts\Support\GiftLedger\LedgerNames;

/**
 * 'top_gifts' of the user payload (DataUserResource 'gifts'): the three gifts a user received most, asked of the gifts feature through
 * UserPayload. The real provider's closure over real gift_logs rows, against the query the resource used to run. The registry is NOT
 * flushed: what GiftsServiceProvider registered at boot is under test.
 */
final class GiftsTopGiftsPayloadTest extends TestCase
{
    use DatabaseTransactions;

    private User $me;
    private User $other;
    private User $sender;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->me, $this->other, $this->sender] = [User::factory()->create(), User::factory()->create(), User::factory()->create()];
    }

    private function gift(string $name): Gift
    {
        return Gift::create(['name' => $name, 'e_name' => $name, 'price' => 10, 'type' => 1]);
    }

    private function log(Gift|int $gift, User $receiver, int $price): void
    {
        DB::table('gift_logs')->insert([
            'giftId' => $gift instanceof Gift ? $gift->id : $gift, 'giftName' => 'g', 'giftNum' => 1, 'giftPrice' => $price, 'sender_id' => $this->sender->id,
            'receiver_id' => $receiver->id, LedgerNames::OWNER_COLUMN => 0, LedgerNames::PLACE_COLUMN => 0, 'agency_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** what the resource asked of the database before the move, word for word */
    private function oldTopGifts(User $user): array
    {
        return GiftLog::select('giftId', DB::raw('SUM(giftPrice) as t'))
            ->where('receiver_id', $user->id)
            ->whereHas('gift')
            ->where('giftId', '!=', 0)
            ->groupBy('giftId')
            ->orderByDesc('t')
            ->with('gift')->take(3)
            ->get()
            ->map(fn ($r) => [(int) $r->giftId, (float) $r->t])
            ->all();
    }

    /** @return list<array{0:int,1:float}> */
    private function asked(User $user): array
    {
        $result = UserPayload::value(new \stdClass(), 'top_gifts', $user, 'DEFAULT');
        $this->assertNotSame('DEFAULT', $result, 'the gifts feature answers');

        return $result->collection->map(fn ($r) => [(int) $r->resource->giftId, (float) $r->resource->t])->all();
    }

    public function test_it_is_registered_by_the_gifts_feature(): void
    {
        $this->assertSame('gifts', UserPayload::registered()['top_gifts'] ?? null);
    }

    public function test_the_three_biggest_received_gifts_by_total_price_biggest_first(): void
    {
        [$a, $b, $c, $d] = [$this->gift('a'), $this->gift('b'), $this->gift('c'), $this->gift('d')];
        $this->log($a, $this->me, 10);
        $this->log($a, $this->me, 15);   // a: 25 over two logs
        $this->log($b, $this->me, 40);
        $this->log($c, $this->me, 5);
        $this->log($d, $this->me, 30);

        $now = $this->asked($this->me);

        $this->assertSame([[$b->id, 40.0], [$d->id, 30.0], [$a->id, 25.0]], $now, 'c (5) is the fourth');
        $this->assertSame($this->oldTopGifts($this->me), $now);
    }

    public function test_only_the_users_own_received_gifts_count(): void
    {
        $a = $this->gift('a');
        $this->log($a, $this->me, 10);
        $this->log($a, $this->other, 9999);   // received by somebody else

        $this->assertSame([[$a->id, 10.0]], $this->asked($this->me));
    }

    public function test_the_zero_gift_id_and_a_gift_that_no_longer_exists_are_left_out(): void
    {
        $a = $this->gift('a');
        $this->log($a, $this->me, 10);
        $this->log(0, $this->me, 5000);          // giftId 0: not a catalog gift
        $this->log(987654321, $this->me, 6000);  // a gift row that is gone

        $now = $this->asked($this->me);

        $this->assertSame([[$a->id, 10.0]], $now);
        $this->assertSame($this->oldTopGifts($this->me), $now);
    }

    public function test_a_user_who_received_nothing_gets_an_empty_list_not_the_default(): void
    {
        $result = UserPayload::value(new \stdClass(), 'top_gifts', $this->me, 'DEFAULT');

        $this->assertCount(0, $result->collection);
    }

    public function test_the_resource_shape_is_the_gift_log_resource(): void
    {
        $a = $this->gift('a');
        $this->log($a, $this->me, 10);

        $result = UserPayload::value(new \stdClass(), 'top_gifts', $this->me, 'DEFAULT');

        $this->assertContainsOnlyInstancesOf(\Modules\Gifts\Http\Resources\GiftLogResource::class, $result->collection);
    }
}
