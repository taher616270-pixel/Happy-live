<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;

class AppSettingsController extends Controller
{
    public $permission_name = 'updates';
    /** The store link of a platform, saved with that platform's card (a link that is not http(s) is dropped, never stored). */
    private function storeLink(Request $request, string $os): void
    {
        if (! $request->has($os . '_link')) {
            return;
        }
        $link = trim((string) $request->input($os . '_link'));
        $safe = $link === '' ? '' : (preg_match('#^https?://#i', $link) ? \App\Admin\Support\SafeUrl::of($link) : null);
        if ($safe !== null) {
            $settings = new \App\Services\SettingsService();
            match ($os) {
                'ios' => $settings->set('ios_link', $safe),
                'android' => $settings->set('android_link', $safe),
                'huawei' => $settings->set('huawei_link', $safe),
                default => null,
            };
        }
    }

    /**
     * The value of a platform's Force Update switch, as the card posted it, except that it cannot be turned on while the platform has no Store URL: the app
     * answers a forced update with a dialog nobody can close whose one button opens that URL, so a forced update with no URL locks every user below the
     * minimum inside the app with nothing to press. Called after storeLink(), so a link typed on the same card counts.
     */
    private function updateRequired(Request $request, string $os, mixed $posted): mixed
    {
        $on = $posted !== null && (int) $posted === 1;
        if ($on && trim((string) (new \App\Services\SettingsService())->get($os . '_link')) === '') {
            admin_toast(__('Add the Store URL of this platform first: a forced update needs a place to send the user.'), 'error');

            return 0;
        }

        return $posted;
    }

    public function ios(Request $request){
        if (!Admin::user()->can('*')){
            Permission::check('edit-'.$this->permission_name);
        }
        //ios
        $ios_min_version =  $request->ios_min_version;
        $ios_current_version =  $request->ios_current_version;
        $ios_update_required =  $request->ios_update_required;
        settings()->set("ios_min_version", $ios_min_version);
        settings()->set("ios_current_version", $ios_current_version);
        $this->storeLink($request, 'ios');
        settings()->set("ios_update_required", $this->updateRequired($request, 'ios', $ios_update_required));
        return back();

    }
    public function android(Request $request){
        if (!Admin::user()->can('*')){
            Permission::check('edit-'.$this->permission_name);
        }
        //android
        $android_min_version =  $request->android_min_version;
        $android_current_version =  $request->android_current_version;
        $android_update_required =  $request->android_update_required;
        settings()->set("android_min_version", $android_min_version);
        settings()->set("android_current_version", $android_current_version);
        $this->storeLink($request, 'android');
        settings()->set("android_update_required", $this->updateRequired($request, 'android', $android_update_required));
        return back();

    }
    public function hawawi(Request $request){
        if (!Admin::user()->can('*')){
            Permission::check('edit-'.$this->permission_name);
        }
        //huawei
        $huawei_min_version =  $request->huawei_min_version;
        $huawei_current_version =  $request->huawei_current_version;
        $huawei_update_required =  $request->huawei_update_required;
        settings()->set("huawei_min_version", $huawei_min_version);
        settings()->set("huawei_current_version", $huawei_current_version);
        $this->storeLink($request, 'huawei');
        settings()->set("huawei_update_required", $this->updateRequired($request, 'huawei', $huawei_update_required));
        return Redirect::back();
        return back();

    }
    public function postAddSitin(Request $request)
    {
        if (!Admin::user()->can('*')){
            Permission::check('edit-'.$this->permission_name);
        }
        // Platform settings: admin sends versionName for min_version; map it back to
        // versionCode for storage. current_version is read-only and never written here.
        foreach (['android', 'ios', 'huawei'] as $os) {
            $minName = $request->input($os . '_min_version');
            $minCode = $this->resolveVersionCode($os, $minName);
            settings()->set($os . '_min_version', $minCode);

            settings()->set($os . '_update_required', $this->updateRequired($request, $os, $request->has($os . '_update_required') ? 1 : 0));
        }

        return Redirect::back();
    }

    /**
     * Resolve a submitted versionName back to its stored versionCode using the
     * {os}_version_names mapping. Falls back to the current stored code when the
     * name does not match (safe no-op).
     */
    private function resolveVersionCode(string $os, $name)
    {
        $current = settings()->get($os . '_min_version');

        if ($name === null || $name === '') {
            return $current;
        }

        $versionNames = json_decode(settings()->get($os . '_version_names') ?? '', true);
        if (!is_array($versionNames)) {
            return $current;
        }

        $code = array_search($name, $versionNames, true);

        return $code === false ? $current : $code;
    }
}
