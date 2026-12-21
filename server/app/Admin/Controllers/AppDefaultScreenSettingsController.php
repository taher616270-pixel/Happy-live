<?php

namespace App\Admin\Controllers;

use App\Admin\Support\PanelSlots;
use App\Helpers\Common;
use App\Services\SettingsService;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Layout\Content;
use App\Admin\Controllers\MainController;


class AppDefaultScreenSettingsController extends MainController
{
    public $permission_name = 'default-screen-settings';

    /**
     * The app reads ONE key (default_screen) from /config/settings. The screens it can open first are the bottom-nav tabs the
     * installed features declare (PanelSlots 'default_screen.option': an option with `home` => true is a section of the Home tab,
     * any other is a tab of its own). The panel asks the two questions the owner
     * actually asks: which screen first, and - when Home - which Home section first; the stored value is the option's key, so no app
     * change is needed. A base with no such feature offers nothing and says so.
     */
    public function index(Content $content)
    {
        [$screenOptions, $sectionOptions] = $this->options();
        $stored = Common::getSettingValue('default_screen');

        $isHome = isset($sectionOptions[$stored]);
        $screen = $isHome ? 'home' : $stored;
        $homeSection = $isHome ? $stored : array_key_first($sectionOptions);

        return parent::index(
            $content
                ->title(__('Default App Screen Settings'))
                ->body(view('defaultScreen', [
                    'screen' => $screen,
                    'homeSection' => $homeSection,
                    'screenOptions' => $screenOptions,
                    'sectionOptions' => $sectionOptions,
                    'saveUrl' => $this->saveUrl(),
                ]))
        );
    }

    /** @return array{0: array<string, string>, 1: array<string, string>} the screens to offer, and the Home sections (both key => label) */
    private function options(): array
    {
        $screens = [];
        $sections = [];
        $all = PanelSlots::all('default_screen.option');
        uasort($all, fn (array $a, array $b) => ($a['order'] ?? 100) <=> ($b['order'] ?? 100));
        foreach ($all as $key => $option) {
            if (! ($option['enabled'])()) {
                continue;
            }
            if (($option['home'] ?? false) === true) {
                $sections[$key] = __($option['label']);
            } else {
                $screens[$key] = __($option['label']);
            }
        }

        return [$sections === [] ? $screens : ['home' => __('Home')] + $screens, $sections];
    }

    private function saveUrl()
    {
        return admin_url('default-app-screen');
    }


    public function store()
    {
        Permission::check('edit-' . $this->permission_name);

        [$screenOptions, $sectionOptions] = $this->options();
        $screen = request('screen');
        $homeSection = request('home_section');

        if (! isset($screenOptions[$screen]) || ($screen === 'home' && ! isset($sectionOptions[$homeSection]))) {
            return response()->json(['status' => 'error', 'message' => __('Invalid type')], 400);
        }

        $type = $screen === 'home' ? $homeSection : $screen;

        // SettingObserver::saved() already forgets this key's
        // cache slot on every Setting save; a manual Cache::put() here
        // duplicated pre-warming it, and a Cache::put() with no TTL persists
        // with the store's default/no expiration — the "plants a value that
        // outlives the setting" risk it is about.
        (new SettingsService())->set('default_screen', $type);
        admin_success(__('done successfully ✅'));
        return redirect()->back();
    }
}
