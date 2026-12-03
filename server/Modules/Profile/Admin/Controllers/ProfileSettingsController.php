<?php

namespace Modules\Profile\Admin\Controllers;

use App\Admin\Controllers\MainController;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Modules\Profile\Support\DefaultCover;

/**
 * The settings of the profile: the Profile tab of Account Settings (the plain path redirects there). Today one picture, the cover a person without
 * cover photos is shown; the app asks for it with its settings, so a new one is on screen without an update of the app.
 */
class ProfileSettingsController extends MainController
{
    private const TAB = 'account-settings?tab=profile';

    public $permission_name = 'profile-settings';

    /** the writes are gated by this controller's own permission (profile.edit-profile-settings) */
    protected $skipResourceGuard = ['store', 'reset'];

    public function index(Content $content)
    {
        if (! Admin::user()->can('*')) {
            Permission::check('profile.browse-profile-settings');
        }

        return redirect(admin_url(self::TAB));
    }

    public function store()
    {
        $this->mayEdit();
        $data = request()->validate(['default_cover' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        DefaultCover::store($data['default_cover']);
        admin_toastr(__('Settings updated successfully!'), 'success');

        return redirect(admin_url(self::TAB));
    }

    public function reset()
    {
        $this->mayEdit();
        DefaultCover::reset();
        admin_toastr(__('The picture is back to the default.'), 'success');

        return redirect(admin_url(self::TAB));
    }

    private function mayEdit(): void
    {
        if (! Admin::user()->can('*')) {
            Permission::check('profile.edit-profile-settings');
        }
    }
}
