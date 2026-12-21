<?php

namespace Modules\GamesUtd\Http\Controllers\Web;

use App\Helpers\CacheHelper;
use App\Http\Controllers\Controller;
use App\Models\Config;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Modules\GamesUtd\Support\SettingFields;

/**
 * Games > Games Settings: the general numbers of the games, registered by the installed features in
 * `games.settings_field`.
 */
class GamesSettingsController extends Controller
{
    protected $title = 'Games Settings';
    public $permission_name = 'game-settings';

    public function index(Content $content)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('browse-' . $this->permission_name);
        }

        $fields = array_map(fn (array $f) => $f + ['value' => SettingFields::value($f)], SettingFields::all());

        return $content
            ->header(__('Games Settings'))
            ->body(view('games::admin.games_settings', compact('fields')));
    }

    public function store(Request $request): RedirectResponse
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        $fields = SettingFields::all();
        $rules = [];
        foreach ($fields as $key => $f) {
            $rules['field.' . $key] = ['nullable', 'integer', 'min:' . $f['min']];
        }
        $validated = $request->validate($rules);

        foreach ($fields as $key => $f) {
            $value = (int) ($validated['field'][$key] ?? $f['default']);
            Config::updateOrCreate(['name' => $f['config']], ['value' => $value]);
            Cache::forget($f['config']);
        }

        Cache::forget('all_configs');
        CacheHelper::cacheConfig();

        admin_toastr(__('Settings updated successfully!'), 'success');

        return back();
    }
}
