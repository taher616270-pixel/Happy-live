<?php

declare(strict_types=1);

namespace App\Admin\Controllers;

use App\Support\PusherSetup;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;

/** Third Party > Pusher: the test of the connection with the saved keys (the keys themselves are saved by the third-party settings saver). */
class PusherSettingsController extends MainController
{
    public $permission_name = 'settings';

    public function test()
    {
        if (! Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        $result = PusherSetup::test();
        $result['ok']
            ? admin_success(__('Pusher connection'), e($result['message']))
            : admin_error(__('Pusher connection'), e($result['message']));

        return redirect(admin_url('third-party-settings') . '?svc=tpPusher');
    }
}
