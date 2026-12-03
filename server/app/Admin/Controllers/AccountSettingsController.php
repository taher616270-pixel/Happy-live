<?php

namespace App\Admin\Controllers;

use App\Services\SettingsService;
use App\Support\Account\DeletedAccount;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;

/**
 * The settings of the account lifecycle, under Settings: how many days a deleted account can be restored, and the reasons a person can pick
 * when deleting the account. (The deleted accounts themselves are the list at trashed-users.) The reasons keep their own routes
 * (delete-accounts: create, edit, delete) and their own permission; this page draws their list.
 */
class AccountSettingsController extends MainController
{
    public $permission_name = 'delete-account-details';

    public function index(Content $content)
    {
        Permission::check('browse-' . $this->permission_name);

        return $content
            ->title(__('Account Settings'))
            ->body(view('admin.account_settings.index', [
                'days' => DeletedAccount::days(),
                'canEdit' => $this->canEditPeriod(),
                'reasons' => fn () => (new DeleteAccountController())->reasonsGrid()->render(),
            ]));
    }

    /** how many days a deleted account can still be restored (the sign-in and the command that removes accounts for good read the same number) */
    public function savePeriod(Request $request)
    {
        if (! $this->canEditPeriod()) {
            abort(403);
        }

        $days = $request->validate([
            'days' => ['required', 'integer', 'min:' . DeletedAccount::MIN_DAYS, 'max:' . DeletedAccount::MAX_DAYS],
        ])['days'];
        (new SettingsService())->set(DeletedAccount::SETTING, (string) $days);

        admin_toastr(__('Settings updated successfully!'), 'success');

        return back();
    }

    private function canEditPeriod(): bool
    {
        return Admin::user()->can('edit-deleted-accounts') || Admin::user()->can('*');
    }
}
