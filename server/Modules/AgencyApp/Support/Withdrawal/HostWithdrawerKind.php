<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support\Withdrawal;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Helpers\WalletHelper;
use Modules\Withdrawal\Services\WithdrawalRefused;
use Modules\Withdrawal\Support\WithdrawerKind;

/**
 * The host as a kind of account that takes its dollars out through the withdrawal add-on (owner 11-10: the host, the agency and the BD
 * withdraw dollars through the general withdrawal; a plain user withdraws nothing). The pot is the host's own dollar wallet
 * (users_wallets): what is held for requests not yet decided is its pending_amount, and every write goes through WalletHelper, the one
 * writer of that wallet. Dollars are dollars: the rate is 1 and the admin sets none.
 *
 * Who withdraws: a live user who is a host in an agency NOW (users.agency_id > 0), found from his own token, whatever else he is (owner 11-14:
 * a host, a host agency's owner, a charge agency's owner and a BD are separate roles; a host who owns a charge agency is a host, and so is
 * an owner who is a host in his own agency). users.type_user is not read: it holds one of those roles only. A host who left his agency has
 * no kind until he joins another; a dollar balance alone is no host; the owner's and the BD's own kinds are theirs.
 * A frozen host (earnings_transfer_enabled, the freeze the old salary request honoured) keeps his balance but may not move it.
 */
final class HostWithdrawerKind implements WithdrawerKind
{
    public const KEY = 'host';

    public function key(): string
    {
        return self::KEY;
    }

    public function labelKey(): string
    {
        return 'agencies::admin.withdrawer_host';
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
        // read again from the database (the token's model may be older than a join or a leave), and a deleted user withdraws nothing
        $row = DB::table('users')->where('id', $user->id)->whereNull('deleted_at')->first(['id', 'agency_id']);

        return $row !== null && self::inAnAgency($row) ? (int) $row->id : null;
    }

    public function available(int $sourceId): string
    {
        $wallet = DB::table('users_wallets')->where('user_id', $sourceId)->first();
        if ($wallet === null) {
            return '0.00';
        }

        return number_format(max(0.0, (float) wallet_available_by_wallet($wallet)), 2, '.', '');
    }

    public function reserve(int $sourceId, string $amount, int $requestId): void
    {
        // the add-on found him a host before its transaction (seat): his row is held now and read again, so a host who left his agency in
        // between holds nothing (Adam 11-14); his row before his wallet, the order every writer of his wallet takes
        $row = DB::table('users')->where('id', $sourceId)->whereNull('deleted_at')->lockForUpdate()->first(['agency_id', 'earnings_transfer_enabled']);
        if ($row === null || (int) $row->earnings_transfer_enabled === 1 || ! self::inAnAgency($row)) {
            // a user who is gone, a frozen host, or one who is no longer in an agency does not move his dollars: the add-on answers 403
            throw new WithdrawalRefused('not_allowed');
        }
        // NotInfMoneyException (the available dollars do not cover it) is the add-on's own "insufficient": it is not caught here
        WalletHelper::reserve($sourceId, $amount, 'withdrawal', $requestId);
    }

    public function settle(int $sourceId, string $amount, bool $approved, int $requestId): void
    {
        WalletHelper::settleReservation($sourceId, $amount, $approved, 'withdrawal', $requestId);
    }

    /** a host in an agency now: his membership (agency_id), not his type_user */
    private static function inAnAgency(object $row): bool
    {
        return (int) $row->agency_id > 0;
    }
}
