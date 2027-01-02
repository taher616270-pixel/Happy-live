<?php

namespace Modules\Targets\Services\Earnings;

use App\Helpers\Common;
use App\Services\SettingsService;
use Modules\Targets\Entities\UnitTargetPolicy;
use Modules\Targets\Entities\UnitTargetSystemChange;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Which of the two agency target systems the app is running on.
 *
 *   TIERED           the system that has always run: Modules\AgencyApp\Entities\Target's ladder
 *                    of diamond tiers, each splitting one dollar between the
 *                    host, the agency, the BD and the app.
 *   UNIT             Modules\Targets\Entities\UnitTargetPolicy: a fixed diamond amount per
 *                    unit pays the host a fixed amount, and the agency and the
 *                    BD a percentage OF THE HOST'S amount. No periods at all -
 *                    a lifetime open counter.
 *
 * ONE SWITCH, APP-WIDE. Not per agency and not per host:
 * two hosts of the same agency earning under two different systems is a report
 * nobody can read and a payout nobody can check.
 *
 * DEFAULT IS TIERED, and that is load-bearing exactly the way
 * AgencyTargetPeriod's monthly default is: every target ever paid on the five
 * live databases was paid by the tiered engine, so an unset, empty or
 * unrecognised value has to resolve to it and change nothing.
 *
 * WHICH SETTINGS STORE. The `settings` TABLE, through Setting + the bare-key
 * cache - never settings()->set(), which writes settings.json. The two are
 * separate stores, a write to the wrong one succeeds and lies, and the table is
 * the one the API serves: CacheHelper::cacheSettings() builds `all_settings`
 * from it and VersionController::getSettingsArray() hands the app exactly that.
 * Panel and API therefore read one value by construction. This is the same path
 * AddTargetToJsonController and SettingsController::updateAppConfig take for
 * every other earnings key.
 */
final class UnitTargetSystem
{
    public const SETTING_KEY = 'agency_target_system';

    public const TIERED = 'tiered';

    public const UNIT = 'unit';

    public const SYSTEMS = [self::TIERED, self::UNIT];

    /** The live system. Anything unrecognised is tiered - see the class comment. */
    public static function current(): string
    {
        return self::normalize(Common::getSettingValue(self::SETTING_KEY));
    }

    public static function isUnit(): bool
    {
        return self::current() === self::UNIT;
    }

    public static function normalize($value, string $default = self::TIERED): string
    {
        $value = is_string($value) ? strtolower(trim($value)) : '';

        return in_array($value, self::SYSTEMS, true) ? $value : $default;
    }

    /**
     * The numbers a confirmation screen must show BEFORE a switch, never
     * after.
     *
     * THE RULE THIS ANSWERS TO. What reached a wallet stays there; changing the system does not touch it. The period that is running closes and everyone takes his share as it stands; from the moment a new period opens, the count starts from zero. A switch is a
     * NEW event, never a recompute of a closed period - SettleTargetSystemSwitch
     * already enforces that in code (it credits the DIFFERENCE on an open row
     * and then closes it, never zeroes or restates what a host already holds).
     * This method is the other half: what an operator is told before they
     * cause it, in real numbers, not the "you are about to switch systems"
     * sentence a click can sail past.
     *
     * COUNTS OPEN ROWS OF THE SYSTEM BEING LEFT, not the one being entered -
     * those are the hosts SettleTargetSystemSwitch is about to close, and the
     * dollars already on them are exactly what "already reached the wallet,
     * stays" protects. A row not yet synced to the wallet by
     * UserEarningsObserver (queued, not yet processed) is still counted here:
     * it is committed money the instant the row was written, the observer
     * only relays it.
     */
    public static function switchImpactSummary(string $toSystem): array
    {
        $toSystem = self::normalize($toSystem, self::TIERED);
        $from = self::current();

        // 'unit' is the only period_type the unit engine ever writes; every
        // other value (daily/weekly/fifteen_days/monthly - App\Support\
        // TargetPeriod::TYPES) is a tiered window, so "leaving tiered" is
        // simply "not unit" rather than one fixed string.
        $openRows = UserTargetEarning::query()
            ->where('is_finished', 0)
            ->when(
                $from === self::UNIT,
                fn ($query) => $query->where('period_type', UnitTargetLedger::PERIOD_TYPE),
                fn ($query) => $query->where('period_type', '!=', UnitTargetLedger::PERIOD_TYPE)
            );

        return [
            'from' => $from,
            'to' => $toSystem,
            'no_op' => $from === $toSystem,
            'hosts_closed' => (clone $openRows)->distinct('user_id')->count('user_id'),
            'dollars_closed' => (string) (clone $openRows)->sum('earning_usd'),
            'agency_dollars_closed' => (string) (clone $openRows)->sum('agency_earning_usd'),
            'next_period_starts_at' => Carbon::now()->toDateTimeString(),
        ];
    }

