<?php

namespace Modules\Mall\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Ware extends Model
{
    use \App\Models\Concerns\TranslatableContent;

    /** the name and the title are one box each, in the default language; the other languages come from the translation screen */
    protected function translatableFields(): array
    {
        return ['name' => ['max_length' => 255], 'title' => ['max_length' => 255]];
    }


    protected $table = 'wares';

    protected $guarded = [];

    protected $appends = ['image_type1', 'profile_frame_type'];

    protected $casts = [
        'key_json' => 'array',
    ];

    public function packs()
    {
        return $this->hasMany(\Modules\Mall\Models\Pack::class, 'target_id');
    }

    public function scopeIsNotUsedInPacks(Builder $query)
    {
        return $query->whereDoesntHave('packs', fn ($q) => $q->stillHeld());
    }

    public function getImageType1Attribute()
    {
        return $this->image_type;
    }

    public function getProfileFrameTypeAttribute()
    {
        return $this->image_type;
    }

    protected static function boot()
    {
        parent::boot();
        // #420: a product cannot be saved without a duration (PackDuration is
        // the rule). Checked when the row is new or when a field that decides
        // it changes, so a legacy permanent row can still be switched on/off,
        // re-priced or re-imaged without being forced to take a duration first.
        self::saving(function ($model) {
            $decidesDuration = ! $model->exists
                ? array_key_exists('expire', $model->getAttributes())
                : $model->isDirty(['expire', 'get_type', 'type']);

            if ($decidesDuration) {
                \Modules\Mall\Support\PackDuration::assertWareHasDuration($model);
            }
        });
        // the old English copies of the name and the title are gone (they are translations now): a caller that still sends them is ignored
        self::saving(function ($model) {
            unset($model->name_en, $model->title_en);
        });
        self::saving(function ($model) {
            if ($model->status) {
                unset($model->status);
            }
            unset($model->image_type1);
            unset($model->profile_frame_type);
        });

        self::updating(function ($model) {

            unset($model->image_type1);
            unset($model->profile_frame_type);
        });
        // what a product's edit or delete does to the packs that were granted from it belongs to the bag (MallServiceProvider::registerWareHooks)
    }
}
