<?php

namespace Modules\AgencyApp\Entities;

use Modules\AgencyApp\Entities\Scopes\HostAgencyScope;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Modules\AgencyApp\Traits\AgencyManagerMirrorsOwner;
use Modules\AdminPositions\Traits\CreatedByTrait;
use DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\AgencyApp\Entities\AgencyUserJob;
use Modules\AgencyApp\Traits\AgencyAdditionalInfoTraits;
use Modules\Wallet\Entities\Charge;
use Modules\Profile\PersonalData\Entities\Country;
use App\Models\User;
use Modules\AgencyApp\Entities\AgencyWallet;
use App\Models\Admin;
use App\Models\AdminUser;

class Agency extends Model
{
    use \Modules\AgencyApp\Traits\HasLastFreezeChange;

    use AgencyAdditionalInfoTraits, AgencyManagerMirrorsOwner, SoftDeletes, CreatedByTrait;

    protected $guarded = [];

    protected $hidden = [
        'password',
    ];

    // old_usd/target_token_usd/target_usd became DECIMAL(20,4) in
    // 2026_09_28_100300 (were DOUBLE) - PDO always returns DECIMAL columns
    // as strings, and without a cast that surfaces raw
    // (e.g. "10.00000000000000") to the admin panel and API.
    protected $casts = [
        'old_usd' => 'float',
        'target_token_usd' => 'float',
        'target_usd' => 'float',
    ];

    public function charges()
    {
        return $this->hasMany(Charge::class, 'user_id', 'id')->where('charger_type', 'host_agency');
    }
    public function senderCharges()
    {
        return $this->hasMany(Charge::class, 'charger_id', 'id')->where('charger_type', 'host_agency');
    }

    public function Countries()
    {
        return $this->belongsToMany(Country::class, 'agency_countries', 'agency_id', 'country_id')->withTimestamps();
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function members()
    {
        return $this->hasMany(User::class, 'agency_id');
    }

    public function admins()
    {
        return $this->hasMany(AgencyUserJob::class, 'agency_id')->where('type', 'requestManger');
    }

    public function scopeOfOwner($query, $owner_id)
    {
        return $query->where('owner_id', $owner_id);
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'app_owner_id', 'id');
    }

    /**
     * The agency's own dollar wallet — the entity's money, not the owner's.
     * Host agencies only: a shipping agency's balance is coins (agencies.coins).
     */
    public function agencyWallet()
    {
        return $this->hasOne(AgencyWallet::class, 'agency_id', 'id');
    }

    public function agencyManager()
    {
        return $this->belongsTo(User::class, 'agency_manger_id', 'id');
    }

    public function setPasswordAttribute($value)
    {
        if ($value) {
            $this->attributes['password'] = bcrypt($value);
        }
    }

    public function dashOwner()
    {
        return $this->belongsTo(Admin::class, 'owner_id', 'id');
    }

    public function getUrlAttribute($val)
    {
        if (! $val) {
            return '';
        }

        return $val;
    }

    public function getContentsAttribute($val)
    {
        if (! $val) {
            return '';
        }

        return $val;
    }

    public function target($month = null, $year = null)
    {
        if (! $month) {
            $month = date('m');
        }
        if (! $year) {
            $year = date('Y');
        }

        return $this->hasMany(AgencyTargetEarning::class)->where('month', $month)->where('year', $year)->first();
    }

    public function getTargetAttribute($month = null, $year = null)
    {
        if (! $month) {
            $month = date('m');
        }
        if (! $year) {
            $year = date('Y');
        }

        return $this->hasMany(AgencyTargetEarning::class)
            ->where('month', $month)
            ->where('year', $year)
            ->first();
    }

    public function getTargetsAttribute($month = null, $year = null)
    {
        if (! $month) {
            $month = date('m');
        }
        if (! $year) {
            $year = date('Y');
        }

        return $this->hasMany(UserTarget::class)
            ->where('add_month', $month)
            ->where('add_year', $year)
            ->first();
    }

    /**
     * Commission this agency can actually be paid. Lives in the agency's OWN
     * wallet (agency_wallets) — separate from its owner's personal wallet
     * (owner 2026-08-31: "محفظة الوكالة ومحفظته الشخصية... مكان وده مكان تاني
     * خالص"). This is the single read point every caller goes through
     * (ChargeRepoService, PayEarningsAction, EarningsAction, AgencyService).
     *
     * A shipping agency (type=2) never gets a dollar wallet — its balance is
     * coins (agencies.coins) — so this returns 0 without even querying
     * agency_wallets.
     */
    public function getSalaryAttribute()
    {
        if ((int) $this->type !== 1) {
            return 0;
        }

        $wallet = $this->agencyWallet;

        return $wallet ? AgencyWalletHelper::available($wallet) : 0.0;
    }


