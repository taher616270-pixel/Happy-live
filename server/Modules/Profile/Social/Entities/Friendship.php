<?php

namespace Modules\Profile\Social\Entities;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Two people who asked and accepted. One row per pair, user_a_id the smaller id. It has nothing to do with the follows. */
class Friendship extends Model
{
    protected $table = 'f_profile__friendships';

    protected $guarded = [];

    /** the row of the pair, whichever way round the ids come */
    public static function between(int $x, int $y): Builder
    {
        return static::query()->where('user_a_id', min($x, $y))->where('user_b_id', max($x, $y));
    }

    /** the rows that have this user on either side */
    public static function of(int $userId): Builder
    {
        return static::query()->where(fn ($q) => $q->where('user_a_id', $userId)->orWhere('user_b_id', $userId));
    }
}
