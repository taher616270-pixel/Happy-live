<?php

namespace Modules\AgencyApp\Listeners;

use App\Events\Admin\AdminUserDeleting;
use Modules\AgencyApp\Entities\Agency;

/** The agency a deleted dashboard account owned goes with it (the DeleteUser action used to do it inline). */
final class DeleteAgencyOfDeletedAdminUser
{
    public function handle(AdminUserDeleting $event): void
    {
        Agency::query()->where('owner_id', $event->adminUserId)->delete();
    }
}
