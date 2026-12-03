<?php

namespace App\Admin\Controllers;

use App\Http\Controllers\Controller;
use App\Services\Notifications\AdminNotificationTypes;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "My notification settings": every staff member sees every notification type of the panel and switches off the ones they do
 * not want. The choice is theirs alone (admin_notification_prefs, one row per admin and type, only the OFF ones): a type they switched off is
 * not pushed to their devices and is not in their bell; the other staff are not touched. No permission gates it - it is each person's own page.
 */
class MyNotificationSettingsController extends Controller
{
    public function show(Content $content)
    {
        $locked = array_flip(AdminNotificationTypes::lockedKeysOf((int) Admin::user()->id));

        $groups = [];
        foreach (AdminNotificationTypes::all() as $type) {
            $groups[$type['group']][] = $type + ['enabled' => ! isset($locked[$type['key']])];
        }

        return $content->title(__('My notification settings'))->body(view('admin.notifications.mine', ['groups' => $groups]));
    }

    public function save(Request $request): RedirectResponse
    {
        $on = array_map('strval', (array) $request->input('types', []));
        $adminId = (int) Admin::user()->id;

        foreach (array_keys(AdminNotificationTypes::all()) as $key) {
            AdminNotificationTypes::set($adminId, $key, in_array($key, $on, true));
        }

        return back()->with('status', __('Settings updated successfully!'));
    }
}
