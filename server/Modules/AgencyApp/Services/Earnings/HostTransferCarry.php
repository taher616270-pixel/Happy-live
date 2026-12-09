<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Services\Earnings;

use Modules\AgencyApp\Entities\UserTargetEarning;

/**
 * What a host moved to another agency inside a window brings with him (owner 11-13; Youssef's review): the window's rows closed by a transfer
 * (closed_by = transferred), read again under the lock every time a row is written, never a stored figure.
 *
 *   diamonds  the diamonds counted in the OTHER agencies of the window: for each, its latest transferred row's own diamonds (what it counted
 *             minus what it had carried itself; an agency's counter grows within the window, so the latest row holds every stint there), less
 *             the carried diamonds the confirm has consumed on any row of the window. The current agency's diamonds are its own counter.
 *   paid      what the transferred rows of the window (every agency, the current one too: a host back in A, A's first row was paid from A's
 *             counter, which the new row reads again) already paid, for each party. For the BD, a row of an agency that had no BD counts the BD
 *             amount its tier would have owed, so a new BD is not paid for progress made where there was none.
 *
 * One cut for both (Youssef): only the rows after the window's last ladder change count (a ladder change turns the transferred rows of the
 * window into ladder_changed ones, LadderChangeSettlement), so moving never changes what the host is paid against staying where he was.
 */
final class HostTransferCarry
{
    /** @return array{diamonds: float, paid: array{host: string, agency: string, bd: string}, rows: int} */
    public static function of(int $userId, int $currentAgencyId, string $periodType, string $periodStart, bool $lock): array
    {
        $window = fn () => UserTargetEarning::query()->where('user_id', $userId)->where('period_type', $periodType)->where('period_start', $periodStart);

        $cut = (int) ($window()->where('closed_by', UserTargetEarning::CLOSED_BY_TARGET_LADDER_CHANGED)->max('id') ?? 0);
        $query = $window()->where('id', '>', $cut)->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }
        $rows = $query->get();

        $transferred = $rows->where('closed_by', UserTargetEarning::CLOSED_BY_TRANSFERRED);
        $own = [];
        foreach ($transferred as $row) {
            if ((int) $row->user_agency_id !== $currentAgencyId) {
                // ordered by id: the latest row of an agency wins
                $own[(int) $row->user_agency_id] = max(0.0, (float) $row->achieved_diamond - (float) $row->carried_diamonds);
            }
        }
        $consumed = (float) $rows->sum(fn ($row) => (float) $row->consumed_carried_diamonds);
        $diamonds = max(0.0, array_sum($own) - $consumed);

        $paid = ['host' => '0', 'agency' => '0', 'bd' => '0'];
        foreach ($transferred as $row) {
            $paid['host'] = bcadd($paid['host'], (string) (float) $row->earning_usd, 4);
            $paid['agency'] = bcadd($paid['agency'], (string) (float) $row->agency_earning_usd, 4);
            $paid['bd'] = bcadd($paid['bd'], self::bdOf($row), 4);
        }
        // a confirm that consumed a tier took the pay that went with it: the next row earns the tier again from new diamonds, as a host who
        // never moved does (ProcessTargetDiamonds records it with the consumed diamonds)
        foreach ($rows as $row) {
            $paid['host'] = bcsub($paid['host'], (string) (float) $row->consumed_carried_paid_host, 4);
            $paid['agency'] = bcsub($paid['agency'], (string) (float) $row->consumed_carried_paid_agency, 4);
            $paid['bd'] = bcsub($paid['bd'], (string) (float) $row->consumed_carried_paid_bd, 4);
        }
        foreach ($paid as $party => $usd) {
            $paid[$party] = bccomp($usd, '0', 4) > 0 ? $usd : '0';
        }

        return ['diamonds' => $diamonds, 'paid' => $paid, 'rows' => $transferred->count()];
    }

    /** the BD's share of a transferred row: what it paid, or, where its agency had no BD, what its tier would have owed one */
    private static function bdOf(UserTargetEarning $row): string
    {
        if ((float) $row->bd_commission_usd > 0 || BdEntitlement::forAgency((int) $row->user_agency_id) || (float) $row->earning_usd <= 0) {
            return (string) (float) $row->bd_commission_usd;
        }
        $target = $row->target_id ? app(\Modules\AgencyApp\Contracts\TargetLadder::class)->level((int) $row->target_id) : null;
        $amounts = $target ? TierAmounts::of($target) : null;

        return $amounts === null ? '0' : (string) (float) $amounts['bd'];
    }

    /** a party's money on the new row: what the tier owes for the whole window, less what the window's transferred rows paid it, never below 0 */
    public static function owed(float $wholeWindow, string $paidElsewhere): float
    {
        $left = bcsub(sprintf('%.4F', $wholeWindow), $paidElsewhere, 4);

        return bccomp($left, '0', 4) > 0 ? (float) $left : 0.0;
    }
}
