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
use Modules\GamesUtd\Support\UnlockConditions;

/**
 * Games > Game Visibility Conditions: what opens the games for a user. Installed features register the conditions in
 * `games.unlock_conditions`; each has a switch and, if it needs one, a number. The games open the first time a user
 * meets a condition and stay open.
 */
class GamesAccessSettingsController extends Controller
{
    protected $title = 'Game Visibility Conditions';
    public $permission_name = 'games-access-settings';

    public function index(Content $content)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('browse-' . $this->permission_name);
        }

        $conditions = array_map(fn (array $c) => $c + [
            'enabled' => UnlockConditions::isEnabled($c['key']),
            'value' => UnlockConditions::thresholdOf($c),
        ], UnlockConditions::all());

        return $content
            ->header(__('Game Visibility Conditions'))
            ->description(__('Who Can Play'))
            ->body(view('games::admin.games_access_settings', compact('conditions')));
    }

    public function store(Request $request): RedirectResponse
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        $conditions = UnlockConditions::all();
        $rules = [];
        foreach ($conditions as $key => $c) {
            if ($c['threshold'] !== null) {
                $rules['threshold.' . $key] = ['nullable', 'integer', 'min:' . $c['threshold']['min']];
            }
        }
        $validated = $request->validate($rules);

        $values = [];
        foreach ($conditions as $key => $c) {
            $values[UnlockConditions::enabledKey($key)] = $request->boolean('enabled.' . $key) ? 1 : 0;
            if ($c['threshold'] !== null) {
                $values[$c['threshold']['config']] = (int) ($validated['threshold'][$key] ?? $c['threshold']['default']);
            }
        }

        foreach ($values as $name => $value) {
            Config::updateOrCreate(['name' => $name], ['value' => $value]);
            Cache::forget($name);
        }

        // Common::getConfig() reads a cache kept forever under one key, so that cache is rebuilt after a save.
        Cache::forget('all_configs');
        CacheHelper::cacheConfig();

        admin_toastr(__('Settings updated successfully!'), 'success');

        return back();
    }
}
