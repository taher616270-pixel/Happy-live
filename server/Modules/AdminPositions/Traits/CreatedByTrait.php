<?php

namespace Modules\AdminPositions\Traits;

use Illuminate\Support\Facades\Auth;

/**
 * Base bridge, not the AdminPositions feature: that package is not in the
 * owner's files, but the signed AgencyApp module names this trait in its
 * Agency model, so without it the whole server fails to boot. The body is
 * the owner's own copy of the same trait (Modules\PaymentGateways\Entities\
 * Concerns\CreatedByTrait) under the name AgencyApp asks for. When the real
 * AdminPositions package is installed it replaces this file.
 *
 * stamps created_by with the signed-in user (or the panel admin) when a row is created
 */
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
