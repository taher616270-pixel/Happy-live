<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Entities\AgencyWallet;
use Modules\AgencyApp\Entities\AgencyWalletLog;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Modules\Wallet\Entities\UserWallet;
use Modules\Wallet\Entities\WalletLog;
use Modules\Wallet\Exceptions\LedgerContractException;
use Modules\Wallet\Helpers\WalletHelper;

/**
 * Second adversarial review of the #290 fix chain (reviewer probe:
 * scratchpad/AdamFloorProbeTest.php).
 *
 * ManagesLedgerWallet::ledgerAdjustPaid's floor (GREATEST(cut_amount +
 * $applied, 0), added to fix the reversal double-click race) was applied to
 * BOTH branches, not just the reversal one. cut_amount can legitimately be
 * negative going into a PAYOUT (an earlier correction can leave it there),
 * and a payout only ever RAISES it by exactly $applied - flooring that at 0
 * silently clamps a real, larger movement down to a smaller logged one:
 *
 *   balance=100, cut=-50 (available=150), payout 20:
 *     WITHOUT the bug: cut -50 -> -30, available 150 -> 130 (moved -20, correct)
 *     WITH the bug:    cut -50 ->   0, available 150 -> 100 (moved -50, logged -20)
 *
 * On a user wallet, Modules\Wallet\Concerns\EnforcesLedgerContract
 * catches the mismatch and THROWS, refusing the payout outright - a real
 * functional regression (a legitimate payout now fails). On an agency
 * wallet, AgencyWalletLog carries no such guard, so the wrong row is written
 * SILENTLY: cut lands at 0, the log says -20, and 30 is gone from both the
 * wallet and the ledger with nothing to catch it.
 *
 * These are real end-to-end calls through WalletHelper::adjustPaid /
 * AgencyWalletHelper::adjustPaid - no hand-written SQL, no source-grep.
 */
class LedgerAdjustPaidPayoutAndReversalTest extends AgencyRegressionTestCase
{
    public function test_user_payout_on_negative_cut_amount_logs_the_actual_movement(): void
    {
        $user = $this->makeUser();
        UserWallet::firstOrCreate(['user_id' => $user->id]);
        UserWallet::where('user_id', $user->id)->update(['balance' => 100, 'cut_amount' => -50]);
        $this->assertSame(150.0, (float) wallet_available_by_user($user->id), 'sanity: available is 150 going in');

        WalletHelper::adjustPaid($user->id, 20, 'user', $user->id);

        $wallet = UserWallet::where('user_id', $user->id)->first();
        $this->assertSame(
            -30.0,
            (float) $wallet->cut_amount,
            'A payout only ever RAISES cut_amount by exactly $applied - no floor. -50 + 20 = -30, never 0.'
        );
        $this->assertSame(130.0, (float) wallet_available_by_user($user->id), '150 - 20 = 130, the true movement.');

        $log = WalletLog::where('user_id', $user->id)->where('operation', 'payout')->firstOrFail();
        $this->assertSame('-20.00', number_format((float) $log->amount, 2, '.', ''));
        $this->assertSame('150.00', number_format((float) $log->before_amount, 2, '.', ''));
        $this->assertSame('130.00', number_format((float) $log->after_amount, 2, '.', ''));
    }

