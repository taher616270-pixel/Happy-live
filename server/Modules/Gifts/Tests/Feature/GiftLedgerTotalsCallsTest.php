<?php

namespace Modules\Gifts\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Modules\Gifts\Support\GiftLedger\LedgerNames;

/** gift_ledger.sent_total / gift_ledger.received_total: what another feature asks for a user's lifetime gift value, in plain ints. */
class GiftLedgerTotalsCallsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_sent_and_received_totals_are_answered_for_a_user(): void
    {
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        foreach ([[$a, $b, 30], [$a, $b, 70], [$b, $a, 5]] as [$from, $to, $price]) {
            DB::table('gift_logs')->insert([
                'giftId' => 1, 'giftName' => 'g', 'giftNum' => 1, 'giftPrice' => $price, 'sender_id' => $from->id, 'receiver_id' => $to->id,
                LedgerNames::OWNER_COLUMN => 0, LedgerNames::PLACE_COLUMN => 0, 'agency_id' => 0, 'receiver_obtain' => 0, LedgerNames::OWNER_OBTAIN_COLUMN => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->assertTrue(FeatureCalls::has('gift_ledger.sent_total'));
        $this->assertSame(100, FeatureCalls::call('gift_ledger.sent_total', -1, $a->id));
        $this->assertSame(100, FeatureCalls::call('gift_ledger.received_total', -1, $b->id));
        $this->assertSame(5, FeatureCalls::call('gift_ledger.received_total', -1, $a->id));
    }
}
