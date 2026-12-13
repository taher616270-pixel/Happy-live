<?php

namespace Modules\AgencyApp\Traits\Earnings;

use App\Support\Boundaries;
use App\Helpers\Common;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\AgencyApp\Services\Earnings\TargetEarningCloseLedger;

trait UserEarningsTrait
{

    /**
     * Hosts whose recalculation threw during the last calculateUserSalary()
     * sweep: user id => 'ExceptionClass: message'.
     *
     * The catch below used to end at Log::error(), and storage/logs is wiped
     * daily by the disk guard while both commands returned Command::SUCCESS
     * regardless — so a host could fail every ten minutes for weeks and every
     * signal anyone could act on was gone by the next morning. The register is
     * what lets the two scheduled commands refuse to report success for a
     * sweep that lost hosts.
     *
     * @var array<int, string>
     */
    public array $salaryFailures = [];

    /**
     * Retries per unsettled host before he is given up on (#210 review,
     * LOW-5). A lock conflict clears on the next tick; six ticks - an hour -
     * of the same host failing is a broken host, not a busy engine, and
     * retrying it forever only buries the CRITICAL line that says so.
     *
     * Hosts a CLOSING pass (agencies:close-target-window, or the month close) could
     * not calculate are kept in target_earning_unsettled_hosts - the database, never
     * the cache, which panel actions flush whole (#210, third review). The
     * dirty bit cannot carry them: it only brings a host back into the window
     * the clock is standing in, and a closing pass is about one the clock has
     * left, so a host lost there used to stay lost (measured on a client
     * 2026-09-20 18:40: seven hosts never got
     * a row for the 09-01..09-15 window).
     */
    public const MAX_UNSETTLED_ATTEMPTS = 6;

    /**
     * Ids of the hosts the last calculateUserSalary() call actually attempted
     * (claimed the per-host throttle key for), so settleUnsettledClosingPasses()
     * can tell "settled" from "never reached".
     *
     * @var array<int, int>
     */
    public array $salaryAttempted = [];

    /**
     * The settings state the last current-period sweep ran under.
     *
     * Cache, not a settings row: writing the stamp into `settings` would change
     * the very thing it fingerprints, so every sweep would see itself change the
     * settings and reconcile again, forever. A lost value (cache flush, deploy,
     * octane reload) is safe by construction - see the null branch in
     * calculateUserSalary().
     */
    public const SETTINGS_FINGERPRINT_KEY = 'earnings:salary-settings-fingerprint';

    /**
     * Every `settings` key the salary arithmetic reads.
     *
     * Scoped deliberately. Fingerprinting the whole settings table would make an
     * unrelated save (a banner, the language) drag every host of every client
     * through a full recalculation.
     */
    private const EARNINGS_SETTING_KEYS = [
        'diamonds',
        'hours',
        'days',
        \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY,
        'zones_coins',
        AgencyTargetPeriod::SETTING_KEY,
        // WHICH ENGINE IS PAYING (#153/#154). Not an input to the tiered
        // arithmetic but the thing that decides whether it runs at all, and a
        // sweep that cannot see it change is a sweep that never reconciles the
        // hosts a switch stranded. Both directions matter: flipping to unit
        // stops this pass, flipping back has to bring every host whose ladder
        // moved in between back through it.
        'agency_target_system',
    ];

    /**
     * A digest of every input to the salary equation that is NOT the host's own
     * diamonds: the three distribution shares, the diamonds-per-USD rate, the
     * period type, and the tier ladder.
     *
     * Content, not timestamps. An updated_at cannot see a DELETED tier, and the
     * targets table is rewritten by Target::resequenceLevels() on every save -
     * a timestamp would fire on `level` renumbering, which pays nobody. `level`
     * is excluded from the digest for that same reason: it is a display ordinal
     * and appears in no payout term.
     *
     * THE UNIT POLICY IS IN IT TOO (#154), for the reason the tier ladder is:
     * it is a payout table that lives in rows rather than in settings, so an
     * updated_at on a setting cannot see it move. It is insert-only, so the
     * digest only ever grows by a row - which is exactly the event that has to
     * arm a reconciliation.
     *
     * Three queries of a handful of rows, once per sweep - not once per host.
     */
    public function salarySettingsFingerprint(): string
    {
        $settings = \DB::table('settings')
            ->whereIn('key', self::EARNINGS_SETTING_KEYS)
            ->orderBy('key')
            ->pluck('value', 'key')
            ->all();

        $tiers = \DB::table('targets')
            ->orderBy('id')
            ->get(['id', 'diamonds', 'usd', 'hours', 'days', 'agency_share', 'app_profit_percentage', 'db_percentage'])
            ->map(fn ($tier) => (array) $tier)
            ->all();

        $unitPolicies = \Schema::hasTable('unit_target_policies')
            ? \DB::table('unit_target_policies')
                ->orderBy('id')
                ->get(['id', 'unit_diamonds', 'unit_amount', 'agency_percent', 'bd_percent', 'effective_from'])
                ->map(fn ($policy) => (array) $policy)
                ->all()
            : [];

        // APPENDED ONLY WHEN THERE IS SOMETHING TO SAY. An install that has
        // never saved a unit policy keeps the digest it had before this change,
        // to the character, so shipping #154 does not look like a settings edit
        // and does not drag every host of every client through one full
        // reconciliation pass for nothing. The same holds for the switch key
        // above: pluck() returns only the rows that exist.
        $payload = [$settings, $tiers];

        if ($unitPolicies !== []) {
            $payload[] = $unitPolicies;
        }

        return md5(json_encode($payload));
    }

