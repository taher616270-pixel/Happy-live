<?php

namespace Modules\Banners\Entities;

use Illuminate\Database\Eloquent\Model;

class Banner extends Model
{
    protected $guarded = [];

    protected $appends = ['publish'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function getPublishAttribute()
    {
        return $this->publish_at === null ? 0 : 1;
    }

    /**
     * The splash form's "Publish Now" switch arrives as a `publish` attribute ('on' / 'off', or the 1 / 0 the switch field turns them into), not a column: it stamps publish_at (or clears
     * it) and is dropped. A save that carries no such attribute (the grid's is_active switch) leaves publish_at as it is.
     */
    protected static function boot()
    {
        parent::boot();

        // user_banner_shows.banner_id has no foreign key: a deleted banner must not leave its "already shown" rows behind
        self::deleted(function ($model) {
            UserBannerShow::where('banner_id', $model->id)->delete();
        });

        self::saving(function ($model) {
            if (array_key_exists('publish', $model->getAttributes())) {
                // the panel's switch field turns 'on' into its state value (1) before the model sees it: both mean publish
                $model->publish_at = in_array($model->getAttributes()['publish'], ['on', 1, '1', true], true) ? now() : null;
                unset($model->publish);
            }
        });
    }
}
