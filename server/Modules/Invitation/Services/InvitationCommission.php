<?php

namespace Modules\Invitation\Services;

use App\Helpers\Common;
use Modules\Invitation\Support\InvitationEarningHelper;
use App\Models\Config;
use App\Models\User;
use Modules\Invitation\Entities\UserCodeInvitation;
use Modules\Wallet\Support\Recharge\RechargeCommission;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The inviter's commission on a charge of the invitee: the invitation feature's own version of
 * UserCommon::UserEarnedInvitation (kept in the base until it deletes it).
 *
 * Differences from the base copy, all from the money review (mariam, 10-11) and salim's decisions of 10-10:
 *  - the commission is rounded DOWN to a whole coin at booking (users.coin_balance is an integer; a 0.4 row could never be paid);
 *  - the percentage is clamped to 0..100 (the panel validates, the code did not trust it);
 *  - a booking WITH a charge id is idempotent by it; one without (three legacy inline callers) books once per call;
 *  - the replay check is the UNIQUE(charge_id, source_type) insert itself, not a SELECT ... FOR UPDATE on a row that
 *    is not there (a gap lock: two different charges at once deadlocked).
 */
class InvitationCommission implements RechargeCommission
{
    /**
     * The charges that earn the inviter a commission: real money only (owner 11-16). An explicit allowlist, not a list of exclusions: a source
     * that is not named here - admin coins, a conversion of earnings, a transfer of coins already held, a caller that names none - earns nothing.
     */
    public const PAID_SOURCES = [self::SOURCE_GATEWAY, self::SOURCE_AGENCY_SALE];

    public function book(int $userId, int|float|string $amount, int $chargeId = 0, string $source = ''): void
    {
        if (! in_array($source, self::PAID_SOURCES, true)) {
            return;
        }
        if ($this->isStopped()) {
            return;
        }
        // 0 = a legacy caller without a charge row (ChargeRepoService inline paths): booked once per call, no replay key.
        // Every queued caller (the job) has an id, and a replay of it is the UNIQUE insert below.
        $chargeId = (int) $chargeId > 0 ? (int) $chargeId : null;
        $invitation = UserCodeInvitation::where('invited_id', $userId)->first();
        if (!$invitation || !$this->isInvitationValid($invitation)) {
            return;
        }

        // A shipping agency's owner who sells coins to his own invitee would hand himself a discount on his stock (owner 11-16, salim): the seller
        // is the signed-in user of that request, so his own invitee earns him nothing. An invitee of anyone else pays the inviter as usual.
        if ($source === self::SOURCE_AGENCY_SALE && (int) Auth::id() === (int) $invitation->user_id) {
            return;
        }

        $parent = User::find($invitation->user_id);
        if (!$parent) {
            return;
        }

        if (!$parent->userSetting->show_invite_code) {
            return;
        }

        $this->applyEarnings($parent, $invitation, $amount, $this->percentage(), $chargeId);
    }

    public function dispatchForCharge(int $userId, int|float|string $amount, int $chargeId, string $source = ''): void
    {
        // refused before a job is queued: a charge that earns nothing is not worth a queue row
        if (! in_array($source, self::PAID_SOURCES, true)) {
            return;
        }
        \Modules\Invitation\Jobs\ApplyChargeInvitationCommissionJob::dispatchForCharge($userId, $amount, $chargeId, $source);
    }

    private function isStopped(): bool
    {
        return (bool) (Common::stopSwitch('stop_invite_code') ? 1 : 0);
    }

    private function isInvitationValid($invitation): bool
    {
        $days = (int) (Common::getConfig('invitation_code_date') ?? 0);
        // 0 (or any non-positive value) = no expiry at all: the inviter keeps
        // earning the commission forever. Skip the date window entirely.
        if ($days <= 0) {
            return true;
        }
        $invitationDate = Carbon::parse($invitation->created_at)->format("Y-m-d");
        $validUntil = Carbon::parse($invitationDate)
            ->addDays($days)
            ->format('Y-m-d');
        return date("Y-m-d") < $validUntil;
    }

    private function percentage(): float
    {
        $value = Config::where("name", "earn_from_invitation")->value('value');

        return max(0.0, min(100.0, (float) $value));
    }

    private function applyEarnings($parent, $invitation, $amount, float $percentage, ?int $chargeId): void
    {
        // Decimal arithmetic, rounded down: float 12000 * 2.3 / 100 floors to 275, not 276 (adam, 10-11).
        $parentWin = (float) bcdiv(bcmul(sprintf('%.6F', (float) $amount), sprintf('%.6F', $percentage), 6), '100', 0);

        if ($parentWin <= 0) {
            return;
        }

        $applied = DB::transaction(function () use ($parent, $invitation, $amount, $percentage, $parentWin, $chargeId) {
            // Ledger-only: accrue the commission as an UNCLAIMED earning. The coins are NOT credited to the inviter's
            // balance here - they accumulate and are moved to the wallet only when the inviter extracts them.
            // The row goes in FIRST: UNIQUE(charge_id, source_type) says whether this charge was booked already, and
            // nothing else is written for a replay.
            try {
                InvitationEarningHelper::addEarning(
                    parentId: $parent->id,
                    userId: $invitation->invited_id,
                    sourceType: 'charge_percentage',
                    amount: $parentWin,
                    userCharge: $amount,
                    parentPercentage: $percentage,
                    chargeId: $chargeId,
                );
            } catch (UniqueConstraintViolationException) {
                return false;
            }

            // One atomic UPDATE per counter (two different charges of the same invitee book at once on the queue; a
            // read-add-save lost one of them). Both columns are NOT NULL DEFAULT 0.
            UserCodeInvitation::whereKey($invitation->getKey())->incrementEach(
                ['invited_charge' => $amount, 'user_percentage' => $parentWin],
                ['updated_at' => now()]
            );

            return true;
        });

        // A replay of an already-booked charge (ApplyChargeInvitationCommissionJob
        // retries) must not announce the same commission again.
        if ($applied) {
            app(\Modules\Invitation\Services\InvitationNotifier::class)->UserEarnedInvitation($parent, $parentWin);
        }
    }
}
