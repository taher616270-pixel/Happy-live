<?php

namespace App\Admin\Controllers;

use App\Admin\Controllers\MainController;
use App\Helpers\Common;
use App\Models\BrandImage;
use App\Services\SettingsService;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;

class SettingController extends MainController
{
    protected $title = 'Settings';
    public $permission_name = 'settings';

    public function index(Content $content)
    {
        // the Realtime tab moved to Third Party Settings > Pusher: an old link opens it there
        if (request()->get('tab') === 'realtimeSettings') {
            return redirect(admin_url('third-party-settings') . '?svc=tpPusher');
        }

        // Batch load all settings in one query instead of 20+ individual calls
        // same shape, cached now.
        $settings = (new SettingsService())->all();

        $isThemeEnabled = $settings['isThemeEnabled'] ?? 0;

        return parent::index($content
            ->header(__('Settings'))
            ->body(view('admin.settings_new', compact([
                'isThemeEnabled',
                'settings',
            ]))));
    }

    /**
     * Third Party services page — its own menu item, separate from the tabbed
     * Settings page. The third_party partial reads its own service values via
     * Common::getSettingValue() internally; the features' cards bring their own numbers.
     * $settings is for the shared css/js partials.
     */
    public function thirdParty(Content $content)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('browse-' . $this->permission_name);
        }

        // same shape, cached now.
        $settings = (new SettingsService())->all();

        return parent::index($content
            ->header(__('Third Party Settings'))
            ->body(view('admin.settings.third_party_page', NotificationSettingsController::cardData() + compact(
                'settings'
            ))));
    }

    public function save_image(Request $request)
    {
        if (!Admin::user()->can('*')) Permission::check('edit-' . $this->permission_name);

        $request->validate([
            'image' => ['required', 'image', 'mimes:jpeg,jpg,png,gif,webp', 'max:5120'],
        ]);

        $name = Common::upload('images', $request->image);
        BrandImage::create([
            'name' => $name
        ]);
        return Common::apiResponse(true, __('Success'));
    }

}
