<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Wallet\Support\DollarPots;
use Tests\TestCase;

/**
 * A dollar cut runs inside the transaction of its caller: outside one it is refused before anything is read (this test opens no transaction of its own and writes nothing).
 */
class DollarPotsCutNeedsATransactionTest extends TestCase
{
    public function test_a_cut_outside_a_transaction_is_refused(): void
    {
        $this->assertSame(0, DB::transactionLevel(), 'the test itself is outside any transaction');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('inside the transaction of its caller');
        DollarPots::cut('user', 1, '1');
    }
}
