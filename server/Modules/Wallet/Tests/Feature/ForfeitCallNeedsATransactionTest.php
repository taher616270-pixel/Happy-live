<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `wallet.record_forfeit` runs inside the transaction of the deletion: outside one it is refused before anything is read (this test opens none and writes nothing).
 */
class ForfeitCallNeedsATransactionTest extends TestCase
{
    public function test_outside_a_transaction_it_is_refused(): void
    {
        $this->assertSame(0, DB::transactionLevel(), 'the test itself is outside any transaction');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('inside the transaction of the deletion');
        FeatureCalls::call('wallet.record_forfeit', null, 1, 'coins', 5, 'account_deleted_balance', 'forfeit:1:balance');
    }
}