    /**
     * Recalculate the salary of every agency host for one period.
     *
     * @param int|null $month defaults to the current month in the panel timezone
     * @param int|null $year  defaults to the current year in the panel timezone
     * @param CarbonInterface|null $anchor an instant inside a window that has
     *        ALREADY CLOSED, passed only by `agencies:close-target-window`. It switches
     *        three things at once, and they belong together: the engine is
     *        pointed at that window instead of the current one, the
     *        target_earning_needs_update filter is dropped (the whole point of a close
     *        pass is the hosts the dirty bit cannot see - the one whose last
     *        gift landed after the final ten-minute sweep, and the one who
     *        streamed the window through and was gifted nothing), and the
     *        settings-fingerprint reconciliation is skipped, because a closed
     *        window must be restated with the arithmetic it ran under and not
     *        with today's.
     * @param array<int, int>|null $onlyHostIds settle exactly these hosts and
     *        nobody else, dirty bit or not - the retry of a closing pass that
     *        lost them (settleUnsettledClosingPasses()). A retry never records
     *        into target_earning_unsettled_hosts itself; its caller owns those rows.
     * @param string|null $periodType the period the window RAN on, when it is
     *        not the live one - a retry recorded before the owner switched the
     *        period (HostEarningsService's periodTypeOverride). Null reads the
     *        live setting, as every scheduled pass does.
     * @return void
     */
    public function calculateUserSalary(?int $month = null, ?int $year = null, ?CarbonInterface $anchor = null, ?array $onlyHostIds = null, ?string $periodType = null): void
    {
        $this->salaryFailures = [];
        $this->salaryAttempted = [];
        $attempted = 0;
        $startedAt = microtime(true);

        // THE APP-WIDE SWITCH (#153/#154). Under the unit system every host is
        // paid per completed unit, immediately, by UnitTargetLedger, and
        // HostEarningsService::calculateTarget() refuses to run - so this sweep
        // would walk every dirty host of every agency, 144 times a day, to do
        // nothing. It stops at the door instead.
        //
        // THE FINGERPRINT IS NOT RECORDED on this path, deliberately. A tier or
        // a share edited while the app was on the unit system must still be
        // seen as a change by the first sweep after the switch back; recording
        // the stamp here would absorb it silently.
        if (\App\Support\FeatureCalls::call('unit_targets.is_unit', false)) {
            return;
        }

        // Resolved once, against the same clock HostEarningsService and
        // getMonthlyDiamondReceivedForAgency() resolve their own nulls with,
        // so a run that straddles midnight on the 1st keeps recalculating the
        // period it started on instead of splitting itself across two months
        // mid-chunk.
        $now   = now();

        if ($anchor !== null) {
            // The closed window's own month, resolved the same way
            // HostEarningsService resolves it from the same anchor, so the row
            // this pass updates is the row the in-window sweeps wrote.
            [$month, $year] = AgencyTargetPeriod::filedMonth(AgencyTargetPeriod::bounds($anchor, $periodType)[0]);
        }

        $month = $month ?? (int) $now->month;
        $year  = $year ?? (int) $now->year;

        // The per-host throttle bucket this run claims.
        //
        // The ordinary sweep keeps the key it has: (user, year, month), which
        // SalaryPeriodCacheKeyCollisionTest pins, and which is enough for it
        // because two of its runs are ten minutes apart and the claim lives
        // thirty seconds. The close pass needs a bucket of its own: under a
        // sub-monthly period it and the ordinary sweep fire in the same minute,
        // in the same month, over the same hosts, so on a shared key whichever
        // claimed the host first would turn the other into a silent no-op - and
        // they are calculating two different windows.
        $bucket = $anchor === null
            ? "{$year}-{$month}"
            : 'close-' . AgencyTargetPeriod::bounds($anchor, $periodType)[0]->format('Y-m-d');

        // Only the period we are standing in. On the 1st,
        // users:reset-monthly-diamond closes the PREVIOUS month; replaying
        // today's settings over a month that has already been settled would
        // restate rows that were already paid out, which is the one thing this
        // change must not do.
        $isCurrentPeriod = $anchor === null
            && $onlyHostIds === null
            && $month === (int) $now->month
            && $year === (int) $now->year;

        // THE MONTH CLOSE: a month the clock has left, every host, no dirty
        // bit (#210 review, HIGH-1). It used to walk only target_earning_needs_update = 1
        // hosts, and at 00:00 on the 1st the sweep for the NEW month can win
        // the engine lock first and spend every one of those bits on the new
        // month - the close then found nobody and settled nothing, reporting
        // success. Owner's rule: the month close settles every host for the
        // closed month, the way the window close does.
        $isMonthClose = $anchor === null && $onlyHostIds === null && ! $isCurrentPeriod;

        // WHY THE FILTER BELOW EXISTS, AND WHY IT IS NOT ENOUGH.
        //
        // target_earning_needs_update is a dirty bit and nothing more: UpdateUserWhenSendGift
        // raises it on every gift received, HostEarningsService::calculateTarget()
        // drops it once the host has been recalculated. It was added on 2024-05-30
        // for one reason - a sweep that runs every ten minutes cannot afford to
        // walk every host of every agency when almost none of them moved.
        //
        // It answers "did this host EARN since we last looked", and the salary is
        // not a function of the host's diamonds alone. It is also a function of the
        // tier ladder and of the distribution shares. Change those and a host who
        // has stopped earning never re-enters the sweep, so he keeps being carried
        // at the settings that were live the last time he received a gift. Measured
        // on a client: one user_target_earnings row frozen since
        // 2026-09-05 12:30, carrying 110.00 against the 65.90 the shares that
        // replaced them on 09-07 produce - nine days.
        //
        // The fix is not to drop the filter. Dropping it turns a ten-minute
        // incremental sweep into a full pass over every host of every client, 144
        // times a day, to discover that nothing changed. The settings are
        // fingerprinted instead, so the expensive pass happens exactly once per
        // settings change and the other 143 runs stay on the dirty bit.
        $fingerprint = $isCurrentPeriod ? $this->salarySettingsFingerprint() : null;
        $lastSwept   = $isCurrentPeriod ? Cache::get(self::SETTINGS_FINGERPRINT_KEY) : null;

        // A missing stamp is NOT a settings change. It is the first run after this
        // code ships, or after a cache flush, and it has to stay cheap and has to
        // restate nothing: the owner's rule is that the new arithmetic applies from
        // now on and never backwards over an amount a host has already been
        // credited with. The stamp is simply recorded, and the first real edit
        // after it is what arms the reconciliation.
        $settingsChanged = $fingerprint !== null
            && $lastSwept !== null
            && $lastSwept !== $fingerprint;

        if ($settingsChanged) {
            // Common::getSettingValue() memoises forever, so a sweep can read a
            // rate the panel replaced an hour ago and recalculate everyone onto
            // the OLD number - the exact opposite of what this pass is for. The
            // fingerprint was read from the table; the pass must read it too.
            foreach (self::EARNINGS_SETTING_KEYS as $key) {
                Cache::forget($key);
            }
        }

        // chunkById, never chunk: the callback clears target_earning_needs_update
        // (HostEarningsService::calculateTarget), which is the very column this
        // WHERE filters on, so every processed host drops out of the result
        // set. chunk() paginates with OFFSET against a set that just shrank by
        // a page, so page 2 asks for OFFSET 500 of a set 500 rows shorter and
        // skips straight past the hosts that moved up into those positions —
        // on 1000 eligible hosts the sweep ends after the first 500. Keyset
        // pagination (WHERE id > lastId) is immune: it remembers where it
        // stopped instead of counting rows that are no longer there.
        // a member of an agency is a host, whatever his label (users.type_user: a stored 5 is no role)
        $hosts = User::query()
            ->where('agency_id', '!=', 0);

        // The dirty bit is dropped for this one run only, so a host whose
        // settings moved under him is recalculated even though he earned
        // nothing. Keyset pagination stays correct either way: on this path the
        // callback no longer shrinks the result set, and on the incremental path
        // - where it still does - chunkById is the reason that is safe.
        //
        // REVERTED (fifth adversarial review, third pass, 2026-09-24): a
        // second EXISTS clause used to sweep in any host with an outstanding
        // closed_by = CLOSED_BY_TARGET_LADDER_CHANGED row, so the fingerprint
        // being lost (cache:clear, a deploy) could not leave one frozen
        // forever. The owner's final rule removed the reason for it: that
        // closed_by is now PERMANENT (HostEarningsService::
        // reopenableClosedRow() no longer treats it as reopenable at all,
        // TargetController::resetTargetDiamondCounterForLadderChange() zeroes
        // the diamond counter instead), so there is nothing left for this
        // sweep to "reopen" by revisiting such a host - target_earning_needs_update
        // is the only signal this path needs again.
        if ($onlyHostIds !== null) {
            $hosts->whereIn('id', $onlyHostIds);
        } elseif (! $settingsChanged && $anchor === null && ! $isMonthClose) {
            $hosts->where('target_earning_needs_update', 1);
        }

        // A retry and the month close settle a window the clock has left,
        // exactly like the window close, so the dirty bit they find belongs to
        // the window that is open now and must survive them for the same reason.
        $keepsDirtyBit = $anchor !== null || $onlyHostIds !== null || $isMonthClose;

        $hosts
            ->chunkById(500, function ($users) use ($month, $year, $anchor, $bucket, $keepsDirtyBit, $periodType, &$attempted) {
                foreach ($users as $user) {
                    // The key must carry the period. At 00:00 on the 1st,
                    // users:reset-monthly-diamond (closing the PREVIOUS month)
                    // and users:update-salaries (the CURRENT one) run against
                    // the same hosts. Under a period-blind key whichever landed
                    // first claimed the host and the other became a silent
                    // no-op, so that host either never got last month closed or
                    // never got this month opened.
                    $cacheKey = "cache-data-mystore-{$user->id}-{$bucket}";

                    if (Cache::add($cacheKey, true, now()->addSeconds(30))) {
                        $attempted++;
                        $this->salaryAttempted[] = (int) $user->id;

                        try {
                            $app_feature = Cache::get('host_agency');

                            if ($app_feature) {

                                // calculateTarget() drops target_earning_needs_update. On
                                // the close pass that bit does not belong to the
                                // window being closed - it belongs to the window
                                // that has just opened, raised by a gift this
                                // pass is not looking at. Dropping it would eat
                                // the new window's only wake-up call, so it is
                                // put back.
                                $wasDirty = $keepsDirtyBit && (int) $user->target_earning_needs_update === 1;

                                $targetService = new HostEarningsService($user, month: $month, year: $year, anchor: $anchor, periodTypeOverride: $periodType);
                                $targetService->calculateTarget($month, $year);

                                if ($wasDirty) {
                                    User::query()->whereKey($user->id)->update(['target_earning_needs_update' => 1]);
                                }
                            }
                        } catch (\Throwable $e) {

                            $this->salaryFailures[(int) $user->id] = get_class($e) . ': ' . $e->getMessage();

                            Log::error('calculateUserSalary failed for a host', [
                                'user_id'   => $user->id,
                                'month'     => $month,
                                'year'      => $year,
                                'exception' => $e,
                                'error'     => get_class($e) . ': ' . $e->getMessage(),
                                'at'        => $e->getFile() . ':' . $e->getLine(),
                            ]);

                            $this->error("Failed user ID {$user->id} for {$year}-{$month}: {$e->getMessage()}");
                        }
                    }
                }
            });

        // Recorded whatever happened. Withholding the stamp until a clean sweep
        // would let ONE permanently failing host - a negative running total
        // against an unsigned column, MySQL 1264, every ten minutes, forever -
        // pin a whole client into a full pass 144 times a day. The hosts that
        // were lost are re-armed on the dirty bit instead, which is exactly the
        // treatment a failing host already gets (calculateTarget() never reaches
        // the line that clears the bit), so they are retried by the cheap path
        // and stay loud below.
        if ($fingerprint !== null) {
            Cache::forever(self::SETTINGS_FINGERPRINT_KEY, $fingerprint);
        }

        // One timestamped line per pass on the command's own output, which the
        // scheduler appends to storage/logs/<command>.log. appendOutputTo()
        // stamps nothing, and a sweep that succeeds printed nothing at all, so
        // how long a pass takes - the one figure that says whether two ten-
        // minute passes can overlap - was never measured anywhere (#210).
        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

        $this->line(sprintf(
            '[%s] salary pass %s period=%04d-%02d attempted=%d failed=%d duration_ms=%d',
            now()->toDateTimeString(),
            $onlyHostIds !== null ? 'retry' : ($anchor !== null ? 'close-window' : ($isCurrentPeriod ? 'sweep' : 'month-close')),
            $year,
            $month,
            $attempted,
            count($this->salaryFailures),
            $durationMs
        ));

        if ($this->salaryFailures === []) {
            return;
        }

        if ($settingsChanged) {
            User::query()
                ->whereIn('id', array_keys($this->salaryFailures))
                ->update(['target_earning_needs_update' => 1]);
        }

        if (! $isCurrentPeriod && $onlyHostIds === null) {
            TargetEarningCloseLedger::recordUnsettled($month, $year, $anchor, $periodType ?? AgencyTargetPeriod::type(), $this->salaryFailures);
        }

        // One line that names the whole blast radius, at a level that is not
        // one of the thousands of routine Log::error lines, plus the same line
        // on the command's own output — which the scheduler appends to
        // storage/logs/update-user-salaries.log. Neither replaces the caller
        // returning Command::FAILURE; that is the only part of this a process
        // supervisor can see.
        Log::critical('users salary sweep left hosts uncalculated', [
            'period'    => sprintf('%04d-%02d', $year, $month),
            'attempted' => $attempted,
            'failed'    => count($this->salaryFailures),
            'user_ids'  => array_keys($this->salaryFailures),
            'errors'    => $this->salaryFailures,
            'duration_ms' => $durationMs,
        ]);

        $this->error(sprintf(
            'SALARY SWEEP INCOMPLETE: %d of %d hosts were NOT recalculated for %04d-%02d. user_ids: %s',
            count($this->salaryFailures),
            $attempted,
            $year,
            $month,
            implode(',', array_keys($this->salaryFailures))
        ));
    }

