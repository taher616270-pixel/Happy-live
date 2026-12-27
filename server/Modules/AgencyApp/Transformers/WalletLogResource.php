<?php

namespace Modules\AgencyApp\Transformers;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One unified row of the comprehensive wallet ledger (Modules\UsersWallet\WalletLog).
 *
 * The wallet_logs table is the single source of truth for a person's dollar
 * balance. Every credit and debit is written there, so every dollar movement
 * is read straight from it — nothing is reconstructed from other tables.
 * `type` and `operation` together classify the movement; `related_id` points
 * at the counterpart and `related_type` (added 2026-09-22) says which table it
 * points at — `user`, `agency` or `target`:
 *   - add rows (target achievement)     -> related_id = Target id  (level shown)
 *   - charge rows                       -> related_id = User id OR Agency id
 *   - transfers to wallet / withdrawals -> related_id = null / internal id ("-")
 *
 * Deriving the table from (type, operation) alone is what broke: a transfer to
 * a user and a transfer to a shipping agency are the SAME (type, operation),
 * and `users`/`agencies` share id values, so the guess silently named the
 * wrong person. Rows older than the column carry no type and render as "-"
 * until `wallet-log:backfill-related-type` recovers it from `charges`.
 */
class WalletLogResource extends JsonResource
{
    public function toArray($request)
    {
        $operation = (string) $this->operation;

        return [
            'id'         => $this->id,
            'direction'  => $this->direction($operation),
            'title'      => $this->title($this->type, $operation),
            'counterpart' => $this->counterpart($this->type, $operation),
            'amount'     => abs((float) $this->amount),
            'created_at' => Carbon::parse($this->created_at)->format('Y/m/d H:i:s'),
        ];
    }

    /**
     * `amount` is the signed change to available money (EnforcesLedgerContract:
     * amount == after_amount - before_amount), so its sign IS the direction.
     * `operation` alone said `in` for every add, and an add restated downwards
     * (engine salary restatement, corrections like #99/#116) reached the app as
     * "+8" while the balance fell (#124).
     *
     * Debit operations stay `out`, and returns (payout_reversed,
     * withdrawal_released) stay `in`, whatever the sign: rows written before the
     * contract (2026-09-15) logged some debits as positive column deltas, and
     * those must not flip to incoming. Every other row, and anything
     * unforeseen, follows the amount; a zero amount counts as `in`.
     */
    private function direction(string $operation): string
    {
        if (in_array($operation, ['subtract', 'payout', 'withdrawal_pending'], true)) {
            return 'out';
        }
        // Money coming back is incoming whatever the sign: pre-contract rows
        // stored these negative (a client: 4 rows for one user).
        if (in_array($operation, ['payout_reversed', 'withdrawal_released'], true)) {
            return 'in';
        }

        return ((float) $this->amount) >= 0 ? 'in' : 'out';
    }

    /**
     * A human-readable, translated label. `user` and `agency_owner` are reused across
     * several movements, so the label is chosen from (type, operation) together
     * — and, for add rows, whether a target is attached (achievement vs. a plain
     * wallet transfer).
     */
    private function title($type, string $operation): string
    {
        switch ($type) {
            case 'host_agency_charge':
                return __('Top-up from the agency');
            case 'host_agency_charge_agency':
                return __('Top-up from the shipping agency');

            case 'agency_owner':
                if ($operation === 'add') {
                    return $this->target ? __('Target earnings — agency owner') : __('Agency owner earnings');
                }
                return $this->movementTitle($operation, __('wallet_log_subject_agency_owner'));

            case 'user':
                if ($operation === 'add') {
                    return $this->target ? __('Target achieved') : __('Transfer to the wallet');
                }
                if ($operation === 'subtract') {
                    return __('Outgoing transfer');
                }
                return $this->movementTitle($operation, __('wallet_log_subject_balance'));

            case 'user_transaction':
                return $operation === 'add' ? __('Added to the wallet') : __('Outgoing transfer');

            case 'salary_transaction':
                return $this->movementTitle($operation, __('wallet_log_subject_earnings'));

            case 'bd':
            case 'bd_cut':
                return __('Balance movement');

            case 'admin':
                return __('Administration grant');
            case 'gift':
                return __('Gift from the system');
            case 'withdraw':
                return __('wallet_log_title_withdrawal');

            default:
                return __('Balance movement');
        }
    }

    private function movementTitle(string $operation, string $subject): string
    {
        switch ($operation) {
            case 'payout':
                return __('Payout — :subject', ['subject' => $subject]);
            case 'payout_reversed':
                return __('Reversal — :subject', ['subject' => $subject]);
            case 'withdrawal_pending':
                return __('Withdrawal request — :subject', ['subject' => $subject]);
            case 'withdrawal_released':
                return __('Withdrawal request cancelled — :subject', ['subject' => $subject]);
            case 'add':
                return __('Addition — :subject', ['subject' => $subject]);
            case 'subtract':
                return __('Deduction — :subject', ['subject' => $subject]);
            default:
                return __('Movement — :subject', ['subject' => $subject]);
        }
    }

    /**
     * The other party in the movement. For charges the counterpart is the User
     * `related_id` points at; for target achievements it is the reached level;
     * everything internal (wallet transfers, withdrawals, salary settlements)
     * has no counterpart.
     */
    private function counterpart($type, string $operation): string
    {
        switch ($type) {
            case 'host_agency_charge':
            case 'host_agency_charge_agency':
                return $this->relatedUser?->name ?? '-';

            case 'user':
                if ($operation === 'add') {
                    return $this->target ? __('Level :level', ['level' => $this->target->level]) : '-';
                }
                if ($operation === 'subtract') {
                    return $this->counterpartName();
                }
                return '-';

            case 'agency_owner':
                if ($operation === 'add' && $this->target) {
                    return __('Level :level', ['level' => $this->target->level]);
                }
                return '-';

            case 'user_transaction':
                return $operation === 'subtract' ? $this->counterpartName() : '-';

            case 'admin':
                return __('wallet_log_counterpart_administration');
            case 'gift':
                return __('wallet_log_counterpart_system');

            default:
                return '-';
        }
    }

    /**
     * Name the counterpart STRICTLY by what the row says `related_id` points
     * at, and say nothing when the row does not say.
     *
     * This is the fix for the defect a customer reported on 2026-09-22.
     * Measured row: wallet_logs#13, user 35, -$10.00, type='user_transaction',
     * operation='subtract', related_id=5. The authority on who was paid is
     * charges#15 for the same second: charger_id=35, user_id=5,
     * user_type='agency' — shipping agency #5 "Cool", credited 240000 coins.
     * This method used to read `relatedUser` unconditionally, so it resolved
     * users.id=5 instead and printed "Ratul Ahmmed", a person with no part in
     * the transfer. Both ids exist, both are integers, nothing threw.
     *
     * A row with no `related_type` (written before the column existed) is
     * genuinely ambiguous. Naming the user is a coin flip that has already
     * reached a customer, so an un-backfilled row renders as unknown instead.
     * `php artisan wallet-log:backfill-related-type` recovers the missing type
     * from the `charges` table, per client.
     */
    private function counterpartName(): string
    {
        return $this->resource->relatedFor()?->name ?? '-';
    }
}
