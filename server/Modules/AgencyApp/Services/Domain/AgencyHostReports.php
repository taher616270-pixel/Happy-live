<?php

namespace Modules\AgencyApp\Services\Domain;

use App\Support\Boundaries;
use Exception;
use Carbon\Carbon;
use App\Models\User;
use Modules\AgencyApp\Entities\Agency;
use App\Helpers\Common;
use Modules\AgencyApp\Entities\UserTargetEarning;
use App\Helpers\UserCommon;
use Modules\AgencyApp\Entities\AgencyJoinRequest;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Notifications\AcceptAgency;
use Modules\AgencyApp\Notifications\RefuseAgency;
use Modules\AgencyApp\Entities\UserTarget;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Support\TargetPeriod;
use Illuminate\Support\Facades\Storage;
use App\Exceptions\CValidationException;
use App\Domain\Repositories\UserRepository;
use Modules\AgencyApp\Traits\AuthorizesAgencyAccess;
use Modules\AgencyApp\Repositories\AgencyRepository;
use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Notifications\SendQueuedNotifications;
use Modules\AgencyApp\Repositories\UserEarningsRepository;
use Modules\AgencyApp\Repositories\AgencyEarningsRepository;
use Modules\AgencyApp\Repositories\AgencyUserJobRepository;
use Modules\AgencyApp\Repositories\AdditionalInfoRepository;
use Modules\PaymentGateways\Repositories\ShippingAgencyRepository;
use Modules\AgencyApp\Repositories\AgencyJoinRequestRepository;
use Modules\AgencyApp\Repositories\UsersJoinedAgencyRepository;
use Modules\AgencyApp\Repositories\LeaveAgencyRequestRepository;
use Modules\AgencyApp\Transformers\AgencyHostResource;
use Modules\AgencyApp\Transformers\Api\V1\AgencyCurrentMonthResource;
use Modules\AgencyApp\Transformers\Api\V1\AgencyUsersTargetResource;
use Modules\AgencyApp\Transformers\AgencyMonthlyHostResource;

