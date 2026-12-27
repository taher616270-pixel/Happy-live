<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Services\Agencies;

use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Modules\Wallet\Support\WithdrawalSource;

/**
 * Withdrawal from a host agency's OWN wallet (agency_wallets), never the owner's personal one. Who may ask is resolved here:
 * the agency's owner, or a requestManger of it (same resolution as AgentSalaryTransactionController::chargeDollarForUserHistory);
 * a plain member resolves to null and is refused by the caller. The money moves through AgencyWalletHelper, as it always did.
 */
final class AgencyWithdrawalSource implements WithdrawalSource
{
    public function key(): string
    {
        return 'agency';
    }

    public function requesterSourceId(User $user): ?int
    {
        $agency = $user->ownAgency;
        if ($agency) {
            // a suspended (frozen) agency is no withdrawer (owner 11-13), for its owner as for its managers
            return (int) $agency->is_frozen === 1 ? null : (int) $agency->id;
        }

        $isManager = $user->agencyJobs()
            ->where('agency_id', $user->agency_id)
            ->where('type', 'requestManger')
            ->exists();

        $agency = $isManager ? Agency::find($user->agency_id) : null;

        return $agency && (int) $agency->is_frozen !== 1 ? (int) $agency->id : null;
    }

    public function reserve(int $sourceId, int|float|string $amount, int $withdrawalId): void
    {
        // the second layer: whatever named the agency, a suspended one holds nothing
        if (AgencySuspension::suspended($sourceId)) {
            throw new \RuntimeException(__('agencyapp::api_responses.agency_suspended'));
        }
        AgencyWalletHelper::reserve($sourceId, $amount, 'agency_withdrawal', $withdrawalId);
    }

    public function settle(int $sourceId, int|float|string $amount, bool $approved, int $withdrawalId): void
    {
        // a request made before the suspension (the coordinator 11-13): approving it waits for the suspension to be lifted; refusing it
        // always goes, so the hold comes back
        if ($approved && AgencySuspension::suspended($sourceId)) {
            throw new \RuntimeException(__('agencyapp::api_responses.agency_suspended_lift_first'));
        }
        AgencyWalletHelper::settleReservation($sourceId, $amount, $approved, 'agency_withdrawal', $withdrawalId);
    }
}