    /**
     * Put $system live and record who did it. Returns false when it already was.
     *
     * The setting row and the audit row are one act: a switch nobody can trace
     * is the thing the audit exists to prevent, so they commit together or not
     * at all. The cache is written after the commit - a cache holding a value
     * the table never took is the drift the two-stores trap is made of.
     *
     * THE UNIT SYSTEM CANNOT BE TURNED ON WITH NO PRICE. That rule used to live
     * on the screen, so switchTo('unit', $id) against an empty policy table
     * returned true and wrote to_system=unit with policy_id NULL - every host
     * on the install earning units worth nothing, from the first caller that
     * was not the panel. It belongs here, next
     * to the audit, where a command, a job or a seeder passes too.
     *
     * @throws \DomainException when the unit system is asked for with no policy
     */
    public static function switchTo(string $system, ?int $adminId): bool
    {
        $system = self::normalize($system, self::TIERED);
        $from = self::current();

        if ($from === $system) {
            return false;
        }

        $policy = $system === self::UNIT ? UnitTargetPolicy::inForceAt() : null;

        if ($system === self::UNIT && ! $policy) {
            throw new \DomainException(__('unit_target_switch_needs_a_policy'));
        }

        // ONLY A VERSION THAT CARRIES DOLLAR AMOUNTS CAN BE TURNED ON:
        // a percent-shaped version - host_percent or the old
        // agency/bd percents - prices no unit, so switching to it would pay
        // nobody. The screen writes the amounts shape; a row saved past it
        // is refused here, where a command, a job or a seeder passes too.
        if ($policy && ! $policy->pricesUnits()) {
            throw new \DomainException(__('unit_target_switch_needs_amounts'));
        }

        // TWO SWITCHES AT ONCE: both read $from above with no
        // lock, both wrote, and the second change row superseded the first's
        // queue before it was settled - its hosts' diamonds were never carried.
        // The setting row is materialised (a fresh install has none) and locked
        // inside the transaction; the live value is re-read under that lock and
        // the switch is a no-op when a concurrent one already put $system live,
        // refused when the system moved somewhere else meanwhile.
        if (! DB::table('settings')->where('key', self::SETTING_KEY)->exists()) {
            Common::withGuardedKeyWrite(fn () => (new SettingsService())->set(self::SETTING_KEY, $from));
        }
        $alreadyLive = false;

        DB::transaction(function () use ($from, $system, $adminId, &$alreadyLive) {
            $live = self::normalize(DB::table('settings')->where('key', self::SETTING_KEY)->lockForUpdate()->value('value'), self::TIERED);
            if ($live === $system) {
                $alreadyLive = true;

                return;
            }
            if ($live !== $from) {
                throw new \DomainException(__('unit_target_switch_moved_meanwhile'));
            }

            // THE PERIOD THE OUTGOING SYSTEM WAS ACTUALLY RUNNING ON, frozen
            // here and nowhere else. The
            // ROW, not the cache - a cached value can be primed with no row
            // behind it, and this is a figure the settle job prices a real
            // window from. NO LOCK: unlike the guard this replaces, nothing
            // here decides whether to refuse the switch, so there is no
            // decision for a rival's uncommitted period write to invalidate -
            // a plain read either sees the old value or the new one, and
            // either is a defensible answer to "what was the period a moment
            // ago". Locking would only add a rival's unrelated settings write
            // as a way for this switch to time out for no reason.
            $fromPeriod = \Modules\AgencyApp\Support\TargetPeriod::normalize(
                DB::table('settings')
                    ->where('key', \Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod::SETTING_KEY)
                    ->value('value')
            );

            // The key is in SensitiveKeyGuard::protectedKeys(), so the Setting model
            // (and AppSetting, for the JSON store) refuses every write of it
            // that does not come through this gate. This method is that gate:
            // platform-admin only at the door, audited in the same transaction.
            // only the inner
            // Setting::updateOrCreate() moved to SettingsService::set(); the
            // withGuardedKeyWrite() guard itself is untouched.
            Common::withGuardedKeyWrite(
                fn () => (new SettingsService())->set(self::SETTING_KEY, $system)
            );

            $change = UnitTargetSystemChange::create([
                'from_system' => $from,
                'from_period' => $fromPeriod,
                'to_system' => $system,
                'changed_by' => $adminId,
                // Which version was pricing units at the moment of the flip.
                // It also carries the foreign key that makes a TRUNCATE of the
                // policy history impossible - see 2026_09_18_060000.
                'policy_id' => UnitTargetPolicy::inForceAt()?->id,
            ]);

            // THE HOSTS THIS SWITCH HAS TO SETTLE, FIXED AT T, in the same
            // transaction as the switch itself (a switch
            // loses nobody's diamonds). SettleTargetSystemSwitch works this
            // queue host by host; a host it never reaches is visible here as
            // pending/failed instead of being silently skipped. A switch that
            // this one overtakes has its unworked rows marked superseded: its
            // tiered rows are still open (or its unit carry still in the
            // counter), so THIS switch's settlement is the one that settles
            // them - nothing is lost by not running the old one.
            TargetSystemSwitchQueue::supersedeOlderThan((int) $change->id);
            TargetSystemSwitchQueue::enqueueHostsOf($change, $fromPeriod);
        });

        // Both cache slots (bare + protected-key namespace) and their ":absent"
        // markers, via the one sanctioned forget - see
        // Common::forgetSettingCaches().
        if ($alreadyLive) {
            Common::forgetSettingCaches(self::SETTING_KEY);
            Cache::forget('all_settings');

            return false;
        }

        Common::forgetSettingCaches(self::SETTING_KEY);
        Cache::forever(Common::settingCacheKey(self::SETTING_KEY), $system);
        // What the API serves (VersionController::getSettingsArray). The
        // SettingObserver forgets it too; repeated here so the guarantee does
        // not depend on an observer being registered in the caller's process.
        Cache::forget('all_settings');

        return true;
    }
}
