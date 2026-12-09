<?php

namespace Modules\AgencyApp\Support;

use App\Helpers\Common;
use App\Models\User;
use App\Support\UserExtensions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * The hosting / agency numbers of a user row (qualified days, the monthly diamonds, the agency scope, the agency user types ...) that
 * User.php used to define itself, registered under the same names and with the same bodies. A member defined on User wins over a
 * registration, so the base deleted its copies in the same change; a base without the agencies has none of them.
 */
final class UserHostingSurface
{
    public static function register(): void
    {
        // a member of an agency is a host, anyone else is not: the flag follows agency_id on every save (UserObserver::saving used to set it;
        // it keeps its enableSaving switch)
        User::saving(function (User $user) {
            // the hidden inputs of the agency user forms are not columns: they come off the model before the UPDATE is built, whatever
            // enableSaving says. oldDiamoundValue is the field's name before #458 (a form opened earlier still posts it).
            unset($user->oldCoinBalance, $user->oldDiamondValue, $user->oldDiamoundValue);
            if (! $user->enableSaving) {
                return;
            }
            if ($user->agency_id) {
                $user->is_host = 1;
            }
            if ($user->agency_id == 0 || $user->agency_id == null) {
                $user->is_host = 0;
            }
        });

        // the agency's cached numbers go stale when a member is saved or deleted: User::boot() used to clear them itself
        User::updating(function (User $user) {
            if ($user->agency_id) {
                \App\Support\FeatureCalls::call('agency.clear_cache', null, $user->agency_id);
            }
        });
        User::deleted(function (User $user) {
            if ($user->agency_id) {
                \App\Support\FeatureCalls::call('agency.clear_cache', null, $user->agency_id);
            }
        });

        UserExtensions::method('getMonthlyDiamondReceived', function (User $u, $month = null, $year = null) {
            $month = $month ?? now()->month;
            $year = $year ?? now()->year;

            return $u->monthlyDiamondReceive()
                ->where('month', $month)
                ->where('year', $year)
                ->sum('monthly_diamond_received') ?? 0;
        }, 'agencies');

        // PERSONAL monthly progress: summed across every agency_id bucket the host earned diamonds in during this month (leaving or joining an
        // agency never loses it). For "does this agency's target / salary threshold count as met" use getMonthlyDiamondReceivedForAgency().
        UserExtensions::attribute('monthly_diamond_received', fn (User $u) => $u->getMonthlyDiamondReceived(), 'agencies');

        // assigning it adds to this month's row of the agency the host is in now (the column is the sum of the monthly rows, not a stored number)
        UserExtensions::mutator('monthly_diamond_received', function (User $u, $value) {
            $date = \Carbon\Carbon::now();

            // Scoped to the CURRENT agency_id - without this, a host with rows in
            // more than one agency this month would match an arbitrary row here.
            $u->monthlyDiamondReceive()->updateOrCreate(
                [
                    'agency_id' => $u->agency_id ?? 0,
                    'month' => $date->month,
                    'year' => $date->year,
                ],
                []
            )->increment('monthly_diamond_received', $value);
        }, 'agencies');

        // the diamonds a card shows: anyone in no agency shows what he received in all, a host (a member of an agency) what he received this month
        UserExtensions::attribute('user_diamond', function (User $u) {
            if ((int) $u->agency_id === 0) {
                return $u->total_diamond_received;
            }

            return $u->monthly_diamond_received;
        }, 'agencies');

        // read only: nothing sets it (owner 11-13, the administrator adds coins only). Its mutator added the number to the host's diamonds of
        // the month and set a plain user's total_diamond_received, with no ledger line; diamonds enter a balance through DiamondCredit only

        // old_usd/target_token_usd/target_usd became DECIMAL(20,4) in 2026_09_28_100300 (were DOUBLE): PDO returns DECIMAL as strings, and without a cast
        // that surfaces raw (e.g. "10.00000000000000") to the admin panel and API.
        foreach (['earnings_transfer_enabled' => 'boolean', 'target_earning_needs_update' => 'boolean', 'old_usd' => 'float', 'target_token_usd' => 'float', 'target_usd' => 'float'] as $column => $cast) {
            UserExtensions::cast($column, $cast, 'agencies');
        }

        // AGENCY-SCOPED monthly diamonds: only what this host earned while a member of the given agency, so a new agency never inherits (or
        // gets billed for) diamonds earned in a different one.
        UserExtensions::method('getMonthlyDiamondReceivedForAgency', function (User $u, ?int $agencyId, $month = null, $year = null) {
            $month = $month ?? now()->month;
            $year = $year ?? now()->year;

            return $u->monthlyDiamondReceive()
                ->where('agency_id', $agencyId ?? 0)
                ->where('month', $month)
                ->where('year', $year)
                ->sum('monthly_diamond_received') ?? 0;
        }, 'agencies');

        UserExtensions::method('getTotalDays', function (User $u) {
            [$year, $month] = \Modules\AgencyApp\Support\TargetMonth::ofRequestOrNow();
            $hours_days = \Modules\AgencyApp\Support\AchievedDay::hours();

            return app(\Modules\AgencyApp\Support\MicHours::class)->qualifiedDaysInMonth((int) $u->id, (int) $year, (int) $month, (float) $hours_days);
        }, 'agencies');

        UserExtensions::method('getTotalDaysJoinedAgency', function (User $u, $from_date = null) {
            [$year, $month] = \Modules\AgencyApp\Support\TargetMonth::ofRequestOrNow();

            $query = $u->liveTime()
                ->selectRaw('DATE(created_at) as date, SUM(hours) as total_hours')
                ->whereMonth('created_at', $month)
                ->whereYear('created_at', $year);

            if ($from_date) {
                $query->where('created_at', '>=', $from_date);
            }
            $hours_days = \Modules\AgencyApp\Support\AchievedDay::hours();

            return $query->groupBy('date')->having('total_hours', '>=', $hours_days)->get()->count();
        }, 'agencies');

        UserExtensions::method('getTotalDaysJoinedAgencyByMonth', function (User $u, $startDate, $endDate, $year) {
            $month = \Carbon\Carbon::parse($startDate)->month;
            if (! $year) {
                $year = \Carbon\Carbon::parse($startDate)->year;
            }

            $query = $u->liveTime()
                ->selectRaw('DATE(created_at) as date, SUM(hours) as total_hours')
                ->whereBetween('created_at', [$startDate, $endDate])
                ->whereYear('created_at', $year)
                ->whereMonth('created_at', $month);
            $hours_days = \Modules\AgencyApp\Support\AchievedDay::hours();

            return $query->groupBy('date')->having('total_hours', '>=', $hours_days)->get()->count();
        }, 'agencies');

        // the "users" audience of an official message is the people outside every agency (OfficialMessageJob asks the generic 'ordinaryUsers')
        UserExtensions::scope('ordinaryUsers', function (Builder $q) {
            $q->where(function ($q) {
                $q->whereNull('agency_id')->orWhere('agency_id', 0);
            });
        }, 'agencies');

        UserExtensions::scope('ofAgency', function (Builder $q) {
            $user = Auth::user();
            // Auth::user() reads the default (web) guard while these grids run under the admin guard, so it can legitimately be null here -
            // and isRole() only exists on Admin. Calling this scope with no web-guard user is a fatal Error.
            if ($user?->isRole('agency')) {
                $q->whereNotNull('agency_id')->where('agency_id', '=', @$user->agency_id);
            }
        }, 'agencies');

        UserExtensions::attribute('usd', function (User $u) {
            if (User::$withoutAppends) {
                return null;
            }

            return $u->old_usd + $u->target_usd - $u->target_token_usd;
        }, 'agencies');

        UserExtensions::attribute('is_agent', fn (User $u) => $u->ownAgency()->exists(), 'agencies');
        UserExtensions::attribute('is_frozen', fn (User $u) => optional($u->agency)->is_frozen, 'agencies');

        UserExtensions::method('hasShippingAgency', fn (User $u) => $u->shippingAgency()->exists(), 'agencies');

        // the published apps' `user_types`, each from its own role (owner 11-14): 1 a host, 2 a host agency's owner, 3 a charge agency's owner,
        // 4 a BD ([0] none). It was a ladder on users.type_user (>= 1 a host, >= 2 a host agent): a stored 3 or 5 came out a host agent
        UserExtensions::attribute('user_types', fn (User $u): array => \Modules\AgencyApp\Support\Roles\UserRoles::ofModel($u)->legacyUserTypes(), 'agencies');
        // the same roles by name, for the apps that read them instead of the numbers
        UserExtensions::attribute('role_names', fn (User $u): array => \Modules\AgencyApp\Support\Roles\UserRoles::ofModel($u)->names(), 'agencies');
    }
}
