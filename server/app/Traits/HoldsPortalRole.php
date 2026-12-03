<?php

namespace App\Traits;

use App\Services\Admin\PortalRoleHolders;

/**
 * For the models that ARE portal accounts (their type is a registered portal role):
 * every row created through them is born holding its
 * role, whichever screen, seeder or service created it.
 */
trait HoldsPortalRole
{
    protected static function bootHoldsPortalRole(): void
    {
        static::created(function ($model) {
            PortalRoleHolders::ensureFor((int) $model->getKey());
        });
    }
}
