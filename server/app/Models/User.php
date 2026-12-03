<?php

namespace App\Models;



use DB;
use App\Helpers\Common;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Support\Facades\Auth;
use App\Models\Config as ConfigModel;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * @method static withoutProfileAppends()
 */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;
    use SoftDeletes { forceDelete as private softDeletesForceDelete; restore as private softDeletesRestore; }
    use \App\Models\Concerns\HasUserExtensions;

    /**
     * A delete, a hard delete and a restore are each one transaction: the balances the account gives up are recorded by UserObserver
     * (AccountForfeiters) inside it, so a settler that fails leaves the user and every balance as they were (Laravel does not wrap a model delete).
     * A listener that halts the delete (returns false) rolls the settling back too: the account stays with what it held.
     */
    public function delete()
    {
        return $this->inOneTransaction(fn () => parent::delete());
    }

    public function forceDelete()
    {
        return $this->inOneTransaction(fn () => $this->softDeletesForceDelete());
    }

    public function restore()
    {
        return $this->inOneTransaction(fn () => $this->softDeletesRestore());
    }

    private function inOneTransaction(\Closure $act)
    {
        try {
            return DB::transaction(function () use ($act) {
                $done = $act();
                if ($done === false) {
                    throw new \App\Support\Account\AccountActionHalted();
                }

                return $done;
            });
        } catch (\App\Support\Account\AccountActionHalted) {
            return false;
        }
    }

    /*
     * To enable and disable observer saving and updating methods
     */
    public static $withoutAppends = false;

    public $enableSaving = true;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $guarded = [
        'id',
    ];

    protected $dates = ['deleted_at'];

    protected ?string $cachedComputedUid = null;

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'device_token',
    ];

    /**
     * The attributes that should be cast. A feature's columns are cast by the feature (UserExtensions::cast).
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    /** The appended attributes of a feature are registered by it (UserExtensions::append). */
    protected $appends = [];

    public function sameDeviceUsers()
    {
        return $this->hasMany(self::class, 'device_token', 'device_token');
    }
    public function manager()
    {
        return $this->hasOne(Admin::class, 'app_id');
    }



    public function userSetting()
    {
        return $this->hasOne(UserSetting::class, 'user_id');
    }

    // a feature's relations and accessors: registered by the feature that owns them

    /** the address mail may be sent to: confirmed (email_verified_at) and well formed; null for anything else (an address nobody confirmed is never written to) */
    public function confirmedEmail(): ?string
    {
        $address = trim((string) $this->email);

        return $this->email_verified_at !== null && filter_var($address, FILTER_VALIDATE_EMAIL) !== false ? $address : null;
    }

    public function scopeWithoutProfileAppends($query)
    {
        self::$withoutAppends = true;

        return $query;
    }

    public function ips()
    {
        return $this->hasMany(Ip::class, 'uid');
    }

    public function setPasswordAttribute($value)
    {
        if ($value) {
            $this->attributes['password'] = bcrypt($value);
        }
    }

    public function getAvatarAttribute()
    {
        if (self::$withoutAppends) {
            return;
        }

        // Photoless users must return empty (NOT a default logo/icon path): the app
        // shows the user's name initials (InitialsAvatar) as the only avatar fallback.
        // Admin panels keep their own placeholder default via explicit `?: $defaultImage`.
        return \App\Support\Avatar::of($this) ?: '';
    }

    public function getGenderAttribute()
    {
        if (self::$withoutAppends) {
            return;
        }

        return $this->attributes['gender'] ?? 1;
    }


    // Dashboard Relations
    public function getImgAttribute()
    {
        return $this->avatar;
    }

    public function bans()
    {
        return $this->hasMany(Ban::class, 'user_id');
    }


    /**
     * The number the old `uid` readers (cards, lists, reports) print. The column is the public-number add-on's: an account that has none (no
     * add-on on this server) shows his ID, so every reader shows a number and none has to know which one.
     */
    public function getUidAttribute($value)
    {
        return $value !== null && $value !== '' ? $value : ($this->exists ? (string) $this->getKey() : $value);
    }

    /** What people see and search by: the number the DisplayId port shows (the uid unless a feature lets the person wear another). */
    public function getPublicIdAttribute(): string
    {
        return app(\App\Contracts\DisplayId::class)->displayFor($this);
    }
    /** Exact lookup by what the person typed (a feature that lets people wear another number widens it with a registered scope, which wins over this one). */
    public function scopeSearchByUid(Builder $builder, $toId): Builder
    {
        return \App\Support\Identity\UserNumber::exact($builder, $toId);
    }

    public function scopeLikeSearchByUid(Builder $builder, $toId): Builder
    {
        return \App\Support\Identity\UserNumber::containing($builder, $toId);
    }

    public function scopeFitterByUid(Builder $builder, $toId): Builder
    {
        return \App\Support\Identity\UserNumber::hasUid()
            ? $builder->where(fn (Builder $q) => $q->where('users.uid', 'like', \App\Support\IdSearch::startsWith($toId))->when(ctype_digit($key = \App\Support\IdSearch::normalize($toId)), fn (Builder $i) => $i->orWhere('users.id', (int) $key)))
            : \App\Support\Identity\UserNumber::exact($builder, $toId);
    }

    public function scopeFitterByUidUser(Builder $builder, $toId): Builder
    {
        return \App\Support\Identity\UserNumber::containing($builder, $toId);
    }
    public function getOnlineTimeAttribute($value)
    {
        return \App\Support\UserExtensions::decorated($this, 'online_time', $value);
    }

    public function getOrgOnlineTimeAttribute()
    {
        return $this->attributes['online_time'] ?? null;
    }


    public function getRealOnlineTimeAttribute()
    {
        return @$this->attributes['online_time'] ?? $this->online_time;
    }

    public function getPhotoAttribute()
    {
        return \App\Support\Avatar::of($this);
    }


    protected static function boot()
    {
        parent::boot();

        // the photo posted with a user form is stored by the profile feature (it listens to saving); it is never a column
        static::saving(function (User $user) {
            unset($user->photo);
        });

        // the name in one normalised spelling, for the search (UserNameSearch)
        static::saving(function (User $user) {
            if (\App\Support\UserColumns::has('search_name') && ($user->isDirty('name') || ! $user->exists)) {
                $user->search_name = \App\Support\UserNameSearch::stored($user->name);
            }
        });

        static::updated(function (User $user) {
            \Cache::forget("data_user_{$user->id}");
        });

        // the name is part of the identity everyone who is connected sees: a change of it is pushed after the commit. Creating a user fires no `updated`; what a creation
        // writes besides the user row (the first letter picture) is written without events (Profile's ProfilePicture::ensureLetter), so a new user schedules nothing
        static::updated(function (User $user) {
            if ($user->wasChanged('name')) {
                \App\Support\IdentityAttributes::changed((int) $user->id);
            }
        });

        static::deleted(function (User $user) {
            \Cache::forget("data_user_{$user->id}");
        });
    }


}
