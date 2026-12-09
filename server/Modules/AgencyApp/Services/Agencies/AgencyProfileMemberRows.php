<?php

namespace Modules\AgencyApp\Services\Agencies;

use App\Support\Boundaries;
use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\AgencyUserJob;

/**
 * Everything the agency profile pages (agency_profile, portal_agency_profile) show per member / per member target that is not a column of
 * the user row, answered for a WHOLE PAGE of members at once: a fixed number of queries however many members the page holds. The view used
 * to ask these per row (the admin-role check, the owner check, two media-stat lookups, live hours, salary: about nine queries a member).
 *
 * Each method returns the same value the per-row code returned (same filters, same tie-breaks, same number format) keyed by user id.
 */
class AgencyProfileMemberRows
{
    /**
     * @param  iterable<User>  $members  a page of agency members (their agency_id is the agency they are listed under)
     * @return array<int, array{isAdmin: bool, isOwner: bool, moment: array, reel: array, liveHours: mixed, salaryByLatestJoin: mixed, salaryByAgency: mixed}>
     */
    public function forMembers(?iterable $members, bool $withMoney = true): array
    {
        $rows = [];

        foreach ($this->items($members)->groupBy('agency_id') as $agencyId => $group) {
            $ids = $group->pluck('id')->all();
            $agencyId = (int) $agencyId;

            $admins = array_flip(AgencyUserJob::query()
                ->where('agency_id', $agencyId)->whereIn('user_id', $ids)->where('type', 'requestManger')
                ->pluck('user_id')->all());
            $owners = array_flip(Agency::query()
                ->where('id', $agencyId)->whereIn('app_owner_id', $ids)
                ->pluck('app_owner_id')->all());
            $media = $this->mediaStats($agencyId, $ids);
            $live = $this->liveHours($agencyId, $ids);
            // a portal's page (withMoney false) reads none of the members' dollars
            $byJoin = $withMoney ? $this->salaryByLatestJoin($agencyId, $ids) : [];
            $byAgency = $withMoney ? $this->salaryByAgency($agencyId, $ids) : [];
            $diamonds = $this->monthlyDiamonds($ids);

            foreach ($ids as $id) {
                $rows[$id] = [
                    'isAdmin' => isset($admins[$id]),
                    'isOwner' => isset($owners[$id]),
                    'moment' => $media[$id]['moment'] ?? [],
                    'reel' => $media[$id]['reel'] ?? [],
                    'liveHours' => $live[$id] ?? 0,
                    'salaryByLatestJoin' => isset($byJoin[$id]) ? floor($byJoin[$id] * 100) / 100 : 0,
                    'monthlyDiamonds' => $diamonds[$id] ?? 0,
                    'salaryByAgency' => isset($byAgency[$id]) ? floor($byAgency[$id] * 100) / 100 : 0,
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  iterable<User>  $targets  a page of members listed with their targets
     * @return array<int, array{moment: array, reel: array, topSupporters: \Illuminate\Support\Collection}>
     */
    public function forTargets(?iterable $targets, int|string $month, int|string $year): array
    {
        $rows = [];

        foreach ($this->items($targets)->groupBy('agency_id') as $agencyId => $group) {
            $ids = $group->pluck('id')->all();
            $agencyId = (int) $agencyId;
            $media = $this->mediaStats($agencyId, $ids);
            $supporters = $this->topSupporters($agencyId, $ids, $month, $year);

            foreach ($ids as $id) {
                $rows[$id] = [
                    'moment' => $media[$id]['moment'] ?? [],
                    'reel' => $media[$id]['reel'] ?? [],
                    'topSupporters' => $supporters[$id] ?? collect(),
                ];
            }
        }

        return $rows;
    }

    /** the models of a page (collect() on a paginator would turn them into arrays) */
    private function items(?iterable $page): \Illuminate\Support\Collection
    {
        if ($page instanceof \Illuminate\Pagination\AbstractPaginator) {
            return collect($page->items());
        }

        return collect($page === null ? [] : iterator_to_array($page, false));
    }

    /** the 'moment' and 'reel' blocks of each user's latest salary row (what ChargePartyPresenter::getUserMediaStats reads, one user at a time) */
    private function mediaStats(int $agencyId, array $ids): array
    {
        $out = [];

        $records = UserTargetEarning::query()
            ->where('user_agency_id', $agencyId)
            ->whereIn('user_id', $ids)
            ->whereRaw('user_target_earnings.id = (select s2.id from user_target_earnings s2 where s2.user_id = user_target_earnings.user_id and s2.user_agency_id = user_target_earnings.user_agency_id order by s2.created_at desc, s2.id desc limit 1)')
            ->get(['id', 'user_id', 'extras']);

        foreach ($records as $record) {
            if (empty($record->extras)) {
                continue;
            }
            $extras = is_string($record->extras) ? json_decode($record->extras, true) : $record->extras;
            foreach (['moment', 'reel'] as $type) {
                if (isset($extras[$type])) {
                    $out[$record->user_id][$type] = $extras[$type];
                }
            }
        }

        return $out;
    }

    /** User::getLiveTimeThisMonth(): hours since the later of the 1st and the latest type-2 join, to the end of the month */
    private function liveHours(int $agencyId, array $ids): array
    {
        $from = Boundaries::range(Boundaries::MONTH)[0];
        $end = Boundaries::window(Boundaries::MONTH, $from)[1]->toDateString();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $joins = collect(DB::select(
            "select user_id, max(join_date) as d from users_joined_agencies
             where agency_id = ? and type = 2 and user_id in ($placeholders) group by user_id",
            array_merge([$agencyId], $ids)
        ))->pluck('d', 'user_id');

        // the mic hours are the voice rooms': each member's window starts at his latest join when that is after the 1st
        $windows = [];
        foreach ($ids as $id) {
            $joined = $joins[$id] ?? null;
            $windows[(int) $id] = [($joined !== null && $joined > $from->toDateTimeString()) ? Carbon::parse($joined)->toDateString() : $from->toDateString(), $end];
        }

        return app(\Modules\AgencyApp\Support\MicHours::class)->hoursByUserWindows($windows);
    }

    /** User::getSalaryByLatestJoinAttribute(): net salary from the latest join (any type) until now, as the raw sum */
    private function salaryByLatestJoin(int $agencyId, array $ids): array
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $rows = DB::select(
            "select s.user_id as user_id, sum(s.earning_usd - s.cut_amount) as net
             from user_target_earnings s
             join users_joined_agencies j on j.user_id = s.user_id and j.agency_id = s.user_agency_id
             where s.user_agency_id = ? and s.user_id in ($placeholders)
               and j.id = (select j2.id from users_joined_agencies j2 where j2.user_id = j.user_id and j2.agency_id = j.agency_id order by j2.join_date desc, j2.id desc limit 1)
               and s.created_at between j.join_date and ?
             group by s.user_id",
            array_merge([$agencyId], $ids, [now()->toDateTimeString()])
        );

        return collect($rows)->pluck('net', 'user_id')->all();
    }

    /** User::getSalaryByAgencyAttribute(): net salary of the agency, all time, as the raw sum */
    private function salaryByAgency(int $agencyId, array $ids): array
    {
        return UserTargetEarning::query()
            ->where('user_agency_id', $agencyId)
            ->whereIn('user_id', $ids)
            ->groupBy('user_id')
            ->select('user_id', DB::raw('sum(earning_usd - cut_amount) as net'))
            ->pluck('net', 'user_id')
            ->all();
    }

    /** User::getMonthlyDiamondReceived(): this month's diamonds across every agency bucket the user earned in */
    private function monthlyDiamonds(array $ids): array
    {
        return \Illuminate\Support\Facades\DB::table('monthly_diamond_receives')
            ->whereIn('user_id', $ids)
            ->where('month', now()->month)
            ->where('year', now()->year)
            ->groupBy('user_id')
            ->selectRaw('user_id, sum(monthly_diamond_received) as total')
            ->pluck('total', 'user_id')
            ->all();
    }

    /** each receiver's three biggest supporters of the month (GiftLog rows with `exp` and the sender + profile loaded) */
    private function topSupporters(int $agencyId, array $ids, int|string $month, int|string $year): array
    {
        return \Modules\AgencyApp\Services\Agencies\HostGiftReads::topSupporters($agencyId, array_map('intval', $ids), $month, $year);
    }
}