    public function test_agency_payout_on_negative_cut_amount_logs_the_actual_movement(): void
    {
        $agencyId = $this->insertAgency(['type' => 1]);
        AgencyWallet::firstOrCreate(['agency_id' => $agencyId]);
        AgencyWallet::where('agency_id', $agencyId)->update(['balance' => 100, 'cut_amount' => -50]);
        $this->assertSame(150.0, (float) AgencyWalletHelper::available(AgencyWallet::where('agency_id', $agencyId)->first()));

        AgencyWalletHelper::adjustPaid($agencyId, 20, 'agency_owner', $agencyId);

        $wallet = AgencyWallet::where('agency_id', $agencyId)->first();
        $this->assertSame(
            -30.0,
            (float) $wallet->cut_amount,
            'The agency wallet has no EnforcesLedgerContract guard - this is the ONLY thing that keeps '
            . 'a payout from silently losing 30 with no exception to catch it.'
        );
        $this->assertSame(130.0, (float) AgencyWalletHelper::available($wallet));

        $log = AgencyWalletLog::where('agency_id', $agencyId)->where('operation', 'payout')->firstOrFail();
        $this->assertSame('-20.00', number_format((float) $log->amount, 2, '.', ''));
        $this->assertSame('150.00', number_format((float) $log->before_amount, 2, '.', ''));
        $this->assertSame('130.00', number_format((float) $log->after_amount, 2, '.', ''),
            'Before the fix this silently read 100.00 (available actually moved -50 while amount logged -20).');
    }

    /** The reversal floor itself must still hold: it belongs only in that branch. */
    public function test_reversal_still_floors_cut_amount_at_zero_and_never_goes_negative(): void
    {
        $user = $this->makeUser();
        UserWallet::firstOrCreate(['user_id' => $user->id]);
        UserWallet::where('user_id', $user->id)->update(['balance' => 0, 'cut_amount' => 20]);

        WalletHelper::adjustPaid($user->id, -50, 'user', $user->id);

        $wallet = UserWallet::where('user_id', $user->id)->first();
        $this->assertSame(0.0, (float) $wallet->cut_amount, 'A reversal larger than cut_amount clamps at 0, never negative.');
        $this->assertSame(0.0, (float) wallet_available_by_user($user->id));

        $log = WalletLog::where('user_id', $user->id)->where('operation', 'payout_reversed')->firstOrFail();
        $this->assertSame('20.00', number_format((float) $log->amount, 2, '.', ''),
            'Only the 20 that cut_amount actually held was reversible, never the full 50 requested.');
    }

    /**
     * A double-click on the SAME reversal amount: the second call must be a
     * clean no-op (cut_amount already at the floor), not a second write.
     */
    public function test_double_click_reversal_is_a_no_op_the_second_time(): void
    {
        $user = $this->makeUser();
        UserWallet::firstOrCreate(['user_id' => $user->id]);
        UserWallet::where('user_id', $user->id)->update(['balance' => 0, 'cut_amount' => 20]);

        WalletHelper::adjustPaid($user->id, -20, 'user', $user->id);
        WalletHelper::adjustPaid($user->id, -20, 'user', $user->id);

        $wallet = UserWallet::where('user_id', $user->id)->first();
        $this->assertSame(0.0, (float) $wallet->cut_amount);
        $this->assertSame(0.0, (float) wallet_available_by_user($user->id));

        $this->assertSame(
            1,
            WalletLog::where('user_id', $user->id)->where('operation', 'payout_reversed')->count(),
            'The second click finds cut_amount already at 0, applies nothing, and writes nothing - '
            . 'ledgerAdjustPaid\'s own "$applied == 0.0 -> return" guard.'
        );
    }

    public function test_a_user_payout_larger_than_available_is_refused_and_writes_nothing(): void
    {
        $user = $this->makeUser();
        UserWallet::firstOrCreate(['user_id' => $user->id]);
        UserWallet::where('user_id', $user->id)->update(['balance' => 10, 'cut_amount' => 0]);

        $this->expectException(\Modules\Wallet\Exceptions\NotInfMoneyException::class);

        try {
            WalletHelper::adjustPaid($user->id, 50, 'user', $user->id);
        } finally {
            $this->assertSame(10.0, (float) UserWallet::where('user_id', $user->id)->value('balance'));
            $this->assertSame(0.0, (float) UserWallet::where('user_id', $user->id)->value('cut_amount'));
            $this->assertSame(0, WalletLog::where('user_id', $user->id)->count(), 'A refused payout must write nothing.');
        }
    }
}
