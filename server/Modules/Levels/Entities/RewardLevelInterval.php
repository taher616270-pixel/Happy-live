<?php

namespace Modules\Levels\Entities;

use Illuminate\Database\Eloquent\Model;

class RewardLevelInterval extends Model
{
    protected $guarded = [];

    protected $table = 'reward_level_intervals';

    protected $appends = ['target1', 'target2', 'target3'];

    public function levelInterval()
    {
        return $this->belongsTo(LevelInterval::class, 'level_interval_id');
    }

    /** Did the feature that owns that target type register its relation (ware, vip, badge)? */
    public static function hasTargetRelation(string $name): bool
    {
        return (new static())->relationResolver(static::class, explode('.', $name)[0]) !== null;
    }

    // The target's own model is the owning feature's: it registers the relation (ware, vip, badge) from its provider
    // with RewardLevelInterval::resolveRelationUsing, so this class names none of them.

    public function getTarget1Attribute()
    {
        return $this->target;
    }

    public function getTarget2Attribute()
    {
        return $this->target;
    }

    public function getTarget3Attribute()
    {
        return $this->target;
    }

    public function getTarget5Attribute()
    {
        return $this->target;
    }

    protected static function boot()
    {
        parent::boot();
        self::creating(function ($model) {
            if ($model->type === 'ware') {
                $model->target = request('target1', $model->target);
            } elseif ($model->type === 'vip') {
                $model->target = request('target2', $model->target);
            } elseif ($model->type === 'coins') {
                $model->target = request('target3', $model->target);
                $model->expire = 0;
            } elseif ($model->type === 'badge') {
                $model->target = request('target5', $model->target);
            }
            unset($model->target1);
            unset($model->target2);
            unset($model->target3);
            unset($model->target5);
        });

        self::updating(function ($model) {
            if ($model->type === 'ware') {
                $model->target = request('target1', $model->target);
            } elseif ($model->type === 'vip') {
                $model->target = request('target2', $model->target);
            } elseif ($model->type === 'coins') {
                $model->target = request('target3', $model->target);
                $model->expire = 0;
            } elseif ($model->type === 'badge') {
                $model->target = request('target5', $model->target);
            }
            unset($model->target1);
            unset($model->target2);
            unset($model->target3);
            unset($model->target5);
        });
    }
}
