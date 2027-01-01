<?php

namespace Modules\Vip\Http\Controllers\web;

use App\Admin\Controllers\MainController;
use App\Helpers\Common;
use App\Models\Config;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The saver of the VIP settings (POST admin/ovip-config): it was the ovipConfig action of the Public module's UpgradeLevelController
 * until 2026-10-23, when that module was dissolved into the features its actions served.
 */
class OvipConfigController extends MainController
{
    /**
     * The `configs` keys ovip-config owns: every input of the forms that post to
     * admin.ovip-config - the VIP switches of vip_settings.blade.php (the XP rates are the levels' own, saved by
     * Modules/Levels LevelSettingsController; the luck box settings page saves itself, in Modules/LuckyBox). The
     * action used to write whatever key the request carried and forget the cache slot of the
     * same name, so any holder of edit-ovip-settings could create or overwrite any configs
     * row and flush any cache key. A key outside this list is refused with 422.
     */
    public const OWNED_KEYS = [
        'enable_vip_auto',
    ];

    /** Sent by the pages themselves, never stored. */
    private const IGNORED_KEYS = ['_token', '_method', '_pjax', 'test_calco', 'current_tab', 'inner_tab_type'];

    /**
     * What each owned key may hold, checked before anything is written.
     */
    private static function valueRules(): array
    {
        $rules = [
            'enable_vip_auto' => ['sometimes', 'required', 'in:0,1'],
        ];

        return $rules;
    }

    public function ovipConfig(Request $request)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-ovip-settings');
        }

        // Before the first write: a request carrying one foreign key, a protected money key (even if
        // one is ever added to OWNED_KEYS) or a non-scalar value is refused whole.
        $allowed = array_diff(self::OWNED_KEYS, \App\Services\Settings\SensitiveKeyGuard::protectedKeys());
        $refused = [];
        foreach ($request->all() as $key => $value) {
            if (in_array($key, self::IGNORED_KEYS, true)) {
                continue;
            }
            if (! in_array($key, $allowed, true) || is_array($value) || is_object($value)) {
                $refused[(string) $key] = __('This setting is not managed by this screen.');
            }
        }
        if ($refused !== []) {
            throw ValidationException::withMessages($refused);
        }

        Validator::make($request->all(), self::valueRules())->validate();

        $data = $request->except(self::IGNORED_KEYS);

        foreach ($data as $key => $value) {
            Config::updateOrCreate(['name' => $key], ['value' => $value]);
            Cache::forget($key);
        }

        // Targeted invalidation only: a full Cache::flush() here used to wipe every hot cache in production.
        Cache::forget('all_configs');

        admin_toastr(__('Settings updated successfully!'), 'success');
        return redirect($this->settingsRedirectUrl($request));
    }

    protected function settingsRedirectUrl(Request $request): string
    {
        $redirectUrl = url(config('admin.route.prefix') . '/settings');
        if ($request->has('current_tab')) {
            $redirectUrl .= '?tab=' . $request->current_tab;
            if ($request->has('inner_tab_type')) {
                $redirectUrl .= '&type=' . $request->inner_tab_type;
            }
        }

        return $redirectUrl;
    }
}
