<?php

namespace Modules\AgencyApp\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

use App\Helpers\Common;
use App\Services\SettingsService;
use App\Support\SettingsGuard;
use Modules\AgencyApp\Support\SettingsNormalizers;
use Illuminate\Http\Request;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Auth\Permission;
use Illuminate\Support\Facades\Redirect;

class AddTargetToJsonController extends Controller
{
    public $permission_name = 'agency-settings';


    public function targetPercentage(Request $request)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        // hours/days/diamonds are the only three weights RegularTarget::achievedShare()
        // still reads (reels and moments left the payout formula on 2026-09-07).
        // Validating them here, not the five-field total the page used to check,
        // is what closes the gap RegularTarget::resolveWeights() logs CRITICAL
        // against: a save that "passed" the old five-field check could still
        // leave these three short of 100 whenever reels/moments were nonzero.
        $hours =  $request->hours;
        $days =  $request->days;
        $diamonds = $request->diamonds;

        $total = $hours + $days + $diamonds;

        if ($total != 100) {
            return Redirect::back()->withErrors(['msg' => __('total_percentage_must_be_100')]);
        }

        // The agency target's period decides how the five shares above are
        // applied, so it is normalised at the door rather than trusted to the
        // generic loop below: a value that is not one of the four windows is
        // stored as monthly, which is the behaviour every agency target on
        // every client has always run on. The agencies feature registers that
        // rule (SettingsNormalizers); any value a feature owns is normalised here.
        SettingsNormalizers::apply($request);

        // This loop persists whatever keys the request names, gated by
        // edit-agency-settings alone. A protected key is never one of them -
        // each has a guarded, audited writer of its own. See
        // Common::withoutProtectedSettingKeys.
        $payload = SettingsService::withoutProtectedSettingKeys($request->all(), $refused);

        // A gateway secret or activation switch is owned by its feature's guarded writer, never by this loop.
        $payload = SettingsGuard::withoutOwnedKeys($payload, $owned);
        $refused = array_merge($refused, $owned);

        // The settings.key column compares case/accent-insensitively and ignores width and zero-width marks, so
        // 'stripé_sécrét_kéy' or 'stripe_secret_key<ZWSP>' would update the stored 'stripe_secret_key' row while
        // passing every name check above. Only plain identifier keys are ever written from this form (a second line of defence behind SettingsGuard::ownsKey).
        foreach (array_keys($payload) as $key) {
            if (!preg_match('/^[A-Za-z0-9_.\-]{1,100}$/D', (string) $key)) {
                $refused[] = mb_substr((string) $key, 0, 100);
                unset($payload[$key]);
            }
        }

        if ($refused !== []) {
            admin_toastr(__('protected_settings_not_saved_here', ['keys' => implode(', ', $refused)]), 'error');
        }

        foreach ($payload as $key => $value) {
            if (!is_null($value)) {
                // #186 / #365: SettingObserver::saved() has already
                // forgotten both the bare key and
                // SettingsService::settingCacheKey($key) on this save (this
                // file's own former comment said so) — the manual forget +
                // Cache::forever() re-prime here duplicated that, permanently,
                // on top of it. Protected keys never reach this loop (stripped
                // above), so a plain set() is safe with no withGuardedKeyWrite
                // wrapper needed.
                (new SettingsService())->set($key, $value);
            }
        }

        return Redirect::back();
    }
    public function show()
    {
        $hours =  settings()->get('hours');
        $days =  settings()->get('days');
        $moments =  settings()->get('moments');
        $reels = settings()->get('reels');
        $data = [
            'hours'  => $hours,
            'days' => $days,
            'reels' => $reels,
            'moments' => $moments,
        ];
        return Common::apiResponse(1, '', $data);
    }
}
