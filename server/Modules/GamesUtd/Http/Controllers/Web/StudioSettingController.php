<?php

namespace Modules\GamesUtd\Http\Controllers\Web;

use App\Admin\Controllers\MainController;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\GamesUtd\Services\Wave\WaveTokenService;
use Modules\GamesUtd\Support\Studios\StudioNumbers;
use Modules\GamesUtd\Support\Wave\WaveSettings;
use Modules\GamesUtd\Support\Wave\WaveSourceGuard;

/**
 * The card of the second games studio (Settings > Games studio): the switch, the environment and the two keys.
 * Opening it needs the key of its environment and a source check (WaveSourceGuard), and it is closed when the check is
 * taken away. Closing it ends every session of its players. The permission is `edit-games`.
 */
class StudioSettingController extends MainController
{
    public $permission_name = 'games';

    public function save(Request $request)
    {
        if (! Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        $request->validate([
            'active' => 'nullable|boolean',
            'env' => 'nullable|in:test,prod',
            'test_app_key' => 'nullable|string|max:64',
            'prod_app_key' => 'nullable|string|max:64',
            'caps' => 'nullable|array',
            'caps.*' => 'nullable|string|max:12',
            'allowed_ips' => 'nullable|string|max:4000',
            'enforce_source' => 'nullable|boolean',
            'body_header' => 'nullable|string|max:64',
            'body_secret' => 'nullable|string|max:128',
            'body_secret_clear' => 'nullable|boolean',
            'confirm_env' => 'nullable|string|max:8',
        ]);

        $open = (bool) $request->boolean('active');
        if (! $open) {
            $this->close(); // first, so a setting that is refused below never keeps the studio open
        }
        try {
            WaveSettings::save($request->only(['env', 'test_app_key', 'prod_app_key', 'caps', 'enforce_source', 'body_header', 'body_secret', 'body_secret_clear'])
                // An emptied list arrives as null, so the list is named whenever the field was sent.
                + ['allowed_ips' => $request->has('allowed_ips') ? (string) $request->input('allowed_ips') : null, 'saved_from' => (string) $request->ip()]);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['test_app_key' => [__($e->getMessage())]]);
        }

        if ($open && WaveSettings::activeAppKey() === null) {
            throw ValidationException::withMessages(['test_app_key' => [__('Save the key of the environment first.')]]);
        }
        if ($open && ! WaveSourceGuard::isSet()) {
            $this->close();
            throw ValidationException::withMessages(['enforce_source' => [__('The studio is closed: set how its calls are checked first. Switch on "Accept calls only from the saved addresses" and save its addresses, or save the signing secret it gave you.')]]);
        }
        // The admin confirms the environment when he opens a studio on a live server, so a forgotten setting never
        // plays the provider's test environment on a real wallet.
        if ($open && ! StudioNumbers::enabled(WaveSettings::CODE) && ! WaveSettings::serverIsInternalTest() && $request->input('confirm_env') !== WaveSettings::env()) {
            throw ValidationException::withMessages(['confirm_env' => [__('This server plays the :env environment. Confirm it before opening the studio.', ['env' => WaveSettings::env()])]]);
        }
        if ($open) {
            StudioNumbers::setEnabled(WaveSettings::CODE, true);
        }

        return redirect($request->input('redirect_to') ?: url(config('admin.route.prefix') . '/third-party-settings'));
    }

    private function close(): void
    {
        StudioNumbers::setEnabled(WaveSettings::CODE, false);
        app(WaveTokenService::class)->closeAll();
    }
}