    /**
     * Settle, for the window they were lost from, every open row of
     * target_earning_unsettled_hosts. Called by the scheduled users:update-salaries
     * under the salary engine lock, before its own pass, so a lost host is
     * retried on the next ten-minute tick and on every tick after it - up to
     * MAX_UNSETTLED_ATTEMPTS, then given up on loudly. Each row is replayed
     * with the anchor, month and period type its closing pass ran with, never
     * today's.
     *
     * A host leaves the open list only once a retry has actually attempted him
     * and he did not fail. One who is no longer an agency host is given up on
     * at once: the engine prices a host against the agency he is in now, so no
     * retry can settle a window he earned somewhere else.
     *
     * @return array<int, string> the hosts still failing: user id => error
     */
    public function settleUnsettledClosingPasses(): array
    {
        // The two doors calculateUserSalary() lets a host through without
        // calculating him: the unit system, and the host_agency feature off.
        // A retry that did nothing is not a retry that settled anything - the
        // rows wait, attempts untouched.
        if (\App\Support\FeatureCalls::call('unit_targets.is_unit', false) || ! Cache::get('host_agency')) {
            return [];
        }

        $open = TargetEarningCloseLedger::open();

        if ($open->isEmpty()) {
            return [];
        }

        $stillFailing = [];

        $groups = $open->groupBy(fn ($row) => implode('|', [$row->period_type, $row->anchor, $row->year, $row->month]));

        foreach ($groups as $rows) {
            $first = $rows->first();
            $byUser = $rows->keyBy(fn ($row) => (int) $row->user_id);

            $currentAgency = User::query()
                ->whereIn('id', $byUser->keys()->all())
                ->where('agency_id', '!=', 0)
                ->pluck('agency_id', 'id')
                ->map(fn ($agencyId) => (int) $agencyId);

            $eligible = [];

            foreach ($byUser as $userId => $row) {
                if (! $currentAgency->has($userId)) {
                    $this->giveUp($row, (int) $row->attempts, 'no longer an agency host');
                    continue;
                }

                // A closed window belongs to the agency it was earned in; the
                // engine would price him against the one he is in now and read
                // "settled" over a window nobody was paid for (#210, M1).
                $moved = TargetEarningCloseLedger::agencyMismatch(
                    $userId,
                    $currentAgency[$userId],
                    $row->agency_id !== null ? (int) $row->agency_id : null,
                    (string) $row->window_end
                );

                if ($moved !== null) {
                    $this->giveUp($row, (int) $row->attempts, $moved);
                    continue;
                }

                $eligible[] = $userId;
            }

            if ($eligible === []) {
                continue;
            }

            $this->calculateUserSalary(
                (int) $first->month,
                (int) $first->year,
                TargetEarningCloseLedger::anchorOf($first),
                $eligible,
                $first->period_type
            );

            $failures = $this->salaryFailures;
            $settled  = array_diff($this->salaryAttempted, array_keys($failures));

            TargetEarningCloseLedger::markSettled($byUser->only($settled)->pluck('id')->all());

            foreach (array_diff($eligible, $settled) as $userId) {
                $row      = $byUser[$userId];
                $attempts = (int) $row->attempts + 1;
                $error    = $failures[$userId] ?? 'not attempted (host busy)';

                if ($attempts >= self::MAX_UNSETTLED_ATTEMPTS) {
                    $this->giveUp($row, $attempts, $error);
                } else {
                    TargetEarningCloseLedger::markFailedAttempt((int) $row->id, $attempts, $error, false);
                }

                $stillFailing[$userId] = $error;
            }
        }

        return $stillFailing;
    }

