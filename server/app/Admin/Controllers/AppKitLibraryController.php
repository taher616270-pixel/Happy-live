<?php

namespace App\Admin\Controllers;

use App\Http\Controllers\Controller;
use App\Services\SettingsService;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * App Kit Library (under "For Developers"): one switch. On, the app shows a "Kit library" row in its Me page so a developer can see every piece
 * of the app's kit; off (the default) the row is not there. The app reads `app_kit_library` (boolean) from GET /api/config/settings.
 * For the platform administrator only, like the panel's Kit Library: AdminRbacGuard::OPS_SUPER_ONLY holds the path, and the check below is the second lock.
 */
class AppKitLibraryController extends Controller
{
    public const SETTING = 'app_kit_library';

    public static function enabled(): bool
    {
        return (string) \App\Helpers\Common::getSettingValue(self::SETTING) === '1';
    }

    public function index(Content $content)
    {
        abort_unless(Admin::user()?->can('*'), 403, __('admin.deny'));

        return $content->title(__('App Kit Library'))->body(view('admin.app_kit_library', ['enabled' => self::enabled()]));
    }

    public function save(Request $request): RedirectResponse
    {
        abort_unless(Admin::user()?->can('*'), 403, __('admin.deny'));

        (new SettingsService())->set(self::SETTING, $request->boolean('enabled') ? '1' : '0');

        return back()->with('status', __('Settings updated successfully!'));
    }
}
