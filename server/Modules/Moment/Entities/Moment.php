<?php

namespace Modules\Moment\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Moment extends Model
{

    protected $fillable = ['user_id', 'description', 'img'];

    protected $table = 'moment';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::created(fn (self $moment) => \Modules\Moment\Services\MomentScores::keep((int) $moment->id));
    }

    public function comments()
    {
        return $this->hasMany(MomentCommint::class, 'moment_id', 'id');
    }

    public function likes()
    {
        return $this->hasMany(MomentLikes::class, 'moment_id', 'id');
    }

    public function gifts()
    {
        return $this->hasMany(MomentUserGift::class, 'moment_id', 'id');
    }

    public function images()
    {
        return $this->hasMany(MomentGallery::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The number of gifts the moment has collected (gifts_n, kept with the moment's other counters), read in the same statement as the moment: a page of
     * moments costs no query more. Only with the gifts feature; without it the attribute is absent and the card says 0.
     */
    public function scopeWithGiftsN($query)
    {
        return $query->when(\App\Support\FeatureCalls::has('feed_gifts.find'), fn ($q) => $q->addSelect([
            'gifts_n' => DB::table('f_moments__scores')->select('gifts_n')->whereColumn('f_moments__scores.moment_id', 'moment.id')->limit(1),
        ]));
    }

    /**
     * What the author's card is drawn from, loaded once for a list: the avatar and date of birth (the profile's), the level badges and the worn packs, by the
     * user payload keys (a key nobody registered adds nothing).
     */
    public static function authorWith(): array
    {
        return ['user' => fn ($q) => \App\Support\UserPayload::preload($q, 'avatar', 'level_badges', 'profile_active_packs', 'user_types'), 'images'];
    }

    public function scopeLikeExists($query, $userId)
    {
        return $query->withExists(['likes' => function ($query) use ($userId) {
            $query->where('user_id', $userId);
        }]);
    }
}
