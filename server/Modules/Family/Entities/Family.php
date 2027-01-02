<?php

namespace Modules\Family\Entities;

use App\Models\User;
use Modules\Family\Concerns\ResourceTrait;

use Illuminate\Database\Eloquent\Model;

class Family extends Model
{
    use ResourceTrait;

    protected $guarded = [];

    protected $appends = [];

    private $cachedLevelMax = null;

    public function users()
    {
        return $this->hasManyThrough(User::class, FamilyUser::class, 'family_id', 'id', 'id', 'user_id');
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function getMembersNumAttribute()
    {
        $fu = FamilyUser::query()->where('family_id', $this->id)->where('status', 1)/* ->where ('user_type',0) */->count();

        return $fu;
    }

    public function members()
    {
        return $this->hasMany(FamilyUser::class, 'family_id')->where('status', 1)->where('user_type', 0);
    }

    public function allMembers()
    {
        return $this->hasMany(FamilyUser::class, 'family_id')->where('status', 1)->where('user_type', '!=', 2);
    }

    public function currentLevel()
    {
        return $this->belongsTo(FamilyLevel::class, 'current_level_id');
    }

    public function getMembersCountAttribute()
    {
        $fu = FamilyUser::query()->where('family_id', $this->id)->where('status', 1)->count();

        return $fu - 1;
    }

    public function getAdminsNumAttribute()
    {
        $fu = FamilyUser::query()->where('family_id', $this->id)->where('status', 1)->where('user_type', 1)->count();

        return $fu;
    }

    public function admins()
    {
        return $this->hasMany(FamilyUser::class, 'family_id')->where('status', 1)->where('user_type', 1);
    }

    public function getLevelAttribute()
    {
        $giftLogs = $this->total_diamond;
        $cur_level = $this->getLevelMax();
        $next = FamilyLevel::query()->where('exp', '>', $giftLogs)->orderBy('exp')->first();
        $next_level = $next ?? $cur_level;
        $min_exp = @$cur_level->exp ?: 0;
        $over = $giftLogs - $min_exp;
        $diff = @$next_level->exp - @$cur_level->exp;

        // the names in the reader's language (the translation system), not the default language's column
        $names = \App\Support\I18n\Translated::many(array_filter([$cur_level, $next_level]), 'name');

        $lev = [
            'level_exp' => @(int) $cur_level->exp ?: 0,
            'level_name' => ($cur_level ? ($names[$cur_level->getKey()] ?? '') : '') ?: '',
            'level_img' => @$cur_level->img ?: '',
            'level_bg' => @$cur_level->bg_img ?: '',
            'family_exp' => (int) $giftLogs,
            'over_current_level_exp' => (int) $over,
            'next_exp' => @(int) $next_level->exp,
            'next_name' => $next_level ? ($names[$next_level->getKey()] ?? null) : null,
            'next_img' => @$next_level->img,
            'per' => $diff <= 0 ? 0 : (($over > $diff) ? 1 : (float) ($over / $diff)),
            'rem' => ($over > $diff) ? 0 : (int) ($diff - $over),
            'is_last_level' => (bool) ($next === null),
        ];

        return $lev;
    }
    /** every family level, highest experience first (cached for five minutes) */
    public static function levels(): \Illuminate\Support\Collection
    {
        return \Cache::remember('family_levels_all', 300, fn () => FamilyLevel::orderByDesc('exp')->get());
    }

    public function getLevelMax()
    {
        if ($this->cachedLevelMax === null) {
            $allLevels = self::levels();
            $giftLogs = $this->total_diamond ?? 0;
            $this->cachedLevelMax = $allLevels->first(fn($level) => $level->exp <= $giftLogs);
        }

        return $this->cachedLevelMax;
    }

    public function getLevelMaxMembersNumAttribute()
    {
        $level = $this->getLevelMax();
        return $level?->members;
    }

    public function getMaxExpAttribute()
    {
        $level = $this->getLevelMax();
        return $level?->exp ?? 0;
    }

    public function getMaxLevelAttribute()
    {
        $level = $this->getLevelMax();
        if (!$level) return '';
        
        return \App\Support\I18n\Translated::of($level, 'name');
    }


    public function getLevelMaxAdminsNumAttribute()
    {
        $level = $this->getLevelMax();
        return $level?->admins;
    }

    public function getNumAttribute()
    {
        if ($this->level_max_members_num) {
            return $this->level_max_members_num;
        }

        return $this->attributes['num'];
    }

    public function getNumAdminsAttribute()
    {
        if ($this->level_max_admins_num) {
            return $this->level_max_admins_num;
        }

        return 2;
    }

}