/** the host centre and the agency's reports of its hosts (the agencies split, card 8: moved verbatim out of AgencyService) */
trait AgencyHostReports
{
    public function dailyReport($user, $month, $year, $agencyId = null)
    {
        $member = AgencyJoinRequest::where('user_id', $user->id)->where('status', 1)->first();
        $owner = Agency::where('app_owner_id', $user->id)->where('status', 1)->first();
        $joinedAgency = $member ??  $owner;
        if (! $joinedAgency) {
            return [];
        }
        $joinRecord = UsersJoinedAgency::where('user_id', $user->id)
            ->where('agency_id', $user->agency_id)
            ->latest('join_date')
            ->latest('id') // an old owner's member stay shares the join_date of the owner stay it follows (1.7.90): the open one is the latest
            ->first();

        if (!$joinRecord) {
            $joinRecord =  null;
        }

        $nowInTimezone = Carbon::now();

        [$startOfMonth, $endOfMonth] = Carbon::startAndEndOfMonthUTC($year, $month);

        [$startDate, $endDate, $joinedDate, $leaveDate] = $this->getReportDateRange(
            $year,
            $month,
            $joinRecord
        );

        $reportStart = 1;

        // the request carries them as text ('10', 2026): a strict compare with the clock's ints was never true, so the report ran to the month's end
        $isThisMonth = (int) $month === $nowInTimezone->month && (int) $year === $nowInTimezone->year;
        $endDay = $isThisMonth ? $nowInTimezone->day : $endOfMonth->day;

        // $startDate = ($joinedDate && $joinedDate->greaterThan($startOfMonth)) ? $joinedDate : $startOfMonth;
        // $endDate = ($leaveDate && $leaveDate->lessThan($endOfMonth)) ? $leaveDate : $endOfMonth;
        $dailyDiamonds = $this->gifts->receivedPerDay((int) $user->id, (int) $agencyId, $startDate, $endDate);
        $dailyTimes = collect(app(\Modules\AgencyApp\Support\MicHours::class)->dailyHours((int) $user->id, $startDate, $endDate))->map(fn ($row) => (object) $row);

        $dailyDiamonds = $dailyDiamonds->map(function ($data) {
            // Date is already in UTC from the repository
            $data->day = Carbon::parse($data->date)->day;
            return $data;
        });
        $dailyTimes = $dailyTimes->map(function ($data) {
            $data->day = Carbon::parse($data->date, 'UTC')->day;
            return $data;
        });

        $totalDays = $user->getTotalDaysJoinedAgency($startDate);

        $saMonth = ltrim($month, '0');
        $userInfoArray =  $user->getSalaryInfoByMonth2($saMonth, $year, $agencyId);

        $totalSalary = @$userInfoArray['total_salary'] ?? 0;
        $totalCutAmount = @$userInfoArray['total_cut_amount'] ?? 0;

        // Profit-source + achievement metrics for the host-center screen (additive).
        // user_target is refreshed by HostEarningsService::calculateTarget() in the
        // controller right before this call, so target_usd/user_obtain reflect the
        // requested month's achieved tier. The host share % (target_usd) and the
        // diamond->USD rate are admin secrets: they are used only to derive
        // dollar_value + percentage_achieved here and never leave this method.
        // percentage_achieved re-derives the exact multiplier
        // RegularTarget::calculatePercentageAchieved() applied — since
        // user_obtain = getTargetUsd(target_diamonds, target_usd) * per — so no
        // salary/target math is recomputed or mutated here.
        //
        // THE WINDOW, not the month. The agency target runs on one of four
        // periods (AgencyTargetPeriod) and the card has to answer for the
        // window the panel configured: on a daily period the owner must see
        // today's diamonds, reset at 00:00 UTC, not the month so far. The
        // bounds come from AgencyTargetPeriod::boundsForMonth() — the same
        // call HostEarningsService makes for the same (month, year) — so the
        // card and the salary can never describe two different windows.
        $periodType = AgencyTargetPeriod::type();
        [$periodStart, $periodEnd] = AgencyTargetPeriod::boundsForMonth((int) $saMonth, (int) $year);

        // MONTHLY keeps the legacy (add_month, add_year) lookup verbatim. The
        // engine keys its upsert on (user_id, period_type, period_start) now,
        // and under a monthly period that is the same single row this query has
        // always found — but only for rows the period migration backfilled, so
        // the monthly arm goes on asking the question it has always asked and
        // nothing on the five live databases depends on that backfill.
        //
        // A SHORTER period cannot use it: every window of the month shares
        // (add_month, add_year), so latest('id') would hand the card the last
        // window that happened to reach a tier — yesterday's tier on a quiet
        // today. The window key is the only one that identifies one window.
        $currentTarget = $periodType === TargetPeriod::MONTHLY
            ? UserTarget::where('user_id', $user->id)
                ->where('add_month', (int) $saMonth)
                ->where('add_year', (int) $year)
                ->latest('id')
                ->first()
            : UserTarget::where('user_id', $user->id)
                ->where('period_type', $periodType)
                ->whereDate('period_start', $periodStart->format('Y-m-d'))
                ->latest('id')
                ->first();

        // The level's dollars are the host's absolute amount since 2026-11-11 (owner: one pricing path, TierAmounts) - the very figure the
        // engine pays when the level's hours and days are met. The old percentage arithmetic (diamonds / rate x the tier's `usd` %) priced
        // the next level of a $150 host at $300 (Salim 11-17, defect found by the card 0 pins).
        $currentTargetTier = $currentTarget && $currentTarget->target_id ? app(\Modules\AgencyApp\Contracts\TargetLadder::class)->level((int) $currentTarget->target_id) : null;
        $hostShareUsd = $this->currentLevelDollars($currentTarget, $currentTargetTier, $user, $periodType, (int) $saMonth, (int) $year, $periodStart);
        // in cents (Mariam 11-17, P3): user_obtain is paid in cents (DECIMAL(15,2)), and a level typed with four decimals before 1.7.91
        // (33.3333) was paid 33.33 and read 99.99% of itself, "not achieved"
        $levelCents = round($hostShareUsd, 2);
        $percentageAchieved = $levelCents > 0
            ? round((round((float) ($currentTarget->user_obtain ?? 0), 2) / $levelCents) * 100, 2)
            : 0;

        // Public host-facing view of the current tier: dollar_value is what the level pays the host.
        $currentTargetPayload = $currentTarget ? [
            'level'        => $currentTargetTier?->level,
            'diamonds'     => (float) ($currentTarget->target_diamonds ?? 0),
            'dollar_value' => $hostShareUsd,
            'hours'        => $currentTargetTier?->hours,
            'days'         => $currentTargetTier?->days,
            'moment'       => $currentTargetTier?->moment,
            'reel'         => $currentTargetTier?->reel,
        ] : null;

        // التارجت الجاي + هل الحالي مُقفَل — عشان الكارت يشجّع المضيف على قفل التالي.
        // remaining_diamonds = ما تبقّى من الماس للوصول للعتبة التالية. dollar_value
        // للجاي محسوب بنفس getTargetUsd؛ النسبة والسعر يظلّان داخليين (لا يُسرَّبان).
        //
        // achieved_diamonds is now the EXACT figure the engine scored the
        // window on - HostEarningsService::netDiamondsForWindow(), the same
        // shared computation the payout itself uses (fifth adversarial
        // review, third pass, 2026-09-24, HIGH-3). Reading the raw counter
        // here directly used to let this card say "tier reached, X left for
        // the next one" on diamonds a ladder change (or a unit-system
        // switch) had already reset past for payment purposes - a real
        // promise to keep streaming that the engine then paid nothing for.
        //
        // DELIBERATE SCOPE CHANGE, flagged explicitly (fifth review, sixth
        // pass, per the coordinator's own question): the old read here was
        // $user->monthly_diamond_received - the PERSONAL diamond column on
        // `users`, summed across every agency this host has ever earned in.
        // netDiamondsForWindow() reads getMonthlyDiamondReceivedForAgency(),
        // scoped to THIS agency only - the same scope HostEarningsService has
        // always priced on. For a host who only ever earns in one agency the
        // two numbers are identical; for a host earning in more than one,
        // this card now shows less than it used to (this agency's share, not
        // his personal total) - correct, because that is the only figure
        // this agency's target ladder was ever going to pay him on, but a
        // real, visible behavior change worth this paragraph.

        $achievedDiamonds = (int) \Modules\AgencyApp\Services\Earnings\HostEarningsService::netDiamondsForWindow(
            $user,
            $periodType,
            (int) $saMonth,
            (int) $year,
            $periodStart,
            $periodEnd,
            (int) ($agencyId ?? $user->agency_id ?? 0)
        );
        $isCurrentAchieved = $percentageAchieved >= 100;
        $nextTier = app(\Modules\AgencyApp\Contracts\TargetLadder::class)->levelAbove($currentTargetTier?->diamonds);
        $nextTargetPayload = $nextTier ? [
            'level'              => $nextTier->level,
            'diamonds'           => (float) $nextTier->diamonds,
            'dollar_value'       => $this->hostAmountOf($nextTier),
            'hours'              => $nextTier->hours,
            'days'               => $nextTier->days,
            'moment'             => $nextTier->moment,
            'reel'               => $nextTier->reel,
            'remaining_diamonds' => max(0, (float) $nextTier->diamonds - $achievedDiamonds),
        ] : null;

        $formatted = $this->formatLiveHours($dailyTimes->sum('hours'));

        // ------------------------------------------- the window's own figures
        //
        // ADDED BESIDE THE MONTH'S, NEVER INSTEAD OF THEM. `diamonds`,
        // `live_minutes` and `user_salary` keep describing the calendar month,
        // because daly_reports and the monthly section of the very same screen
        // are read off them; the card that carries `target_period` gets its own
        // window_* fields. The owner's report was that the card printed the
        // month's 117.2K under a daily period — the card, not the tables.
        //
        // Under MONTHLY the window IS the month, so each window field reuses
        // the exact variable its monthly twin ships — the same value, not a
        // second computation that happens to agree today. That is what makes
        // "not one number moves for any client" a property of the code
        // rather than of a test.
        $isMonthlyWindow = $periodType === TargetPeriod::MONTHLY;

        $monthDiamondsSum = $dailyDiamonds->sum('diamonds');
        $monthDiamonds = numToStringNew($monthDiamondsSum);

        // Same source as achieved_diamonds, by construction: it IS
        // achieved_diamonds, abbreviated the way the card's diamond figure is.
        // Inventing a second read here is how the screen ends up quoting two
        // different diamond totals for one window.
        $windowDiamonds = $isMonthlyWindow
            ? $monthDiamonds
            : numToStringNew($achievedDiamonds);

        $windowFormatted = $isMonthlyWindow
            ? $formatted
            : $this->formatLiveHours(
                $this->windowLiveHours($user, $startDate, $endDate, $periodStart, $periodEnd)
            );

        // "الأرباح" on this card is not a wallet balance — it is what the host
        // earned FROM THE TARGET inside the window. user_target_earnings has carried
        // (period_type, period_start) since 2026_09_06_210000, and every
        // pre-existing row was restated into it, so the window's earnings are a
        // stored fact to be read, not a payout to be recomputed here.
        $windowSalaryInfo = $isMonthlyWindow
            ? null
            : $user->getSalaryInfoByWindow($agencyId, $periodType, $periodStart->format('Y-m-d'));
        $windowSalary = $isMonthlyWindow ? $totalSalary : ($windowSalaryInfo['total_salary'] ?? 0);
        $windowCutAmount = $isMonthlyWindow ? $totalCutAmount : ($windowSalaryInfo['total_cut_amount'] ?? 0);

        $data = [
            'user_salary' => [
                'cut_amount' => (int)$totalCutAmount,
                'salary' => doubleval($totalSalary),
            ],
            'request_leave_agency' => $this->leaveAgencyRequestRepository->getRequest($user->id, $agencyId),
            'host_can_leave_agency' => \Modules\AgencyApp\Support\AgencyLeaveSettings::hostCanLeaveAgency(),
            'leave_window' => \Modules\AgencyApp\Support\AgencyLeaveSettings::leaveWindow(),
            'withdraw_window' => \Modules\Wallet\Support\WithdrawalWindow::withdrawWindow(),
            'min_withdraw_shipping' => \Modules\AgencyApp\Support\AgencyLeaveSettings::minWithdrawShipping(),
            'diamonds' => $monthDiamonds,
            'live_minutes' => (string)$formatted,
            'active_days' => (string)$totalDays,
            'current_target' => $currentTargetPayload,
            'is_current_achieved' => $isCurrentAchieved,
            'next_target' => $nextTargetPayload,
            'achieved_diamonds' => $achievedDiamonds,
            // Raw type (daily/weekly/fifteen_days/monthly) — the app translates
            // it next to "التارجت المحقق"; the server never ships display text.
            'target_period' => $periodType,
            // ISO-8601 WITH THE OFFSET, not 'Y-m-d'. The app runs a
            // second-by-second countdown off period_end, and a bare date is not
            // an instant: it has no time-of-day (so the client must guess
            // 00:00 or 23:59:59 — a whole day apart) and no zone (so a host in
            // UTC+3 counts down to the wrong moment, or worse, sees a window
            // that has already expired). boundsForMonth() returns real
            // startOfDay/endOfDay instants in APP_TIMEZONE (UTC on every
            // server), and toIso8601String() ships that instant complete with
            // its +00:00 offset, so the client subtracts rather than infers.
            'period_start' => $periodStart->toIso8601String(),
            'period_end' => $periodEnd->toIso8601String(),
            'window_diamonds' => $windowDiamonds,
            'window_live_minutes' => (string)$windowFormatted,
            'window_salary' => doubleval($windowSalary),
            'window_cut_amount' => (int)$windowCutAmount,
            'percentage_achieved' => $percentageAchieved,
            'daly_reports' => []
        ];
        $hours_days = \Modules\AgencyApp\Support\AchievedDay::hours();

        for ($startDay = $reportStart; $startDay <= $endDay; $startDay++) {

            $dailyHours = $dailyTimes->where('day', $startDay)->first()?->hours ?? 0;
            $dailyMinutes = $dailyHours * 60;
            $dailyFormatted = $this->formatLiveHours($dailyHours);

            $diamonds = $dailyDiamonds->where('day', $startDay)->first()?->diamonds ?? 0;

            $data['daly_reports'][] = [
                'day' => sprintf('%02d-%02d', $startDay, $month),
                'live_minutes' => (int)$dailyMinutes,
                'live_minutes_formatted' => (string)$dailyFormatted,
                'diamonds' => numToString((int)$diamonds),
                'is_active_day' => $dailyHours >= $hours_days,
                // appended (11-20): the day's diamonds as a number; `diamonds` above stays the server-shortened text old builds show
                'diamonds_raw' => (int) $diamonds,

            ];
        }

        // The unit system's card. APPENDED after every key above, never
        // interleaved and never changing one: builds already on clients read
        // those keys for weeks after a release, and a build that predates
        // this ignores unknown keys. unit_target is null under the tiered
        // system, so a tiered report is the old report plus two keys.
        // phase 4: the new earning names ride AFTER every old key (the report is additive-only: old keys keep name, position and value),
        // next to the legacy names `user_salary` / `window_salary` that published APKs read
        $data['user_target_earning'] = ['cut_amount' => $data['user_salary']['cut_amount'], 'target_earning' => $data['user_salary']['salary']];
        $data['window_target_earning'] = $data['window_salary'];
        $data['target_system'] = \App\Support\FeatureCalls::call('unit_targets.current', 'tiered');
        $data['unit_target'] = \App\Support\FeatureCalls::call('unit_targets.host_stats', null, $user);
        // owner 11-16, appended: who takes a host out (self | owner | admin); host_can_leave_agency and leave_window above stay for the old builds
        $data['leave_mode'] = \Modules\AgencyApp\Support\AgencyLeaveSettings::mode();
        // 11-20, appended: `diamonds` and `window_diamonds` are text the server shortened ("400.1K", or the language's word for a
        // million), which the app cannot read back as a number. These are the same two figures as whole numbers, for the app to
        // write through its one formatter; the text keys stay as they are for the builds already on clients.
        $data['diamonds_raw'] = (int) $monthDiamondsSum;
        $data['window_diamonds_raw'] = $isMonthlyWindow ? (int) $monthDiamondsSum : $achievedDiamonds;

        return $data;
    }