    public function getSalaryAttributeAgencyManager()
    {
        $salaryAgency = AgencyTargetEarning::query()->where('agency_id', $this->id)->where('is_paid', 0)->sum(DB::raw('earning_usd - cut_amount'));
        $attributes['salaryAgency'] = $salaryAgency;

        return $attributes;
    }

    public function AgencyUsersTargets()
    {
        return $this->hasMany(UserTarget::class, 'agency_id');
    }

    public function UserTarget()
    {
        return $this->hasMany(UserTarget::class, 'agency_id');
    }

    public function agencySalary()
    {
        return $this->hasOne(AgencyTargetEarning::class, 'agency_id')
            ->orderByDesc('id')
            ->where('month', now()->month)
            ->where('year', now()->year);
    }

    public function getLastMonthSalaryAttribute()
    {
        return $this->hasOne(AgencyTargetEarning::class, 'agency_id')
            ->orderByDesc('id')
            ->where('month', now()->subMonth()->month)
            ->where('year', now()->subMonth()->year)
            ->where('is_paid', 0)
            ->sum(DB::raw('earning_usd - cut_amount'));
    }

    public function salaries()
    {
        return $this->hasMany(UserTargetEarning::class, 'earning_usd');
    }

    public function userSalaries()
    {
        return $this->hasMany(UserTargetEarning::class, 'user_agency_id');
    }

    public function agencySalaries()
    {
        return $this->hasMany(AgencyTargetEarning::class, 'agency_id')->orderByDesc('id');
    }

    public function getTotalSalaryAgency($month = null, $year = null)
    {
        $month ??= now()->month;
        $year ??= now()->year;

        $agencySalary = AgencyTargetEarning::query()
            ->where(DB::raw('concat(year,"-", month)'), '<=', $year . '-' . $month)
            ->where('is_paid', 0)
            ->where('agency_id', $this->id)
            ->orderByDesc('id')
            ->sum(DB::raw('earning_usd'));

        return floor($agencySalary ?? 0);
    }

    public function getTotalCutAmountAgency($month = null, $year = null)
    {
        $month ??= now()->month;
        $year ??= now()->year;

        $agencySalary = AgencyTargetEarning::query()
            ->where(DB::raw('concat(year,"-", month)'), '<=', $year . '-' . $month)
            ->where('is_paid', 0)
            ->where('agency_id', $this->id)
            ->orderByDesc('id')
            ->sum(DB::raw('cut_amount'));

        return round($agencySalary, 2);
    }

    public function getOldAgency($month = null, $year = null)
    {
        $currentYear = date('Y');
        $currentMonth = date('m');

        return AgencyTargetEarning::query()
            ->where('month', '<=', $month)
            ->where('year', '<=', $year)
            ->where('agency_id', $this->id)
            ->whereRaw("CONCAT(year, LPAD(month, 2, '0')) != ?", [sprintf('%04d%02d', (int) $currentYear, (int) $currentMonth)])
            ->where('is_paid', 0)
            ->sum(DB::raw('earning_usd - cut_amount'));
    }

    public function getSalaryAgency($month = null, $year = null)
    {
        $month ??= now()->month;
        $year ??= now()->year;

        $agencySalary = AgencyTargetEarning::query()
            ->where(DB::raw('concat(year,"-", month)'), '<=', $year . '-' . $month)
            ->where('is_paid', 0)
            ->where('agency_id', $this->id)
            ->orderByDesc('id')
            ->sum(DB::raw('earning_usd - cut_amount'));

        return round($agencySalary, 2);
    }

    public function getSalary($month = null, $year = null)
    {
        $month ??= now()->month;
        $year ??= now()->year;

        $agencySalary = AgencyTargetEarning::query()
            ->where('year', $year)
            ->where('month', $month)
            ->where('agency_id', $this->id)
            ->sum(DB::raw('earning_usd - cut_amount'));

        return floor($agencySalary ?? 0);
    }

    public function sumNetSalary($month = null, $year = null)
    {
        $agencySalary = AgencyTargetEarning::query()
            ->when(isset($month) && isset($year), function ($query) use ($year, $month) {
                $query->where(function ($query) use ($year, $month) {
                    $query->where(DB::raw('concat(year,"-", month)'), '=', $year . '-' . $month);
                });
            })
            ->where('agency_id', $this->id)
            ->sum(DB::raw('earning_usd - cut_amount'));

        return truncateAndTrim($agencySalary ?? 0);
    }