    /**
     * Out of the retry loop, into the record appgo:watch-disk reports every
     * morning (target_earning_unsettled_hosts.gave_up_at) until someone settles the
     * host with `php artisan salary:settle-host`, which marks the row settled.
     */
    private function giveUp(object $row, int $attempts, string $why): void
    {
        TargetEarningCloseLedger::markFailedAttempt((int) $row->id, $attempts, $why, true);

        Log::critical('salary retry GAVE UP: host stays unsettled for a closed window until salary:settle-host settles him', [
            'user_id'      => (int) $row->user_id,
            'period_type'  => $row->period_type,
            'window_start' => $row->window_start,
            'window_end'   => $row->window_end,
            'attempts'     => $attempts,
            'reason'       => $why,
        ]);

        $this->error(sprintf(
            'SALARY RETRY GAVE UP: user %d, %s window %s..%s - settle with: php artisan salary:settle-host %d --window-start=%s --period=%s',
            $row->user_id,
            $row->period_type,
            $row->window_start,
            $row->window_end,
            $row->user_id,
            $row->window_start,
            $row->period_type
        ));
    }

    /**
     * Close one month for every host (#210 review, HIGH-1 / MEDIUM-1), and
     * mark it closed in target_earning_month_closes.
     *
     * The mark is what makes a lost close impossible rather than unlikely:
     * users:reset-monthly-diamond is one run at 00:00 on the 1st, and a run
     * that timed out on the engine lock, died or never fired used to leave the
     * month unsettled for good. Every scheduled sweep now checks the mark for
     * last month first (settlePendingMonthClose()) and closes the month itself
     * when it is missing, before it touches the new month.
     *
     * Marked when the pass ran through, even with failed hosts: those are in
     * target_earning_unsettled_hosts and retried from there. Under the unit system the
     * tiered engine has nothing to close - SettleTargetSystemSwitch owns that -
     * so the month is marked without a pass; leaving it open would have the
     * first sweep after a switch back price a unit month under tiered rules.
     */
    public function closeMonth(int $month, int $year): void
    {
        $this->salaryFailures = [];

        if (! \App\Support\FeatureCalls::call('unit_targets.is_unit', false)) {
            $this->calculateUserSalary(month: $month, year: $year);
        }

        TargetEarningCloseLedger::markMonthClosed($month, $year);
    }

    /**
     * Close last month here if nothing has yet. Returns the hosts that failed,
     * which are in target_earning_unsettled_hosts by then.
     *
     * Only months from TargetEarningCloseLedger::trackedSince() on - the earliest row
     * of target_earning_month_closes, written by the migration for the month it ran
     * in: a month closed before that carries no mark, and closing it again
     * would restate rows paid out under the rules of the time.
     *
     * @return array<int, string>
     */
    public function settlePendingMonthClose(): array
    {
        $now = now();
        $previous = Boundaries::range(Boundaries::MONTH, $now)[0]->subDay();

        if ($previous->format('Y-m') < TargetEarningCloseLedger::trackedSince($now)
            || TargetEarningCloseLedger::isMonthClosed((int) $previous->month, (int) $previous->year)) {
            return [];
        }

        $this->closeMonth((int) $previous->month, (int) $previous->year);

        return $this->salaryFailures;
    }
}