    /** what a level pays the host (its absolute amount, owner 11-11); a level written under the percentage model pays nothing, and says 0 */
    /**
     * What the current level pays the host, which the card's achievement is read against (is_current_achieved, the old apps' keys).
     *
     * A level with amounts (the owner's 11-11 model) pays them: TierAmounts, as the engine. A level the row was paid on before that - a
     * level of the percentage model, with no amounts, or one no longer on any ladder (a client's rows from before the unit switch) -
     * is priced as it was priced then: the row's own diamonds and host percentage (target_diamonds, target_usd: user_obtain was worked
     * out from them) at the rate the window's salary row recorded (target_rate_diamonds_per_usd, the snapshot). 19aa7df262 (11-17) read
     * TierAmounts only, so such a level was worth $0 and a host paid in full read 0%, "not achieved" (Salim 11-19: the exact price, a host
     * paid 75% of it reads 75%). With no snapshot on the salary row the last resort is what the row paid (user_obtain): the price it
     * was paid at is not known, the payment is.
     */
    private function currentLevelDollars($currentTarget, ?\Illuminate\Database\Eloquent\Model $tier, $user, string $periodType, int $month, int $year, \Carbon\CarbonInterface $periodStart): float
    {
        if ($tier !== null && \Modules\AgencyApp\Services\Earnings\TierAmounts::of($tier) !== null) {
            return $this->hostAmountOf($tier);
        }
        if ($currentTarget === null) {
            return 0.0;
        }

        $salaryRow = UserTargetEarning::query()
            ->where('user_id', $user->id)
            ->when(
                $periodType === TargetPeriod::MONTHLY,
                fn ($q) => $q->where('month', $month)->where('year', $year),
                fn ($q) => $q->where('period_type', $periodType)->whereDate('period_start', $periodStart->format('Y-m-d'))
            )
            ->where('target_rate_diamonds_per_usd', '>', 0)
            ->latest('id')
            ->first(['target_rate_diamonds_per_usd']);
        $rate = (float) ($salaryRow->target_rate_diamonds_per_usd ?? 0);
        $percent = (float) ($currentTarget->target_usd ?? 0);
        $diamonds = (float) ($currentTarget->target_diamonds ?? 0);

        if ($rate > 0 && $percent > 0 && $diamonds > 0) {
            return (float) \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getTargetUsdAtRate($diamonds, $percent, $rate);
        }

        // no snapshot: what the row paid, the last resort (a host who has received nothing reads 0%, never a division by zero)
        return round((float) ($currentTarget->user_obtain ?? 0), 2);
    }

