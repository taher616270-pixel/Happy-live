<?php

namespace Modules\Invitation\Services;

use Modules\Wallet\Enum\UserCoinLogType;
use App\Helpers\Common;
use App\Models\User;
use Modules\Invitation\Entities\UserCodeInvitation;
use Modules\Invitation\Entities\UserEarnInvitation;
use Modules\Invitation\Support\InvitationEarningHelper;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Exceptions\BalanceCeilingExceeded;

/**
 * The invitation ledger as the app sees it: the inviter's summary and extract (the commission on the invitees' charges only).
 * extract() locks the user first, like every money path here (a claim and an extract of one user deadlocked otherwise).
 */
class InvitationEarnings
{
    /**
     * Inviter-side: aggregate the user's accumulated (unclaimed) commission, plus the withdrawal limit.
     * Used by the invite screen to render balances + the "extract" button.
     */
    public function summary(int $userId): array
    {
        // What the claimable rows pay, in whole coins per row (extract() pays no fraction): the screen must
        // not offer 1.2 coins that the button then pays as 0. A row an older form wrote with a fraction is the only one that differs.
        $withdrawalLimit = (float) (Common::getConfig('invitation_withdrawal_limit') ?? 50000);
        $open = UserEarnInvitation::where('parent_id', $userId)
            ->where('source_type', 'charge_percentage')
            ->where('is_claimed', false)
            ->orderBy('id')
            ->pluck('amount');
        $accumulatedCommission = (float) $open->sum(fn ($amount) => InvitationEarningHelper::wholeCoins($amount));
        // What ONE press of the button pays: the same walk extract() makes under the withdrawal limit.
        [, $extractableNow] = InvitationEarningHelper::fitUnderLimit($open, $withdrawalLimit);

        $commissionPercent = (float) (Common::getConfig('earn_from_invitation') ?? 0);

        $today = date('Y-m-d');

        // The fixed join rewards were removed 11-16: one an old server left unclaimed is never paid, so it is not counted as earned.
        $paidOrCommission = fn ($q) => $q->where('source_type', 'charge_percentage')->orWhere('is_claimed', true);

        // Lifetime + today figures shown in the "دعوتي" card on the invite screen.
        $totalEarned = (float) UserEarnInvitation::where('parent_id', $userId)->where($paidOrCommission)->sum(DB::raw('FLOOR(amount)'));
        $dayEarned   = (float) UserEarnInvitation::where('parent_id', $userId)
            ->where($paidOrCommission)
            ->whereDate('created_at', $today)
            ->sum(DB::raw('FLOOR(amount)'));

        $totalInvited = UserCodeInvitation::where('user_id', $userId)->count();
        $dayInvited   = UserCodeInvitation::where('user_id', $userId)
            ->whereDate('created_at', $today)
            ->count();

        return [
            // Money model (extract).
            'accumulated_commission'   => $accumulatedCommission,
            'extractable_now'          => (float) $extractableNow,
            'withdrawal_limit'         => $withdrawalLimit,
            'stop_invite_code'         => Common::stopSwitch('stop_invite_code'),
            // Commission rate + invitation statistics for the invite screen.
            'commission_percent'       => $commissionPercent,
            'total_earned'             => $totalEarned,
            'day_earned'               => $dayEarned,
            'total_invited'            => $totalInvited,
            'day_invited'              => $dayInvited,
        ];
    }

    /**
     * Inviter-side: move accumulated (unclaimed) commission
     * into the main wallet (user.coin_balance). Transactional, idempotent (locks the rows
     * being claimed), enforces the withdrawal limit and the stop_invite_code kill
     * switch. A single charge can only ever be claimed once.
     */
    public function extract(int $userId): array
    {
        if (Common::stopSwitch('stop_invite_code')) {
            return ['status' => 'stopped', 'claimed' => 0];
        }

        $withdrawalLimit = (float) (Common::getConfig('invitation_withdrawal_limit') ?? 50000);

        // Three tries: the other writer of one inviter's rows (the commission of another of his invitees) can take the lock order the other way,
        // and MySQL then ends one of the two with 1213 before it paid anything - the retry runs it again from the start.
        try {
            return DB::transaction(function () use ($userId, $withdrawalLimit) {
                // The user's row first, like claim(): the rows are locked after it by both, and CoinCredit locks it again - the
                // other order made a claim and an extract of one user deadlock (mariam 10-11).
                $parent = User::where('id', $userId)->lockForUpdate()->first();
                if (!$parent) {
                    return ['status' => 'empty', 'claimed' => 0];
                }

                $rows = UserEarnInvitation::where('parent_id', $userId)
                    ->where('source_type', 'charge_percentage')
                    ->where('is_claimed', false)
                    ->lockForUpdate()
                    ->orderBy('id')
                    ->get();

                if ($rows->isEmpty()) {
                    return ['status' => 'empty', 'claimed' => 0];
                }

                // Claim rows in order until the per-request withdrawal limit is reached. Each row pays its whole coins (a row an older
                // form wrote with a fraction pays the part below it as nothing), and the sum of those is what is credited and logged.
                [$taken, $claimable] = InvitationEarningHelper::fitUnderLimit($rows->pluck('amount'), $withdrawalLimit);
                $idsToClaim = $rows->take($taken)->pluck('id')->all();

                if (empty($idsToClaim)) {
                    return [
                        'status'           => 'limit_exceeded',
                        'claimed'          => 0,
                        'withdrawal_limit' => $withdrawalLimit,
                    ];
                }

                // Marked claimed even when they pay nothing (a lone 0.5, a zero reward): a row left open is read again by every extract.
                UserEarnInvitation::whereIn('id', $idsToClaim)->update([
                    'is_claimed' => true,
                    'claimed_at' => now(),
                ]);

                if ($claimable <= 0) {
                    return ['status' => 'empty', 'claimed' => 0];
                }

                CoinCredit::creditIfPositive($parent, $claimable, UserCoinLogType::INVITATION_CHARGE_EARNINGS, 'UserService::claimChargeEarnings');

                return [
                    'status'           => 'success',
                    'claimed'          => $claimable,
                    'balance'          => $this->balanceOf($parent->id),
                    'withdrawal_limit' => $withdrawalLimit,
                ];
            }, 3);
        } catch (BalanceCeilingExceeded) {
            // the transaction is rolled back: the rows stay unclaimed, the coins would take the balance past the largest one (9e15)
            return ['status' => 'ceiling', 'claimed' => 0];
        }
    }

    private function balanceOf(int $userId): int
    {
        return (int) (User::where('id', $userId)->value('coin_balance') ?? 0);
    }
}
