<?php

namespace Modules\PaymentGateways\Admin\Controllers;

use App\Services\SettingsService;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use App\Admin\Controllers\MainController;

class ChargesSettingController extends MainController
{
    protected $title = 'Settings';
    public $permission_name = 'charge-settings';

    /** The two switches of a charging agent's selling: to a user and to another agent (read by ChargeController as `charge_agent_to_user` / `charge_agent_to_agent`; a missing row = on). No price here: the prices are the wallet's. */
    public const AGENT_SWITCHES = ['charge_agent_to_user', 'charge_agent_to_agent'];

    public function saveAgentSwitches(Request $request)
    {
        if (! Admin::user()->can('*')) {
            Permission::check('edit-settings');
        }

        $settings = new SettingsService();
        foreach (self::AGENT_SWITCHES as $key) {
            // a switch that is not sent is not touched (the form always sends both: a hidden 0 and the checkbox)
            if (! $request->has($key)) {
                continue;
            }
            $settings->set($key, $request->boolean($key) ? 1 : 0);
        }
        // the most requests a charging agency may have waiting at the admin, top-ups and withdrawals each (a whole number from 1 to 50)
        if ($request->has('agency_topup_max_pending')) {
            $max = $request->input('agency_topup_max_pending');
            if (is_string($max) && preg_match('/\A(?:[1-9]|[1-4][0-9]|50)\z/', $max) === 1) {
                $settings->set(\Modules\PaymentGateways\Services\AgencyTopupService::MAX_PENDING_SETTING, (int) $max);
            } else {
                admin_toastr(__('paymentgateways::admin.agency_requests.max_pending_invalid'), 'error');

                return redirect(admin_url('charges-settings'));
            }
        }
        Cache::forget('all_settings');

        admin_toastr(__('Settings updated successfully!'), 'success');

        return redirect(admin_url('charges-settings'));
    }

    public function index(Content $content)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('browse-' . $this->permission_name);
        }

        // Same shape, cached now.
        $settings = (new SettingsService())->all();

        return parent::index($content
            ->header(__('Settings'))
            ->description('')

            ->body(view('payment_gateways::charges_settings', compact('settings'))));
    }
}