    private function hostAmountOf(?\Illuminate\Database\Eloquent\Model $tier): float
    {
        $amounts = $tier === null ? null : \Modules\AgencyApp\Services\Earnings\TierAmounts::of($tier);

        return $amounts === null ? 0.0 : (float) $amounts['host'];
    }

    /**
     * Mic time as HH:MM:SS. One implementation, three callers (the month's
     * total, each day of daly_reports, and the window's total) so the three
     * cannot round differently: seconds are rounded ONCE, off hours, exactly
     * the way the month's total has always been computed.
     */
    private function formatLiveHours($hours): string
    {
        $totalSeconds = (int) round(((float) $hours) * 60 * 60);

        return sprintf(
            '%02d:%02d:%02d',
            floor($totalSeconds / 3600),
            floor(($totalSeconds % 3600) / 60),
            $totalSeconds % 60
        );
    }

    /**
     * Mic hours inside the target window, from the same source as $dailyTimes.
     *
     * Re-read rather than filtered out of the collection already in hand: that
     * collection only covers the requested month, and a WEEKLY window legally
     * straddles two of them (the week of Aug 31st), so filtering it would drop
     * the half of the window that sits in the previous month and quietly
     * under-report the host. The cost is one extra grouped query, and only on
     * the sub-monthly periods — a monthly window reuses the month's own total
     * and never calls this.
     *
     * Clamped to the report range, which already carries the join/leave dates:
     * a window may extend past the day the host joined the agency, and time
     * from before that day is not this agency's.
     */
    private function windowLiveHours($user, Carbon $reportStart, Carbon $reportEnd, Carbon $windowStart, Carbon $windowEnd): float
    {
        $start = $windowStart->greaterThan($reportStart) ? $windowStart : $reportStart;
        $end = $windowEnd->lessThan($reportEnd) ? $windowEnd : $reportEnd;

        if ($start->greaterThan($end)) {
            return 0.0;
        }

        return app(\Modules\AgencyApp\Support\MicHours::class)->hoursBetween((int) $user->id, $start, $end);
    }

