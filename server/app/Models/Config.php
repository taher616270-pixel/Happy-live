<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Config extends Model
{

    protected $guarded = [];

    protected static function boot()
    {
        parent::boot();

        self::saving(function ($model) {
            // the stream secrets live in `configs`, not `settings`. A blank or placeholder write on a stored secret
            // (an untouched password box) means "unchanged", whoever the writer is.
            if ($model->exists && $model->isDirty('value') && \App\Support\SettingsGuard::keepsStoredOnBlank((string) $model->name, $model->value)) {
                $model->value = $model->getOriginal('value');
            }
            if ($model->valueSelect) {
                unset($model->valueSelect);
            }
            if ($model->valueInteger) {
                unset($model->valueInteger);
            }
        });
    }
}
