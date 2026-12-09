<?php

namespace Modules\AgencyApp\Support;

use App\Support\Boundaries;
use App\Models\User;
use App\Support\UserExtensions;
use DB;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\AgencyJoinRequest;
use Modules\AgencyApp\Entities\TimeLog;
use Modules\AgencyApp\Entities\UserTarget;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\UsersJoinedAgency;

/**
 * The agencies' half of the cut from User.php: every relation, accessor and method of the host/agency/earnings surface the User model used
 * to define itself, registered under the same names (Eloquent's resolveRelationUsing and App\Support\UserExtensions). A member defined on User wins
 * over a registration, so the base deleted its copies in the same change; a base without the feature has none of them.
 */
final class AgencyUserSurface
{
    public static function register(): void
    {
        User::resolveRelationUsing('latestTarget', function (User $u) {
                return $u->hasOne(UserTarget::class)->latestOfMany();
            });

        User::resolveRelationUsing('agencyJoinRequest', function (User $u) {
                return $u->hasMany(AgencyJoinRequest::class, 'user_id');
            });

        User::resolveRelationUsing('userAgencyJoined', function (User $u) {
                return $u->hasMany(UsersJoinedAgency::class, 'user_id');
            });

        User::resolveRelationUsing('timeLog', function (User $u) {
                return $u->hasMany(TimeLog::class, 'user_id');
            });

        User::resolveRelationUsing('agency', function (User $u) {
                return $u->belongsTo(Agency::class, 'agency_id');
            });

        User::resolveRelationUsing('agencies', function (User $u) {
                return $u->hasMany(Agency::class, 'agency_manger_id');
            });

        User::resolveRelationUsing('targets', function (User $u) {
                return $u->hasMany(UserTarget::class);
            });

        User::resolveRelationUsing('ownAgency', function (User $u) {
                return $u->hasOne(Agency::class, 'app_owner_id', 'id');
            });

        User::resolveRelationUsing('userSallary', function (User $u) {
                return $u->hasOne(UserTargetEarning::class, 'user_id', 'id');
            });

        // the host's earnings row of the asked month (request month/year, this month by default) in his current agency: the agency's host report reads it
        User::resolveRelationUsing('userSalary', function (User $u) {
                [$year, $month] = \Modules\AgencyApp\Support\TargetMonth::ofRequestOrNow();

                return $u->hasOne(UserTargetEarning::class)->where('user_agency_id', $u->agency_id)->where('month', $month)->where('year', $year);
            });

        User::resolveRelationUsing('totalUserSalary', function (User $u) {
                return $u->hasMany(UserTargetEarning::class, 'user_id', 'id');
            });

        User::resolveRelationUsing('managedAgencies', function (User $u) {
                return $u->hasMany(Agency::class, 'agency_dash_manger_id');
            });

        User::resolveRelationUsing('latestUserSalary', function (User $u) {
                // Laravel 8+ supports latestOfMany
                return $u->hasOne(UserTargetEarning::class)->latestOfMany();
            });

        User::resolveRelationUsing('hostAgency', function (User $u) {
                return $u->hasOne(Agency::class, 'app_owner_id');
            });

        User::resolveRelationUsing('sallariesByMonth', function (User $u) {
                return $u->hasMany(UserTargetEarning::class, 'user_id')
                    ->where('user_agency_id', $u->agency_id);
            });

        User::resolveRelationUsing('latestJoin', function (User $u) {
                return $u->hasOne(UsersJoinedAgency::class, 'user_id')
                    ->where('agency_id', $u->agency_id)
                    ->latestOfMany('join_date');
            });

        User::resolveRelationUsing('lastSallary', function (User $u) {
                $join = $u->latestJoin()->first();

                return $u->hasOne(UserTargetEarning::class, 'user_id')
                    ->where('is_finished', 0)
                    ->where(function ($query) use ($join, $u) {
                        if ($join) {
                            $start = $join->join_date;
                            $end = $join->leave_date ?? Boundaries::window(Boundaries::MONTH)[1];
                            $query->where('user_agency_id', $u->agency_id)
                                ->where(fn($q) => $q->whereBetween('created_at', [$start, $end])->orWhereBetween('updated_at', [$start, $end]));
                        } else {
                            $query->whereRaw('1 = 0');
                        }
                    })
                    ->latestOfMany();
            });

        // the registry is static and tests boot the app many times in one process: our own second boot is not a conflict
        if ((UserExtensions::registered()['methods']['getSalaryInfo'] ?? null) === 'agencies') {
            return;
        }

        UserExtensions::attribute('salary_by_agency', function (User $u) {
                $userSalary = UserTargetEarning::query()

                    ->where('user_id', $u->id)
                    ->where('user_agency_id', $u->agency_id)
                    ->orderByDesc('id')
                    ->sum(DB::raw('earning_usd - cut_amount'));
                return floor($userSalary * 100) / 100;
            }, 'agencies');

        // the diamonds of that month's earnings row (its `diamond` reads "<received> / <target>")
        UserExtensions::attribute('month_diamond', function (User $u): int {
                $diamond = $u->userSalary?->diamond;

                return $diamond ? (int) explode(' / ', $diamond)[0] : 0;
            }, 'agencies');

        UserExtensions::attribute('salary_without_cut_amount', function (User $u) {
                $userSallary = UserTargetEarning::query()
                    ->where('user_id', $u->id)
                    ->sum(DB::raw('earning_usd'));

                return round($userSallary, 2);
            }, 'agencies');

        UserExtensions::attribute('salary_without_cut_amount_by_agency', function (User $u) {
                $userSallary = UserTargetEarning::query()
                    ->where('user_id', $u->id)
                    ->where('user_agency_id', $u->agency_id)
                    ->sum(DB::raw('earning_usd'));

                return round($userSallary, 2);
            }, 'agencies');

        UserExtensions::attribute('old', function (User $u) {
                $currentYear = date('Y');
                $currentMonth = date('m');
                $old =
                    UserTargetEarning::query()->where('user_id', $u->id)->whereRaw("CONCAT(year, LPAD(month, 2, '0')) != ?", [sprintf('%04d%02d', (int) $currentYear, (int) $currentMonth)])->where('is_paid', 0)->sum(DB::raw('earning_usd - cut_amount'));

                return $old;
            }, 'agencies');

        UserExtensions::attribute('april_salary', function (User $u) {
                $userSallary = UserTargetEarning::query()->where(function ($query) {
                    $query->where(DB::raw('concat(year,"-", month)'), '<', '2024-4');
                })
                    ->where('user_id', $u->id)
                    ->where('is_paid', 0)
                    //                ->where('user_agency_id', $this->agency_id)
                    ->orderByDesc('id')
                    ->sum(DB::raw('earning_usd - cut_amount'));

                return floor($userSallary ?? 0);
            }, 'agencies');

        UserExtensions::attribute('salary_by_latest_join', function (User $u) {
                $join = $u->latestJoin()->first();
                if (!$join) {
                    return 0;
                }

                $start = $join->join_date;
                $end =  now();

                $userSalary = UserTargetEarning::query()
                    ->where('user_id', $u->id)
                    ->where('user_agency_id', $u->agency_id)
                    ->whereBetween('created_at', [$start, $end])

                    ->sum(DB::raw('earning_usd - cut_amount'));
                return floor($userSalary * 100) / 100;
            }, 'agencies');

        UserExtensions::method('getSalaryInfo', function (User $u) : array {
                [$year, $month] = \Modules\AgencyApp\Support\TargetMonth::ofRequestOrNow();

                $userSallary = UserTargetEarning::query()
                    ->selectRaw('sum(earning_usd) as total_salary, sum(cut_amount) as total_cut_amount')
                    ->where(function ($query) use ($year, $month) {
                        $query->whereRaw('(year < ? OR (year = ? AND month <= ?))', [$year, $year, $month]);
                    })
                    ->where('user_id', $u->id)
                    ->first();

                return $userSallary?->toArray() ?? [];
            }, 'agencies');

        UserExtensions::method('getSalaryInfoByMonth', function (User $u) : array {
                $month = now()->month;
                $year = now()->year;

                $userSallary = UserTargetEarning::query()
                    ->selectRaw('sum(earning_usd) as total_salary, sum(cut_amount) as total_cut_amount')
                    ->where('user_id', $u->id)
                    ->where('month', $month)
                    ->where('year', $year)
                    ->first();

                return $userSallary?->toArray() ?? [];
            }, 'agencies');

        UserExtensions::method('getSalaryInfoByMonth2', function (User $u, $month, $year, $agencyId) : array {
                $userSallary = UserTargetEarning::query()
                    ->selectRaw('sum(earning_usd) as total_salary, sum(cut_amount) as total_cut_amount')
                    ->where('user_id', $u->id)
                    ->where('is_finished', 0)
                    ->where('user_agency_id', '=', $agencyId)
                    ->where('month', $month)
                    ->where('year', $year)
                    ->first();

                return $userSallary?->toArray() ?? [];
            }, 'agencies');

        /**
             * The open salary rows of ONE target window, instead of of the whole month.
             *
             * Same sum and same filters as getSalaryInfoByMonth2, keyed on the window
             * the engine wrote the row for. HostEarningsService::updateSalaries()
             * stamps every user_target_earnings row with (period_type, period_start), and
             * the two restatement migrations (2026_09_06_210000, 2026_09_10_090000)
             * gave every pre-existing row the same stamp, so the pair identifies a
             * window on its own — month/year are deliberately NOT filtered on, because
             * a weekly window may straddle two calendar months and its rows carry the
             * month the engine ran in.
             *
             * Under a monthly period this selects exactly what getSalaryInfoByMonth2
             * selects (period_start is the 1st of that month on every row), so the
             * caller does not even reach here: it reuses the monthly figure verbatim.
             */
        UserExtensions::method('getSalaryInfoByWindow', function (User $u, $agencyId, string $periodType, string $periodStart) : array {
                $userSallary = UserTargetEarning::query()
                    ->selectRaw('sum(earning_usd) as total_salary, sum(cut_amount) as total_cut_amount')
                    ->where('user_id', $u->id)
                    ->where('is_finished', 0)
                    ->where('user_agency_id', '=', $agencyId)
                    ->where('period_type', $periodType)
                    ->whereDate('period_start', $periodStart)
                    ->first();

                return $userSallary?->toArray() ?? [];
            }, 'agencies');

        UserExtensions::method('target', function (User $u, $month = null, $year = null) {
                if (! $month) {
                    $month = date('m');
                }
                if (! $year) {
                    $year = date('Y');
                }

                return $u->hasMany(UserTargetEarning::class)->where('month', $month)->where('year', $year)->first();
            }, 'agencies');

        UserExtensions::method('getTotalSalary', function (User $u, $month = null, $year = null) {
                if ($month === null) {
                    $month = now()->month;
                }
                if ($year === null) {
                    $year = now()->year;
                }
                if ($u->agency_id) {
                    $userSallary = UserTargetEarning::query()->where(function ($query) use ($year, $month) {
                        $query->where(DB::raw('concat(year,"-", month)'), '<=', $year . '-' . $month);
                    })->where('user_id', $u->id)
                        ->where('is_paid', 0)
                        ->where('user_agency_id', $u->agency_id)
                        ->orderByDesc('id')
                        ->sum(DB::raw('earning_usd'));

                    return floor($userSallary ?? 0);
                }

                return 0;
            }, 'agencies');

        UserExtensions::method('getTotalDiamond', function (User $u, $month = null, $year = null) {
                if ($month === null) {
                    $month = now()->month;
                }
                if ($year === null) {
                    $year = now()->year;
                }

                if ($u->agency_id) {
                    $userSallary = UserTarget::query()
                        ->where(function ($query) use ($year, $month) {
                            $query->where(DB::raw('concat(add_year,"-", add_month)'), '=', $year . '-' . $month);
                        })->where('user_id', $u->id)
                        ->where('agency_id', $u->agency_id)
                        ->orderByDesc('id')
                        ->sum(DB::raw('user_diamonds'));
                    return floor($userSallary ?? 0);
                }

                return 0;
            }, 'agencies');

        UserExtensions::method('getTotalCutAmount', function (User $u, $month = null, $year = null) {
                if ($month === null) {
                    $month = now()->month;
                }
                if ($year === null) {
                    $year = now()->year;
                }
                if ($u->agency_id) {
                    $userSallary = UserTargetEarning::query()->where(function ($query) use ($year, $month) {
                        $query->where(DB::raw('concat(year,"-", month)'), '<=', $year . '-' . $month);
                    })->where('user_id', $u->id)
                        ->where('is_paid', 0)
                        ->where('user_agency_id', $u->agency_id)
                        ->orderByDesc('id')
                        ->sum(DB::raw('cut_amount'));

                    return floor($userSallary ?? 0);
                }

                return 0;
            }, 'agencies');

        UserExtensions::method('sumCutAmount', function (User $u, $month = null, $year = null) {

                if ($u->agency_id) {
                    $userSallary = UserTargetEarning::query()->when(isset($month) && isset($year), function ($query) use ($year, $month) {
                        $query->where(function ($query) use ($year, $month) {
                            $query->where(DB::raw('concat(year,"-", month)'), '=', $year . '-' . $month);
                        });
                    })->where('user_id', $u->id)
                        ->where('is_paid', 0)
                        ->orderByDesc('id')
                        ->sum(DB::raw('cut_amount'));

                    return truncateAndTrim($userSallary ?? 0);
                }

                return 0;
            }, 'agencies');

        UserExtensions::method('sumSalary', function (User $u, $month = null, $year = null) {

                if ($u->agency_id) {
                    $userSallary = UserTargetEarning::query()->when(isset($month) && isset($year), function ($query) use ($year, $month) {
                        $query->where(function ($query) use ($year, $month) {
                            $query->where(DB::raw('concat(year,"-", month)'), '=', $year . '-' . $month);
                        });
                    })->where('user_id', $u->id)
                        ->where('is_paid', 0)
                        ->orderByDesc('id')
                        ->sum(DB::raw('earning_usd'));

                    return truncateAndTrim($userSallary ?? 0);
                }

                return 0;
            }, 'agencies');

        UserExtensions::method('sumNetSalary', function (User $u, $month = null, $year = null) {

                if ($u->agency_id) {
                    $userSallary = UserTargetEarning::query()->when(isset($month) && isset($year), function ($query) use ($year, $month) {
                        $query->where(function ($query) use ($year, $month) {
                            $query->where(DB::raw('concat(year,"-", month)'), '=', $year . '-' . $month);
                        });
                    })->where('user_id', $u->id)
                        ->where('is_paid', 0)
                        ->orderByDesc('id')
                        ->sum(DB::raw('earning_usd - cut_amount'));

                    return truncateAndTrim($userSallary);
                }

                return 0;
            }, 'agencies');

        UserExtensions::method('getOld', function (User $u, $month = null, $year = null) {
                $currentYear = date('Y');
                $currentMonth = date('m');
                $old =
                    UserTargetEarning::query()->when(isset($month), function ($query) use ($month) {
                        $query->where('month', '<=', $month);
                    })->when(isset($year), function ($query) use ($year) {
                        $query->where('year', '<=', $year);
                    })->where('user_id', $u->id)->whereRaw("CONCAT(year, LPAD(month, 2, '0')) != ?", [sprintf('%04d%02d', (int) $currentYear, (int) $currentMonth)])->where('is_paid', 0)->sum(DB::raw('earning_usd - cut_amount'));

                return $old;
            }, 'agencies');

        UserExtensions::method('getSalary', function (User $u, $month = null, $year = null) {
                if ($month === null) {
                    $month = now()->month;
                }
                if ($year === null) {
                    $year = now()->year;
                }
                if ($u->agency_id) {
                    $userSallary = UserTargetEarning::query()->where(function ($query) use ($year, $month) {
                        $query->where(DB::raw('concat(year,"-", month)'), '=', $year . '-' . $month);
                    })
                        ->where('user_id', $u->id)
                        ->where('is_paid', 0)
                        //                ->where('user_agency_id', $this->agency_id)
                        ->orderByDesc('id')
                        ->sum(DB::raw('earning_usd - cut_amount'));

                    return round($userSallary, 2) ?? 0;
                }

                return 0;
            }, 'agencies');

        UserExtensions::method('hasHostAgency', function (User $u) {
                return $u->hasOne(Agency::class, 'app_owner_id');
            }, 'agencies');
    }
}
