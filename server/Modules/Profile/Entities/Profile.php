<?php

namespace Modules\Profile\Entities;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Profile extends Model
{
    use HasFactory;

    protected $guarded = [];

    /** the picture is part of the identity everyone who is connected sees: pushed after the commit from the one place that writes it */
    protected static function booted(): void
    {
        static::updated(function (Profile $profile) {
            if ($profile->user_id && $profile->wasChanged('avatar')) {
                \App\Support\IdentityAttributes::changed((int) $profile->user_id);
            }
        });
    }

    protected static function newFactory(): \Modules\Profile\Database\Factories\ProfileFactory
    {
        return \Modules\Profile\Database\Factories\ProfileFactory::new();
    }

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

    public function getAgeAttribute()
    {
        return $this->birthday ? Carbon::parse($this->birthday)->age : 0;
    }
}
