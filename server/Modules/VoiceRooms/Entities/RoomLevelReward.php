<?php

namespace Modules\VoiceRooms\Entities;

use App\Services\Rewards\RewardGrant;
use App\Support\FeatureCalls;
use Illuminate\Database\Eloquent\Model;

/**
 * One reward of a room level interval: coins (target = the number of coins), a VIP level or a store ware (target = its id, expire = its days,
 * 0 = the product's own), or a custom achievement (target = the medal). The types and their meaning are the levels' (reward_level_intervals).
 */
class RoomLevelReward extends Model
{
    public const TYPES = ['ware', 'vip', 'coins', 'achievement'];

    protected $table = 'f_voice_rooms__level_rewards';

    protected $guarded = [];

    /** the panel's form posts the target under one field per type (the pickers' fields): ware target1, vip target2, coins target3, achievement target4 */
    protected $appends = ['target1', 'target2', 'target3', 'target4'];

    public function interval()
    {
        return $this->belongsTo(RoomLevelRewardInterval::class, 'interval_id');
    }

    /** the custom medal a reward points at, read through the medals' port (no relation of the medals feature) */
    public function medal(): ?array
    {
        return FeatureCalls::call('medals.of_row', null, $this, 'target', 'type');
    }

    public function newCollection(array $models = []): \Illuminate\Database\Eloquent\Collection
    {
        FeatureCalls::call('medals.warm_rows', null, $models, 'target', 'type');

        return parent::newCollection($models);
    }

    /**
     * How the panel names the target: coins are their number, a medal is the medals', a ware or a VIP level is what the feature that serves
     * the type says through the reward port (the levels read them through relations their owners registered on the levels' model).
     *
     * @return array{name?: ?string, image?: ?string}
     */
    public function label(): array
    {
        return match ($this->type) {
            'coins' => ['name' => (string) $this->target, 'image' => 'coin.png'],
            'achievement' => $this->medal() ?? [],
            default => app(RewardGrant::class)->label((string) $this->type, (string) $this->target) ?? [],
        };
    }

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

    public function getTarget4Attribute()
    {
        return $this->target;
    }

    /** the target the panel posted under the field of the reward's type is the one kept (the levels' RewardLevelInterval did the same); coins never expire */
    protected static function boot()
    {
        parent::boot();

        $target = function (self $model) {
            if ($model->type === 'ware') {
                $model->target = request('target1', $model->target);
            } elseif ($model->type === 'vip') {
                $model->target = request('target2', $model->target);
            } elseif ($model->type === 'coins') {
                $model->target = request('target3', $model->target);
                $model->expire = 0;
            } elseif ($model->type === 'achievement') {
                $model->target = request('target4', $model->target);
            }
            unset($model->target1, $model->target2, $model->target3, $model->target4);
        };
        self::creating($target);
        self::updating($target);
    }
}
