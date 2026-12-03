<?php

namespace Modules\PaymentGateways\Entities\Concerns;

use Illuminate\Support\Facades\Auth;

/** stamps created_by with the signed-in user (or the panel admin) when a row is created */
trait CreatedByTrait
{
    protected static function bootCreatedByTrait()
    {
        static::creating(function ($model) {
            if (Auth::check()) {
                $model->created_by = Auth::id();
            } elseif (\Admin::user()) {
                $model->created_by = \Admin::user()->id;
            }
        });
    }
}
