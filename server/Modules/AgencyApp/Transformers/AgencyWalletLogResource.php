<?php

namespace Modules\AgencyApp\Transformers;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the agency's OWN wallet ledger (Modules\AgencyApp\Entities\AgencyWalletLog) —
 * the same idea as Modules\UsersWallet\WalletLogResource, but for the
 * agency's dollar wallet instead of a person's.
 *
 * `source_user_id` is who this row's money actually came from: the host
 * whose target achievement earned the agency its cut (owner 2026-08-31:
 * "الوكيل يعرف كل دولار جه منين"). It is only ever set on target-commission
 * credits — every other movement (salary payout, charge-to-host, withdrawal)
 * leaves it null, so `host` is null for those.
 */
class AgencyWalletLogResource extends JsonResource
{
    public function toArray($request)
    {
        $operation = (string) $this->operation;

        return [
            'id'          => $this->id,
            'direction'   => $this->direction($operation),
            'title'       => $this->title($this->type, $operation),
            'host'        => $this->sourceUser?->name,
            'counterpart' => $this->counterpart($this->type, $operation),
            'amount'      => abs((float) $this->amount),
            'created_at'  => Carbon::parse($this->created_at)->format('Y/m/d H:i:s'),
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

    private function title($type, string $operation): string
    {
        switch ($type) {
            case 'agency_owner':
                if ($operation === 'add') {
                    return $this->target ? __('Target achievement commission') : __('Added to the agency wallet');
                }
                return $this->movementTitle($operation, __('wallet_log_subject_agency_earnings'));

            case 'host_agency_charge':
                return __('Host top-up from the agency balance');
            case 'host_agency_charge_agency':
                return __('Agency top-up from the agency balance');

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
            default:
                return __('Movement — :subject', ['subject' => $subject]);
        }
    }

    /**
     * The "what" of the movement, distinct from `host` (the "who earned it").
     * For a target commission it is the achieved level; for a charge funded
     * from the agency wallet it is who received it (a user or another agency).
     */
    private function counterpart($type, string $operation): string
    {
        switch ($type) {
            case 'agency_owner':
                if ($operation === 'add' && $this->target) {
                    return __('Level :level', ['level' => $this->target->level]);
                }
                return '-';

            case 'host_agency_charge':
                return $this->relatedUser?->name ?? '-';
            case 'host_agency_charge_agency':
                return $this->relatedAgency?->name ?? '-';

            default:
                return '-';
        }
    }
}
