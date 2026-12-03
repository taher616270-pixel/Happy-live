<?php

namespace App\Models\Relations;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * admin_user_permissions, with the owning admin's permission cache dropped on
 * every membership write.
 *
 * Pivot writes fire no model event, so HasPermissions::bootHasPermissions()
 * never sees them, and can() would keep answering from the pre-write set until
 * the TTL ran out - a revoked permission still granted. sync(), toggle() and
 * syncWithoutDetaching() all end in attach() / detach(), so these two cover
 * every write through the relation.
 */
class AdminDirectPermissions extends BelongsToMany
{
    public function attach($id, array $attributes = [], $touch = true)
    {
        parent::attach($id, $attributes, $touch);

        $this->forgetParentPermissions();
    }

    public function detach($ids = null, $touch = true)
    {
        $results = parent::detach($ids, $touch);

        $this->forgetParentPermissions();

        return $results;
    }

    private function forgetParentPermissions(): void
    {
        $this->parent::forgetCachedPermissionsFor($this->parent->getKey());
    }
}
