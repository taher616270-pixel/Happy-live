<?php

namespace Modules\DailyPrize\Entities;

use Modules\DailyPrize\Support\PrizeTypes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class DailyGift extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $guarded = [];

    /**
     * The store item, VIP tier or badge this gift points at, as the feature that owns it names it through the Rewards feature
     * (['name' => ?string, 'image' => ?string]); null for coins, for a target that no longer exists, or when that feature is off.
     */
    public function prizeLabel(): ?array
    {
        if ($this->gift_type === 'coins') {
            return null;
        }

        return PrizeTypes::label((string) $this->gift_type, $this->target);
    }

    /** the panel posts the target under one name per type (its picker's field): the form reads it back from the row under that name */
    public function attributesToArray()
    {
        $attributes = parent::attributesToArray();
        foreach (PrizeTypes::fields() as $field => $type) {
            $attributes[$field] = $this->gift_type === $type ? $this->target : null;
        }

        return $attributes;
    }

    protected static function boot()
    {
        parent::boot();

        // the panel posts the target under one name per type: the row stores it in `target`
        self::saving(function ($model) {
            $fields = array_flip(PrizeTypes::fields());
            if (isset($fields[$model->gift_type])) {
                $model->target = request($fields[$model->gift_type], $model->target);
            }
            foreach (array_keys(PrizeTypes::fields()) as $field) {
                unset($model->$field);
            }
        });
    }
}
