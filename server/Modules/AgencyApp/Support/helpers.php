<?php

use Illuminate\Support\Facades\Cache;

// Moved from app/helper/helpers/settings_and_cache.php: the agency screens' cache keys are the agencies feature's. Body unchanged.

if (!function_exists('checkAgencyFeature')) {
    function checkAgencyFeature()
    {
        $app_feature = \Cache::get('host_agency');
        if (!($app_feature == '1' || $app_feature == 1)) {
            abort(403, __('This feature has not been activated for you'));
            //                return redirect()->back()->send();
        }
    }
}

if (!function_exists('clearAgencyCache')) {
    function clearAgencyCache($agencyId)
    {
        // Legacy V1 pagination-style keys
        $tabs = ['members_v2', 'charges', 'salaries', 'requests', 'targets', 'rate', 'stars', 'heroes', 'giftlog'];

        foreach ($tabs as $tab) {
            for ($i = 1; $i <= 10; $i++) {
                Cache::forget("agency_{$agencyId}_{$tab}_page_{$i}");
            }

            if (in_array($tab, ['rate', 'stars', 'heroes'])) {
                for ($month = 1; $month <= 12; $month++) {
                    $year = date('Y');
                    Cache::forget("agency_{$agencyId}_{$tab}_{$month}_{$year}");
                }
            }
        }

        Cache::forget("agency_{$agencyId}_giftlog");

        // V2 AgencyController cache keys — must be cleared whenever gifts are sent
        $currentYear  = (int) date('Y');
        $currentMonth = (int) date('n');

        // Invalidate current month and the previous month to cover month-boundary edge cases
        $monthsToInvalidate = [
            [$currentYear, $currentMonth],
        ];

        // Add previous month
        $prevMonth = $currentMonth === 1 ? 12 : $currentMonth - 1;
        $prevYear  = $currentMonth === 1 ? $currentYear - 1 : $currentYear;
        $monthsToInvalidate[] = [$prevYear, $prevMonth];

        foreach ($monthsToInvalidate as [$y, $m]) {
            Cache::forget("agency_details_v2_{$agencyId}_{$y}_{$m}");
            Cache::forget("agency_history_v2_{$agencyId}_{$y}_{$m}");
            Cache::forget("agency_target_{$agencyId}_{$y}_{$m}");
            Cache::forget("agency_gifts_{$agencyId}_{$y}_{$m}");
        }
    }
}

// the monthly diamond bucket (moved from the wallet with the diamonds)
if (!function_exists('incrementMonthlyDiamond')) {
    /**
     * Increment monthly diamond received for a user (Race Condition Safe)
     *
     * Uses atomic UPSERT to prevent race conditions when multiple Lucky Gifts
     * are sent to the same user concurrently.
     *
     * The month/year bucket is derived from the ORIGINAL gift send time when the
     * caller passes it ($sentAtTimestamp, unix seconds) — the increment-diamond
     * queue can process an end-of-month gift after midnight, and stamping with
     * processing time credited it to the wrong month. Falls back to now() for
     * legacy queued jobs that carry no timestamp.
     *
     * @param int $user_id
     * @param float|int $value
     * @param int|null $sentAtTimestamp unix timestamp of the gift send
     * @param int $agencyId the receiver's agency_id AT THE TIME OF RECEIPT — the
     *            same value gift_logs.agency_id is stamped with (see
     *            SendGiftService::getGiftLogData), so this bucket tracks the
     *            agency the diamonds were actually earned in, not whichever
     *            agency the host is in when someone later reads it.
     * @return void
     */
    function incrementMonthlyDiamond($user_id, $value, $sentAtTimestamp = null, $agencyId = 0)
    {
        incrementMonthlyDiamondBatch([[$user_id, $agencyId, $value]], $sentAtTimestamp);
    }
}

if (!function_exists('incrementMonthlyDiamondBatch')) {
    /**
     * The same bucket write for a whole room-wide send, in ONE statement.
     *
     * A gift to 20 mics ran 20 separate INSERT .. ON DUPLICATE KEY UPDATE round
     * trips inside the gift transaction. ON DUPLICATE is applied per VALUES row,
     * so a batch containing the same (user, agency, month, year) twice adds both
     * amounts exactly as two statements did — the totals are unchanged.
     *
     * @param array<int, array{0:int|string, 1:int|null, 2:float|int}> $rows [user_id, agency_id, value]
     * @param int|null $sentAtTimestamp unix timestamp of the gift send
     */
    function incrementMonthlyDiamondBatch(array $rows, $sentAtTimestamp = null)
    {
        if (empty($rows)) {
            return;
        }

        $date = $sentAtTimestamp
            ? \Carbon\Carbon::createFromTimestamp($sentAtTimestamp)
            : \Carbon\Carbon::now();

        $placeholders = [];
        $bindings     = [];

        foreach ($rows as $row) {
            $placeholders[] = '(?, ?, ?, ?, ?, NOW(), NOW())';
            $bindings[] = $row[0];
            $bindings[] = $row[1] ?? 0;
            $bindings[] = $date->month;
            $bindings[] = $date->year;
            $bindings[] = $row[2];
        }

        \DB::statement("
            INSERT INTO monthly_diamond_receives
                (user_id, agency_id, month, year, monthly_diamond_received, created_at, updated_at)
            VALUES " . implode(', ', $placeholders) . "
            ON DUPLICATE KEY UPDATE
                monthly_diamond_received = monthly_diamond_received + VALUES(monthly_diamond_received),
                updated_at = NOW()
        ", $bindings);
    }
}