    protected function getReportDateRange($year, $month, $joinRecord)
    {
        $startOfMonth  = Boundaries::startOfDate(sprintf('%04d-%02d-01', $year, $month));
        $endOfMonth    = Boundaries::window(Boundaries::MONTH, $startOfMonth)[1];

        if ($joinRecord) {
            $joinedDate = Carbon::parse($joinRecord->join_date);

            $leaveDate  = $joinRecord->leave_date
                ? Carbon::parse($joinRecord->leave_date)
                : $endOfMonth;
        } else {
            $joinedDate = null;
            $leaveDate  = $endOfMonth;
        }

        $startDate = ($joinedDate && $joinedDate->greaterThan($startOfMonth))
            ? $joinedDate
            : $startOfMonth;

        $endDate = ($leaveDate && $leaveDate->lessThan($endOfMonth))
            ? $leaveDate
            : $endOfMonth;

        return [$startDate, $endDate, $joinedDate, $leaveDate];
    }

    public function hostReport($id)
    {
        $user = $this->get_user(request());
        if (!$user)  throw new Exception(__('agencyapp::api.user_not_found'));
        $host = $this->userRepository->findById($id);
        if (!$host)  throw new Exception(__('agencyapp::api.host_not_found'));

        $authUser = request()->user();
        $isAppAdmin = $this->isAppAdmin($authUser);
        $isSelf = (int) $host->id === (int) $user->id;
        $isAgencyOwner = $host->agency_id && optional($user->ownAgency)->id === (int) $host->agency_id;
        $isRequestManager = $host->agency_id && $this->agencyUserJobRepository->exists($user->id, (int) $host->agency_id);

        if (!$isAppAdmin && !$isSelf && !$isAgencyOwner && !$isRequestManager) {
            throw new Exception(__('agencyapp::api.user_not_in_your_agency'));
        }

        $previousMonth = Boundaries::range(Boundaries::DAY)[0]->subMonth();
        $userSalary = $this->userSalaryRepository->getByUser($host->id, $previousMonth->format('m'), $previousMonth->format('Y'));
        $joinDate = $this->agencyJoinRequestRepository->findByUsersAndAgency($host->id, $user->agency_id)?->updated_at;

        $last_month_di = 0;
        if ($userSalary) {
            $stringWithoutSpaces = str_replace(' ', '', $userSalary->diamond);
            $parts = explode('/', $stringWithoutSpaces);
            $last_month_di = intval($parts[0]);
        }

        $start_date = Boundaries::range(Boundaries::MONTH)[0];
        $end_date = now();
        $dAilyReport = [];
        $total_total_hours = 0;
        $total_diamonds = 0;
        $days = 0;
        // a day counts when that day alone reaches the hours the agency settings ask (AchievedDay, the same rule the target pays on); it
        // used to be a fixed 2 and to add the hours of quiet days together until they made a "day" (Salim 11-17, defect 3 of the card 0 pins)
        $dayHours = \Modules\AgencyApp\Support\AchievedDay::hours();
        for ($date = $start_date; $date <= $end_date; $date->addDay(1)) {
            $hours = app(\Modules\AgencyApp\Support\MicHours::class)->hoursOnDate((int) $host->id, $date->toDateString());

            // total_hours is every hour of the month on the mic (it summed the counted days only: 3 where 4 were made, Mariam 11-17)
            $total_total_hours += $hours;
            if (round((float) $hours, 4) >= $dayHours) {
                $days++;
            }
            $diamonds = $this->gifts->receivedOnDay((int) $host->id, $date);
            $total_diamonds +=  $diamonds?->total ?? 0;
            $dAilyReport[] = [
                'date'          => $date->toDateString(),
                'total_hours'   => $hours,
                'total_days'    => $days,
                'diamond'    => $diamonds?->total ?? 0,
            ];
        }

        return [
            'monthly_diamond' => $host->monthly_diamond_received,
            'last_month_diamond' => $last_month_di,
            'date_of_join' => $joinDate,
            'last_active' =>  Carbon::parse($host->online_time)->toDateTimeString(),
            'days' =>  $days,
            'total_hours' =>  $total_total_hours,
            'total_diamonds' =>  $total_diamonds,
            'dailyReport' =>  $dAilyReport,
            'host' => [
                'id' => $host->id,
                'uid' => $host->uid,
                'name' => $host->name,
                'img' => \App\Support\Avatar::of($host),
            ]
        ];
    }

