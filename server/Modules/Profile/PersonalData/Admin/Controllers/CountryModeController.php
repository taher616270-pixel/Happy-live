<?php

namespace Modules\Profile\PersonalData\Admin\Controllers;

use App\Admin\Controllers\MainController;
use App\Services\SettingsService;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Modules\Profile\PersonalData\Services\CountryMode;

/**
 * "How a user gets a country": the setting `country_mode`: its page is the Country tab of Account Settings (the plain path redirects there), this saves it (user picks it / taken from the IP at sign-up and not editable).
 */
class CountryModeController extends MainController
{
    /** the Country tab of Account Settings: the page behind the plain path */
    private const TAB = 'account-settings?tab=country';

    public $permission_name = 'country-mode-setting';

    /** the write is gated by this controller's own permission (profile.edit-country-settings) */
    protected $skipResourceGuard = ['store'];

    public function index(Content $content)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('profile.browse-country-settings');
        }

        return redirect(admin_url(self::TAB));
    }

    public function store()
    {
        if (!Admin::user()->can('*')) {
            Permission::check('profile.edit-country-settings');
        }

        $data = request()->validate([
            CountryMode::KEY => 'required|in:' . CountryMode::USER . ',' . CountryMode::AUTO,
            CountryMode::OPTIONAL => 'nullable|in:0,1',
        ]);
        (new SettingsService())->set(CountryMode::KEY, $data[CountryMode::KEY]);
        (new SettingsService())->set(CountryMode::OPTIONAL, ($data[CountryMode::OPTIONAL] ?? '0') === '1' ? '1' : '0');
        admin_toastr(__('Settings updated successfully!'), 'success');

        return redirect(admin_url(self::TAB));
    }
}
