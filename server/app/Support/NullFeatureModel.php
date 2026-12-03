<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** the model a missing feature answers with: it reads no row, and asks the database nothing */
class NullFeatureModel extends Model
{
    protected $table = '__feature_not_installed__';

    protected $guarded = [];

    public function newEloquentBuilder($query): Builder
    {
        return new NullFeatureBuilder($query);
    }
}
