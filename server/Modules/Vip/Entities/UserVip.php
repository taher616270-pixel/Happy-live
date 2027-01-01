<?php

namespace Modules\Vip\Entities;

use App\Models\Admin;
use App\Models\User;
use Modules\Vip\Traits\AutoReceiveType;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Vip\Entities\OVip;

class UserVip extends Model
{
    use SoftDeletes, AutoReceiveType;

    protected $table = 'users_vips';

    protected $guarded = [];

    public function senderable(): MorphTo
    {
        return $this->morphTo(null, 'sender_type', 'sender_id');
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function OVip()
    {
        return $this->belongsTo(OVip::class, 'vip_id', 'id');
    }

    public function admin()
    {
        return $this->belongsTo(Admin::class, 'dash_user_id');
    }

    public function scopeActive($query)
    {
        return $query->where(function ($query) {
            $query->where('expire', '!=', 0)->where('expire', '>', Carbon::now()->timestamp)->orWhere('expire', 0);
        })->where('is_used', 1);
    }
    protected static function booted()
    {
        // the identity of the user (the `vip` attribute of the stream token) follows every model write that moves what he runs; the raw writers say it themselves (IdentityAttributes::changed)
        // a row given to the user
        static::created(fn (self $userVip) => self::tellIdentity($userVip));
        static::saved(function (self $userVip): void {
            // an INSERT reports no wasChanged (the created event above says it), and a model that was just created keeps wasRecentlyCreated for the rest of its life: only what changed in THIS update counts
            if ($userVip->wasChanged(['is_used', 'expire', 'level', 'vip_id', 'user_id'])) {
                self::tellIdentity($userVip);
            }
        });
        // a soft delete and a restore move only deleted_at, which Eloquent does not report through wasChanged
        static::deleted(fn (self $userVip) => self::tellIdentity($userVip));
        static::restored(fn (self $userVip) => self::tellIdentity($userVip));
    }

    private static function tellIdentity(self $userVip): void
    {
        \App\Support\IdentityAttributes::changed((int) $userVip->user_id);
        // a row given to another user takes the VIP from the first
        if ($userVip->wasChanged('user_id') && (int) $userVip->getOriginal('user_id') > 0) {
            \App\Support\IdentityAttributes::changed((int) $userVip->getOriginal('user_id'));
        }
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
