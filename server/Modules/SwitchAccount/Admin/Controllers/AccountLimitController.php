<?php

namespace Modules\SwitchAccount\Admin\Controllers;

use App\Services\SettingsService;
use App\Support\DeviceIds;
use Encore\Admin\Auth\Permission;
use App\Admin\Controllers\MainController;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;

/**
 * "How many accounts can be made on one phone": the page of the setting `register_account`. The setting keeps its key and its
 * stored value (it is the base's, read by AuthService::guardNewAccountDevice through DeviceIds::LIMIT_SETTING); only the page
 * that edits it belongs to this feature. With the feature closed the limit still holds, at its stored value (3 when never set).
 */
class AccountLimitController extends MainController
{
    public $permission_name = 'account-limit-setting';

    /** the write is gated by this controller's own permission (account_switch.edit-account-limit), which the generic resource guard would not derive */
    protected $skipResourceGuard = ['store'];

    private const KEY = DeviceIds::LIMIT_SETTING;

    public function index(Content $content)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('account_switch.browse-account-limit');
        }

        $limit = DeviceIds::accountsPerDeviceLimit();

        return $content
            ->title(__('Accounts per device'))
            ->body(view('switchaccount::accountLimit', ['limit' => $limit, 'action' => admin_url('account-switch/settings')]));
    }

    public function store()
    {
        if (!Admin::user()->can('*')) {
            Permission::check('account_switch.edit-account-limit');
        }

        $data = request()->validate([self::KEY => 'required|integer|min:1|max:1000']);
        (new SettingsService())->set(self::KEY, (string) (int) $data[self::KEY]);
        admin_toastr(__('Settings updated successfully!'), 'success');

        return redirect(admin_url('account-switch/settings'));
    }
}
