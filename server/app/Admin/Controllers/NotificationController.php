<?php

namespace App\Admin\Controllers;

use App\Admin\Controllers\Screens\NotificationScreenController;

/** An alias of the one notification screen: kept because the route table names this class; see NotificationScreenController. */
class NotificationController extends NotificationScreenController
{
    protected string $portalKey = 'admin';

    protected function notificationShowUrl(mixed $id): ?string
    {
        return admin_url('notifications/' . $id);
    }
}
