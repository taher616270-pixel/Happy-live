<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support\Withdrawal;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Modules\Withdrawal\Services\WithdrawalRefused;
use Modules\Withdrawal\Support\WithdrawerKind;

/**
 * The host agency as a kind of account that takes its dollars out through the withdrawal add-on (owner 11-10). The pot is the agency's
 * own dollar wallet (agency_wallets): what is held for requests not yet decided is its pending_amount, and every write goes through
 * AgencyWalletHelper, the one writer of that wallet. Dollars are dollars: the rate is 1 and the admin sets none.
 *
 * Who withdraws: the agency itself, i.e. the owner of a live (not deleted) host agency, found from his own token. A frozen agency
 * (status other than 1) keeps its balance but may not move it.
 */
final class HostAgencyWithdrawerKind implements WithdrawerKind
{
    public const KEY = 'host_agency';

    public function key(): string
    {
        return self::KEY;
    }

    public function labelKey(): string
    {
        return 'agencies::admin.withdrawer_host_agency';
    }

    public function currency(): string
    {
        return 'usd';
    }

    public function currencyLabelKey(): string
    {
        return 'agencies::admin.withdrawer_usd';
    }

    public function decimals(): int
    {
        return 2;
    }

    public function defaultRate(): ?string
    {
        return '1';
    }

    public function requesterSourceId(User $user): ?int
    {
        $id = DB::table('agencies')
            ->where('app_owner_id', $user->id)
            ->where('type', 1)
            ->whereNull('deleted_at')
            // a suspended (frozen) agency is no withdrawer (owner 11-13): the hold is refused below too
            ->where('is_frozen', '<>', 1)
            ->orderBy('id')
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    public function available(int $sourceId): string
    {
        return AgencyWalletHelper::availableUsd($sourceId);
    }

    public function reserve(int $sourceId, string $amount, int $requestId): void
    {
        $row = DB::table('agencies')->where('id', $sourceId)->whereNull('deleted_at')->first(['type', 'status', 'is_frozen']);
        if ($row === null || (int) $row->type !== 1 || (int) $row->status !== 1 || (int) $row->is_frozen === 1) {
            // a missing, shipping or deleted agency, one not approved, or a suspended (frozen) one (owner 11-13) does not move its dollars: the add-on answers 403
            throw new WithdrawalRefused('not_allowed');
        }
        // NotInfMoneyException (the available dollars do not cover it) is the add-on's own "insufficient": it is not caught here
        AgencyWalletHelper::reserve($sourceId, $amount, 'withdrawal', $requestId);
    }

    public function settle(int $sourceId, string $amount, bool $approved, int $requestId): void
    {
        // a request made before the suspension (the coordinator 11-13): approving it waits for the suspension to be lifted; refusing it
        // always goes, so the hold comes back
        if ($approved && \Modules\AgencyApp\Services\Agencies\AgencySuspension::suspended($sourceId)) {
            throw new WithdrawalRefused('suspended');
        }
        try {
            AgencyWalletHelper::settleReservation($sourceId, $amount, $approved, 'withdrawal', $requestId);
        } catch (\RuntimeException $e) {
            if ($approved) {
                // nothing to pay from (the agency is no host agency any more): the admin sees why and rejects the request
                throw new WithdrawalRefused('pot_gone');
            }
            // a refusal always succeeds: with the pot gone there is no hold left to give back
        }
    }
}