    public function hostDailyReport($request)
    {
        $user = $this->get_user($request);
        if (!$user)  throw new Exception(__('agencyapp::api.user_not_found'));

        if (!$user->agency)  throw new Exception(__('agencyapp::api.you_have_no_agency'));

        $hosts = app(\Modules\AgencyApp\Services\AgencyUsers::class)->getByHost($user->agency_id, $request->host_id);

        return $hosts;
    }

    public function agencyReport($agencyId)
    {
        $userIds      = app(\Modules\AgencyApp\Services\AgencyUsers::class)->getIdsByAgencyId($agencyId);

        [$diamonds, $days, $hours, $visitors, $follows, $friends] = $this->details($userIds);

        return  $data = [
            'diamonds'    =>  $diamonds,
            'hours'       =>  $hours,
            'days'        =>  $days,
            'visitors'    =>  $visitors,
            'friends'     =>  $friends,
            'follows'     =>  $follows,
        ];
    }

    public function historyLastThirtyDays($userUUId)
    {
        $user = $this->userRepository->searchUser($userUUId);
        $endDate = now();
        $startDate = now()->subDays(30);
        $data = [];

        $total_days = 0;
        $total_hours = 0;
        $total_diamonds = 0;
        for ($date = $startDate; $date->lessThanOrEqualTo($endDate); $date->addDay()) {
            $day        = app(\Modules\AgencyApp\Support\MicHours::class)->daysOnDate((int) $user->id, $startDate, $endDate, $date->toDateString());
            $hour       = app(\Modules\AgencyApp\Support\MicHours::class)->hoursOnDateInWindow((int) $user->id, $startDate, $endDate, $date->toDateString());

            $diamond    = $this->gifts->receivedPriceOnDay((int) $user->id, $startDate, $endDate, $date->toDateString());

            $total_days += $day;
            $total_hours += $hour;
            $total_diamonds += $diamond;
            $data[] = [
                'date'      =>  $day,
                'days'      =>  $day,
                'hours'     =>  $hour,
                'diamonds'  =>  $diamond,
            ];
        }
        $data[] = [
            'total_days'    => $total_days,
            'total_hours'   => $total_hours,
            'total_diamonds' => $total_diamonds,
        ];

        return $data;
    }

    public function details($userIds)
    {
        $diamonds   = $this->gifts->receivedPriceThisMonth($userIds);
        $days       = app(\Modules\AgencyApp\Support\MicHours::class)->daysInMonthForUsers($userIds);

        $hours       = app(\Modules\AgencyApp\Support\MicHours::class)->hoursInMonthForUsers($userIds);
        // this month's visitors, follows and friends of the hosts: the social feature answers (0 on a server without it)
        $from = Boundaries::range(Boundaries::MONTH)[0];
        $to = Boundaries::window(Boundaries::MONTH)[1];
        $visitors   = \Modules\Profile\Social\Api\Social::visits()->countBetween($userIds, $from, $to);
        ['follows' => $follows, 'friends' => $friends] = \Modules\Profile\Social\Api\Social::graph()->countsBetween($userIds, $from, $to);
        return [$diamonds, $days, $hours, $visitors, $follows, $friends];
    }
}
