<?php

namespace Modules\Wallet\Entities;

use App\Models\Admin;
use App\Models\AdminUser;
use App\Models\User;


use App\Support\FeatureModels;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Charge extends Model
{
    /**
     * charges.amount_type marker for the rows of an entity wallet (a region's / a country's account). 10 deliberately: 1..4 are the legacy
     * units (1=diamonds 2=coins 3=gold), so a low value would collide with live data.
     */
    public const ENTITY_LEDGER = 10;

    use HasFactory;

    protected $guarded = [];

    /**
     * The relations of this list that exist on this install. The regions/countries feature registers the account relations
     * (regionAccount, countryAccount ... ) with resolveRelationUsing; a base without it has none, and with() of a missing one throws.
     * A dotted name is judged by its first segment.
     *
     * @param  array<int|string, mixed>  $relations  with() style: names, or name => constraint
     */
    public static function existingRelations(array $relations): array
    {
        $exists = fn (string $name) => method_exists(static::class, $name) || (new static())->relationResolver(static::class, $name) !== null;
        $out = [];
        foreach ($relations as $key => $value) {
            $name = is_int($key) ? $value : $key;
            if ($exists(explode('.', (string) $name)[0])) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    protected $casts = [
        'created_at' => 'datetime',
        // balance_before and usd became DECIMAL in 2026_09_28_100100 /
        // 2026_09_29_090000 (were DOUBLE) - PDO always returns DECIMAL
        // columns as strings, and without a cast that surfaces raw
        // (e.g. "10.00000000000000") to the admin panel and the API.
        'balance_before' => 'float',
        'usd' => 'float',
    ];

    /** the panel admin's note: panel screens read it by name, a model turned into JSON for the app never carries it */
    protected $hidden = ['admin_note'];

    protected $fillable = ['id', 'charger_id', 'charger_type', 'user_id', 'user_type', 'amount', 'amount_type', 'balance_before', 'agency_id', 'is_used_transferred', 'usd', 'user_charger_type', 'action_user_id'];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function sender()
    {
        if ($this->charger_type === 'agency') {
            return $this->hasOne(FeatureModels::of('shipping_agency'), 'id', 'charger_id');
        }

        return $this->hasOne(User::class, 'id', 'charger_id');
    }

    public function getSenderAllAttribute()
    {
        if ($this->charger_type === 'agency') {
            return FeatureModels::of('shipping_agency')::find($this->charger_id);
        }

        return User::find($this->charger_id);
    }

    public function getReceiverAllAttribute()
    {
        if ($this->user_type === 'agency') {
            return FeatureModels::of('shipping_agency')::find($this->charger_id);
        }

        return User::find($this->charger_id);
    }

    public function reason()
    {
        return $this->hasMany(ChargeInvoice::class, 'charge_id');
    }

    public function receiver()
    {
        if ($this->user_type === 'agency') {
            return $this->belongsTo(FeatureModels::of('shipping_agency'), 'agency_id', 'id');
        }

        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    // public function admin()
    // {
    //     return $this->belongsTo(Admin::class, 'charger_id');
    // }

    public function admin_user()
    {
        return $this->belongsTo(AdminUser::class, 'charger_id');
    }

    /**
     * agency, receiverage (agency_id) and receiveragency (user_id) belong to the agencies feature: it adds them from its provider
     * (Charge::resolveRelationUsing), agencies of every type, not only host agencies.
     */
    public function shippingAgency()
    {
        return $this->belongsTo(FeatureModels::of('shipping_agency'), 'agency_id');
    }


    /**
     * receiver ############################
     */
    public function receiverUser()
    {
        return $this->belongsTo(User::class, 'user_id');
    }



    /**
     * sender ############################
     */
    public function senderUser()
    {
        return $this->belongsTo(User::class, 'charger_id');
    }

    public function senderShippingAgency()
    {
        return $this->belongsTo(FeatureModels::of('shipping_agency'), 'charger_id');
    }

    public function admin()
    {
        return $this->belongsTo(Admin::class, 'charger_id');
    }

    /**
     * The price of the charge is written on the row (rate_n = coins per 1 USD now): a report of an old month reads what was true then.
     * Only where the column exists and the rate is known; a row made before keeps NULL and is never guessed.
     */
    protected static function booted()
    {
        static::creating(function (self $charge): void {
            if ($charge->getAttribute('rate_n') !== null || ! \App\Support\SchemaProbe::hasColumn('charges', 'rate_n')) {
                return;
            }
            $rate = (float) (\App\Helpers\Common::getConfig('one_usd_value_in_coins') ?: 0);
            if ($rate > 0) {
                $charge->setAttribute('rate_n', $rate);
            }
        });
        self::saved(function ($model) {
            if ($model->agency_id) {
                \App\Support\FeatureCalls::call('agency.clear_cache', null, $model->agency_id);
            }
        });

        self::deleted(function ($model) {
            if ($model->agency_id) {
                \App\Support\FeatureCalls::call('agency.clear_cache', null, $model->agency_id);
            }
        });
    }
}
