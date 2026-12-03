<?php

namespace Modules\Live\Admin\Controllers;

use App\Http\Controllers\Controller;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Live\Services\LiveStreamSettings;

/**
 * The live broadcast's engine (UTD Stream) credentials, saved from the broadcast's own tab of the Third Party settings page.
 * A secret left blank keeps the stored one (it is never sent back to the page); the url and the app id may be cleared.
 */
class LiveEngineSettingsController extends Controller
{
    public $permission_name = 'live-rooms';

    public function save(Request $request): RedirectResponse
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        $rules = ['base_url' => ['nullable', 'url', 'max:255']];
        foreach (array_diff(LiveStreamSettings::KEYS, ['base_url']) as $key) {
            $rules[$key] = ['nullable', 'string', 'max:255'];
        }

        $rules[LiveStreamSettings::IDENTITY_SEND] = ['nullable', 'in:0,1'];
        $rules[LiveStreamSettings::SHOW_VOICE_ROOMS] = ['nullable', 'in:0,1'];
        $data = $request->validate($rules);
        LiveStreamSettings::saveAll($data);
        if (isset($data[LiveStreamSettings::IDENTITY_SEND])) {
            LiveStreamSettings::setIdentitySend($data[LiveStreamSettings::IDENTITY_SEND] === '1');
        }

        if (isset($data[LiveStreamSettings::SHOW_VOICE_ROOMS])) {
            LiveStreamSettings::setShowVoiceRooms($data[LiveStreamSettings::SHOW_VOICE_ROOMS] === '1');
        }

        admin_toastr(__('Engine settings saved.'), 'success');

        return redirect(admin_url('third-party-settings') . '?tab=tp-live_engine');
    }
}
