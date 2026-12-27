<?php

namespace Modules\AgencyApp\Services\Earnings;

use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Carbon\Carbon;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTarget;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Services\Diamonds\DiamondReadService;
use Modules\AgencyApp\Support\TargetPeriod;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/** a row never goes below what was already paid, unless the diamonds genuinely fell (the agencies split, card 7: moved verbatim out of HostEarningsService) */
trait PaidFloorGuard
{
    /**
     * The money columns of an EXISTING row never go below what the row
     * already holds, for as long as the window lasts.
     *
     * Owner's rule (unified-earnings-engine, step 2, 2026-09-21): "ده ربح مش
     * مرتب. طالما نزل في المحفظة خلاص بقى سجل ما ينفعش يتعدل عليه" - once a
     * diff has reached a wallet through UserEarningsObserver, undoing it is a
     * real withdrawal of money someone was already paid, not a correction.
     *
     * This used to guard only a row reopened after an agency change
     * (REOPENED_AFTER_AGENCY_CHANGE below) - every amount on it was credited
     * before the host left, and kickUserFromAgency() zeroing
     * users.monthly_days made a plain recompute after rejoining come out
     * lower and debit the difference back out. Narrowed to that one
     * closed_by value, the exact same shape reached every OTHER open row
     * through a different door: SalarySweepFollowsSettingsChangesTest's
     * settings-fingerprint reconciliation (UserEarningsTrait) legitimately
     * recomputes a host who earned no new diamonds onto an edited
     * share/tier/rate, and measured against the code before this guard
     * widened, that recompute really did walk users_wallets.balance from
     * 70.0000 down to 35.0000 (sync queue, UpdateUserWalletBalances ->
     * WalletHelper::addAllBalancesByDiffs) - the same shape incident #6 was.
     *
     * So the floor is no longer conditional on closed_by. Called on ANY
     * existing row whose OWN diamonds have not fallen (see
     * floorUnlessDiamondsFell, the only caller), it keeps whatever the row
     * already holds on these four columns regardless of why the recompute
     * ran - new diamonds, a settings edit, a tier edit, a reopen. A recompute
     * that legitimately owes MORE still applies in full; only a decrease is
     * refused. The correction for a genuine overpayment is a new, separate,
     * signed entry (a reversal), never an edit of what already posted - step
     * 5 of the unified-earnings-engine plan (the frozen receipt) is where
     * that entry gets a home; until then, an overpayment simply holds.
     */
    private function neverBelowWhatWasAlreadyPaid(UserTargetEarning $row, array $values): array
    {
        foreach (['earning_usd', 'agency_earning_usd', 'bd_commission_usd', 'app_profit'] as $column) {
            $held = (float) $row->getOriginal($column);

            if (!array_key_exists($column, $values) || (float) $values[$column] < $held) {
                $values[$column] = $row->getOriginal($column);
            }
        }

        return $values;
    }

    /**
     * The floor above applies only when the host's OWN diamonds for this
     * window have not fallen since the row was last written - a decrease
     * caused by a POLICY the host has no part in (a share, a tier, the
     * exchange rate). It does NOT apply when the diamonds themselves fell,
     * because that is not a policy change re-pricing the same facts, it is
     * the facts changing: SalaryDuplicateOpenRowIsNotCreditedTwiceTest and
     * SalaryQuietWindowDoesNotEraseAnEarnedWindowTest both pin a host whose
     * counted diamonds genuinely drop below every tier being taken back to
     * zero on the row that held the credit - the quiet branch's whole reason
     * to exist. Guarding that path too would strand a real correction (a
     * reversed gift, a consumed tier, the duplicate-row cleanup) behind a
     * floor meant for "nothing about this host changed, a setting did".
     *
     * achieved_diamond USED to be the whole comparison - $month_received on
     * THIS pass against $month_received on the last one - and that is exactly
     * the bug an adversarial review traced a $0.00 earning_usd to (2026-09-24):
     * $month_received is NET of two offsets (netDiamondsForWindow() -
     * TargetLadderDiamondOffset, UnitTargetDiamondOffset). When an offset
     * consumes a window's diamonds down to (or near) zero between two passes,
     * the net figure falls exactly the way a genuine drop would, even though
     * the host's own raw counter never moved - and the branch above,
     * un-guarded, walked an already-paid earning_usd straight to 0.00. Reproduced
     * on all three closed_by values a reopen can carry (agency_change,
     * reopened, system_switch), because none of them are the offset's doing.
     *
     * $rawReceived (HostEarningsService::rawReceivedForWindow(), BEFORE either
     * offset subtracts anything) is what tells the two apart, compared
     * against raw_diamond_received - what THIS row was raw-priced from last
     * time, not what netDiamondsForWindow() showed. Only a fall in the raw
     * figure is a fact changing (a reversed gift, a consumed tier); a fall in
     * the net figure alone, raw unchanged, is an offset repricing the same
     * facts and must not lift the floor.
     *
     * $rawReceived is nullable only so a row written before the
     * raw_diamond_received column existed (getOriginal() comes back null)
     * falls back to the old net comparison for exactly one more pass - the
     * pass this method's own $values write gives it a baseline, every pass
     * after that compares raw to raw.
     */
    private function floorUnlessDiamondsFell(UserTargetEarning $row, array $values, float $monthReceived, ?float $rawReceived = null): array
    {
        if (!$this->diamondsGenuinelyFell($row, $monthReceived, $rawReceived)) {
            return $this->neverBelowWhatWasAlreadyPaid($row, $values);
        }

        return $values;
    }

    /**
     * The same raw-vs-net decision floorUnlessDiamondsFell() makes for
     * user_target_earnings (see its own docblock for the full history) — extracted
     * so voice-room/meow-live-backend#126's user_target floor asks the exact
     * same question instead of re-deciding it: a genuine fall must never be
     * hidden on EITHER table, only a policy repricing of the same facts is
     * floored.
     */
    private function diamondsGenuinelyFell(UserTargetEarning $row, float $monthReceived, ?float $rawReceived): bool
    {
        $previousRaw = $row->getOriginal('raw_diamond_received');

        if ($rawReceived !== null && $previousRaw !== null) {
            return $rawReceived < (float) $previousRaw;
        }

        return $monthReceived < (float) $row->achieved_diamond;
    }
}
