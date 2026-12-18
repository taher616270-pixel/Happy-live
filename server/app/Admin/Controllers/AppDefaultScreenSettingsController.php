<?php

namespace App\Admin\Controllers;

use App\Services\SettingsService;
use App\Support\HomeScreens;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Layout\Content;

class AppDefaultScreenSettingsController extends MainController
{
    public $permission_name = 'default-screen-settings';

    /**
     * Settings > Default App Screen: the screen the app opens on, one of the home pages the installed features register
     * (App\Support\HomeScreens: rooms, live, moments, reels). The app reads the answer from the base's app-check key `home_screen`.
     * A base with no feature that has a home page offers nothing and says so.
     */
    public function index(Content $content)
    {
        $options = HomeScreens::available();
        $answer = HomeScreens::resolve();

        return parent::index(
            $content
                ->title(__('Default App Screen Settings'))
                ->body(view('defaultScreen', [
                    'screen' => $answer['id'],
                    'screenOptions' => array_map(static fn (string $label): string => __($label), $options),
                    'saveUrl' => admin_url('default-app-screen'),
                ]))
        );
    }

    public function store()
    {
        Permission::check('edit-' . $this->permission_name);

        $screen = request('screen');
        if (! is_string($screen) || ! array_key_exists($screen, HomeScreens::available())) {
            return response()->json(['status' => 'error', 'message' => __('Invalid type')], 400);
        }

        // SettingObserver::saved() already forgets this key's cache slot on every Setting save
        (new SettingsService())->set(HomeScreens::SETTING, $screen);
        admin_success(__('done successfully ✅'));

        return redirect()->back();
    }
}