    public function sumCutAmount($month = null, $year = null)
    {
        $agencySalary = AgencyTargetEarning::query()
            ->when(isset($month) && isset($year), function ($query) use ($year, $month) {
                $query->where(function ($query) use ($year, $month) {
                    $query->where(DB::raw('concat(year,"-", month)'), '=', $year . '-' . $month);
                });
            })
            ->where('agency_id', $this->id)
            ->sum(DB::raw('cut_amount'));

        return floor($agencySalary ?? 0);
    }
    public function sumSalary($month = null, $year = null)
    {
        $agencySalary = AgencyTargetEarning::query()
            ->when(isset($month) && isset($year), function ($query) use ($year, $month) {
                $query->where(function ($query) use ($year, $month) {
                    $query->where(DB::raw('concat(year,"-", month)'), '=', $year . '-' . $month);
                });
            })
            ->where('agency_id', $this->id)
            ->sum(DB::raw('earning_usd'));

        return truncateAndTrim($agencySalary ?? 0);
    }

    public function joinRequests()
    {
        return $this->hasMany(AgencyJoinRequest::class, 'agency_id');
    }

    public function getIsFrozenAttribute($value)
    {
        return $value ?? 0;
    }

    public function scopeAvailable($query)
    {
        return $query->where(function ($q) {
            $q->whereDoesntHave('additionalInfo')
                ->orWhereHas('additionalInfo', fn($q) => $q->where('status', 1));
        })->whereNull('deleted_at')->where('type', 1);
    }

    protected static function boot()
    {
        parent::boot();

        self::addGlobalScope(new HostAgencyScope);

        // Three request reads used to live here, in the same shape User::boot()
        // carried until 7145e6f: a saving hook sourcing its decision from the
        // CURRENT HTTP REQUEST instead of from the model. A saving hook fires
        // for every caller of save(), so every endpoint that saves an agency
        // accepted `charge_agency`, `appear_charger_agency` and `phone_code` as
        // extra body fields. Three of those endpoints are ordinary
        // auth:sanctum API routes, and one of them
        // (Modules/SalaryTransaction/.../Api/AgencyController::update_info,
        // POST /api/agencies/update-info) resolves the agency straight from
        // `agency_id` with NO ownership check, so the body belonged to any
        // signed-in user and the agency could be anyone's.
        //
        // They are deleted rather than rewritten because, unlike the shipping
        // grid, no Agency screen ever sent them:
        //
        //  - `charge_agency` and `appear_charger_agency` are grid switches on
        //    the SHIPPING agency grids only (AppearChargerAgencyController:301
        //    and :307, AppearChargerAgencyPortalTrait:344 and :350), whose grid
        //    model is ShippingAgency. Not one of the six `new Form(new Agency)`
        //    screens - AgencyController:664, AgencyPortalTrait:655,
        //    Bd/AgencyController:670 and the three RequestAgency forms - and
        //    not one Agency grid carries either field. The host-agency path had
        //    no legitimate caller at all.
        //
        //  - `phone_code` IS a host-agency form value, but the form already
        //    declares it: $row->hidden('phone_code') at AgencyController:752,
        //    AgencyPortalTrait:747 and Bd/AgencyController:731, which is the
        //    input the phone widget writes the dial code into. laravel-admin
        //    saves a declared field itself, so the hook only duplicated it. The
        //    three RequestAgency forms have no phone field at all and never
        //    send the key.
        //
        // See Modules/AgencyApp/Tests/Feature/Security/AgencyHooksDoNotReadRequestTest.php: the
        // panel writes are measured green with the hook gone, and the API
        // writes are measured unable to move either flag.
        self::saving(function ($model) {
            $model->type = 1;
        });

        self::updating(function ($agency) {

            clearAgencyCache($agency->id);

            if (isset($agency->is_frozen)) {
                $agency->is_frozen = (bool) $agency->is_frozen;
            }
        });

        // the owner's and the members' labels (users.type_user) follow their roles once it is gone: AgencyObserver::deleted moves them out
        // and UserRoles::sync writes the labels
        self::deleting(function ($agency) {
            clearAgencyCache($agency->id);
        });
    }

    public function creator()
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }

    public function ownerUserId(): ?int
    {
        return $this->app_owner_id ?? null;
    }

    public function bdUserId(): ?int
    {
        return $this->bd_id ?? null;
    }
}
