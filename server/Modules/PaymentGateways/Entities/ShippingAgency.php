<?php

namespace Modules\PaymentGateways\Entities;


use App\Models\Admin;
use App\Models\AdminUser;
use Modules\Wallet\Entities\Charge;
use App\Models\User;
use Modules\PaymentGateways\Entities\Concerns\AgencyAdditionalInfoTraits;
use Modules\PaymentGateways\Entities\Concerns\AgencyManagerMirrorsOwner;
use Modules\PaymentGateways\Entities\Concerns\HasLastFreezeChange;
use Modules\PaymentGateways\Entities\Scopes\ShippingAgencyScope;
use Modules\PaymentGateways\Entities\Concerns\CreatedByTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ShippingAgency extends Model implements \Modules\PaymentGateways\Contracts\ShippingAgencyWallet
{
    use HasLastFreezeChange, AgencyAdditionalInfoTraits, AgencyManagerMirrorsOwner, SoftDeletes, CreatedByTrait;

    protected $table = 'agencies';

    protected $guarded = [];

    protected $hidden = [
        'password',
    ];

    /** the agent's own payment methods, in the order he set */
    public function paymentMethods(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ChargeAgencyPaymentMethod::class, 'agency_id')->orderBy('sort')->orderBy('id');
    }

    public function walletId(): int
    {
        return (int) $this->getKey();
    }

    public function walletCountryId(): ?int
    {
        return $this->country_id === null ? null : (int) $this->country_id;
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(\App\Support\FeatureModels::of('country'));
    }

    public function charges()
    {
        return $this->hasMany(Charge::class, 'user_id','id')->where('charger_type','agency');
    }
    public function senderCharges()
    {
        return $this->hasMany(Charge::class, 'charger_id','id')->where('charger_type','agency');
    }

    public function Countries()
    {
        return $this->belongsToMany(\App\Support\FeatureModels::of('country'), 'agency_countries', 'agency_id', 'country_id')->withTimestamps();
    }

    public function members()
    {
        return $this->hasMany(User::class, 'agency_id');
    }

    public function scopeOfOwner($query, $owner_id)
    {
        return $query->where('owner_id', $owner_id);
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'app_owner_id', 'id');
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

    public function getIsFrozenAttribute($value)
    {
        return $value ?? 0;
    }

    /**
     * Grant or revoke the PAID charging feature for this agency.
     *
     * The caller is the screen that owns the decision - see
     * applyChargerSwitches() below for who that is and why the decision is no
     * longer taken here.
     */
    public function setChargeAgencyGrant(bool $granted): void
    {
        if ($granted) {
            app(\Modules\PaymentGateways\Contracts\ChargeAgencyGrants::class)->grant((int) $this->id);

            return;
        }

        app(\Modules\PaymentGateways\Contracts\ChargeAgencyGrants::class)->revoke((int) $this->id);
    }

    /**
     * List / unlist this agency's OWNER as a charger to every user in the app
     * (the column ChargeAgentLookupsController and Common.php:2855
     * filter on). Note the row written is users.{app_owner_id}, a different
     * record than the agency - which is what made the old hook a tenancy
     * crossing and not merely a billing one.
     */
    public function setOwnerAppearsAsCharger(bool $appears): void
    {
        $owner = User::find($this->app_owner_id);

        if ($owner) {
            $owner->update(['appear_charger_agency' => $appears ? 1 : 0]);
        }
    }

    /**
     * Apply the two shipping-grid switches, skipping whichever one the caller
     * did not send (null = "not on this screen's payload", not "off").
     *
     * Until 2026-09-15 this pair lived in a `saving` hook right below, in the
     * same shape Agency::boot() carried until 4e7ed979 and User::boot() until
     * 7145e6f: the hook sourced its decision from the CURRENT HTTP REQUEST
     * (request()->has('charge_agency')) instead of from the model. A `saving`
     * hook fires for every caller of save(), so EVERY endpoint that saved a
     * shipping agency silently accepted both keys as extra body fields - and
     * request()->has() answers from all(), so the query string worked too.
     *
     * Four call sites reached it during a request, and only the first two were
     * allowed to make the decision:
     *
     *   AppearChargerAgencyController:392        the platform shipping grid/form
     *   AppearChargerAgencyPortalTrait:414       the region + country grids/forms
     *   FormRequestController:575                approving a shipping-agency
     *                                            application - an admin_users row
     *                                            of type `bd` passes
     *                                            resolveScopedRequest() with NO
     *                                            Permission::check() at all
     *   ChargeAction2:91                         the wallet top-up action, gated
     *                                            on `add-switch-coin-recharge` -
     *                                            a different permission, whose
     *                                            holder could buy the charging
     *                                            feature for free by adding one
     *                                            field to the action POST
     *
     * The last two were each sealed by stripping the keys off their own
     * request. That is a per-call-site patch: any NEW code path that saves a
     * ShippingAgency inside a request re-opens the hole in silence. So the read
     * moves onto the two screens that own it instead, which is both the root
     * fix and what Agency.php:431 already does.
     *
     * The grid switches are the reverse risk and the reason this is a move and
     * not a deletion: laravel-admin's inline switch POSTs
     * {charge_agency: 1, _edit_inline: true, _method: PUT} to the resource, and
     * Form::update() narrows its writes to DECLARED form fields
     * (Form.php:541 -> prepareUpdate()). Neither key is declared - neither is a
     * column on `agencies` - so nothing reaches the model and the save is a
     * no-op. The explicit call in the controllers' saved() callback is now the
     * only thing that applies the switch.
     *
     * @see Modules/AgencyApp/Tests/Feature/Security/ShippingAgencyHookRootFixTest.php
     */
    public function applyChargerSwitches(mixed $chargeAgency, mixed $appearCharger): void
    {
        if ($chargeAgency !== null) {
            $this->setChargeAgencyGrant((int) $chargeAgency === 1);
        }

        if ($appearCharger !== null) {
            $this->setOwnerAppearsAsCharger((int) $appearCharger === 1);
        }
    }

    protected static function boot()
    {
        parent::boot();
        self::addGlobalScope(new ShippingAgencyScope);

        // a charge agency is type 2: the row the scope above reads back can never be saved as anything else by leaving the column out
        self::creating(function ($agency) {
            $agency->type = 2;
        });

        self::updating(function ($agency) {
            if (isset($agency->is_frozen)) {
                $agency->is_frozen = (bool) $agency->is_frozen;
            }
        });

        // what a deleted account held becomes the app's profit and is recorded (owner decision 2026-11-13): every delete of a charge agency, from any caller, settles its
        // coins first. A refusal (a live owner, a withdrawal not yet decided, the wallet down) is thrown from here and the delete does not happen.
        self::deleting(function ($agency) {
            app(\App\Support\Account\AccountForfeiters::class)->run('agency', (int) $agency->getKey());
        });
    }

    /** the settling (the event above) and the delete are one transaction: a delete that fails after the coins were recorded takes the line back with it (forceDelete() goes through here too) */
    public function delete()
    {
        return \Illuminate\Support\Facades\DB::transaction(fn () => parent::delete());
    }

    public function creator()
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }
}
